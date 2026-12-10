<?php

namespace Tests\Feature\Mcp\Concerns;

use App\Shell\Models\User;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;

trait MakesAssistantTokens
{
    /** An access token as if the member had approved $client (Claude by default). */
    protected function tokenFor(User $user, ?Client $client = null): Token
    {
        $client ??= Client::query()->forceCreate([
            'name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
            'grant_types' => ['authorization_code', 'refresh_token'], 'revoked' => false,
        ]);

        return Passport::token()->forceCreate([
            'id' => bin2hex(random_bytes(20)), 'user_id' => $user->id, 'client_id' => $client->id,
            'scopes' => ['mcp:use'], 'revoked' => false, 'expires_at' => now()->addDay(),
        ]);
    }
}
