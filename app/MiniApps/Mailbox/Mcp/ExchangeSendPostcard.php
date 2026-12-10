<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\CreatePostcard;
use App\MiniApps\Mailbox\Http\Resources\PostcardResource;
use App\MiniApps\Mailbox\Support\EntryTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('exchange_send_postcard')]
#[Description('Send a written postcard from the member to one or more others; they are told. Postcards with a picture are made on the page.')]
class ExchangeSendPostcard extends ExchangeTool
{
    protected const TYPE = EntryTypes::POSTCARDS;

    public function schema(JsonSchema $schema): array
    {
        return [
            'recipient_ids' => $this->recipients($schema),
            'note' => $schema->string()->max(600)->description('What it says, as plain text.')->required(),
        ];
    }

    public function handle(Request $request, CreatePostcard $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $postcard = $action(['recipient_ids' => $request->get('recipient_ids'), 'note' => $request->get('note')], $viewer);

        return Response::structured(app(PostcardResource::class)($postcard, $viewer));
    }
}
