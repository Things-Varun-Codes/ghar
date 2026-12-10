<?php

namespace App\MiniApps\Corner\Actions;

use App\MiniApps\Corner\Models\CornerList;
use App\Shell\Models\User;
use App\Shell\Support\PersonalOrder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** The order one person sees the lists in; nobody else's changes. */
class ReorderLists
{
    /** @param  array<string, mixed>  $input */
    public function __invoke(array $input, User $actor): void
    {
        Gate::forUser($actor)->authorize('reorder', CornerList::class);

        $validated = Validator::make($input, [
            'ids' => ['required', 'array', 'max:1000'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ])->validate();

        PersonalOrder::save(CornerList::query(), $actor, CornerList::ORDER_SCOPE, array_map(intval(...), $validated['ids']));
    }
}
