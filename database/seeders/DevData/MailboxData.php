<?php

namespace Database\Seeders\DevData;

use App\MiniApps\Mailbox\Models\Citation;
use App\MiniApps\Mailbox\Models\Coupon;
use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseActivity;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\MiniApps\Mailbox\Models\Postcard;
use App\MiniApps\Mailbox\Models\SavedPrompt;
use App\MiniApps\Mailbox\Support\ExpenseBalances;
use App\MiniApps\Mailbox\Support\ExpenseCategory;
use App\Shell\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;

/**
 * Mailbox rows in every state. Row 1 of each type goes from Ravi to Meera
 * only: the fixture for "a recipient can see it, nobody else can". For expenses that fixture is
 * the "Coast trip" group, which only Ravi and Meera are in.
 */
final class MailboxData
{
    /** Postcards and receipts added against the previous seed land here, outside the media library. */
    public static function clearFiles(Filesystem $disk): void
    {
        $disk->deleteDirectory('postcards');
        $disk->deleteDirectory(Expense::RECEIPT_DIRECTORY);
    }

    public function seed(Household $h): void
    {
        $this->written($h);
        $this->postcards($h);
        $this->coupons($h);
        $this->citations($h);
        $this->expenses($h);
    }

    /** Postcards with only a note, no picture. */
    private function written(Household $h): void
    {
        // [note, sender, days ago, [recipient, read days ago or null]...]
        $notes = [
            ['Don\'t tell Kabir: the cake is hidden behind the rice tin.', $h->ravi, 1, [[$h->meera, null]]],
            ['Thank you for sitting with me at the clinic.', $h->ravi, 3, [[$h->meera, 2]]],
            ['Whoever finished the pickle owes the house a new jar.', $h->meera, 2, [[$h->ravi, 1], [$h->admin, null]]],
            ['Family dinner on Saturday, phones in the basket.', $h->admin, 4, [[$h->ravi, 3], [$h->meera, 3], [$h->kabir, null]]],
            ['Can I borrow the car on Friday? I will fill the tank.', $h->kabir, 5, [[$h->admin, 4]]],
            ['Your exam went better than you think. Go to sleep.', $h->admin, 8, [[$h->kabir, 7]]],
            ['The plumber is coming at 10, someone be home.', $h->meera, 10, [[$h->admin, 9], [$h->ravi, null]]],
            ['Left you the last samosa. You are welcome.', $h->kabir, 13, [[$h->meera, null]]],
            ['Found our old holiday photos in the loft.', $h->ravi, 20, [[$h->admin, 18], [$h->meera, 19], [$h->kabir, 19]]],
            ['Proud of you for today.', $h->meera, 26, [[$h->kabir, 25]]],
            // Long enough that the card cuts it short and offers the rest.
            ['The rain finally stopped this morning, so I walked the long way round past the old school and the tea stall that used to be a bookshop. Everything smelled of wet earth and frying onions. I kept thinking how we used to race each other to the gate and nobody ever let Kabir win. Anyway, I bought the good biscuits, the ones with the jam in the middle, and hid them in the blue tin. Save some for me this time.', $h->ravi, 30, [[$h->admin, 29], [$h->meera, 29], [$h->kabir, 29]]],
        ];

        foreach ($notes as [$body, $sender, $days, $recipients]) {
            $postcard = Postcard::factory()->written($body)->create([
                'sender_id' => $sender->id,
                'posted_at' => $h->daysAgo($days),
            ]);

            $this->attach($h, $postcard->recipients(), $recipients);
        }
    }

