<?php

namespace App\MiniApps\History\Mcp;

use App\MiniApps\History\Actions\AddComment;
use App\MiniApps\History\Models\EventComment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;

#[Name('history_comment')]
#[Description('Comment on a moment, as the member. Whoever added the moment and everyone who commented before is told.')]
class HistoryComment extends HistoryTool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'moment' => $schema->integer()->description('The moment\'s id.')->required(),
            'body' => $schema->string()->max(EventComment::MAX_LENGTH)->description('The comment, as plain text.')->required(),
        ];
    }

    public function handle(Request $request, AddComment $action): ResponseFactory
    {
        $viewer = $this->actor($request);
        $event = $this->moment($request->get('moment'));
        $comment = $action($event, ['body' => $request->get('body')], $viewer);

        return Response::structured(['id' => $comment->id, 'moment' => $event->id, 'body' => $comment->body]);
    }
}
