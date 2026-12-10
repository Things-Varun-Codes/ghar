<?php

namespace App\MiniApps\Corner\Support;

use App\MiniApps\Corner\Models\CornerList;
use App\MiniApps\Corner\Models\Item;
use App\Shell\Services\Bin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class CornerBin
{
    public static function register(Bin $bin): void
    {
        $bin->register(
            'shelf.list',
            'Shelf list',
            CornerList::class,
            fn (CornerList $list): string => $list->name,
            restore: function (CornerList $list): void {
                Item::onlyTrashed()->where('list_id', $list->id)->where('deleted_at', $list->deleted_at)->restore();
                $list->restore();
            },
        );

        $bin->register(
            'shelf.item',
            'Shelf item',
            Item::class,
            fn (Item $item): string => "{$item->title}, in {$item->list->name}",
            // An item whose list is in the bin comes back with its list.
            scope: fn (Builder $query) => $query->whereHas('list')->with('list'),
            restore: function (Item $item): void {
                try {
                    $item->restore();
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages(['restore' => 'That link is on the list again. Delete the newer one first.']);
                }
            },
        );
    }
}
