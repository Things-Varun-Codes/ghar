<?php

namespace App\MiniApps\Mailbox\Support;

use Carbon\CarbonImmutable;

/** How often an expense comes back, and when it next does. */
enum ExpenseRepeat: string
{
    case Weekly = 'weekly';
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    /**
     * The first date of the series after $after: $anchor moved on by whole periods, each counted
     * from the anchor without overflow, so the 31st gives the 28th in February and the 31st again
     * in March.
     */
    public function next(CarbonImmutable $anchor, CarbonImmutable $after): CarbonImmutable
    {
        $step = fn (int $k): CarbonImmutable => match ($this) {
            self::Weekly => $anchor->addWeeks($k),
            self::Monthly => $anchor->addMonthsNoOverflow($k),
            self::Yearly => $anchor->addYearsNoOverflow($k),
        };

        // A jump close to the answer, then a step or two: the series can be years behind.
        $k = max(1, match ($this) {
            self::Weekly => intdiv((int) $anchor->diffInDays($after), 7),
            self::Monthly => (int) $anchor->diffInMonths($after),
            self::Yearly => (int) $anchor->diffInYears($after),
        });

        while ($k > 1 && $step($k - 1)->gt($after)) {
            $k--;
        }

        while ($step($k)->lte($after)) {
            $k++;
        }

        return $step($k);
    }
}
