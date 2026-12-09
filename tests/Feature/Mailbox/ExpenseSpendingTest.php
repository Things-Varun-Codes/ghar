<?php

namespace Tests\Feature\Mailbox;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SplitsExpenses;
use Tests\TestCase;

class ExpenseSpendingTest extends TestCase
{
    use RefreshDatabase;
    use SplitsExpenses;

    private const BASE = '/apps/our-exchange/expenses';

    protected function setUp(): void
    {
        parent::setUp();
        // Midday on 15 March 2026 in Kolkata.
        $this->travelTo(CarbonImmutable::parse('2026-03-15 06:30:00', 'UTC'));
        $this->seedExpenseHousehold();

        $this->addDinner(['category' => 'groceries', 'spent_on' => '2026-03-02']);
        $this->addDinner(['amount' => 3000, 'paid_by_id' => $this->meera->id, 'participant_ids' => [$this->meera->id, $this->kabir->id], 'spent_on' => '2026-01-20']);
        $this->addDinner(['amount' => 6000, 'category' => 'stays', 'spent_on' => '2023-07-01']);
        $deleted = $this->addDinner(['category' => 'groceries', 'spent_on' => '2026-03-03']);
        $this->actingAs($this->ravi)->delete(self::BASE."/{$deleted->id}");
        $this->post(self::BASE."/groups/{$this->trip->id}/settlements", ['from_id' => $this->meera->id, 'to_id' => $this->ravi->id, 'amount' => 100]);
    }

    /** @return array<string, mixed> */
    private function spending(?string $period = null): array
    {
        $query = $period === null ? '' : "&period={$period}";

        return $this->actingAs($this->ravi)->get(self::BASE."/groups/{$this->trip->id}?tab=spending{$query}")
            ->assertOk()->viewData('page')['props']['spending'];
    }

    public function test_it_comes_only_with_its_tab(): void
    {
        $this->actingAs($this->ravi)->get(self::BASE."/groups/{$this->trip->id}")
            ->assertInertia(fn ($page) => $page->where('spending', null));
    }

    public function test_the_last_twelve_months_by_month_without_repayments_or_deleted_expenses(): void
    {
        $spending = $this->spending();

        $this->assertSame('12m', $spending['period']);
        $this->assertSame('month', $spending['bucket']);
        $this->assertSame(['2025-04-01', '2026-03-15'], [$spending['from'], $spending['to']]);
        $this->assertCount(12, $spending['over_time']);
        $this->assertSame(['period' => '2026-01', 'amount' => 3000], $spending['over_time'][9]);
        $this->assertSame(['period' => '2026-03', 'amount' => 9000], $spending['over_time'][11]);
        $this->assertSame(12000, $spending['total']);
        $this->assertSame(3000, $spending['yours']);
        $this->assertSame([['key' => 'groceries', 'amount' => 9000], ['key' => null, 'amount' => 3000]], $spending['categories']);
        // Largest share first; Meera and Kabir tie, so the lower id leads.
        $this->assertSame([
            ['user_id' => $this->meera->id, 'paid' => 3000, 'share' => 4500],
            ['user_id' => $this->kabir->id, 'paid' => 0, 'share' => 4500],
            ['user_id' => $this->ravi->id, 'paid' => 9000, 'share' => 3000],
        ], $spending['people']);
    }

    public function test_this_month_is_by_day_and_all_time_is_by_year(): void
    {
        $month = $this->spending('month');
        $this->assertSame('day', $month['bucket']);
        $this->assertCount(15, $month['over_time']);
        $this->assertSame(['period' => '2026-03-02', 'amount' => 9000], $month['over_time'][1]);

        $all = $this->spending('all');
        $this->assertSame('year', $all['bucket']);
        $this->assertSame(['2023', '2024', '2025', '2026'], array_column($all['over_time'], 'period'));
        $this->assertSame([6000, 0, 0, 12000], array_column($all['over_time'], 'amount'));
    }

    public function test_each_earlier_year_with_spending_is_a_choice_and_anything_else_falls_back(): void
    {
        $spending = $this->spending('2023');

        $this->assertSame(['month', '3m', '12m', 'year', '2025', '2024', '2023', 'all'], array_column($spending['periods'], 'key'));
        $this->assertSame(['2023-01-01', '2023-12-31'], [$spending['from'], $spending['to']]);
        $this->assertSame(6000, $spending['total']);
        $this->assertSame([['key' => 'stays', 'amount' => 6000]], $spending['categories']);

        $this->assertSame('12m', $this->spending('2019')['period']);
        $this->assertSame('12m', $this->spending("'; drop table x")['period']);
    }
}