    private function postcards(Household $h): void
    {
        // [note, sender, days ago, prompt, [recipient, read days ago or null]...]
        $postcards = [
            ['For the bad week. It is nearly over.', $h->ravi, 2, 'A field of lavender under a soft grey sky, in watercolour.', [[$h->meera, null]]],
            ['For getting us all through the move.', $h->admin, 6, 'Cardboard boxes stacked by an open door, sunlight coming in.', [[$h->ravi, 5], [$h->meera, null], [$h->kabir, null]]],
            [null, $h->kabir, 9, 'A single red tulip in a jam jar.', [[$h->admin, 8]]],
            ['Good luck tomorrow!', $h->meera, 14, 'A paper boat setting off across a pond.', [[$h->kabir, 13]]],
        ];

        foreach ($postcards as $i => [$note, $sender, $days, $prompt, $recipients]) {
            $postcard = Postcard::factory()->create([
                'sender_id' => $sender->id,
                'note' => $note,
                'image_key' => $h->storeImage("postcard-{$i}.jpg", PlaceholderImage::jpeg('A postcard', $i + 1, 768, 768)),
                'prompt' => $prompt,
                'posted_at' => $h->daysAgo($days),
            ]);

            $this->attach($h, $postcard->recipients(), $recipients);
        }

        SavedPrompt::create(['user_id' => $h->ravi->id, 'name' => 'Our street', 'prompt' => 'Our street after rain, in ink and wash.']);
    }

    private function coupons(Household $h): void
    {
        $inAMonth = $h->today->addDays(30);

        // [title, description, issuer, recipient, days ago, quantity, redeemed, status, requested, last fulfilled, expires]
        $coupons = [
            ['Breakfast in bed', 'Any Sunday, your choice of eggs.', $h->ravi, $h->meera, 3, 3, 0, Coupon::STATUS_ISSUED, null, null, $inAMonth],
            ['One foot massage', null, $h->meera, $h->ravi, 7, 2, 0, Coupon::STATUS_REQUESTED, 1, null, null],
            ['Pick the movie', 'No complaints allowed.', $h->admin, $h->kabir, 12, 5, 2, Coupon::STATUS_ISSUED, null, 4, null],
            ['Dishes off the hook', null, $h->kabir, $h->admin, 20, 2, 2, Coupon::STATUS_DEPLETED, null, 6, null],
            ['Long drive, you choose the music', null, $h->ravi, $h->admin, 5, 1, 0, Coupon::STATUS_ISSUED, null, null, null],
            ['Ice cream run', 'Expired, sadly.', $h->meera, $h->kabir, 45, 1, 0, Coupon::STATUS_ISSUED, null, null, $h->today->subDays(5)],
        ];

        foreach ($coupons as [$title, $description, $issuer, $recipient, $days, $quantity, $redeemed, $status, $requested, $fulfilled, $expires]) {
            $issued = $h->daysAgo($days);

            $coupon = Coupon::factory()->create([
                'issuer_id' => $issuer->id,
                'recipient_id' => $recipient->id,
                'code' => null,
                'title' => $title,
                'description' => $description,
                'quantity' => $quantity,
                'redeemed_count' => $redeemed,
                'expires_at' => $expires?->toDateString(),
                'status' => $status,
                'requested_at' => $requested === null ? null : $h->daysAgo($requested),
                'issued_at' => $issued,
                'last_fulfilled_at' => $fulfilled === null ? null : $h->daysAgo($fulfilled),
            ]);

            $coupon->code = sprintf('GC/%d/%06d', $issued->year, $coupon->id);
            $coupon->save();
        }
    }

