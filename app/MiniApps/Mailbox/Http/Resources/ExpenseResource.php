<?php

namespace App\MiniApps\Mailbox\Http\Resources;

use App\MiniApps\Mailbox\Models\Expense;
use App\MiniApps\Mailbox\Models\ExpenseShare;
use App\Shell\Support\SignedUrls;

/** People are ids here; the page names them from its `people` prop. Needs `shares` loaded. */
class ExpenseResource
{
    public function __construct(private readonly SignedUrls $signedUrls) {}

    /** @return array<string, mixed> */
    public function __invoke(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'title' => $expense->title,
            'amount' => $expense->amount,
            'spent_on' => $expense->spent_on->toDateString(),
            'split_mode' => $expense->split_mode,
            'category' => $expense->category?->value,
            'notes' => $expense->notes,
            'receipt' => $expense->receipt_key === null ? null : [
                'url' => $this->signedUrls->forDiskObject(config('shell.media_disk'), $expense->receipt_key),
                'is_pdf' => str_ends_with($expense->receipt_key, '.pdf'),
            ],
            'repeats' => $expense->repeats?->value,
            'next_repeat_on' => $expense->nextRepeat()?->toDateString(),
            'is_settlement' => $expense->is_settlement,
            'paid_by_id' => $expense->paid_by_id,
            'shares' => $expense->shares
                ->map(fn (ExpenseShare $share): array => ['user_id' => $share->user_id, 'amount' => $share->amount, 'weight' => $share->weight])
                ->all(),
            'created_by_id' => $expense->created_by_id,
            'updated_by_id' => $expense->updated_by_id,
            'created_at' => $expense->created_at->toIso8601String(),
        ];
    }
}
