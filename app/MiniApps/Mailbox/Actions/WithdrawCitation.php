<?php

namespace App\MiniApps\Mailbox\Actions;

use App\MiniApps\Mailbox\Models\Citation;
use App\Shell\Models\User;
use Illuminate\Support\Facades\Gate;

class WithdrawCitation
{
    public function __invoke(Citation $citation, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $citation);

        $citation->delete();
    }
}
