<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\ExpenseActivity;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\MiniApps\Mailbox\Support\ExpenseBalances;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;

/** Archived, a group is read-only; only a settled group can be archived. */
class ArchiveExpenseGroup
{
    public function __construct(private readonly ExpenseLedger $ledger) {}

    public function __invoke(ExpenseGroup $group, bool $archived, User $actor): void
    {
        Gate::forUser($actor)->authorize('manage', $group);

        if ($archived) {
            $this->ledger->locked($group->id, function (ExpenseGroup $group) use ($actor): void {
                if (array_filter(ExpenseBalances::netsIn($group)) !== []) {
                    ExpenseLedger::refuse('group', 'Settle every balance before archiving this group.');
                }

                $group->archived_at = now();
                $group->save();

                ExpenseActivity::log($group->id, $actor, 'group.archived');
            });

            return;
        }

        $this->ledger->locked($group->id, function (ExpenseGroup $group) use ($actor): void {
            if ($group->archived_at === null) {
                return;
            }

            $group->archived_at = null;
            $group->save();

            ExpenseActivity::log($group->id, $actor, 'group.unarchived');
        }, evenIfArchived: true);
    }
}