    private function citations(Household $h): void
    {
        // [offence, penalty, issuer, recipient, days ago, place, repeat, remarks, paid days ago]
        $citations = [
            ['Leaving wet towels on the bed', 'Fold the laundry', $h->ravi, $h->meera, 2, 'Main bedroom', false, 'First warning.', null],
            ['Finishing the good biscuits', 'Replace them, with interest', $h->meera, $h->ravi, 9, 'Kitchen', true, null, 6],
            ['Switching off the wifi at 9pm', 'Ten extra minutes', $h->kabir, $h->admin, 4, 'The router', false, 'Unconstitutional.', null],
            ['Shoes in the hallway, again', 'Sweep the hallway', $h->admin, $h->kabir, 11, 'Hallway', true, null, 8],
            ['Practising drums after dinner', 'Headphones for a week', $h->ravi, $h->kabir, 16, null, false, null, null],
        ];

        foreach ($citations as [$offence, $penalty, $issuer, $recipient, $days, $place, $repeat, $remarks, $paidAgo]) {
            $issued = $h->daysAgo($days);

            $citation = Citation::factory()->create([
                'issuer_id' => $issuer->id,
                'recipient_id' => $recipient->id,
                'ref_no' => null,
                'offence' => $offence,
                'incident_date' => $issued->toDateString(),
                'incident_place' => $place,
                'is_repeat' => $repeat,
                'penalty' => $penalty,
                'remarks' => $remarks,
                'status' => $paidAgo === null ? Citation::STATUS_ISSUED : Citation::STATUS_PAID,
                'settled_at' => $paidAgo === null ? null : $h->daysAgo($paidAgo),
                'issued_at' => $issued,
            ]);

            $citation->ref_no = sprintf('OC/%d/%06d', $issued->year, $citation->id);
            $citation->save();
        }
    }

