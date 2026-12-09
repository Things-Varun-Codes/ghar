<?php

namespace Tests\Feature\Mailbox;

use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseActivity;
use App\MiniApps\Mailbox\Support\ExpenseRepeat;
use App\Shell\Notifications\GenericPushNotification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SplitsExpenses;
use Tests\TestCase;

class ExpenseRepeatsTest extends TestCase
{
    use RefreshDatabase;
    use SplitsExpenses;

    private const BASE = '/apps/our-exchange/expenses';

    protected function setUp(): void
    {
        parent::setUp();
        // Midday on 15 March in Kolkata.
        $this->travelTo(CarbonImmutable::parse('2026-03-15 06:30:00', 'UTC'));
        $this->seedExpenseHousehold();
    }

    /** @return list<string> */
    private function dates(): array
    {
        return Expense::query()->orderBy('spent_on')->pluck('spent_on')->map(fn ($date): string => $date->toDateString())->all();
    }

    public function test_a_monthly_rent_catches_up_once_each_month_and_keeps_its_day(): void
    {
        $rent = $this->addDinner(['title' => 'Rent', 'spent_on' => '2026-01-31', 'repeats' => 'monthly', 'split_mode' => 'shares', 'participant_ids' => null,
            'weights' => [['user_id' => $this->ravi->id, 'weight' => 2], ['user_id' => $this->meera->id, 'weight' => 1]]]);
        Notification::fake();

        $this->artisan('mailbox:repeat-expenses')->assertSuccessful();
        $this->artisan('mailbox:repeat-expenses')->assertSuccessful();

        $this->assertSame(['2026-01-31', '2026-02-28'], $this->dates());
        $latest = Expense::query()->latest('id')->firstOrFail();
        $this->assertNull($rent->refresh()->repeats);
        $this->assertSame(ExpenseRepeat::Monthly, $latest->repeats);
        $this->assertSame('2026-03-31', $latest->nextRepeat()?->toDateString());
        $this->assertSame([$this->ravi->id => 6000, $this->meera->id => 3000], $latest->shareMap());
        $this->assertSame([$this->ravi->id => 2, $this->meera->id => 1], $latest->weightMap());
        $this->assertSame($this->ravi->id, $latest->created_by_id);
        $this->assertSame('expense.repeated', ExpenseActivity::query()->latest('id')->value('action'));

        Notification::assertSentTo($this->meera, GenericPushNotification::class, fn (GenericPushNotification $push): bool => $push->toWebPush($this->meera, $push)->toArray()['body'] === 'A repeating expense was added');
        Notification::assertNotSentTo($this->ravi, GenericPushNotification::class);

        // Weeks of downtime: every missed month is added, each on its own date.
        $this->travelTo(CarbonImmutable::parse('2026-06-01 06:30:00', 'UTC'));
        $this->artisan('mailbox:repeat-expenses')->assertSuccessful();
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31'], $this->dates());
        $this->assertSame(1, Expense::query()->whereNotNull('repeats')->count());
    }

    public function test_a_receipt_stays_with_the_first_and_a_deleted_or_archived_series_waits(): void
    {
        $this->addDinner(['spent_on' => '2026-03-01', 'repeats' => 'weekly']);
        $latest = fn (): Expense => Expense::withTrashed()->latest('id')->firstOrFail();

        $this->actingAs($this->ravi)->delete(self::BASE."/{$latest()->id}");
        $this->artisan('mailbox:repeat-expenses');
        $this->assertSame(1, Expense::withTrashed()->count());

        $this->patch(self::BASE."/{$latest()->id}/restore");
        $this->trip->forceFill(['archived_at' => now()])->save();
        $this->artisan('mailbox:repeat-expenses')->assertSuccessful();
        $this->assertSame(1, Expense::query()->count());

        $this->trip->forceFill(['archived_at' => null])->save();
        $this->artisan('mailbox:repeat-expenses');
        $this->assertSame(['2026-03-01', '2026-03-08', '2026-03-15'], $this->dates());
    }

    public function test_the_series_stops_when_someone_on_it_has_left_the_household(): void
    {
        $this->addDinner(['spent_on' => '2026-02-10', 'repeats' => 'monthly']);
        $this->kabir->forceFill(['removed_at' => now()])->save();

        $this->artisan('mailbox:repeat-expenses')->assertSuccessful();

        $this->assertSame(1, Expense::query()->count());
        $this->assertSame(0, Expense::query()->whereNotNull('repeats')->count());
        $this->assertSame('expense.repeat_stopped', ExpenseActivity::query()->latest('id')->value('action'));
    }

    public function test_an_edit_can_start_or_stop_a_series_and_moving_the_date_restarts_it(): void
    {
        $expense = $this->addDinner(['spent_on' => '2026-03-10']);
        $this->assertNull($expense->repeat_anchor);

        $this->actingAs($this->ravi)->patch(self::BASE."/{$expense->id}", $this->dinner(['spent_on' => '2026-03-10', 'repeats' => 'yearly']))->assertSessionHasNoErrors();
        $this->assertSame('2026-03-10', $expense->refresh()->repeat_anchor?->toDateString());
        $log = ExpenseActivity::query()->where('action', 'expense.updated')->latest('id')->firstOrFail();
        $this->assertSame(['repeats' => null], $log->data['before']);

        $this->patch(self::BASE."/{$expense->id}", $this->dinner(['spent_on' => '2026-03-12', 'repeats' => 'yearly']));
        $this->assertSame('2026-03-12', $expense->refresh()->repeat_anchor?->toDateString());

        $this->actingAs($this->meera)->get(self::BASE."/{$expense->id}")
            ->assertInertia(fn ($page) => $page->where('expense.repeats', 'yearly')->where('expense.next_repeat_on', '2027-03-12'));

        $this->actingAs($this->ravi)->patch(self::BASE."/{$expense->id}", $this->dinner(['spent_on' => '2026-03-12']));
        $this->assertNull($expense->refresh()->repeats);
        $this->assertNull($expense->repeat_anchor);

        $this->patchJson(self::BASE."/{$expense->id}", $this->dinner(['repeats' => 'daily']))->assertJsonValidationErrors('repeats');
    }
}
