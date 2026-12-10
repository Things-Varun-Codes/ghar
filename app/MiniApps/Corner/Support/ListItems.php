<?php

namespace App\MiniApps\Corner\Support;

use App\MiniApps\Corner\Models\CornerList;
use App\MiniApps\Corner\Models\Item;
use App\Shell\Models\User;
use App\Shell\Support\CursorList;
use Illuminate\Database\Eloquent\Builder;

/** A list's items as one viewer sees them: the list page and an assistant read the same. */
final class ListItems
{
    public const SEARCH_COLUMNS = ['title', 'notes', 'author', 'site_name'];

    public const SORTS = [
        'recent' => [['added_at', 'desc'], ['id', 'desc']],
        'title' => [['title', 'asc'], ['id', 'asc']],
    ];

    /** @return Builder<Item> */
    public static function query(CornerList $list, User $viewer): Builder
    {
        $items = $list->items()->getQuery()->with(['addedBy', 'doneBy', 'markers']);

        // On a per-person list "done" means done by the viewer: their own mark is the status the
        // filter and the counts read.
        if ($list->done_per_person) {
            $items->select('corner_items.*')
                ->leftJoin('corner_item_marks as mine', fn ($join) => $join
                    ->on('mine.item_id', '=', 'corner_items.id')
                    ->where('mine.user_id', '=', $viewer->id));
        }

        return $items;
    }

    public static function statusColumn(CornerList $list): string
    {
        return $list->done_per_person ? 'mine.done_at' : 'done_at';
    }

    /** @param  Builder<Item>  $query */
    public static function cursorList(CornerList $list, Builder $query, ?string $q): CursorList
    {
        return CursorList::make($query)
            ->searchable(self::SEARCH_COLUMNS, $q)
            ->status(self::statusColumn($list));
    }
}
