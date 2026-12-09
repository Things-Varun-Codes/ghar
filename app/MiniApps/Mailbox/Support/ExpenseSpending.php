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
 * for a month or less, by month up to two years, and by year beyond, so even years of General
 * stay a readable handful of bars.
 */
final class ExpenseSpending
{
    public const DEFAULT_PERIOD = '12m';

    private const MONTHS_BY_MONTH = 24;

    /**
     * @return array{
     *     period: string,
     *     periods: list<array{key: string, label: string}>,
     *     from: string|null,
     *     to: string,
     *     bucket: 'day'|'month'|'year',
     *     total: int,
     *     yours: int,
     *     over_time: list<array{period: string, amount: int}>,
     *     categories: list<array{key: string|null, amount: int}>,
     * }
     */
    public static function for(ExpenseGroup $group, User $viewer, mixed $period, mixed $from = null, mixed $to = null): array
    {
        $today = Region::today();
        $spent = fn (): Builder => Expense::query()->where('group_id', $group->id)->where('is_settlement', false);
        // A refund counts on the day its expense was spent, so a month never goes below nothing.
        $day = 'coalesce((select p.spent_on from mailbox_expenses p where p.id = mailbox_expenses.refund_of_id), mailbox_expenses.spent_on)';
        $first = $spent()->toBase()->selectRaw("min({$day}) as first")->value('first');
        $earliest = $first === null ? $today : CarbonImmutable::parse($first);

        // Each earlier year with spending gets its own choice; this year is "This year".
        $years = range((int) $today->year - 1, (int) $earliest->year);
        $periods = [
            ['key' => 'month', 'label' => 'This month'],
            ['key' => '3m', 'label' => 'Last 3 months'],
            ['key' => '12m', 'label' => 'Last 12 months'],
            ['key' => 'year', 'label' => 'This year'],
            ...array_map(fn (int $year): array => ['key' => (string) $year, 'label' => (string) $year], $years),
            ['key' => 'all', 'label' => 'All time'],
        ];
        $range = $period === 'custom' ? self::range($from, $to) : null;
        $period = $range !== null ? 'custom' : (in_array($period, array_column($periods, 'key'), true) ? $period : self::DEFAULT_PERIOD);

        [$from, $to] = $range ?? match ($period) {
            'month' => [$today->startOfMonth(), $today],
            '3m' => [$today->subMonthsNoOverflow(2)->startOfMonth(), $today],
            '12m' => [$today->subMonthsNoOverflow(11)->startOfMonth(), $today],
            'year' => [$today->startOfYear(), $today],
            'all' => [$earliest->startOfMonth(), $today],
            default => [CarbonImmutable::create((int) $period)->startOfYear(), CarbonImmutable::create((int) $period)->endOfYear()->startOfDay()],
        };

        $months = ($to->year - $from->year) * 12 + $to->month - $from->month + 1;
        $bucket = $from->diffInDays($to) < 31 ? 'day' : ($months <= self::MONTHS_BY_MONTH ? 'month' : 'year');
        $inRange = fn (): Builder => $spent()->whereRaw("{$day} between ? and ?", [$from->toDateString(), $to->toDateString()]);
        $format = ['day' => 'YYYY-MM-DD', 'month' => 'YYYY-MM', 'year' => 'YYYY'][$bucket];

        $sums = $inRange()->toBase()
            ->selectRaw("to_char({$day}, '{$format}') as period, sum(amount)::bigint as amount")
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

        return [
            'period' => $period,
            'periods' => $periods,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'bucket' => $bucket,
            'total' => (int) $inRange()->sum('amount'),
            'yours' => (int) ExpenseShare::query()->whereIn('expense_id', $inRange()->select('id'))->where('user_id', $viewer->id)->sum('amount'),
            'over_time' => $overTime,
            // A category whose spending all came back drops out rather than showing 0%.
            'categories' => $inRange()->toBase()->groupBy('category')->selectRaw('category, sum(amount)::bigint as amount')->havingRaw('sum(amount) <> 0')
                ->orderByDesc('amount')->orderBy('category')->get()
                ->map(fn (object $row): array => ['key' => $row->category, 'amount' => (int) $row->amount])->all(),
        ];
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
