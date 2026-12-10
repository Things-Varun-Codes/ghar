<?php

namespace App\MiniApps\History\Actions;

use App\MiniApps\History\Models\EventComment;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;

class DeleteComment
{
    public function __invoke(EventComment $comment, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $comment);

        $comment->delete();
    }
}
