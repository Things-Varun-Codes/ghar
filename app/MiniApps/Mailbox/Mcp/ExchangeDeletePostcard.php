<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\DeletePostcard;
use App\MiniApps\Mailbox\Models\Postcard;
use App\MiniApps\Mailbox\Support\EntryTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('exchange_delete_postcard')]
#[Description('Delete a postcard the member sent, for everyone it went to. Ask the member first.')]
#[IsDestructive]
class ExchangeDeletePostcard extends ExchangeTool
{
    protected const TYPE = EntryTypes::POSTCARDS;

    public function schema(JsonSchema $schema): array
    {
        return ['postcard' => $schema->integer()->description('The postcard\'s id.')->required()];
    }

    public function handle(Request $request, DeletePostcard $action): Response
    {
        $viewer = $this->actor($request);
        $action($this->find(Postcard::query()->visibleTo($viewer), $request->get('postcard'), 'postcard'), $viewer);

        return Response::text('Deleted the postcard.');
    }
}
