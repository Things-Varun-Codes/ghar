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
use Carbon\CarbonImmutable;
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

    /** @param  array{title: string, amount: int, spent_on: string, paid_by_id: int, split_mode: string, category: string|null, notes: string|null, participant_ids: list<int>, shares: array<int, int>, weights: array<int, int>, receipt_key: string|null, remove_receipt: bool, repeats: string|null}  $input */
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
            $expense->repeat_anchor = $expense->repeats === null ? null : $expense->spent_on;
            $expense->save();

            $shares = self::split($input, $expense->id);
            $expense->writeShares($shares, $input['weights']);

            ExpenseActivity::log($group->id, $actor, 'expense.created', $expense->id, self::logged(self::snapshot($expense, $shares, $input['weights'])));

            return [$expense, $shares];
        });

        $this->tell([$expense->paid_by_id, ...array_keys($shares)], $actor, $expense, "{$actor->firstName()} added a shared expense");

        return $expense;
    }

    /** @param  array{title: string, amount: int, spent_on: string, paid_by_id: int, split_mode: string, category: string|null, notes: string|null, participant_ids: list<int>, shares: array<int, int>, weights: array<int, int>, receipt_key: string|null, remove_receipt: bool, repeats: string|null}  $input */
    public function update(Expense $expense, User $actor, array $input): void
    {
        $this->locked($expense->group_id, function (ExpenseGroup $group) use ($expense, $actor, $input): void {
            // Again under the lock: the gate ran before it, and they may have been removed since.
            abort_unless($group->hasMember($actor), 403);
            $expense = Expense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();

            if ($expense->is_settlement) {
                self::refuse('expense', 'A payment can\'t be edited. Delete it and record it again.');
            }

            self::assertMembers($group, $input, $expense);

            $before = self::snapshot($expense, $expense->shareMap(), $expense->weightMap());
            $shares = self::split($input, $expense->id);
            $expense->fill(self::fields($input));
            $expense->receipt_key = $input['receipt_key'] ?? ($input['remove_receipt'] ? null : $expense->receipt_key);
            // A new date or a new period starts the series again from that date.
            $expense->repeat_anchor = match (true) {
                $expense->repeats === null => null,
                $expense->repeat_anchor === null || $expense->isDirty(['repeats', 'spent_on']) => $expense->spent_on,
                default => $expense->repeat_anchor,
            };
            $after = self::snapshot($expense, $shares, $input['weights']);

            if ($after === $before) {
                return;
            }

            $expense->updated_by_id = $actor->id;
            $expense->save();
            $expense->writeShares($shares, $input['weights']);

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

            $expense->deleted_by_id = null;
            $expense->restore();

            ExpenseActivity::log($group->id, $actor, 'expense.restored', $expense->id, self::logged(self::snapshot($expense, $shares, $expense->weightMap())));
        });
    }

    /**
     * Adds every copy of a repeating expense that has come due by $today, each dated its own day,
     * and hands the series on to the newest. Under the group's lock and checked again there, so
     * two runs at once, or a run after days of downtime, add each date exactly once. If someone
     * on it has left the group, the series stops instead. An archived group refuses, and its
     * series waits.
     *
     * @return int how many were added
     */
    public function repeatDue(int $expenseId, CarbonImmutable $today): int
    {
        $groupId = Expense::query()->whereKey($expenseId)->value('group_id');

        if ($groupId === null) {
            return 0;
        }

        $made = $this->locked($groupId, function (ExpenseGroup $group) use ($expenseId, $today): array {
            $made = [];
            $source = Expense::query()->whereKey($expenseId)->lockForUpdate()->first();

            while ($source !== null && ! $source->is_settlement && ($next = $source->nextRepeat()) !== null && $next->lte($today)) {
                $creator = User::query()->findOrFail($source->created_by_id);
                $shares = $source->shareMap();
                $weights = $source->weightMap();
                $input = [
                    ...$source->only(['title', 'amount', 'paid_by_id', 'split_mode', 'notes']),
                    'category' => $source->category?->value,
                    'repeats' => $source->repeats?->value,
                    'spent_on' => $next->toDateString(),
                    'participant_ids' => array_keys($shares),
                    'shares' => $shares,
                    'weights' => $weights,
                    'receipt_key' => null,
                    'remove_receipt' => false,
                ];

                $anchor = $source->repeat_anchor ?? $source->spent_on;
                $source->repeats = null;
                $source->repeat_anchor = null;
                $source->save();

                try {
                    self::assertMembers($group, $input);
                } catch (ValidationException) {
                    ExpenseActivity::log($group->id, $creator, 'expense.repeat_stopped', $source->id, ['title' => $source->title, 'amount' => $source->amount]);

                    break;
                }

                $copy = new Expense(self::fields($input));
                $copy->group_id = $group->id;
                $copy->created_by_id = $creator->id;
                $copy->repeat_anchor = $anchor;
                $copy->save();

                $copyShares = self::split($input, $copy->id);
                $copy->writeShares($copyShares, $weights);

                ExpenseActivity::log($group->id, $creator, 'expense.repeated', $copy->id, self::logged(self::snapshot($copy, $copyShares, $weights)));

                $made[] = [$copy, $copyShares, $creator];
                $source = $copy;
            }

            return $made;
        });

        foreach ($made as [$copy, $shares, $creator]) {
            $this->tell([$copy->paid_by_id, ...array_keys($shares)], $creator, $copy, 'A repeating expense was added');
        }

        return count($made);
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
        return array_intersect_key($input, array_flip(['title', 'amount', 'spent_on', 'split_mode', 'paid_by_id', 'category', 'notes', 'repeats']));
    }

    /**
     * @param  array{amount: int, split_mode: string, category: string|null, notes: string|null, participant_ids: list<int>, shares: array<int, int>, weights: array<int, int>, receipt_key: string|null, remove_receipt: bool, repeats: string|null}  $input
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
     * @param  array{paid_by_id: int, split_mode: string, category: string|null, notes: string|null, participant_ids: list<int>, shares: array<int, int>, weights: array<int, int>, receipt_key: string|null, remove_receipt: bool, repeats: string|null}  $input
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
     * @return array{title: string, amount: int, spent_on: string, paid_by_id: int, split_mode: string, category: string|null, notes: string|null, shares: array<int, int>, weights: array<int, int>, receipt: string|null, repeats: string|null}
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
            'repeats' => $expense->repeats?->value,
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
