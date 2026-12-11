<?php

namespace App\MiniApps\Corner\Actions;

use App\MiniApps\Corner\Models\CornerList;
use App\Shell\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Deletes a list and everything in it. */
class DeleteList
{
    public function __invoke(CornerList $list, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $list);

        // Its items go to the bin with it, at the same moment, so restoring the list brings
        // back exactly these and not items deleted on their own before.
        DB::transaction(function () use ($list): void {
            $list->delete();
            $list->items()->update(['deleted_at' => $list->deleted_at]);
        });
    }
}
