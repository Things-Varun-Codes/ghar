<?php

namespace App\MiniApps\Mailbox\Support;

use App\MiniApps\Mailbox\Actions\ExpenseLedger;
use App\MiniApps\Mailbox\Models\Expense;
use App\Shell\Support\Region;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** An expense as typed, checked and turned into what ExpenseLedger writes. Money is minor units. */
final class ExpenseInput
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(?string $splitMode = null): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:1', 'max:'.Expense::MAX_AMOUNT],
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Region::today()->toDateString()],
            'paid_by_id' => ['required', 'integer'],
            'split_mode' => ['required', Rule::in([Expense::SPLIT_EQUAL, Expense::SPLIT_EXACT, ...Expense::WEIGHTED])],
            'category' => ['nullable', Rule::enum(ExpenseCategory::class)],
            'notes' => ['nullable', 'string', 'max:'.Expense::NOTES_MAX],
            'receipt' => ['nullable', 'file', 'mimes:'.implode(',', Expense::RECEIPT_TYPES), 'max:'.Expense::RECEIPT_MAX_KB],
            'remove_receipt' => ['sometimes', 'boolean'],
            'participant_ids' => ['required_if:split_mode,'.Expense::SPLIT_EQUAL, 'nullable', 'array', 'min:1'],
            'participant_ids.*' => ['integer', 'distinct'],
            'shares' => ['required_if:split_mode,'.Expense::SPLIT_EXACT, 'nullable', 'array', 'min:1'],
            'shares.*.user_id' => ['required', 'integer', 'distinct'],
            'shares.*.amount' => ['required', 'integer', 'min:1', 'max:'.Expense::MAX_AMOUNT],
            'weights' => ['required_if:split_mode,'.implode(',', Expense::WEIGHTED), 'nullable', 'array', 'min:1'],
            'weights.*.user_id' => ['required', 'integer', 'distinct'],
            'weights.*.weight' => ['required', 'integer', 'min:1', 'max:'.($splitMode === Expense::SPLIT_PERCENT ? Expense::WHOLE_PERCENT : Expense::MAX_SHARES)],
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{title: string, amount: int, spent_on: string, paid_by_id: int, split_mode: string, category: string|null, notes: string|null, participant_ids: list<int>, shares: array<int, int>, weights: array<int, int>, receipt_key: string|null, remove_receipt: bool}
     */
    public static function validate(array $raw): array
    {
        $splitMode = is_string($raw['split_mode'] ?? null) ? $raw['split_mode'] : null;

        $data = Validator::make($raw, self::rules($splitMode), [
            'spent_on.before_or_equal' => 'The date can\'t be in the future.',
            'participant_ids.required_if' => 'Choose who shares it.',
            'shares.required_if' => 'Enter what each person owes.',
            'weights.required_if' => 'Give at least one person a share.',
            'receipt.mimes' => 'Choose a photo (JPEG, PNG or WebP) or a PDF.',
            'receipt.max' => 'That file is too big. Keep receipts under 10 MB.',
        ])->validate();

        $exact = $data['split_mode'] === Expense::SPLIT_EXACT;
        $shares = $exact ? array_map(intval(...), array_column($data['shares'], 'amount', 'user_id')) : [];

        if ($exact && array_sum($shares) !== (int) $data['amount']) {
            ExpenseLedger::refuse('shares', 'The amounts must add up to the total.');
        }

        $weighted = in_array($data['split_mode'], Expense::WEIGHTED, true);
        $weights = $weighted ? array_map(intval(...), array_column($data['weights'], 'weight', 'user_id')) : [];
        ksort($weights);

        if ($data['split_mode'] === Expense::SPLIT_PERCENT && array_sum($weights) !== Expense::WHOLE_PERCENT) {
            ExpenseLedger::refuse('weights', 'The percentages must add up to 100%.');
        }

        return [
            'title' => $data['title'],
            'amount' => (int) $data['amount'],
            'spent_on' => $data['spent_on'],
            'paid_by_id' => (int) $data['paid_by_id'],
            'split_mode' => $data['split_mode'],
            'category' => $data['category'] ?? null,
            'notes' => $data['notes'] ?? null,
            'participant_ids' => $data['split_mode'] === Expense::SPLIT_EQUAL ? array_values(array_map(intval(...), $data['participant_ids'])) : [],
            'shares' => $shares,
            'weights' => $weights,
            'receipt_key' => null,
            'remove_receipt' => (bool) ($data['remove_receipt'] ?? false),
        ];
    }
}
