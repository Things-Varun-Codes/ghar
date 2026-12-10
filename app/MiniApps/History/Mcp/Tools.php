<?php

namespace App\MiniApps\History\Mcp;

use App\MiniApps\History\Providers\HistoryServiceProvider;
use App\Shell\Services\McpTools;

/** What an assistant can do in History, and which of the room's routes each tool stands for. */
final class Tools
{
    public static function register(McpTools $mcp): void
    {
        $room = HistoryServiceProvider::SLUG;

        // The timeline, gallery, calendar and map are views of the same moments.
        $mcp->register($room, HistoryMoments::class,
            'apps.our-history.timeline', 'apps.our-history.gallery', 'apps.our-history.calendar', 'apps.our-history.map');
        $mcp->register($room, HistoryMoment::class);
        $mcp->register($room, HistoryAddMoment::class, 'apps.our-history.events.store');
        $mcp->register($room, HistoryUpdateMoment::class, 'apps.our-history.events.update');
        $mcp->register($room, HistoryDeleteMoment::class, 'apps.our-history.events.destroy');
        $mcp->register($room, HistoryComment::class, 'apps.our-history.events.comments.store');
        $mcp->register($room, HistoryDeleteComment::class, 'apps.our-history.events.comments.destroy');
        $mcp->register($room, HistoryReact::class, 'apps.our-history.events.reactions.update', 'apps.our-history.events.reactions.destroy');
        $mcp->register($room, HistoryRemoveMedia::class, 'apps.our-history.media.destroy');

        $mcp->skip('apps.our-history.media.store', 'an assistant has no file to upload: photos and videos are added on the page');
    }
}
