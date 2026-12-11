<?php

namespace Tests\Feature\Mailbox;

use App\MiniApps\Mailbox\Mcp\ExchangeAddExpense;
use App\MiniApps\Mailbox\Mcp\ExchangeArchiveGroup;
use App\MiniApps\Mailbox\Mcp\ExchangeBalances;
use App\MiniApps\Mailbox\Mcp\ExchangeCreateGroup;
use App\MiniApps\Mailbox\Mcp\ExchangeDeleteExpense;
use App\MiniApps\Mailbox\Mcp\ExchangeDeleteGroup;
use App\MiniApps\Mailbox\Mcp\ExchangeExpense;
use App\MiniApps\Mailbox\Mcp\ExchangeExpenseGroup;
use App\MiniApps\Mailbox\Mcp\ExchangeExpenseGroups;
use App\MiniApps\Mailbox\Mcp\ExchangeRecordPayment;
use App\MiniApps\Mailbox\Mcp\ExchangeRefund;
use App\MiniApps\Mailbox\Mcp\ExchangeSettleUp;
use App\MiniApps\Mailbox\Mcp\ExchangeUpdateExpense;
use App\MiniApps\Mailbox\Mcp\ExchangeUpdateGroup;
use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\Shell\Mcp\HouseholdServer;
use App\Shell\Notifications\GenericPushNotification;
use App\Shell\Support\Region;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SplitsExpenses;
use Tests\TestCase;

