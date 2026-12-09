<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseActivity;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\MiniApps\Mailbox\Support\ExpenseBalances;
use App\MiniApps\Mailbox\Support\ExpenseMath;
use App\MiniApps\Mailbox\Support\MailboxPush;
use App\Shell\Models\User;
use App\Shell\Support\Region;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every write to a group's expenses. Each one locks the group's row first, so two writes to the
 * same group run one after the other and each sees the other's result; each writes its activity
 * row in the same transaction; and a push goes only after the transaction has returned.
 */
class ExpenseLedger
{
    public function __construct(
        private readonly MailboxPush $push,
    ) {}

    /**
     * @template T
     *
     * @param  Closure(ExpenseGroup): T  $write
     * @return T
     */
    public function locked(int $groupId, Closure $write, bool $evenIfArchived = false): mixed
    {
        return DB::transaction(function () use ($groupId, $write, $evenIfArchived) {
            $group = ExpenseGroup::query()->whereKey($groupId)->lockForUpdate()->firstOrFail();

            if ($group->archived_at !== null && ! $evenIfArchived) {
                self::refuse('group', 'This group is archived. Unarchive it to make changes.');
            }

            return $write($group);
        });
    }

    /** @param  array{title: string, amount: int, spent_on: string, paid_by_id: int, split_mode: string, category: string|null, notes: string|null, participant_ids: list<int>, shares: array<int, int>, weights: array<int, int>, receipt_key: string|null, remove_receipt: bool}  $input */
    public function create(ExpenseGroup $group, User $actor, array $input): Expense
    {
        [$expense, $shares] = $this->locked($group->id, function (ExpenseGroup $group) use ($actor, $input): array {
            // Again under the lock: the gate ran before it, and they may have been removed since.
            abort_unless($group->hasMember($actor), 403);
            self::assertMembers($group, $input);

            $expense = new Expense(self::fields($input));
            $expense->group_id = $group->id;
            $expense->created_by_id = $actor->id;
            $expense->receipt_key = $input['receipt_key'];
            $expense->save();

            $shares = self::split($input, $expense->id);
            $expense->writeShares($shares, $input['weights']);

            ExpenseActivity::log($group->id, $actor, 'expense.created', $expense->id, self::logged(self::snapshot($expense, $shares, $input['weights'])));

            return [$expense, $shares];
        });

        $this->tell([$expense->paid_by_id, ...array_keys($shares)], $actor, $expense, "{$actor->firstName()} added a shared expense");

        return $expense;
    }

    /** @param  array{title: string, amount: int, spent_on: string, paid_by_id: int, split_mode: string, category: string|null, notes: string|null, participant_ids: list<int>, shares: array<int, int>, weights: array<int, int>, receipt_key: string|null, remove_receipt: bool}  $input */
    public function update(Expense $expense, User $actor, array $input): void
    {
        $this->locked($expense->group_id, function (ExpenseGroup $group) use ($expense, $actor, $input): void {
            // Again under the lock: the gate ran before it, and they may have been removed since.
            abort_unless($group->hasMember($actor), 403);
            $expense = Expense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();

            if ($expense->is_settlement) {
                self::refuse('expense', 'A payment can\'t be edited. Delete it and record it again.');
            }

            if ($expense->isRefund()) {
                self::refuse('expense', 'A refund can\'t be edited. Delete it and add it again.');
            }

            self::assertMembers($group, $input, $expense);

            $before = self::snapshot($expense, $expense->shareMap(), $expense->weightMap());
            $shares = self::split($input, $expense->id);

            // Nobody's share can drop below what has already come back to them.
            $was = $before['shares'];
            foreach ($expense->refundable() as $userId => $left) {
                $back = $was[$userId] - $left;
                if ($back > 0 && ($shares[$userId] ?? 0) < $back) {
                    self::refuse('amount', 'Some of this has come back already, so no one\'s share can be less than their refund.');
                }
            }
            $expense->fill(self::fields($input));
            $expense->receipt_key = $input['receipt_key'] ?? ($input['remove_receipt'] ? null : $expense->receipt_key);
            $after = self::snapshot($expense, $shares, $input['weights']);

            if ($after === $before) {
                return;
            }

            $expense->updated_by_id = $actor->id;
            $expense->save();
            $expense->writeShares($shares, $input['weights']);
            // Refunds read as their expense: same name and category, deleted ones too.
            Expense::withTrashed()->where('refund_of_id', $expense->id)->update([
                'title' => self::refundTitle($expense),
                'category' => $expense->category?->value,
            ]);

            $changed = array_keys(array_filter($after, fn (mixed $value, string $key): bool => $value !== $before[$key], ARRAY_FILTER_USE_BOTH));

            ExpenseActivity::log($group->id, $actor, 'expense.updated', $expense->id, [
                'title' => $expense->title,
                'before' => self::logged(array_intersect_key($before, array_flip($changed))),
                'after' => self::logged(array_intersect_key($after, array_flip($changed))),
            ]);
        });
    }

