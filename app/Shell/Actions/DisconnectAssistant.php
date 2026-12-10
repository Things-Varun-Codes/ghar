<?php

namespace App\Shell\Actions;

use App\Shell\Models\User;
use Laravel\Passport\Passport;

/** Ends an assistant's access for a member: one client's, or with no client every one of them. */
class DisconnectAssistant
{
    public function __invoke(User $user, ?string $clientId = null): void
    {
        $tokens = Passport::token()->newQuery()
            ->where('user_id', $user->id)
            ->when($clientId !== null, fn ($query) => $query->where('client_id', $clientId));

        // The refresh tokens first: they hang off the access tokens' ids.
        Passport::refreshToken()->newQuery()
            ->whereIn('access_token_id', (clone $tokens)->select('id'))
            ->update(['revoked' => true]);

        $tokens->update(['revoked' => true]);

        // A code handed out just before is still good for its ten minutes: void it too.
        Passport::authCode()->newQuery()
            ->where('user_id', $user->id)
            ->when($clientId !== null, fn ($query) => $query->where('client_id', $clientId))
            ->update(['revoked' => true]);
    }
}
