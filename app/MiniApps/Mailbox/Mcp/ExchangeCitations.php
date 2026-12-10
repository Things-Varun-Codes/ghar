<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Http\Resources\CitationResource;
use App\MiniApps\Mailbox\Models\Citation;
use App\MiniApps\Mailbox\Support\EntryTypes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('exchange_citations')]
#[Description('Citations (joke tickets for household offences, paid in kind) the member received or issued, newest first, 20 at a time.')]
#[IsReadOnly]
class ExchangeCitations extends ExchangeTool
{
    protected const TYPE = EntryTypes::CITATIONS;

    public function schema(JsonSchema $schema): array
    {
        return [
            'tab' => $schema->string()->enum(['received', 'issued'])->description('Defaults to received.'),
            'q' => $schema->string()->description('Words to find in the offence, penalty, place or remarks.'),
            'cursor' => $schema->string()->description('next_cursor from the previous page.'),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $input = $request->validate([
            'tab' => ['nullable', Rule::in(['received', 'issued'])],
            'q' => ['nullable', 'string', 'max:200'],
            'cursor' => ['nullable', 'string'],
        ]);
        $viewer = $this->actor($request);

        $query = ($input['tab'] ?? null) === 'issued' ? Citation::query()->issuedBy($viewer) : Citation::query()->receivedBy($viewer);

        $page = $this->page($query->with(['issuer', 'recipient']), 'issued_at', ['offence', 'penalty', 'incident_place', 'remarks'], $input['q'] ?? null, $input['cursor'] ?? null,
            fn (Citation $citation) => app(CitationResource::class)($citation));

        return Response::structured(['citations' => $page['items'], 'next_cursor' => $page['next_cursor']]);
    }
}
