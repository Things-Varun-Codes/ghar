<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Support\ExpenseInput;
use App\MiniApps\Mailbox\Support\ExpenseReceipts;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;
use Throwable;

class UpdateExpense
{
    public function __construct(private readonly ExpenseLedger $ledger) {}

    /** @param  array<string, mixed>  $input  the whole expense as typed; `receipt` may be an uploaded file */
    public function __invoke(Expense $expense, array $input, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $expense);

        $data = ExpenseInput::validate($input);
        $data['receipt_key'] = ExpenseReceipts::store($input['receipt'] ?? null);
        $before = $expense->receipt_key;

        try {
            $this->ledger->update($expense, $actor, $data);
        } catch (Throwable $e) {
            ExpenseReceipts::discard($data['receipt_key']);

            throw $e;
        }

        // After the commit: a replaced or removed receipt's file is no longer anyone's.
        if ($before !== null && $before !== $expense->fresh()?->receipt_key) {
            ExpenseReceipts::discard($before);
        }
    }
}