    public function delete(Expense $expense, User $actor): void
    {
        $this->locked($expense->group_id, function (ExpenseGroup $group) use ($expense, $actor): void {
            // Again under the lock: the gate ran before it, and they may have been removed since.
            abort_unless($group->hasMember($actor), 403);
            $expense = Expense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();

            // SoftDeletes writes only its own column, so who deleted it is saved first.
            $expense->deleted_by_id = $actor->id;
            $expense->save();
            $expense->delete();
            // Its refunds go with it, at the very same time, which is how restoring tells them
            // from one deleted on its own earlier.
            $expense->refunds()->update(['deleted_at' => $expense->deleted_at, 'deleted_by_id' => $actor->id]);

            ExpenseActivity::log($group->id, $actor, 'expense.deleted', $expense->id, self::logged(self::snapshot($expense, $expense->shareMap(), $expense->weightMap())));
        });
    }

    public function restore(Expense $expense, User $actor): void
    {
        $this->locked($expense->group_id, function (ExpenseGroup $group) use ($expense, $actor): void {
            // Again under the lock: the gate ran before it, and they may have been removed since.
            abort_unless($group->hasMember($actor), 403);
            $expense = Expense::onlyTrashed()->whereKey($expense->id)->lockForUpdate()->first()
                ?? self::refuse('expense', 'This expense has already been restored.');

            $shares = $expense->shareMap();

            // Someone on it may have left the group while it was deleted.
            if (array_diff([$expense->paid_by_id, ...array_keys($shares)], $group->memberIds()) !== []) {
                self::refuse('expense', 'Someone on this expense is no longer in the group.');
            }

            if ($expense->isRefund()) {
                $of = Expense::withTrashed()->whereKey($expense->refund_of_id)->lockForUpdate()->firstOrFail();

                if ($of->trashed()) {
                    self::refuse('expense', 'The expense this refund belongs to is deleted. Restore that first.');
                }

                $left = $of->refundable();
                foreach ($shares as $userId => $share) {
                    if (-$share > ($left[$userId] ?? 0)) {
                        self::refuse('expense', 'Other refunds have since brought back more of it, so this one no longer fits.');
                    }
                }
            }

            $cascaded = Expense::onlyTrashed()->where('refund_of_id', $expense->id)->where('deleted_at', $expense->deleted_at);
            $cascaded->update(['deleted_at' => null, 'deleted_by_id' => null]);

            $expense->deleted_by_id = null;
            $expense->restore();

            ExpenseActivity::log($group->id, $actor, 'expense.restored', $expense->id, self::logged(self::snapshot($expense, $shares, $expense->weightMap())));
        });
    }

