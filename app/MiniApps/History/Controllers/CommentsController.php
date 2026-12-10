<?php

namespace App\MiniApps\History\Controllers;

use App\MiniApps\History\Actions\AddComment;
use App\MiniApps\History\Actions\DeleteComment;
use App\MiniApps\History\Models\Event;
use App\MiniApps\History\Models\EventComment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Both answer back(), like ReactionsController. The route's scoped binding resolves a
 * comment only through its own moment.
 */
class CommentsController
{
    public function store(Event $event, Request $request, AddComment $action): RedirectResponse
    {
        $action($event, $request->all(), $request->user());

        return back();
    }

    public function destroy(Event $event, EventComment $comment, Request $request, DeleteComment $action): RedirectResponse
    {
        $action($comment, $request->user());

        return back();
    }
}