/** An assistant keeps the member's shared expenses through the same actions, and sees only their groups. */
class ExpensesMcpTest extends TestCase
{
    use RefreshDatabase;
    use SplitsExpenses;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedExpenseHousehold();
    }

    private function add(array $over = []): Expense
    {
        HouseholdServer::actingAs($this->ravi)->tool(ExchangeAddExpense::class, ['group' => $this->trip->id, ...$this->dinner($over)])->assertOk();

        return Expense::query()->latest('id')->firstOrFail();
    }

    public function test_adding_an_expense_splits_it_and_tells_the_others(): void
    {
        HouseholdServer::actingAs($this->ravi)->tool(ExchangeAddExpense::class, ['group' => $this->trip->id, ...$this->dinner(['category' => 'eating-out'])])
            ->assertOk()
            ->assertStructuredContentPath('amount', 9000)
            ->assertStructuredContentPath('category', 'eating-out');

        $this->assertSame([$this->ravi->id => 6000, $this->meera->id => -3000, $this->kabir->id => -3000], $this->nets());
        Notification::assertSentTo($this->meera, GenericPushNotification::class);

        HouseholdServer::actingAs($this->ravi)->tool(ExchangeAddExpense::class, ['group' => $this->trip->id, ...$this->dinner([
            'split_mode' => 'exact', 'participant_ids' => null,
            'shares' => [['user_id' => $this->meera->id, 'amount' => 1000]],
        ])])->assertHasErrors(['The amounts must add up to the total.']);
    }

    public function test_a_group_is_seen_only_by_its_members_admin_included(): void
    {
        $this->add();

        HouseholdServer::actingAs($this->asha)->tool(ExchangeExpenseGroup::class, ['group' => $this->trip->id])
            ->assertHasErrors(['There is no group with that id that you are in.']);
        HouseholdServer::actingAs($this->asha)->tool(ExchangeAddExpense::class, ['group' => $this->trip->id, ...$this->dinner()])
            ->assertHasErrors(['There is no group with that id that you are in.']);
        HouseholdServer::actingAs($this->asha)->tool(ExchangeExpense::class, ['expense' => Expense::query()->sole()->id])
            ->assertHasErrors(['There is no expense with that id in a group you are in.']);
        HouseholdServer::actingAs($this->asha)->tool(ExchangeExpenseGroups::class)
            ->assertStructuredContent(fn ($json) => $json->where('groups', fn ($groups) => collect($groups)->pluck('name')->doesntContain('Trip'))->etc());

        HouseholdServer::actingAs($this->meera)->tool(ExchangeExpenseGroup::class, ['group' => $this->trip->id])
            ->assertOk()
            ->assertStructuredContentPath("nets.{$this->meera->id}", -3000)
            ->assertStructuredContentPath("people.{$this->ravi->id}", 'Ravi')
            ->assertStructuredContentPath('suggested_payments.0.to', $this->ravi->id)
            ->assertStructuredContentCount(1, 'expenses');
    }

    public function test_changing_keeps_the_split_unless_a_new_one_is_sent_and_delete_can_be_undone(): void
    {
        $expense = $this->add();

        HouseholdServer::actingAs($this->meera)->tool(ExchangeUpdateExpense::class, ['expense' => $expense->id, 'amount' => 12000])
            ->assertOk()
            ->assertStructuredContentPath('title', 'Dinner')
            ->assertStructuredContentPath('amount', 12000);
        $this->assertSame([$this->ravi->id => 8000, $this->meera->id => -4000, $this->kabir->id => -4000], $this->nets());

        HouseholdServer::actingAs($this->meera)->tool(ExchangeDeleteExpense::class, ['expense' => $expense->id])->assertOk();
        $this->assertSame([], $this->nets());
        HouseholdServer::actingAs($this->meera)->tool(ExchangeExpense::class, ['expense' => $expense->id])
            ->assertStructuredContentPath('deleted', true);

        HouseholdServer::actingAs($this->meera)->tool(ExchangeDeleteExpense::class, ['expense' => $expense->id, 'restore' => true])->assertOk();
        $this->assertSame([$this->ravi->id => 8000, $this->meera->id => -4000, $this->kabir->id => -4000], $this->nets());
    }

    public function test_refunds_payments_and_settling_up(): void
    {
        $expense = $this->add();

        HouseholdServer::actingAs($this->ravi)->tool(ExchangeRefund::class, [
            'expense' => $expense->id, 'amount' => 3000, 'received_by_id' => $this->ravi->id, 'spent_on' => Region::today()->toDateString(),
        ])->assertOk()->assertStructuredContentPath('refund_of_id', $expense->id);
        $this->assertSame(4000, $this->nets()[$this->ravi->id]);

        HouseholdServer::actingAs($this->kabir)->tool(ExchangeRecordPayment::class, [
            'group' => $this->trip->id, 'from_id' => $this->kabir->id, 'to_id' => $this->ravi->id, 'amount' => 2000,
        ])->assertOk()->assertStructuredContentPath('is_settlement', true);
        $this->assertArrayNotHasKey($this->kabir->id, $this->nets());

        HouseholdServer::actingAs($this->meera)->tool(ExchangeBalances::class)
            ->assertStructuredContentPath('people.0.name', 'Ravi')
            ->assertStructuredContentPath('people.0.net', -2000);
        HouseholdServer::actingAs($this->meera)->tool(ExchangeSettleUp::class, ['user' => $this->ravi->id, 'expected_net' => -1])
            ->assertHasErrors(['The balances changed. Check the new amount and try again.']);
        HouseholdServer::actingAs($this->meera)->tool(ExchangeSettleUp::class, ['user' => $this->ravi->id, 'expected_net' => -2000])
            ->assertOk()
            ->assertStructuredContentCount(1, 'payments');
        $this->assertSame([], $this->nets());
    }

    public function test_groups_are_made_changed_archived_and_deleted(): void
    {
        HouseholdServer::actingAs($this->meera)->tool(ExchangeCreateGroup::class, ['name' => 'Flat', 'member_ids' => [$this->kabir->id]])
            ->assertOk()
            ->assertStructuredContentPath('member_ids', [$this->meera->id, $this->kabir->id]);
        $flat = ExpenseGroup::query()->where('name', 'Flat')->sole();

        HouseholdServer::actingAs($this->ravi)->tool(ExchangeUpdateGroup::class, ['group' => $flat->id, 'name' => 'Mine'])
            ->assertHasErrors(['There is no group with that id that you are in.']);
        HouseholdServer::actingAs($this->kabir)->tool(ExchangeUpdateGroup::class, ['group' => $flat->id, 'name' => 'The flat'])->assertOk();
        $this->assertSame('The flat', $flat->fresh()->name);

        HouseholdServer::actingAs($this->kabir)->tool(ExchangeArchiveGroup::class, ['group' => $flat->id])->assertOk();
        $this->assertNotNull($flat->fresh()->archived_at);
        HouseholdServer::actingAs($this->kabir)->tool(ExchangeArchiveGroup::class, ['group' => $flat->id, 'archived' => false])->assertOk();
        $this->assertNull($flat->fresh()->archived_at);

        $this->add();
        HouseholdServer::actingAs($this->ravi)->tool(ExchangeDeleteGroup::class, ['group' => $this->trip->id])
            ->assertHasErrors(['A group that has had expenses can\'t be deleted. Archive it instead.']);
        HouseholdServer::actingAs($this->kabir)->tool(ExchangeDeleteGroup::class, ['group' => $flat->id])->assertOk();
        $this->assertNull(ExpenseGroup::query()->find($flat->id));
    }
}