    /**
     * Money that came back for an expense, in full or in part. It goes back to the people who
     * shared it, in proportion to what each still has to get back, or only to the people chosen;
     * nobody gets back more than their share, so all the refunds together never pass the cost.
     *
     * @param  array{amount: int, received_by_id: int, spent_on: string, notes: string|null, user_ids: list<int>|null}  $input
     */
    public function refund(Expense $of, User $actor, array $input): Expense
    {
        [$refund, $shares] = $this->locked($of->group_id, function (ExpenseGroup $group) use ($of, $actor, $input): array {
            // Again under the lock: the gate ran before it, and they may have been removed since.
            abort_unless($group->hasMember($actor), 403);
            $of = Expense::withTrashed()->whereKey($of->id)->lockForUpdate()->firstOrFail();

            if ($of->trashed() || $of->is_settlement || $of->isRefund()) {
                self::refuse('amount', 'Only an expense can have money come back.');
            }

            if ($input['spent_on'] < $of->spent_on->toDateString()) {
                self::refuse('spent_on', 'It can\'t have come back before it was spent.');
            }

            // Former members stay on it: a full refund has to reach everyone who shared it.
            $people = [...$group->activeMemberIds(), $of->paid_by_id, ...array_keys($of->shareMap())];
            if (! in_array($input['received_by_id'], $people, true)) {
                self::refuse('received_by_id', 'Whoever got it back must be in this group.');
            }

            $left = array_filter($of->refundable(), fn (int $amount): bool => $amount > 0);
            if ($input['user_ids'] !== null) {
                if (array_diff($input['user_ids'], array_keys($left)) !== []) {
                    self::refuse('user_ids', 'Choose people with some of their share still to come back.');
                }
                $left = array_intersect_key($left, array_flip($input['user_ids']));
            }

            if ($left === [] || $input['amount'] > array_sum($left)) {
                self::refuse('amount', $left === []
                    ? 'All of it has come back already.'
                    : 'That\'s more than is left to come back.');
            }

            $refund = new Expense([
                'title' => self::refundTitle($of),
                'amount' => -$input['amount'],
                'spent_on' => $input['spent_on'],
                'split_mode' => Expense::SPLIT_EXACT,
                'paid_by_id' => $input['received_by_id'],
                'category' => $of->category?->value,
                'notes' => $input['notes'],
            ]);
            $refund->group_id = $group->id;
            $refund->created_by_id = $actor->id;
            $refund->refund_of_id = $of->id;
            $refund->save();

            $shares = array_map(fn (int $share): int => -$share, ExpenseMath::weightedShares($input['amount'], $left, $refund->id));
            $refund->writeShares(array_filter($shares));

            ExpenseActivity::log($group->id, $actor, 'refund.recorded', $refund->id, self::logged(self::snapshot($refund, array_filter($shares))));

            return [$refund, $shares];
        });

        $this->tell([$refund->paid_by_id, ...array_keys(array_filter($shares))], $actor, $refund, "{$actor->firstName()} added money that came back");

        return $refund;
    }

    /** A repayment recorded inside one group. */
    public function settle(ExpenseGroup $group, User $actor, int $fromId, int $toId, int $amount, ?string $notes = null): Expense
    {
        $payment = $this->locked($group->id, function (ExpenseGroup $group) use ($actor, $fromId, $toId, $amount, $notes): Expense {
            // Again under the lock: the gate ran before it, and they may have been removed since.
            abort_unless($group->hasMember($actor), 403);
            $members = $group->memberIds();

            foreach (['from_id' => $fromId, 'to_id' => $toId] as $field => $userId) {
                if (! in_array($userId, $members, true)) {
                    self::refuse($field, 'Choose someone in this group.');
                }
            }

            return self::writePayment($group->id, $actor, $fromId, $toId, $amount, $notes);
        });

        $this->tell([$fromId, $toId], $actor, $payment, "{$actor->firstName()} recorded a payment");

        return $payment;
    }

    /**
     * Settles everything between two people: one repayment in each group where the simplified
     * payments have one of them paying the other, whichever way it runs. $expectedNet is what the
     * page showed (positive: $other owes $viewer); if the balances moved since, nothing is written.
     *
     * @return list<Expense>
     */
    public function settleWith(User $viewer, User $other, int $expectedNet): array
    {
        $payments = DB::transaction(function () use ($viewer, $other, $expectedNet): array {
            // In id order, so two people settling with each other at once can't deadlock.
            $groupIds = ExpenseGroup::query()->visibleTo($viewer)->whereNull('archived_at')
                ->orderBy('id')->lockForUpdate()->pluck('id')->all();

            $between = array_values(array_filter(
                ExpenseBalances::paymentsOf($viewer, $groupIds),
                fn (array $payment): bool => $other->isNot($viewer) && in_array($other->id, [$payment['from'], $payment['to']], true),
            ));

            if ((ExpenseBalances::overview($viewer, $between)[$other->id] ?? 0) !== $expectedNet) {
                self::refuse('expected_net', 'The balances changed. Check the new amount and try again.');
            }

            if ($between === []) {
                self::refuse('expected_net', 'There is nothing to settle.');
            }

            return array_map(
                fn (array $payment): Expense => self::writePayment($payment['group_id'], $viewer, $payment['from'], $payment['to'], $payment['amount']),
                $between,
            );
        });

        $this->tell([$other->id], $viewer, $payments[0], "{$viewer->firstName()} recorded a payment");

        return $payments;
    }

    private static function refundTitle(Expense $of): string
    {
        return "Refund for {$of->title}";
    }

