<?php

namespace Tests\Feature\Mailbox;

use App\MiniApps\Mailbox\Models\Expense;
use App\Shell\Support\Region;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SplitsExpenses;
use Tests\TestCase;

/** Ravi paid 9000 for dinner for the three of them; some or all of it comes back. */
class ExpenseRefundTest extends TestCase
{
    use RefreshDatabase;
    use SplitsExpenses;

    private const BASE = '/apps/our-exchange/expenses';

    private Expense $dinner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-03-15 06:30:00', 'UTC'));
        $this->seedExpenseHousehold();
        $this->dinner = $this->addDinner(['amount' => 10000, 'category' => 'groceries', 'spent_on' => '2026-03-02']);
    }

    /** @param  array<string, mixed>  $over */
    private function refund(array $over = [], ?Expense $of = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->ravi)->post(self::BASE.'/'.($of ?? $this->dinner)->id.'/refunds', [
            'amount' => 10000,
            'received_by_id' => $this->ravi->id,
            'spent_on' => Region::today()->toDateString(),
            ...$over,
        ]);
    }

    private function latest(): Expense
    {
        return Expense::query()->latest('id')->firstOrFail();
    }

    public function test_a_full_refund_gives_everyone_back_their_share_and_clears_the_debts(): void
    {
        $this->refund()->assertSessionHasNoErrors();

        $refund = $this->latest();
        $this->assertSame($this->dinner->id, $refund->refund_of_id);
        $this->assertSame(-10000, $refund->amount);
        $this->assertSame('Refund for Dinner', $refund->title);
        $this->assertSame('groceries', $refund->category?->value);
        $this->assertSame($this->dinner->shareMap(), array_map(fn (int $share): int => -$share, $refund->shareMap()));
        $this->assertSame([], $this->nets());
        $this->assertSame(0, array_sum($this->dinner->refundable()));
    }

    public function test_uneven_partial_refunds_add_up_to_each_share_and_no_further(): void
    {
        foreach ([1, 3333, 2000, 4666] as $amount) {
            $this->refund(['amount' => $amount])->assertSessionHasNoErrors();
        }

        $this->assertSame([], $this->nets());
        $this->assertSame([$this->ravi->id => 0, $this->meera->id => 0, $this->kabir->id => 0], $this->dinner->refundable());
        $this->refund(['amount' => 1])->assertSessionHasErrors(['amount' => 'All of it has come back already.']);
    }

    public function test_it_can_go_back_to_only_some_people_up_to_their_share(): void
    {
        $this->refund(['amount' => 3334, 'user_ids' => [$this->meera->id]])
            ->assertSessionHasErrors(['amount' => 'That\'s more than is left to come back.']);

        $this->refund(['amount' => 3333, 'user_ids' => [$this->meera->id]])->assertSessionHasNoErrors();
        $this->assertSame([$this->meera->id => -3333], $this->latest()->shareMap());

        $this->refund(['amount' => 1, 'user_ids' => [$this->meera->id]])
            ->assertSessionHasErrors(['user_ids' => 'Choose people with some of their share still to come back.']);
    }

    public function test_it_must_fit_the_dates_and_the_people(): void
    {
        $this->refund(['spent_on' => '2026-03-01'])->assertSessionHasErrors(['spent_on' => 'It can\'t have come back before it was spent.']);
        $this->refund(['spent_on' => '2026-03-16'])->assertSessionHasErrors('spent_on');
        $this->refund(['received_by_id' => $this->asha->id])->assertSessionHasErrors('received_by_id');
        $this->refund(['amount' => 0])->assertSessionHasErrors('amount');
    }

    public function test_only_members_and_only_expenses(): void
    {
        $this->actingAs($this->asha)->post(self::BASE."/{$this->dinner->id}/refunds", [
            'amount' => 100, 'received_by_id' => $this->ravi->id, 'spent_on' => '2026-03-15',
        ])->assertForbidden();

        $this->refund(['amount' => 100])->assertSessionHasNoErrors();
        $this->refund(['amount' => 100], $this->latest())->assertSessionHasErrors(['amount' => 'Only an expense can have money come back.']);

        $this->post(self::BASE."/groups/{$this->trip->id}/settlements", ['from_id' => $this->meera->id, 'to_id' => $this->ravi->id, 'amount' => 100]);
        $this->refund(['amount' => 100], $this->latest())->assertSessionHasErrors('amount');
    }

    public function test_a_refund_is_not_edited_and_its_expense_keeps_shares_above_what_came_back(): void
    {
        $this->refund(['amount' => 3000])->assertSessionHasNoErrors();
        $refund = $this->latest();

        $this->patch(self::BASE."/{$refund->id}", $this->dinner(['title' => 'Changed']))
            ->assertSessionHasErrors(['expense' => 'A refund can\'t be edited. Delete it and add it again.']);

        // Meera has had 1000 back, so her share can't go below it.
        $this->patch(self::BASE."/{$this->dinner->id}", $this->dinner(['split_mode' => 'exact', 'amount' => 10000, 'shares' => [['user_id' => $this->ravi->id, 'amount' => 9500], ['user_id' => $this->meera->id, 'amount' => 500]]]))
            ->assertSessionHasErrors('amount');

        $this->patch(self::BASE."/{$this->dinner->id}", $this->dinner(['title' => 'Supper', 'category' => 'eating-out', 'amount' => 10000, 'spent_on' => '2026-03-02']))
            ->assertSessionHasNoErrors();
        $refund->refresh();
        $this->assertSame('Refund for Supper', $refund->title);
        $this->assertSame('eating-out', $refund->category?->value);
    }

    public function test_deleting_the_expense_takes_its_refunds_and_restoring_brings_back_only_those(): void
    {
        $this->refund(['amount' => 3000])->assertSessionHasNoErrors();
        $alone = $this->latest();
        $this->refund(['amount' => 3000])->assertSessionHasNoErrors();
        $together = $this->latest();

        $this->delete(self::BASE."/{$alone->id}")->assertSessionHasNoErrors();
        $this->travel(5)->seconds();
        $this->delete(self::BASE."/{$this->dinner->id}")->assertSessionHasNoErrors();
        $this->assertTrue($together->refresh()->trashed());

        $this->patch(self::BASE."/{$together->id}/restore")
            ->assertSessionHasErrors(['expense' => 'The expense this refund belongs to is deleted. Restore that first.']);

        $this->patch(self::BASE."/{$this->dinner->id}/restore")->assertSessionHasNoErrors();
        $this->assertFalse($together->refresh()->trashed());
        $this->assertTrue($alone->refresh()->trashed());
    }

    public function test_a_deleted_refund_comes_back_only_if_it_still_fits(): void
    {
        $this->refund(['amount' => 6000])->assertSessionHasNoErrors();
        $first = $this->latest();
        $this->delete(self::BASE."/{$first->id}");
        $this->refund(['amount' => 6000])->assertSessionHasNoErrors();

        $this->patch(self::BASE."/{$first->id}/restore")
            ->assertSessionHasErrors(['expense' => 'Other refunds have since brought back more of it, so this one no longer fits.']);
    }

    public function test_a_former_member_still_gets_their_share_back(): void
    {
        $this->kabir->forceFill(['removed_at' => now()])->save();

        $this->refund()->assertSessionHasNoErrors();
        $this->assertArrayHasKey($this->kabir->id, $this->latest()->shareMap());
        $this->assertSame([], $this->nets());
    }

    public function test_spending_counts_it_when_and_where_the_money_was_spent(): void
    {
        $this->addDinner(['amount' => 3000, 'spent_on' => '2026-01-10']);
        $this->refund(['amount' => 10000, 'spent_on' => '2026-03-15'])->assertSessionHasNoErrors();
        $this->refund(['amount' => 1000, 'spent_on' => '2026-03-15'], Expense::query()->where('amount', 3000)->firstOrFail())->assertSessionHasNoErrors();

        $spending = $this->actingAs($this->ravi)->get(self::BASE."/groups/{$this->trip->id}?tab=spending&period=3m")
            ->assertOk()->viewData('page')['props']['spending'];

        $this->assertSame(2000, $spending['total']);
        $this->assertSame([2000, 0, 0], array_column($spending['over_time'], 'amount'));
        // Groceries all came back, so it drops out rather than showing 0%.
        $this->assertSame([['key' => null, 'amount' => 2000]], $spending['categories']);
    }

    public function test_the_page_shows_its_refunds_and_what_can_still_come_back(): void
    {
        $this->refund(['amount' => 3000])->assertSessionHasNoErrors();
        $refund = $this->latest();

        $this->actingAs($this->meera)->get(self::BASE."/{$this->dinner->id}")
            ->assertInertia(fn ($page) => $page
                ->where('refunds.0.id', $refund->id)
                ->where('refunds.0.amount', -3000)
                ->where('refundable', fn ($left) => collect($left)->sum('amount') === 7000)
                ->where('can.refund', true));

        $this->actingAs($this->meera)->get(self::BASE."/{$refund->id}")
            ->assertInertia(fn ($page) => $page
                ->where('refund_of', ['id' => $this->dinner->id, 'title' => 'Dinner'])
                ->where('expense.refund_of_id', $this->dinner->id)
                ->where('can.edit', false)
                ->where('can.refund', false));
    }

    public function test_the_list_finds_what_involves_the_viewer_and_a_refund_is_not_paid_by_who_got_it(): void
    {
        $taxi = $this->addDinner(['title' => 'Taxi', 'participant_ids' => [$this->ravi->id, $this->meera->id]]);
        $chai = $this->addDinner(['title' => 'Chai', 'paid_by_id' => $this->meera->id, 'participant_ids' => [$this->meera->id]]);
        $this->refund()->assertSessionHasNoErrors();
        $refund = $this->latest();
        $this->actingAs($this->kabir)->post(self::BASE."/groups/{$this->trip->id}/settlements", [
            'from_id' => $this->kabir->id, 'to_id' => $this->ravi->id, 'amount' => 1000,
        ])->assertSessionHasNoErrors();
        $repayment = $this->latest();
        $ids = fn (string $as, string $query) => $this->actingAs($this->{$as})->get(self::BASE."/groups/{$this->trip->id}{$query}");
        $listed = fn (array $want) => fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect($want)->sort()->values()->all();

        // Kabir is in the dinner, gets his share of its refund back, and repaid Ravi.
        $ids('kabir', '?involving=me')->assertInertia(fn ($page) => $page
            ->where('involving', true)
            ->where('expenses.data', $listed([$this->dinner->id, $refund->id, $repayment->id])));
        // A refund keeps its expense's category.
        $ids('meera', '?involving=me&category=groceries')->assertInertia(fn ($page) => $page
            ->where('expenses.data', $listed([$this->dinner->id, $refund->id])));
        // Meera paid the chai for herself alone; Kabir's repayment went to Ravi.
        $ids('meera', '?involving=me')->assertInertia(fn ($page) => $page
            ->where('expenses.data', $listed([$this->dinner->id, $taxi->id, $chai->id, $refund->id])));

        // The refund came back to Ravi; he didn't pay it.
        $ids('kabir', "?paid_by={$this->ravi->id}")->assertInertia(fn ($page) => $page
            ->where('involving', false)
            ->where('expenses.data', $listed([$this->dinner->id, $taxi->id])));
    }
}
