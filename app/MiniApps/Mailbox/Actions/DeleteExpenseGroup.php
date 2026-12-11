<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;

class DeleteExpenseGroup
{
    public function __construct(private readonly ExpenseLedger $ledger) {}

    public function __invoke(ExpenseGroup $group, User $actor): void
    {
        Gate::forUser($actor)->authorize('manage', $group);

        $this->ledger->locked($group->id, function (ExpenseGroup $group): void {
            // A deleted expense still counts: restoring it would need its group back.
            if ($group->expenses()->withTrashed()->exists()) {
                ExpenseLedger::refuse('group', 'A group that has had expenses can\'t be deleted. Archive it instead.');
            }

            $group->delete();
        }, evenIfArchived: true);
    }
}
