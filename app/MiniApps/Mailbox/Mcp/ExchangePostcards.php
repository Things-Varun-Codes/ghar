<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Http\Resources\PostcardResource;
use App\MiniApps\Mailbox\Models\Postcard;
use App\MiniApps\Mailbox\Support\EntryTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('exchange_postcards')]
#[Description('Postcards the member received or sent, newest first, 20 at a time. Reading them here doesn\'t mark them read: the member still sees them as new in the app.')]
#[IsReadOnly]
class ExchangePostcards extends ExchangeTool
{
    protected const TYPE = EntryTypes::POSTCARDS;

    public function schema(JsonSchema $schema): array
    {
        return [
            'tab' => $schema->string()->enum(['received', 'sent'])->description('Defaults to received.'),
            'q' => $schema->string()->description('Words to find in the note.'),
            'cursor' => $schema->string()->description('next_cursor from the previous page.'),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $input = $request->validate([
            'tab' => ['nullable', Rule::in(['received', 'sent'])],
            'q' => ['nullable', 'string', 'max:200'],
            'cursor' => ['nullable', 'string'],
        ]);
        $viewer = $this->actor($request);

        $query = ($input['tab'] ?? null) === 'sent'
            ? Postcard::query()->where('sender_id', $viewer->id)
            : Postcard::query()->receivedBy($viewer);

        $page = $this->page($query->with(['sender', 'recipients']), 'posted_at', ['note'], $input['q'] ?? null, $input['cursor'] ?? null,
            fn (Postcard $postcard) => app(PostcardResource::class)($postcard, $viewer));

        return Response::structured(['postcards' => $page['items'], 'next_cursor' => $page['next_cursor']]);
    }
}
