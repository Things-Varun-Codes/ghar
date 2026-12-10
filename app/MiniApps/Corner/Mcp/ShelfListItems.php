<?php

namespace App\MiniApps\Corner\Mcp;

use App\MiniApps\Corner\Http\Resources\ItemResource;
use App\MiniApps\Corner\Http\Resources\ListResource;
use App\MiniApps\Corner\Models\Item;
use App\MiniApps\Corner\Support\ListItems;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('shelf_list_items')]
#[Description('The things in one Shelf list, newest first, 50 at a time. Search with q; pass next_cursor back as cursor for the next 50.')]
#[IsReadOnly]
class ShelfListItems extends ShelfTool
{
    private const PER_PAGE = 50;

    public function schema(JsonSchema $schema): array
    {
        return [
            'list' => $schema->string()->description('The list\'s slug, from shelf_lists.')->required(),
            'q' => $schema->string()->description('Words to find in a title, notes, author or site.'),
            'status' => $schema->string()->enum(['all', 'active', 'done'])->description('Done or not (on a per-person list, by you). Defaults to all.'),
            'cursor' => $schema->string()->description('next_cursor from the previous page.'),
        ];
    }

    public function handle(Request $request): ResponseFactory
    {
        $viewer = $this->actor($request);
        $list = $this->list($request->get('list'));
        $cursor = $request->get('cursor');

        CursorPaginator::currentCursorResolver(fn () => is_string($cursor) ? Cursor::fromEncoded($cursor) : null);

        $query = ListItems::query($list, $viewer);
        foreach (ListItems::SORTS['recent'] as [$column, $direction]) {
            $query->orderBy($column, $direction);
        }

        $status = $request->get('status');
        $page = ListItems::cursorList($list, $query, is_string($request->get('q')) ? $request->get('q') : null)
            ->paginate(in_array($status, ['active', 'done'], true) ? $status : 'all', self::PER_PAGE, fn (Item $item) => app(ItemResource::class)($item->setRelation('list', $list), $viewer));

        return Response::structured([
            'list' => app(ListResource::class)($list, $viewer, $list->itemsAddedByOthersThan($viewer)),
            'items' => $page['data'],
            'counts' => $page['counts'],
            'next_cursor' => $page['next_cursor'],
        ]);
    }
}
