<?php

namespace App\MiniApps\Corner\Mcp;

use App\MiniApps\Corner\Providers\CornerServiceProvider;
use App\Shell\Services\McpTools;

/** What an assistant can do on the Shelf, and which of the room's routes each tool stands for. */
final class Tools
{
    public static function register(McpTools $mcp): void
    {
        $room = CornerServiceProvider::SLUG;

        $mcp->register($room, ShelfLists::class, 'apps.our-shelf.landing');
        $mcp->register($room, ShelfListItems::class, 'apps.our-shelf.lists.show');
        $mcp->register($room, ShelfItem::class, 'apps.our-shelf.items.show');
        $mcp->register($room, ShelfCreateList::class, 'apps.our-shelf.lists.store');
        $mcp->register($room, ShelfUpdateList::class, 'apps.our-shelf.lists.update');
        $mcp->register($room, ShelfDeleteList::class, 'apps.our-shelf.lists.destroy');
        $mcp->register($room, ShelfAddItem::class, 'apps.our-shelf.items.store');
        $mcp->register($room, ShelfUpdateItem::class, 'apps.our-shelf.items.update');
        $mcp->register($room, ShelfMarkDone::class, 'apps.our-shelf.items.toggleDone');
        $mcp->register($room, ShelfDeleteItem::class, 'apps.our-shelf.items.destroy');

        $mcp->skip('apps.our-shelf.lists.order', 'the order lists show in, for one person\'s screen');
        $mcp->skip('apps.our-shelf.items.picture', 'the picture\'s bytes; items carry picture_url');
        $mcp->skip('apps.our-shelf.link.preview', 'adding an item looks the link up itself');
        $mcp->skip('apps.our-shelf.picture.preview', 'adding an item looks the picture up itself');
    }
}
