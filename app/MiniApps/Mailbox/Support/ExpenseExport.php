<?php

namespace App\MiniApps\Mailbox\Support;

use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\Shell\Models\User;
use App\Shell\Services\Household;
use App\Shell\Support\Region;
use Illuminate\Support\Collection;
use NumberFormatter;

/**
 * A group's expenses and repayments as CSV rows, oldest first, with a column per person so each
 * row's shares add up to its amount. Deleted expenses are left out.
 */
final class ExpenseExport
{
    /** @param  Collection<int, User>  $people  everyone the group's books name, in column order */
    public function __construct(
        private readonly ExpenseGroup $group,
        private readonly Collection $people,
        private readonly Household $household,
    ) {}

    /** @return iterable<list<string>> */
    public function rows(): iterable
    {
        $currency = Region::currency();

        yield [
            'Date', 'What for', 'Category', 'Paid by', "Amount ({$currency})", 'Repayment',
            ...$this->people->map(fn (User $person): string => self::cell($this->household->shortName($person)))->all(),
            'Notes',
        ];

        $names = $this->people->mapWithKeys(fn (User $person): array => [$person->id => self::cell($this->household->shortName($person))]);
        $expenses = Expense::query()->where('group_id', $this->group->id)->with('shares')
            ->orderBy('spent_on')->orderBy('id')->lazy(200);

        foreach ($expenses as $expense) {
            $shares = $expense->shares->pluck('amount', 'user_id');

            yield [
                $expense->spent_on->toDateString(),
                self::cell($expense->title),
                $expense->category?->label() ?? '',
                $names[$expense->paid_by_id] ?? '',
                self::money($expense->amount),
                $expense->is_settlement ? 'Yes' : 'No',
                ...$this->people->map(fn (User $person): string => $shares->has($person->id) ? self::money((int) $shares[$person->id]) : '')->all(),
                self::cell($expense->notes ?? ''),
            ];
        }
    }

    /** Minor units as a plain decimal in the household's currency, without floats: 123456 is "1234.56" in INR, -5 is "-0.05". */
    public static function money(int $minor): string
    {
        $digits = (new NumberFormatter('en@currency='.Region::currency(), NumberFormatter::CURRENCY))
            ->getAttribute(NumberFormatter::FRACTION_DIGITS);

        if ($digits <= 0) {
            return (string) $minor;
        }

        // A refund is negative: pad the digits alone, then put the sign back.
        $text = str_pad((string) abs($minor), $digits + 1, '0', STR_PAD_LEFT);

        return ($minor < 0 ? '-' : '').substr($text, 0, -$digits).'.'.substr($text, -$digits);
    }

    /** Typed text a spreadsheet would run as a formula is kept as text. */
    public static function cell(string $text): string
    {
        return preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}
