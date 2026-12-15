<?php

namespace App\MiniApps\Corner\Controllers;

use App\MiniApps\Corner\Actions\AddItem;
use App\MiniApps\Corner\Actions\DeleteItem;
use App\MiniApps\Corner\Actions\ToggleListItemDone;
use App\MiniApps\Corner\Actions\UpdateItem;
use App\MiniApps\Corner\Http\Resources\ItemResource;
use App\MiniApps\Corner\Http\Resources\ListResource;
use App\MiniApps\Corner\Models\CornerList;
use App\MiniApps\Corner\Models\Item;
use App\MiniApps\Corner\Support\CornerLinks;
use App\MiniApps\Corner\Support\ListItems;
use App\Shell\Services\LinkableEntities;
use App\Shell\Support\FlashToast;
use App\Shell\Support\ListPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ItemsController
{
    /** About three screens on a phone: drawing fifty cards at once took it over a second. */
    private const PER_PAGE = 20;

    public function index(Request $request, string $list): Response
    {
        $model = CornerList::query()->where('slug', $list)->first();

        if ($model === null) {
            return Inertia::render('MiniApps/Corner/Pages/EntityNotFound', ['kind' => 'list']);
        }

        $page = ListPage::make($request, ListItems::query($model, $request->user()), ListItems::SORTS)
            ->status(ListItems::statusColumn($model))
            ->searchable(ListItems::SEARCH_COLUMNS);

        return Inertia::render('MiniApps/Corner/Pages/List', [
            // A closure, so loading more items (`only: ['items']`) doesn't recount the list.
            'list' => fn () => $this->listPayload($request, $model),
            ...$page->props('items', self::PER_PAGE, fn (Item $i) => app(ItemResource::class)($i->setRelation('list', $model), $request->user())),
            'sorts' => $page->sortKeys(),
        ]);
    }

    /**
     * Old links from History and notifications carry the id an item had before lists were
     * customisable; they still land on the item.
     */
    public function show(Request $request, string $list, string $item, LinkableEntities $linkable): Response
    {
        $model = CornerList::query()->where('slug', $list)->first();
        $found = null;

        if ($model !== null && ctype_digit($item)) {
            $found = $model->items()->whereKey((int) $item)->first()
                ?? $model->items()->where('legacy_id', (int) $item)->first();
        }

        if ($model === null || $found === null) {
            return Inertia::render('MiniApps/Corner/Pages/EntityNotFound', [
                'kind' => $model === null ? 'list' : 'item',
            ]);
        }

        $found->setRelation('list', $model);

        return Inertia::render('MiniApps/Corner/Pages/Item', [
            'list' => fn () => $this->listPayload($request, $model),
            'item' => app(ItemResource::class)($found, $request->user()),
            'mentioned_in' => CornerLinks::mentionsOf($found, $linkable),
        ]);
    }

    public function store(Request $request, CornerList $list, AddItem $action): RedirectResponse
    {
        $action($list, $request->all(), $request->user());

        FlashToast::success("Added to {$list->name}.");

        // No query string: a new item must show even if a search or filter was active.
        return redirect()->route('apps.our-shelf.lists.show', $list->slug);
    }

    public function update(Request $request, Item $item, UpdateItem $action): RedirectResponse
    {
        $action($item, $request->all(), $request->user());

        return redirect()->back();
    }

    public function toggleDone(Request $request, Item $item, ToggleListItemDone $action): RedirectResponse
    {
        $action($item, $request->user());

        return redirect()->back();
    }

    public function destroy(Request $request, Item $item, DeleteItem $action): RedirectResponse
    {
        $action($item, $request->user());

        return redirect()->back();
    }

    /** @return array<string, mixed> */
    private function listPayload(Request $request, CornerList $list): array
    {
        $viewer = $request->user();
        $itemsByOthers = $list->itemsAddedByOthersThan($viewer);

        return app(ListResource::class)($list, $viewer, $itemsByOthers);
    }
}
