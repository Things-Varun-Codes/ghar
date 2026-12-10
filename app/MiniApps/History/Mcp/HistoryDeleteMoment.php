<?php

namespace App\MiniApps\History\Mcp;

use App\MiniApps\History\Actions\DeleteEvent;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('history_delete_moment')]
#[Description('Delete a moment, with its photos, videos, comments and reactions. Whoever added it or an admin may. Ask the member first.')]
#[IsDestructive]
class HistoryDeleteMoment extends HistoryTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['moment' => $schema->integer()->description('The moment\'s id.')->required()];
    }

    public function handle(Request $request, DeleteEvent $action): Response
    {
        $event = $this->moment($request->get('moment'));
        $action($event, $this->actor($request));

        return Response::text('Deleted the moment '.($event->title ?? 'from '.$event->occurred_on->format('j M Y')).'.');
    }
}
