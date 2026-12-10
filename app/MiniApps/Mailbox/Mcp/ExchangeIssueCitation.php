<?php

namespace App\MiniApps\Mailbox\Mcp;

use App\MiniApps\Mailbox\Actions\IssueCitation;
use App\MiniApps\Mailbox\Http\Resources\CitationResource;
use App\MiniApps\Mailbox\Models\Citation;
use App\MiniApps\Mailbox\Support\EntryTypes;
use App\Shell\Mcp\RuleSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('exchange_issue_citation')]
#[Description('Issue a citation (a joke ticket for a household offence, paid in kind) to one or more others; each gets their own and is told.')]
class ExchangeIssueCitation extends ExchangeTool
{
    protected const TYPE = EntryTypes::CITATIONS;

    private const FIELDS = [
        'offence' => 'What they did.',
        'incident_date' => 'When it happened (YYYY-MM-DD).',
        'incident_place' => 'Where it happened.',
        'is_repeat' => 'A repeat offence.',
        'penalty' => 'What paying it takes, e.g. "Make chai for everyone".',
        'remarks' => 'Anything else the officer notes.',
    ];

    public function schema(JsonSchema $schema): array
    {
        return [
            'recipient_ids' => $this->recipients($schema),
            ...RuleSchema::from($schema, IssueCitation::rules(), self::FIELDS),
        ];
    }

    public function handle(Request $request, IssueCitation $action): ResponseFactory
    {
        $citations = $action(Arr::only($request->all(), ['recipient_ids', ...array_keys(IssueCitation::rules())]), $this->actor($request));

        return Response::structured(['citations' => $citations->map(fn (Citation $citation) => app(CitationResource::class)($citation->load(['issuer', 'recipient'])))->values()->all()]);
    }
}
