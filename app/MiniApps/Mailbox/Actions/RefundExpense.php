<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\Expense;
use App\Shell\Models\User;
use App\Shell\Support\Region;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class RefundExpense
{
    public function __construct(private readonly ExpenseLedger $ledger) {}

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1', 'max:'.Expense::MAX_AMOUNT],
            'received_by_id' => ['required', 'integer'],
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Region::today()->toDateString()],
            'notes' => ['nullable', 'string', 'max:'.Expense::NOTES_MAX],
            'user_ids' => ['nullable', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'distinct'],
        ];
    }

    /** @param  array<string, mixed>  $input */
    public function __invoke(Expense $of, array $input, User $actor): Expense
    {
        Gate::forUser($actor)->authorize('view', $of);
        $data = Validator::make($input, self::rules())->validate();

        return $this->ledger->refund($of, $actor, [
            'amount' => (int) $data['amount'],
            'received_by_id' => (int) $data['received_by_id'],
            'spent_on' => $data['spent_on'],
            'notes' => $data['notes'] ?? null,
            'user_ids' => isset($data['user_ids']) ? array_map(intval(...), $data['user_ids']) : null,
        ]);
    }
}
