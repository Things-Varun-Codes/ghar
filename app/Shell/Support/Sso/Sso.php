<?php

namespace App\Shell\Support\Sso;

use App\Shell\Models\User;

/** Single sign-on through the household's own OpenID Connect provider; off until configured. */
class Sso
{
    public const DRIVER = 'openidconnect';

    public static function enabled(): bool
    {
        $config = config('services.'.self::DRIVER);

        return filled($config['base_url']) && filled($config['client_id']) && filled($config['client_secret']);
    }

    /** A link made at an earlier provider doesn't count: nothing signs in through it now. */
    public static function connected(User $user): bool
    {
        return $user->oidc_sub !== null && $user->oidc_issuer === config('services.'.self::DRIVER.'.issuer');
    }

    public static function label(): ?string
    {
        return self::enabled() ? config('services.'.self::DRIVER.'.label') : null;
    }
}
