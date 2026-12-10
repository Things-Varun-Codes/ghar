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
        return (is_string($slug) ? CornerList::query()->where('slug', $slug)->first() : null)
            ?? throw ValidationException::withMessages(['list' => 'There is no list with that slug: shelf_lists names them.']);
    }

    protected function item(mixed $id): Item
    {
        $id = filter_var($id, FILTER_VALIDATE_INT);

        return ($id === false ? null : Item::query()->with('list')->find($id))
            ?? throw ValidationException::withMessages(['item' => 'There is no item with that id.']);
    }

    /** @return array<string, mixed> */
    protected function present(Item $item, User $viewer): array
    {
        return ['list' => $item->list->slug] + app(ItemResource::class)($item, $viewer);
    }
}
