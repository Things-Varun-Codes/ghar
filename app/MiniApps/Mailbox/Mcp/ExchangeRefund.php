<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\RefundExpense;
use App\Shell\Mcp\RuleSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('exchange_refund')]
#[Description('Record money coming back on an expense (a return, a discount): it goes back to the people who shared it, no more than each can still get back (exchange_expense\'s refundable).')]
class ExchangeRefund extends ExpenseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'expense' => $schema->integer()->description('The expense\'s id.')->required(),
            ...RuleSchema::from($schema, RefundExpense::rules(), [
                'amount' => self::MONEY,
                'received_by_id' => 'Who got the money back.',
                'spent_on' => 'The day it came back (YYYY-MM-DD).',
                'user_ids' => 'Whose shares it comes off; everyone\'s with some left when left out.',
            ]),
        ];
    }

    public function handle(Request $request, RefundExpense $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $refund = $action($this->expense($request->get('expense'), $viewer), Arr::only($request->all(), array_keys(RefundExpense::rules())), $viewer);

        return Response::structured($this->presentExpense($refund));
    }
}
