<?php

namespace App\MiniApps\History\Mcp;

use App\Shell\Services\McpTools;

/** What an assistant can do in History, and which of the room's routes each tool stands for. */
final class Tools
{
    public static function register(McpTools $mcp): void
    {
        // shortcut: History's tools aren't written yet, so every route waits; replace these
        // skips with tools as the room moves onto actions.
        foreach ([
            'apps.our-history.calendar',
            'apps.our-history.events.comments.destroy',
            'apps.our-history.events.comments.store',
            'apps.our-history.events.destroy',
            'apps.our-history.events.reactions.destroy',
            'apps.our-history.events.reactions.update',
            'apps.our-history.events.store',
            'apps.our-history.events.update',
            'apps.our-history.gallery',
            'apps.our-history.map',
            'apps.our-history.media.destroy',
            'apps.our-history.media.store',
            'apps.our-history.timeline',
        ] as $route) {
            $mcp->skip($route, 'not yet: History\'s tools come next');
        }
    }
}
