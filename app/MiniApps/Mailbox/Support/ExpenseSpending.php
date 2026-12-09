<?php

namespace App\MiniApps\Mailbox\Support;

use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\MiniApps\Mailbox\Models\ExpenseShare;
use App\Shell\Models\User;
use App\Shell\Support\Region;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Where a group's money went over one period: in total, over time, by category and by person.
 * Repayments move money, they don't spend it, so they are left out. Over time is counted by day
 * for six weeks or less, by month up to two years, and by year beyond, so even years of General
 * stay a readable handful of bars.
 */
final class ExpenseSpending
{
    public const DEFAULT_PERIOD = '12m';

    private const MONTHS_BY_MONTH = 24;

    /** Up to about six weeks by day, so a long trip still reads day by day. */
    private const DAYS_BY_DAY = 45;

    /** A refund counts on the day its expense was spent, so a day never goes below nothing. */
    public const DAY = 'coalesce((select p.spent_on from mailbox_expenses p where p.id = mailbox_expenses.refund_of_id), mailbox_expenses.spent_on)';

    /**
     * @return array{
     *     period: string,
     *     periods: list<array{key: string, label: string}>,
     *     from: string,
     *     to: string,
     *     whose: 'everyone'|'me',
     *     bucket: 'day'|'month'|'year',
     *     total: int,
     *     yours: int,
     *     over_time: list<array{period: string, amount: int}>,
     *     categories: list<array{key: string|null, amount: int}>,
     *     people: list<array{user_id: int, paid: int, share: int}>,
     * }
     */
    public static function for(ExpenseGroup $group, User $viewer, mixed $period, mixed $from = null, mixed $to = null, mixed $whose = null): array
    {
        $dates = self::period($group, $period, $from, $to);
        [$from, $to] = [CarbonImmutable::parse($dates['from']), CarbonImmutable::parse($dates['to'])];
        $mine = $whose === 'me';

        $months = ($to->year - $from->year) * 12 + $to->month - $from->month + 1;
        $bucket = $from->diffInDays($to) < self::DAYS_BY_DAY ? 'day' : ($months <= self::MONTHS_BY_MONTH ? 'month' : 'year');
        $inRange = fn (): Builder => self::spent($group)->whereRaw(self::DAY.' between ? and ?', [$from->toDateString(), $to->toDateString()]);
        // "Just you" counts the viewer's share of each expense in place of what it cost.
        $counted = fn (): Builder => $mine
            ? $inRange()->join('mailbox_expense_shares as viewer_share', fn ($join) => $join->on('viewer_share.expense_id', '=', 'mailbox_expenses.id')->where('viewer_share.user_id', $viewer->id))
            : $inRange();
        $sum = $mine ? 'sum(viewer_share.amount)::bigint' : 'sum(mailbox_expenses.amount)::bigint';
        $format = ['day' => 'YYYY-MM-DD', 'month' => 'YYYY-MM', 'year' => 'YYYY'][$bucket];

        $sums = $counted()->toBase()
            ->selectRaw('to_char('.self::DAY.", '{$format}') as period, {$sum} as amount")
            ->groupBy('period')->pluck('amount', 'period');

        $overTime = [];
        for ($at = match ($bucket) {
            'day' => $from,
            'month' => $from->startOfMonth(),
            'year' => $from->startOfYear(),
        }; $at->lte($to); $at = match ($bucket) {
            'day' => $at->addDay(),
            'month' => $at->addMonthNoOverflow(),
            'year' => $at->addYear(),
        }) {
            $key = match ($bucket) {
                'day' => $at->toDateString(),
                'month' => $at->format('Y-m'),
                'year' => $at->format('Y'),
            };
            $overTime[] = ['period' => $key, 'amount' => (int) ($sums[$key] ?? 0)];
        }

        // A refund's payer got money back, so its negative amount nets out of what they paid.
        $paid = $inRange()->toBase()->groupBy('paid_by_id')->selectRaw('paid_by_id, sum(amount)::bigint as amount')->pluck('amount', 'paid_by_id');
        $shares = ExpenseShare::query()->whereIn('expense_id', $inRange()->select('id'))->toBase()
            ->groupBy('user_id')->selectRaw('user_id, sum(amount)::bigint as amount')->pluck('amount', 'user_id');
        $people = [];
        foreach (array_unique([...$paid->keys()->all(), ...$shares->keys()->all()]) as $userId) {
            $people[] = ['user_id' => (int) $userId, 'paid' => (int) ($paid[$userId] ?? 0), 'share' => (int) ($shares[$userId] ?? 0)];
        }
        $people = array_values(array_filter($people, fn (array $row): bool => $row['paid'] !== 0 || $row['share'] !== 0));
        usort($people, fn (array $a, array $b): int => [$b['paid'], $b['share'], $a['user_id']] <=> [$a['paid'], $a['share'], $b['user_id']]);

        return [
            ...$dates,
            'whose' => $mine ? 'me' : 'everyone',
            'bucket' => $bucket,
            'total' => (int) $inRange()->sum('amount'),
            'yours' => (int) $shares->get($viewer->id, 0),
            'over_time' => $overTime,
            // A category whose spending all came back drops out rather than showing 0%.
            'categories' => $counted()->toBase()->groupBy('category')->selectRaw("category, {$sum} as amount")->havingRaw("{$sum} <> 0")
                ->orderByDesc('amount')->orderBy('category')->get()
                ->map(fn (object $row): array => ['key' => $row->category, 'amount' => (int) $row->amount])->all(),
            'people' => $people,
        ];
    }

