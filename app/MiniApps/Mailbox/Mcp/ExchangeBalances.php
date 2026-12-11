<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Support\ExpenseBalances;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('exchange_balances')]
#[Description('Who the member owes and who owes them, across every open group: net is positive when that person owes the member. Pass a person\'s net to exchange_settle_up as expected_net. Money is whole minor units of whoami\'s currency.')]
#[IsReadOnly]
class ExchangeBalances extends ExpenseTool
{
    public function handle(Request $request): ResponseFactory
    {
        $overview = ExpenseBalances::overview($this->actor($request));
        $names = $this->names(array_keys($overview));

        return Response::structured([
            'overall' => array_sum($overview),
            'people' => array_map(
                fn (int $id, int $net): array => ['id' => $id, 'name' => $names[$id] ?? 'Someone', 'net' => $net],
                array_keys($overview),
                $overview,
            ),
        ]);
    }
}
