<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\PayCitation;
use App\MiniApps\Mailbox\Http\Resources\CitationResource;
use App\MiniApps\Mailbox\Models\Citation;
use App\MiniApps\Mailbox\Support\EntryTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('exchange_pay_citation')]
#[Description('Mark a citation the member received as paid; whoever issued it is told. Only once the member has really paid the penalty.')]
class ExchangePayCitation extends ExchangeTool
{
    protected const TYPE = EntryTypes::CITATIONS;

    public function schema(JsonSchema $schema): array
    {
        return ['citation' => $schema->integer()->description('The citation\'s id.')->required()];
    }

    public function handle(Request $request, PayCitation $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $citation = $action($this->find(Citation::query()->visibleTo($viewer)->with(['issuer', 'recipient']), $request->get('citation'), 'citation'), $viewer);

        return Response::structured(app(CitationResource::class)($citation->load(['issuer', 'recipient'])));
    }
}