    /**
     * The chosen period, or the group's default: General looks back a year, any other group
     * covers its first spend to its last, so a trip fills the chart with its own days.
     *
     * @return array{period: string, periods: list<array{key: string, label: string}>, from: string, to: string}
     */
    public static function period(ExpenseGroup $group, mixed $period, mixed $from = null, mixed $to = null): array
    {
        $today = Region::today();
        $bounds = self::spent($group)->toBase()->selectRaw('min('.self::DAY.') as first, max('.self::DAY.') as last')->first();
        $earliest = $bounds?->first === null ? $today : CarbonImmutable::parse($bounds->first);
        $latest = $bounds?->last === null ? $today : CarbonImmutable::parse($bounds->last)->min($today);

        // Each earlier year with spending gets its own choice; this year is "This year".
        // range() counts up when the first spend is this year, so that case gets no years at all.
        $years = $earliest->year < $today->year ? range((int) $today->year - 1, (int) $earliest->year) : [];
        $periods = [
            ['key' => 'month', 'label' => 'This month'],
            ['key' => '3m', 'label' => 'Last 3 months'],
            ['key' => '12m', 'label' => 'Last 12 months'],
            ['key' => 'year', 'label' => 'This year'],
            ...array_map(fn (int $year): array => ['key' => (string) $year, 'label' => (string) $year], $years),
            ['key' => 'all', 'label' => 'All time'],
        ];
        $range = $period === 'custom' ? self::range($from, $to) : null;
        $fallback = $group->is_general ? self::DEFAULT_PERIOD : 'all';
        $period = $range !== null ? 'custom' : (in_array($period, array_column($periods, 'key'), true) ? $period : $fallback);

        [$from, $to] = $range ?? match ($period) {
            'month' => [$today->startOfMonth(), $today],
            '3m' => [$today->subMonthsNoOverflow(2)->startOfMonth(), $today],
            '12m' => [$today->subMonthsNoOverflow(11)->startOfMonth(), $today],
            'year' => [$today->startOfYear(), $today],
            'all' => [$earliest, $latest],
            default => [CarbonImmutable::create((int) $period)->startOfYear(), CarbonImmutable::create((int) $period)->endOfYear()->startOfDay()],
        };

        return ['period' => $period, 'periods' => $periods, 'from' => $from->toDateString(), 'to' => $to->toDateString()];
    }

    /** Repayments move money, they don't spend it. */
    private static function spent(ExpenseGroup $group): Builder
    {
        return Expense::query()->where('group_id', $group->id)->where('is_settlement', false);
    }

    /**
     * Two typed dates, either way round; anything that isn't a real date gives null.
     *
     * @return array{CarbonImmutable, CarbonImmutable}|null
     */
    private static function range(mixed $from, mixed $to): ?array
    {
        $dates = [];
        foreach ([$from, $to] as $value) {
            $date = is_string($value) ? CarbonImmutable::createFromFormat('!Y-m-d', $value) : null;
            // The year bound keeps a typed range from asking for thousands of yearly bars.
            if (! $date instanceof CarbonImmutable || $date->toDateString() !== $value || $date->year < 1970 || $date->year > 2100) {
                return null;
            }
            $dates[] = $date;
        }

        return $dates[0]->lte($dates[1]) ? $dates : [$dates[1], $dates[0]];
    }
}
