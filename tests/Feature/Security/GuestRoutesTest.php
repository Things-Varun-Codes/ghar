<?php

namespace Tests\Feature\Security;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class GuestRoutesTest extends TestCase
{
    /**
     * SECURITY.md says what answers without an account. A package can register a route of its
     * own (resend-laravel adds an unsigned webhook endpoint unless told not to), and this is
     * where it shows up.
     */
    public function test_only_the_documented_routes_answer_without_an_account(): void
    {
        $open = collect(Route::getRoutes()->getRoutes())
            ->reject(fn (RoutingRoute $route) => collect($route->gatherMiddleware())->contains(
                fn (mixed $middleware) => $middleware === 'auth' || (is_string($middleware) && str_starts_with($middleware, 'auth:'))
            ))
            ->flatMap(fn (RoutingRoute $route) => array_map(
                fn (string $method) => $method.' '.$route->uri(),
                array_diff($route->methods(), ['HEAD']),
            ))
            ->sort()
            ->values()
            ->all();

        $this->assertSame([
            // Assistants (MCP_ENABLED, on in tests): /mcp itself wants a token (POST, auth:api);
            // GET and DELETE only answer 405. The rest is how an assistant gets one: discovery,
            // registration against MCP_REDIRECT_DOMAINS, the code exchange, and the approval
            // page, which sends a guest to sign in.
            'DELETE mcp',
            'GET .well-known/oauth-authorization-server',
            'GET .well-known/oauth-authorization-server/{path}',
            'GET .well-known/oauth-protected-resource',
            'GET .well-known/oauth-protected-resource/{path}',
            'GET /',
            // Single sign-on: 404 unless configured. The callback acts only on a response the
            // provider signed for a trip this browser's session started.
            'GET auth/oidc/callback',
            'GET auth/oidc/redirect',
            'GET forgot-password',
            'GET healthz',
            'GET invitations/{token}',
            'GET login',
            'GET manifest.webmanifest',
            'GET mcp',
            'GET oauth/authorize',
            'GET reset-password/{token}',
            // Laravel's routes for the local media disk. Both refuse a URL that isn't signed.
            'GET storage/{path}',
            // The code page after a correct password; it needs that password's session.
            'GET two-factor-challenge',
            'GET up',
            'POST forgot-password',
            'POST invitations/{token}/accept',
            'POST login',
            'POST oauth/register',
            'POST oauth/token',
            'POST reset-password',
            'POST two-factor-challenge',
            'PUT storage/{path}',
        ], $open);
    }
}
