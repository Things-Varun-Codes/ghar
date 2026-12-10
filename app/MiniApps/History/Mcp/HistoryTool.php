<?php

namespace App\MiniApps\History\Mcp;

use App\MiniApps\History\Http\Resources\EventResource;
use App\MiniApps\History\Models\Event;
use App\MiniApps\History\Support\LinkedThings;
use App\Shell\Mcp\RoomTool;
use App\Shell\Models\User;
use Illuminate\Validation\ValidationException;

abstract class HistoryTool extends RoomTool
{
    /** What each of a moment's fields means, for adding and changing one. */
    protected const FIELDS = [
        'occurred_on' => 'The day it happened (YYYY-MM-DD).',
        'title' => 'A short name for it.',
        'body_html' => 'The story, as simple HTML: p, br, strong, em, h2, h3, ul, ol, li and a links.',
        'location_freetext' => 'Where it happened, in words, when it isn\'t a place on the map.',
        'location_name' => 'The name of a place on the map; send it with location_lat and location_lng.',
        'location_address' => 'That place\'s address.',
        'location_lat' => 'That place\'s latitude.',
        'location_lng' => 'That place\'s longitude.',
        'birthday_user_id' => 'Whose birthday it is, from whoami\'s household (or you); the date must fall on it.',
    ];

    protected function moment(mixed $id): Event
    {
        $id = filter_var($id, FILTER_VALIDATE_INT);

        return ($id === false ? null : Event::query()->forResource()->find($id))
            ?? throw ValidationException::withMessages(['moment' => 'There is no moment with that id: history_moments lists them.']);
    }

    /** @return array<string, mixed> */
    protected function present(Event $event, User $viewer): array
    {
        return app(EventResource::class)($event, $viewer, LinkedThings::forEvents([$event])[$event->id] ?? []);
    }
}
