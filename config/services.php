<?php

return [
    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    // Place search. Point it at your own Photon to keep searches in-house.
    'photon' => [
        // Empty counts as unset: compose passes an empty string through.
        'url' => env('PHOTON_URL') ?: 'https://photon.komoot.io',
    ],

    // The map's tiles, fetched by the server. Any host laid out like OpenFreeMap works.
    'map' => [
        // Empty counts as unset: compose passes an empty string through.
        'url' => env('MAP_TILES_URL') ?: 'https://tiles.openfreemap.org',
    ],

    // No 'fake' default on purpose: unset in production, the feature that needs it stays off.
    'image_ai' => [
        'provider' => env('IMAGE_AI_PROVIDER'),
        'url' => env('IMAGE_AI_URL'),
        'key' => env('IMAGE_AI_KEY'),
        'model' => env('IMAGE_AI_MODEL'),
        'size' => env('IMAGE_AI_SIZE'),
        'disk' => (require __DIR__.'/shell.php')['media_disk'],
    ],

    // Single sign-on through the household's own OpenID Connect provider. Off until the issuer,
    // client id and secret are all set. The package looks for this block under this name.
    'openidconnect' => [
        // Empty counts as unset: compose passes an empty string through.
        'base_url' => env('OIDC_ISSUER') ?: null,
        // The ID token must name exactly this issuer, whatever the discovery document says.
        'issuer' => env('OIDC_ISSUER') ?: null,
        'client_id' => env('OIDC_CLIENT_ID') ?: null,
        'client_secret' => env('OIDC_CLIENT_SECRET') ?: null,
        // From APP_URL, not the request's Host header: it is the address registered at the provider.
        'redirect' => rtrim((string) env('APP_URL'), '/').'/auth/oidc/callback',
        'label' => env('OIDC_LABEL') ?: 'Sign in with single sign-on',
        // Off by default, as in most apps that offer it: on, the provider's word that an email
        // is verified is enough to enter the account with that address.
        'link_by_email' => filter_var(env('OIDC_LINK_BY_EMAIL'), FILTER_VALIDATE_BOOLEAN),
        // Password sign-in off: the provider is the only way in. Read through Sso::only(), which
        // also needs the three settings above, so a half-configured install keeps its passwords.
        'only' => filter_var(env('OIDC_ONLY'), FILTER_VALIDATE_BOOLEAN),
        // Only what is used: the subject, the email for linking, and the name, birthday and
        // picture copied onto the account.
        'scopes' => ['openid', 'email', 'profile'],
        // The client secret and the code are never sent on to wherever a redirect points.
        'guzzle' => ['allow_redirects' => false],
        // A provider that is down fails fast, and the person signs in with their password.
        'http_connect_timeout' => 3,
        'http_timeout' => 5,
        // Seconds a provider's clock may run ahead of or behind this one.
        'clock_skew' => 60,
    ],

    // Read at request time and handed to the page, so one prebuilt image serves any install.
    'sentry_browser' => [
        'dsn' => env('SENTRY_BROWSER_DSN'),
    ],
];
