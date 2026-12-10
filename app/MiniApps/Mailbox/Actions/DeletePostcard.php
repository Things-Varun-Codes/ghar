<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\Postcard;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;

class DeletePostcard
{
    public function __invoke(Postcard $postcard, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $postcard);

        $postcard->delete();
    }
}
