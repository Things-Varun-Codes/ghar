<?php

namespace App\MiniApps\Corner\Actions;

use App\MiniApps\Corner\Models\Item;
use App\MiniApps\Corner\Support\ItemDetails;
use App\MiniApps\Corner\Support\ItemRules;
use App\Shell\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UpdateItem
{
    public function __construct(
        private readonly ItemDetails $details,
    ) {}

    /** @param  array<string, mixed>  $input */
    public function __invoke(Item $item, array $input, User $actor): Item
    {
        Gate::forUser($actor)->authorize('update', $item);
        $data = ItemRules::validate($input);

        $attributes = $this->details->for($data, $item);

        try {
            DB::transaction(fn () => $item->update($attributes));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['url' => ItemDetails::DUPLICATE_LINK]);
        }

        return $item;
    }
}
