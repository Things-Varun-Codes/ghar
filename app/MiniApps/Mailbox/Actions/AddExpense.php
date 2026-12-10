<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\MiniApps\Mailbox\Support\ExpenseInput;
use App\MiniApps\Mailbox\Support\ExpenseReceipts;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;
use Throwable;

class AddExpense
{
    public function __construct(private readonly ExpenseLedger $ledger) {}

    /** @param  array<string, mixed>  $input  as typed; `receipt` may be an uploaded file */
    public function __invoke(ExpenseGroup $group, array $input, User $actor): Expense
    {
        Gate::forUser($actor)->authorize('view', $group);

        $data = ExpenseInput::validate($input);
        $data['receipt_key'] = ExpenseReceipts::store($input['receipt'] ?? null);

        try {
            return $this->ledger->create($group, $actor, $data);
        } catch (Throwable $e) {
            ExpenseReceipts::discard($data['receipt_key']);

            throw $e;
        }
    }
}
