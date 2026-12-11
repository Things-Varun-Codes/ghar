<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\UpdateExpense;
use App\MiniApps\Mailbox\Models\Expense;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('exchange_update_expense')]
#[Description('Change an expense. Only what you send changes: the split stays as it is unless you send split_mode with its participant_ids, shares or weights. Repayments and refunds can\'t be changed: delete and record them again.')]
#[IsIdempotent]
class ExchangeUpdateExpense extends ExpenseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'expense' => $schema->integer()->description('The expense\'s id.')->required(),
            ...ExchangeAddExpense::fields($schema, partial: true),
        ];
    }

    public function handle(Request $request, UpdateExpense $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $expense = $this->expense($request->get('expense'), $viewer);
        $shares = $expense->shareMap();
        $weights = $expense->weightMap();
        $mode = $expense->split_mode;

        $current = [
            'title' => $expense->title,
            'amount' => $expense->amount,
            'spent_on' => $expense->spent_on->toDateString(),
            'paid_by_id' => $expense->paid_by_id,
            'split_mode' => $expense->split_mode,
            'category' => $expense->category?->value,
            'notes' => $expense->notes,
            // Only the current split's own field: the others must be absent, not empty.
            'participant_ids' => $mode === Expense::SPLIT_EQUAL ? array_keys($shares) : null,
            'shares' => $mode === Expense::SPLIT_EXACT ? array_map(fn (int $id, int $amount): array => ['user_id' => $id, 'amount' => $amount], array_keys($shares), $shares) : null,
            'weights' => in_array($mode, Expense::WEIGHTED, true) ? array_map(fn (int $id, int $weight): array => ['user_id' => $id, 'weight' => $weight], array_keys($weights), $weights) : null,
        ];

        $action($expense, array_merge($current, Arr::only($request->all(), ExchangeAddExpense::NAMES)), $viewer);

        return Response::structured($this->presentExpense($this->expense($expense->id, $viewer)));
    }
}
