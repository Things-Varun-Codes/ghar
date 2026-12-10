<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\SettleUpWith;
use App\MiniApps\Mailbox\Models\Expense;
use App\Shell\Services\Household;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('exchange_settle_up')]
#[Description('Settle everything between the member and one person, across every group they share: one repayment per group. Only once the money has really moved. If the balances changed since exchange_balances, nothing is written.')]
class ExchangeSettleUp extends ExpenseTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'user' => $schema->integer()->description('The other person\'s id, from exchange_balances.')->required(),
            'expected_net' => $schema->integer()->description('That person\'s net from exchange_balances, unchanged.')->required(),
        ];
    }

    public function handle(Request $request, SettleUpWith $action): ResponseFactory
    {
        $id = filter_var($request->get('user'), FILTER_VALIDATE_INT);
        // Former members too: what is owed between them and the member can still be settled.
        $other = ($id === false ? null : app(Household::class)->everyone()->find($id))
            ?? throw ValidationException::withMessages(['user' => 'There is nobody with that id.']);

        $payments = $action($other, ['expected_net' => $request->get('expected_net')], $this->actor($request));

        return Response::structured(['payments' => array_map(fn (Expense $payment): array => $this->presentExpense($payment), $payments)]);
    }
}
