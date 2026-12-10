<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\WithdrawCitation;
use App\MiniApps\Mailbox\Models\Citation;
use App\MiniApps\Mailbox\Support\EntryTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('exchange_withdraw_citation')]
#[Description('Withdraw a citation the member issued, before it is paid. Ask the member first.')]
#[IsDestructive]
class ExchangeWithdrawCitation extends ExchangeTool
{
    protected const TYPE = EntryTypes::CITATIONS;

    public function schema(JsonSchema $schema): array
    {
        return ['citation' => $schema->integer()->description('The citation\'s id.')->required()];
    }

    public function handle(Request $request, WithdrawCitation $action): Response
    {
        $viewer = $this->actor($request);
        $action($this->find(Citation::query()->visibleTo($viewer)->with(['issuer', 'recipient']), $request->get('citation'), 'citation'), $viewer);

        return Response::text('Withdrew the citation.');
    }
}
