<?php

namespace App\MiniApps\Corner\Actions;

use App\MiniApps\Corner\Models\Item;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;

class DeleteItem
{
    public function __invoke(Item $item, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $item);

        $item->delete();
    }
}
