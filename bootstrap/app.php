<?php

use App\Http\Middleware\AddRobotsHeader;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\CacheSignedMedia;
use App\Http\Middleware\GuardAssistantAuthorize;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Inertia\Inertia;
use League\OAuth2\Server\Exception\OAuthServerException;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Shell/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        // Prepended so it is outermost and also sees responses the framework's own middleware
        // (post size, maintenance mode) return without calling the router.
        $middleware->prepend(AddRobotsHeader::class);

        $middleware->append(CacheSignedMedia::class);

        // AddSecurityHeaders must come after HandleInertiaRequests, so the CSP nonce exists
        // before Vite renders tags.
        $middleware->web(append: [
            // A session ends when its account's password changes, so a new password (or a
            // reset) signs out every other device.
            AuthenticateSession::class,
            HandleInertiaRequests::class,
            AddSecurityHeaders::class,
            AddLinkHeadersForPreloadedAssets::class,
            GuardAssistantAuthorize::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Replaces the default expectsJson() check, so it has to be included here.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Authenticated non-JSON 403s and 404s render inside the shell rather than on
        // Laravel's bare error screen.
        $exceptions->respond(function (SymfonyResponse $response, Throwable $e, Request $request): SymfonyResponse {
            $status = $response->getStatusCode();

            if (
                in_array($status, [403, 404], true)
                && ! $request->expectsJson()
                && $request->user() !== null
            ) {
                return Inertia::render('Shell/Pages/Error', ['status' => $status])
                    ->toResponse($request)
                    ->setStatusCode($status);
            }

            return $response;
        });

        // A bad or revoked assistant token is the caller's problem, answered with a 401.
        $exceptions->dontReport(OAuthServerException::class);

        Integration::handles($exceptions);
    })->create();
