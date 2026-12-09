<?php

namespace Tests\Unit\Mailbox;

use App\MiniApps\Mailbox\Support\ExpenseRepeat;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class ExpenseRepeatTest extends TestCase
{
    private function next(ExpenseRepeat $repeat, string $anchor, string $after): string
    {
        return $repeat->next(CarbonImmutable::parse($anchor), CarbonImmutable::parse($after))->toDateString();
    }

    public function test_a_monthly_series_keeps_its_day_through_short_months(): void
    {
        $this->assertSame('2026-02-28', $this->next(ExpenseRepeat::Monthly, '2026-01-31', '2026-01-31'));
        $this->assertSame('2026-03-31', $this->next(ExpenseRepeat::Monthly, '2026-01-31', '2026-02-28'));
        $this->assertSame('2028-02-29', $this->next(ExpenseRepeat::Monthly, '2026-01-31', '2028-01-31'));
        $this->assertSame('2026-12-15', $this->next(ExpenseRepeat::Monthly, '2026-11-15', '2026-11-15'));
    }

    public function test_weekly_and_yearly_step_from_the_anchor(): void
    {
        $this->assertSame('2026-12-16', $this->next(ExpenseRepeat::Weekly, '2026-12-09', '2026-12-09'));
        $this->assertSame('2026-12-16', $this->next(ExpenseRepeat::Weekly, '2026-12-09', '2026-12-10'));
        $this->assertSame('2027-02-28', $this->next(ExpenseRepeat::Yearly, '2024-02-29', '2026-03-01'));
        $this->assertSame('2028-02-29', $this->next(ExpenseRepeat::Yearly, '2024-02-29', '2027-02-28'));
    }

    public function test_a_series_years_behind_lands_on_the_next_date_after(): void
    {
        foreach (ExpenseRepeat::cases() as $repeat) {
            $anchor = CarbonImmutable::parse('2019-01-31');
            $after = CarbonImmutable::parse('2026-07-04');
            $next = $repeat->next($anchor, $after);

            $this->assertTrue($next->gt($after));
            $this->assertTrue($repeat->next($anchor, $next->subDay())->eq($next));
        }
    }
}
