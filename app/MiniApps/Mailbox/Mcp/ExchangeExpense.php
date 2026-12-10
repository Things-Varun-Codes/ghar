<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Models\Expense;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('exchange_expense')]
#[Description('One expense or repayment, deleted ones included: its shares, its refunds, and what each person can still get back (refundable). Money is whole minor units of whoami\'s currency.')]
#[IsReadOnly]
class ExchangeExpense extends ExpenseTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['expense' => $schema->integer()->description('The expense\'s id.')->required()];
    }

    public function handle(Request $request): ResponseFactory
    {
        $expense = $this->expense($request->get('expense'), $this->actor($request), withDeleted: true);
        $expense->load('refunds.shares');
        $refundable = $expense->is_settlement || $expense->isRefund() || $expense->trashed() ? [] : $expense->refundable();
        $ids = [$expense->paid_by_id, ...$expense->shares->pluck('user_id')->all(), ...$expense->refunds->pluck('paid_by_id')->all()];

        return Response::structured([
            ...$this->presentExpense($expense),
            'group' => ['id' => $expense->group->id, 'name' => $expense->group->name],
            'people' => $this->names($ids),
            'refunds' => $expense->refunds->map(fn (Expense $refund): array => $this->presentExpense($refund))->values()->all(),
            'refundable' => $refundable,
        ]);
    }
}
