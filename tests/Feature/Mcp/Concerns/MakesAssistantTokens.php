<?php

namespace Tests\Feature\Mcp\Concerns;

use App\Shell\Models\User;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;

trait MakesAssistantTokens
{
    /** @var array{0: string, 1: string}|null */
    private static ?array $passportKeys = null;

    /** Keys of the test's own, so nothing needs storage/oauth-*.key (CI has none). */
    protected function setUpPassportKeys(): void
    {
        if (self::$passportKeys === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048]);
            openssl_pkey_export($key, $private);
            self::$passportKeys = [$private, openssl_pkey_get_details($key)['key']];
        }

        config(['passport.private_key' => self::$passportKeys[0], 'passport.public_key' => self::$passportKeys[1]]);
    }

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