    public static function refuse(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private static function writePayment(int $groupId, User $actor, int $fromId, int $toId, int $amount, ?string $notes = null): Expense
    {
        $payment = new Expense([
            'title' => 'Payment',
            'amount' => $amount,
            'spent_on' => Region::today()->toDateString(),
            'split_mode' => Expense::SPLIT_EXACT,
            'paid_by_id' => $fromId,
            'notes' => $notes,
        ]);
        $payment->group_id = $groupId;
        $payment->created_by_id = $actor->id;
        $payment->is_settlement = true;
        $payment->save();
        $payment->writeShares([$toId => $amount]);

        ExpenseActivity::log($groupId, $actor, 'settlement.recorded', $payment->id, [
            'from_id' => $fromId,
            'to_id' => $toId,
            'amount' => $amount,
        ]);

        return $payment;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function fields(array $input): array
    {
        return array_intersect_key($input, array_flip(['title', 'amount', 'spent_on', 'split_mode', 'paid_by_id', 'category', 'notes']));
    }

    /**
     * @param  array{amount: int, split_mode: string, category: string|null, notes: string|null, participant_ids: list<int>, shares: array<int, int>, weights: array<int, int>, receipt_key: string|null, remove_receipt: bool}  $input
     * @return array<int, int>
     */
    private static function split(array $input, int $expenseId): array
    {
        if ($input['split_mode'] === Expense::SPLIT_EQUAL) {
            return ExpenseMath::equalShares($input['amount'], $input['participant_ids'], $expenseId);
        }

        if (in_array($input['split_mode'], Expense::WEIGHTED, true)) {
            return ExpenseMath::weightedShares($input['amount'], $input['weights'], $expenseId);
        }

        $shares = $input['shares'];
        ksort($shares);

        return $shares;
    }

    /**
     * Checked under the lock: the members may have changed since the form was opened. A former
     * member can't be put on anything new, but an expense they were already on stays editable.
     *
     * @param  array{paid_by_id: int, split_mode: string, category: string|null, notes: string|null, participant_ids: list<int>, shares: array<int, int>, weights: array<int, int>, receipt_key: string|null, remove_receipt: bool}  $input
     */
    private static function assertMembers(ExpenseGroup $group, array $input, ?Expense $existing = null): void
    {
        $members = $group->activeMemberIds();

        if ($existing !== null) {
            $members = array_values(array_intersect(
                $group->memberIds(),
                [...$members, $existing->paid_by_id, ...array_keys($existing->shareMap())],
            ));
        }

        if (! in_array($input['paid_by_id'], $members, true)) {
            self::refuse('paid_by_id', 'Whoever paid must be in this group.');
        }

        [$field, $sharers] = match (true) {
            $input['split_mode'] === Expense::SPLIT_EQUAL => ['participant_ids', $input['participant_ids']],
            in_array($input['split_mode'], Expense::WEIGHTED, true) => ['weights', array_keys($input['weights'])],
            default => ['shares', array_keys($input['shares'])],
        };

        if (array_diff($sharers, $members) !== []) {
            self::refuse($field, 'Everyone sharing it must be in this group.');
        }
    }

    /**
     * @param  array<int, int>  $shares
     * @param  array<int, int>  $weights
     * @return array{title: string, amount: int, spent_on: string, paid_by_id: int, split_mode: string, category: string|null, notes: string|null, shares: array<int, int>, weights: array<int, int>, receipt: string|null}
     */
    private static function snapshot(Expense $expense, array $shares, array $weights = []): array
    {
        return [
            'title' => $expense->title,
            'amount' => $expense->amount,
            'spent_on' => $expense->spent_on->toDateString(),
            'paid_by_id' => $expense->paid_by_id,
            'split_mode' => $expense->split_mode,
            'category' => $expense->category?->value,
            'notes' => $expense->notes,
            'shares' => $shares,
            'weights' => $weights,
            'receipt' => $expense->receipt_key,
        ];
    }

    /**
     * What the activity keeps of a snapshot: whether there is a note or a receipt, not what it
     * says or where it is, so one taken out is gone.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private static function logged(array $snapshot): array
    {
        foreach (['notes', 'receipt'] as $private) {
            if (array_key_exists($private, $snapshot)) {
                $snapshot[$private] = $snapshot[$private] !== null;
            }
        }

        return $snapshot;
    }

    /** @param  array<int, int>  $userIds */
    private function tell(array $userIds, User $actor, Expense $expense, string $body): void
    {
        $this->push->toExpense(
            User::query()->whereKey(array_diff(array_unique($userIds), [$actor->id]))->get(),
            $expense->group_id,
            $expense->id,
            $body,
        );
    }
}
