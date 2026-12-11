<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseActivity;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\Shell\Models\User;
use App\Shell\Services\Household;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** A rename, a change of members, or both; each is its own line in the activity. */
class UpdateExpenseGroup
{
    public function __construct(
        private readonly ExpenseLedger $ledger,
        private readonly Household $household,
    ) {}

    /**
     * @param  array<string, mixed>  $input  only what changes
     * @return bool whether the actor is still in the group
     */
    public function __invoke(ExpenseGroup $group, array $input, User $actor): bool
    {
        Gate::forUser($actor)->authorize('manage', $group);

        $data = Validator::make($input, ['name' => ['sometimes', 'required', 'string', 'max:60'], ...CreateExpenseGroup::memberRules('sometimes', $this->household, $group)])->validate();
        $household = $this->household;

        return $this->ledger->locked($group->id, function (ExpenseGroup $group) use ($data, $actor, $household): bool {
            if (isset($data['name']) && $data['name'] !== $group->name) {
                $before = $group->name;
                $group->update(['name' => $data['name']]);

                ExpenseActivity::log($group->id, $actor, 'group.renamed', data: ['before' => $before, 'after' => $group->name]);
            }

            $current = $group->memberIds();
            $wanted = CreateExpenseGroup::ids($data['member_ids'] ?? $current);
            $removed = array_values(array_diff($current, $wanted));
            $added = array_values(array_diff($wanted, $current));

            if ($removed !== []) {
                $onAnExpense = User::query()->whereKey($removed)->where(function ($query) use ($group): void {
                    $live = Expense::query()->where('group_id', $group->id);

                    $query->whereIn('id', $live->clone()->select('paid_by_id'))
                        ->orWhereIn('id', DB::table('mailbox_expense_shares')->whereIn('expense_id', $live->clone()->select('id'))->select('user_id'));
                })->orderBy('name')->get();

                if ($onAnExpense->isNotEmpty()) {
                    $names = $onAnExpense->map(fn (User $user): string => $household->shortName($user))->join(', ', ' and ');

                    ExpenseLedger::refuse('member_ids', "{$names} can't leave while on an expense in this group.");
                }
            }

            if ($removed !== [] || $added !== []) {
                $group->memberRows()->sync($wanted);

                ExpenseActivity::log($group->id, $actor, 'group.members_changed', data: ['added' => $added, 'removed' => $removed]);
            }

            return in_array($actor->id, $wanted, true);
        });
    }
}
