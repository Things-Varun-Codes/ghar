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
        // An assistant can't send a file: it gives the member a link to add them on the page.
        $mcp->register($room, HistoryUploadLink::class, 'apps.our-history.media.store');
    }
}
