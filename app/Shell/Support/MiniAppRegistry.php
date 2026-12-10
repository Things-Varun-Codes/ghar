<?php

namespace App\Shell\Support;

use App\Shell\Models\User;
use App\Shell\Services\Rooms;
use Illuminate\Support\Arr;

class MiniAppRegistry
{
    /**
     * The rooms that are on and that this viewer may enter.
     *
     * @return list<array<string, mixed>>
     */
    public static function visibleFor(?User $user): array
    {
        return array_map(
            fn (array $app): array => Arr::except($app, 'provider'),
            app(Rooms::class)->enterableBy($user),
        );
    }
}
