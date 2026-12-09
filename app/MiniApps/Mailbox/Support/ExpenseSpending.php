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
     *     people: list<array{user_id: int, paid: int, share: int}>,
     * }
     */
    public static function for(ExpenseGroup $group, User $viewer, mixed $period): array
    {
        $today = Region::today();
        $spent = fn (): Builder => Expense::query()->where('group_id', $group->id)->where('is_settlement', false);
        $first = $spent()->min('spent_on');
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
        $period = in_array($period, array_column($periods, 'key'), true) ? $period : self::DEFAULT_PERIOD;

        [$from, $to] = match ($period) {
            'month' => [$today->startOfMonth(), $today],
            '3m' => [$today->subMonthsNoOverflow(2)->startOfMonth(), $today],
            '12m' => [$today->subMonthsNoOverflow(11)->startOfMonth(), $today],
            'year' => [$today->startOfYear(), $today],
            'all' => [$earliest->startOfMonth(), $today],
            default => [CarbonImmutable::create((int) $period)->startOfYear(), CarbonImmutable::create((int) $period)->endOfYear()->startOfDay()],
        };

        $months = ($to->year - $from->year) * 12 + $to->month - $from->month + 1;
        $bucket = $period === 'month' ? 'day' : ($months <= self::MONTHS_BY_MONTH ? 'month' : 'year');
        $inRange = fn (): Builder => $spent()->whereBetween('spent_on', [$from->toDateString(), $to->toDateString()]);
        $format = ['day' => 'YYYY-MM-DD', 'month' => 'YYYY-MM', 'year' => 'YYYY'][$bucket];

        $sums = $inRange()->toBase()
            ->selectRaw("to_char(spent_on, '{$format}') as period, sum(amount)::bigint as amount")
            ->groupBy('period')->pluck('amount', 'period');

        $overTime = [];
        for ($at = $bucket === 'year' ? $from->startOfYear() : $from; $at->lte($to); $at = match ($bucket) {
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

        $shares = fn (): Builder => ExpenseShare::query()->whereIn('expense_id', $inRange()->select('id'));
        $paid = $inRange()->toBase()->groupBy('paid_by_id')->selectRaw('paid_by_id, sum(amount)::bigint as amount')->pluck('amount', 'paid_by_id');
        $share = $shares()->toBase()->groupBy('user_id')->selectRaw('user_id, sum(amount)::bigint as amount')->pluck('amount', 'user_id');

        $people = [];
        foreach ($paid->keys()->merge($share->keys())->unique() as $userId) {
            $people[] = ['user_id' => (int) $userId, 'paid' => (int) ($paid[$userId] ?? 0), 'share' => (int) ($share[$userId] ?? 0)];
        }
        usort($people, fn (array $a, array $b): int => [$b['share'], $a['user_id']] <=> [$a['share'], $b['user_id']]);

        return [
            'period' => $period,
            'periods' => $periods,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'bucket' => $bucket,
            'total' => (int) $inRange()->sum('amount'),
            'yours' => (int) ($share[$viewer->id] ?? 0),
            'over_time' => $overTime,
            'categories' => $inRange()->toBase()->groupBy('category')->selectRaw('category, sum(amount)::bigint as amount')
                ->orderByDesc('amount')->orderBy('category')->get()
                ->map(fn (object $row): array => ['key' => $row->category, 'amount' => (int) $row->amount])->all(),
            'people' => $people,
        ];
    }
}
