<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\Expense;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;

/** Deleting keeps the row: anyone in the group can restore it from the activity. */
class DeleteExpense
{
    public function __construct(private readonly ExpenseLedger $ledger) {}

    public function __invoke(Expense $expense, User $actor, bool $restore = false): void
    {
        Gate::forUser($actor)->authorize('update', $expense);

        $restore ? $this->ledger->restore($expense, $actor) : $this->ledger->delete($expense, $actor);
    }
}
