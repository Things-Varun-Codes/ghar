<?php

namespace App\MiniApps\History\Support;

use App\MiniApps\History\Actions\RestoreEvent;
use App\MiniApps\History\Models\Event;
use App\MiniApps\History\Models\EventComment;
use App\Shell\Services\Bin;
use App\Shell\Services\Household;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class HistoryBin
{
    public static function register(Bin $bin): void
    {
        $bin->register(
            'history.moment',
            'Moment',
            Event::class,
            fn (Event $event): string => $event->title,
            restore: fn (Event $event) => app(RestoreEvent::class)($event),
        );

        $bin->register(
            'history.comment',
            'Comment',
            EventComment::class,
            fn (EventComment $comment): string => app(Household::class)->shortName($comment->author)
                .' on “'.$comment->event->title.'”: '.Str::limit($comment->body, 80),
            // A comment on a moment in the bin waits for the moment.
            scope: fn (Builder $query) => $query->whereHas('event')->with(['event', 'author']),
        );
    }
}
