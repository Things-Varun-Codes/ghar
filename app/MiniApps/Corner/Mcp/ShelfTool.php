<?php

namespace App\MiniApps\Corner\Mcp;

use App\MiniApps\Corner\Http\Resources\ItemResource;
use App\MiniApps\Corner\Models\CornerList;
use App\MiniApps\Corner\Models\Item;
use App\Shell\Mcp\RoomTool;
use App\Shell\Models\User;
use Illuminate\Validation\ValidationException;

abstract class ShelfTool extends RoomTool
{
    protected function list(mixed $slug): CornerList
    {
        return CornerList::query()->where('slug', (string) $slug)->first()
            ?? throw ValidationException::withMessages(['list' => 'There is no list with that slug: shelf_lists names them.']);
    }

    protected function item(mixed $id): Item
    {
        return Item::query()->with('list')->find((int) $id)
            ?? throw ValidationException::withMessages(['item' => 'There is no item with that id.']);
    }

    /** @return array<string, mixed> */
    protected function present(Item $item, User $viewer): array
    {
        return ['list' => $item->list->slug] + app(ItemResource::class)($item, $viewer);
    }
}
