<?php

namespace App\MiniApps\Corner\Actions;

use App\MiniApps\Corner\Models\CornerList;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;

/** Deletes a list and everything in it. */
class DeleteList
{
    public function __invoke(CornerList $list, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $list);

        $list->delete();
    }
}
