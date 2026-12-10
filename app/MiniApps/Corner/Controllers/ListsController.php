<?php

namespace App\MiniApps\Corner\Controllers;

use App\MiniApps\Corner\Actions\CreateList;
use App\MiniApps\Corner\Actions\DeleteList;
use App\MiniApps\Corner\Actions\ReorderLists;
use App\MiniApps\Corner\Actions\UpdateList;
use App\MiniApps\Corner\Models\CornerList;
use App\Shell\Support\FlashToast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ListsController
{
    public function store(Request $request, CreateList $action): RedirectResponse
    {
        $list = $action($request->all(), $request->user());

        FlashToast::success("Made {$list->name}.");

        return redirect()->route('apps.our-shelf.lists.show', $list->slug);
    }

    public function update(Request $request, CornerList $list, UpdateList $action): RedirectResponse
    {
        $action($list, $request->all(), $request->user());

        FlashToast::success('Saved.');

        return redirect()->back();
    }

    public function order(Request $request, ReorderLists $action): RedirectResponse
    {
        $action($request->all(), $request->user());

        return redirect()->back();
    }

    public function destroy(Request $request, CornerList $list, DeleteList $action): RedirectResponse
    {
        $action($list, $request->user());

        FlashToast::success("Deleted {$list->name}.");

        return redirect()->route('apps.our-shelf.landing');
    }
}
