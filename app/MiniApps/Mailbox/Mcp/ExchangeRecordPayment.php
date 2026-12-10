<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\RecordPayment;
use App\Shell\Mcp\RuleSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('exchange_record_payment')]
#[Description('Record that someone paid someone back in one group, e.g. one of exchange_expense_group\'s suggested_payments. Only once the money has really moved.')]
class ExchangeRecordPayment extends ExpenseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'group' => $schema->integer()->description('The group\'s id.')->required(),
            ...RuleSchema::from($schema, RecordPayment::rules(), [
                'from_id' => 'Who paid.',
                'to_id' => 'Who was paid.',
                'amount' => self::MONEY,
            ]),
        ];
    }

    public function handle(Request $request, RecordPayment $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $payment = $action($this->group($request->get('group'), $viewer), Arr::only($request->all(), array_keys(RecordPayment::rules())), $viewer);

        return Response::structured($this->presentExpense($payment));
    }
}
