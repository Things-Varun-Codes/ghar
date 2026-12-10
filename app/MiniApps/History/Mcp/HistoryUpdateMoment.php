<?php

namespace App\MiniApps\History\Mcp;

use App\MiniApps\History\Actions\UpdateEvent;
use App\Shell\Mcp\RuleSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('history_update_moment')]
#[Description('Change a moment. Only what you send changes; send null to clear a field. Whoever added it or an admin may.')]
#[IsIdempotent]
class HistoryUpdateMoment extends HistoryTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'moment' => $schema->integer()->description('The moment\'s id.')->required(),
            ...RuleSchema::from($schema, HistoryAddMoment::rules(), self::FIELDS, partial: true),
        ];
    }

    public function handle(Request $request, UpdateEvent $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $event = $this->moment($request->get('moment'));
        $action($event, Arr::only($request->all(), array_keys(HistoryAddMoment::rules())), $viewer);

        return Response::structured($this->present($this->moment($event->id), $viewer));
    }
}
