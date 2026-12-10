<?php

namespace App\MiniApps\History\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('history_moment')]
#[Description('One moment, whole: its story, place, photos and videos (with links that last about an hour), reactions, comments and what was changed by whom.')]
#[IsReadOnly]
class HistoryMoment extends HistoryTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['moment' => $schema->integer()->description('The moment\'s id.')->required()];
    }

    public function handle(Request $request): ResponseFactory
    {
        return Response::structured($this->present($this->moment($request->get('moment')), $this->actor($request)));
    }
}
