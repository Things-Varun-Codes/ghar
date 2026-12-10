<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseGroup;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** One repayment in one group: someone paid someone back. */
class RecordPayment
{
    public function __construct(private readonly ExpenseLedger $ledger) {}

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'from_id' => ['required', 'integer'],
            'to_id' => ['required', 'integer', 'different:from_id'],
            'amount' => ['required', 'integer', 'min:1', 'max:'.Expense::MAX_AMOUNT],
            'notes' => ['nullable', 'string', 'max:'.Expense::NOTES_MAX],
        ];
    }

    /** @param  array<string, mixed>  $input */
    public function __invoke(ExpenseGroup $group, array $input, User $actor): Expense
    {
        Gate::forUser($actor)->authorize('view', $group);
        $data = Validator::make($input, self::rules())->validate();

        return $this->ledger->settle($group, $actor, (int) $data['from_id'], (int) $data['to_id'], (int) $data['amount'], $data['notes'] ?? null);
    }
}