    /**
     * Amounts are paise. General: equal and exact splits, one that leaves a remainder, a
     * repayment and a deleted duplicate. Coast trip: Meera owes Ravi. Diwali gifts: settled, then
     * archived. "School trip fee" has no category, so it reads as the receipt; "Homestay" has notes;
     * "Fuel" is split by shares, Ravi one and Meera two; "Homestay" has a receipt, and part of it
     * came back. Housewarming is seeded last, by settleUp().
     */
    private function expenses(Household $h): void
    {
        $general = ExpenseGroup::general();
        $coast = ExpenseGroup::factory()->of($h->ravi, $h->meera)->create(['name' => 'Coast trip']);
        $diwali = ExpenseGroup::factory()->of($h->admin, $h->ravi, $h->kabir)->create(['name' => 'Diwali gifts']);

        foreach ([$coast, $diwali] as $group) {
            ExpenseActivity::log($group->id, $group->created_by_id === $h->ravi->id ? $h->ravi : $h->admin, 'group.created', data: [
                'name' => $group->name,
                'member_ids' => $group->memberIds(),
            ]);
        }

        // [group, title, amount, payer, days ago, equal participants | exact shares | ['shares' => weights] | receiver, deleted]
        $rows = [
            [$general, 'Groceries', 240000, $h->admin, 12, $h->members(), false],
            [$general, 'Auto to the station', 10000, $h->meera, 9, [$h->admin, $h->ravi, $h->meera], false],
            [$general, 'School trip fee', 150000, $h->admin, 7, [$h->ravi->id => 90000, $h->meera->id => 60000], false],
            [$general, 'Payment', 60000, $h->kabir, 5, $h->admin, false],
            [$general, 'Groceries (entered twice)', 240000, $h->admin, 12, $h->members(), true],
            // Over a year back, so Spending offers earlier years; one cancels the other, so no balance moves.
            [$general, 'Birthday present for Kabir', 250000, $h->ravi, 500, [$h->kabir->id => 250000], false],
            [$general, 'Concert tickets', 250000, $h->kabir, 420, [$h->ravi->id => 250000], false],
            [$coast, 'Homestay', 800000, $h->ravi, 20, [$h->ravi, $h->meera], false],
            [$coast, 'Fish lunch', 120000, $h->meera, 19, [$h->ravi, $h->meera], false],
            [$coast, 'Fuel', 300000, $h->ravi, 18, ['shares' => [$h->ravi->id => 1, $h->meera->id => 2]], false],
            [$diwali, 'Sweets and lamps', 90000, $h->admin, 30, [$h->admin, $h->ravi, $h->kabir], false],
            [$diwali, 'Payment', 30000, $h->ravi, 28, $h->admin, false],
            [$diwali, 'Payment', 30000, $h->kabir, 27, $h->admin, false],
        ];

        $categories = [
            'Groceries' => ExpenseCategory::Groceries,
            'Auto to the station' => ExpenseCategory::Travel,
            'Groceries (entered twice)' => ExpenseCategory::Groceries,
            'Homestay' => ExpenseCategory::Stays,
            'Fish lunch' => ExpenseCategory::EatingOut,
            'Fuel' => ExpenseCategory::Fuel,
            'Sweets and lamps' => ExpenseCategory::Gifts,
            'Birthday present for Kabir' => ExpenseCategory::Gifts,
        ];

        $notes = ['Homestay' => "Two nights, breakfast included.\nRavi has the booking email."];

        foreach ($rows as [$group, $title, $amount, $payer, $days, $split, $deleted]) {
            $factory = Expense::factory()->state([
                'group_id' => $group->id,
                'paid_by_id' => $payer->id,
                'title' => $title,
                'category' => $categories[$title] ?? null,
                'notes' => $notes[$title] ?? null,
                'amount' => $amount,
                'spent_on' => $h->today->subDays($days)->toDateString(),
                'created_at' => $h->daysAgo($days),
            ]);

            $expense = match (true) {
                $split instanceof User => $factory->paidTo($split)->create(),
                isset($split['shares']) => $factory->weighted($split['shares'])->create(),
                array_is_list($split) => $factory->sharedBy(...$split)->create(),
                default => $factory->owedBy($split)->create(),
            };

            if ($title === 'Homestay') {
                $expense->receipt_key = $h->storeImage('receipt-homestay.jpg', PlaceholderImage::jpeg('A receipt', 7, 640, 960));
                $expense->save();
            }

            $summary = [
                'title' => $title,
                'amount' => $amount,
                'spent_on' => $expense->spent_on->toDateString(),
                'paid_by_id' => $payer->id,
                'split_mode' => $expense->split_mode,
                'category' => $expense->category?->value,
                'notes' => $expense->notes !== null,
                'receipt' => $expense->receipt_key !== null,
                'shares' => $expense->shareMap(),
                'weights' => $expense->weightMap(),
            ];

            ExpenseActivity::log($group->id, $payer, $split instanceof User ? 'settlement.recorded' : 'expense.created', $expense->id, $split instanceof User
                ? ['from_id' => $payer->id, 'to_id' => $split->id, 'amount' => $amount]
                : $summary);

            if ($deleted) {
                $expense->deleted_by_id = $payer->id;
                $expense->save();
                $expense->delete();

                ExpenseActivity::log($group->id, $payer, 'expense.deleted', $expense->id, $summary);
            }
        }

        // Part of the Homestay deposit came back to Ravi, half each, so Meera owes him less.
        $homestay = Expense::query()->where('group_id', $coast->id)->where('title', 'Homestay')->firstOrFail();
        $refund = Expense::factory()->state([
            'group_id' => $coast->id,
            'paid_by_id' => $h->ravi->id,
            'title' => 'Refund for Homestay',
            'category' => ExpenseCategory::Stays,
            'notes' => 'The deposit, less the cleaning fee.',
            'amount' => -200000,
            'split_mode' => Expense::SPLIT_EXACT,
            'refund_of_id' => $homestay->id,
            'spent_on' => $h->today->subDays(15)->toDateString(),
            'created_at' => $h->daysAgo(15),
        ])->owedBy([$h->ravi->id => -100000, $h->meera->id => -100000])->create();
        ExpenseActivity::log($coast->id, $h->ravi, 'refund.recorded', $refund->id, [
            'title' => $refund->title,
            'amount' => $refund->amount,
            'spent_on' => $refund->spent_on->toDateString(),
            'paid_by_id' => $h->ravi->id,
            'split_mode' => Expense::SPLIT_EXACT,
            'category' => ExpenseCategory::Stays->value,
            'notes' => true,
            'receipt' => false,
            'shares' => $refund->shareMap(),
            'weights' => [],
        ]);

        $diwali->archived_at = $h->daysAgo(26);
        $diwali->save();
        ExpenseActivity::log($diwali->id, $h->admin, 'group.archived');
    }

