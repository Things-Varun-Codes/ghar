<?php

namespace App\MiniApps\History\Mcp;

use App\MiniApps\History\Actions\DeleteComment;
use App\MiniApps\History\Models\EventComment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('history_delete_comment')]
#[Description('Delete a comment from a moment. Whoever wrote it or an admin may. Ask the member first.')]
#[IsDestructive]
class HistoryDeleteComment extends HistoryTool
{
    public function schema(JsonSchema $schema): array
    {
        return ['comment' => $schema->integer()->description('The comment\'s id, from history_moment.')->required()];
    }

    public function handle(Request $request, DeleteComment $action): Response
    {
        $id = filter_var($request->get('comment'), FILTER_VALIDATE_INT);
        $comment = ($id === false ? null : EventComment::query()->find($id))
            ?? throw ValidationException::withMessages(['comment' => 'There is no comment with that id.']);

        $action($comment, $this->actor($request));

        return Response::text('Deleted the comment.');
    }
}
