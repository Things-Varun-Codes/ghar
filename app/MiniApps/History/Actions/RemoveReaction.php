<?php

namespace App\MiniApps\History\Actions;

use App\MiniApps\History\Models\Event;
use App\MiniApps\History\Models\EventReaction;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RemoveReaction
{
    public function __invoke(Event $event, string $reaction, User $actor): void
    {
        Gate::forUser($actor)->authorize('view', $event);
        Validator::make(['reaction' => $reaction], ['reaction' => ['required', Rule::in(EventReaction::keys())]])->validate();

        EventReaction::query()
            ->where('event_id', $event->id)
            ->where('user_id', $actor->id)
            ->where('reaction', $reaction)
            ->delete();
    }
}