    /**
     * Housewarming (Asha and Meera, active): Asha paid for three things, Meera recorded part of
     * it from the group, then settled up with Asha from the Expenses page. That last step writes
     * one repayment in every group where one owes the other, here Housewarming and General, so
     * it runs after everything else in General is seeded and uses the same balances the page does.
     */
    public function settleUp(Household $h): void
    {
        $house = ExpenseGroup::factory()->of($h->admin, $h->meera)->create(['name' => 'Housewarming', 'created_at' => $h->daysAgo(10)]);
        ExpenseActivity::log($house->id, $h->admin, 'group.created', data: ['name' => $house->name, 'member_ids' => $house->memberIds()]);

        foreach ([['Sofa covers', 360000, ExpenseCategory::Home, 10], ['Wifi router', 240000, ExpenseCategory::Bills, 9], ['Gas cylinder', 110000, ExpenseCategory::Bills, 8]] as [$title, $amount, $category, $days]) {
            $expense = Expense::factory()->state([
                'group_id' => $house->id,
                'paid_by_id' => $h->admin->id,
                'title' => $title,
                'category' => $category,
                'amount' => $amount,
                'spent_on' => $h->today->subDays($days)->toDateString(),
                'created_at' => $h->daysAgo($days),
            ])->sharedBy($h->admin, $h->meera)->create();

            ExpenseActivity::log($house->id, $h->admin, 'expense.created', $expense->id, [
                'title' => $title,
                'amount' => $amount,
                'spent_on' => $expense->spent_on->toDateString(),
                'paid_by_id' => $h->admin->id,
                'split_mode' => $expense->split_mode,
                'category' => $category->value,
                'notes' => false,
                'shares' => $expense->shareMap(),
            ]);
        }

        // Record payment, from the group's page.
        $this->repayment($house->id, $h->meera, $h->admin, 100000, $h, 6);

        // Settle up with Asha, from the Expenses page: what ExpenseLedger::settleWith writes.
        $between = array_filter(
            ExpenseBalances::paymentsOf($h->meera),
            fn (array $payment): bool => in_array($h->admin->id, [$payment['from'], $payment['to']], true),
        );

        foreach ($between as $payment) {
            $this->repayment($payment['group_id'], User::query()->findOrFail($payment['from']), User::query()->findOrFail($payment['to']), $payment['amount'], $h, 3, $h->meera);
        }
    }

    private function repayment(int $groupId, User $from, User $to, int $amount, Household $h, int $days, ?User $actor = null): void
    {
        $payment = Expense::factory()->state([
            'group_id' => $groupId,
            'paid_by_id' => $from->id,
            'title' => 'Payment',
            'amount' => $amount,
            'spent_on' => $h->today->subDays($days)->toDateString(),
            'created_at' => $h->daysAgo($days),
        ])->paidTo($to)->create();

        ExpenseActivity::log($groupId, $actor ?? $from, 'settlement.recorded', $payment->id, ['from_id' => $from->id, 'to_id' => $to->id, 'amount' => $amount]);
    }

    /**
     * @param  list<array{0: User, 1: int|null}>  $recipients
     */
    private function attach(Household $h, $relation, array $recipients): void
    {
        foreach ($recipients as [$recipient, $readDaysAgo]) {
            /** @var CarbonImmutable|null $readAt */
            $readAt = $readDaysAgo === null ? null : $h->daysAgo($readDaysAgo);

            $relation->attach($recipient->id, ['read_at' => $readAt]);
        }
    }

    /** Seeded last, so no other id moves: a postcard Ravi sent Meera and then deleted. */
    public function seedBin(Household $h): void
    {
        $postcard = Postcard::factory()->written('Sent too soon.')->to($h->meera)->create([
            'sender_id' => $h->ravi->id,
            'posted_at' => $h->daysAgo(3),
        ]);
        $postcard->forceFill(['deleted_at' => $h->daysAgo(1)])->save();
    }
}
