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

    /** Password sign-in is off, and Ghar's own two-step sign-in with it: both are the provider's. */
    public static function only(): bool
    {
        return self::enabled() && config('services.'.self::DRIVER.'.only');
    }

    /** With no password to sign in with and press Connect, a first sign-in has to link by email. */
    public static function linksByEmail(): bool
    {
        return self::only() || config('services.'.self::DRIVER.'.link_by_email');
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
