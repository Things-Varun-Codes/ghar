<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Runs before Passport's GET /oauth/authorize (the page where a member connects an assistant). */
class GuardAssistantAuthorize
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || ! $request->routeIs('passport.authorizations.authorize')) {
            return $next($request);
        }

        // Reached by an Inertia visit (right after signing in), the consent page would keep the
        // sign-in page's CSP, and an already-approved assistant's redirect can't be followed by
        // an XHR at all: load the page whole.
        if ($request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        // PKCE with S256 only: "plain" sends the verifier in the clear.
        abort_if($request->query('code_challenge_method') !== 'S256', 400, 'This assistant must use PKCE with S256.');

        // prompt=login would sign the member out on a GET any site can link to.
        $prompt = array_diff(explode(' ', (string) $request->query('prompt')), ['login', '']);
        $prompt === [] ? $request->query->remove('prompt') : $request->query->set('prompt', implode(' ', $prompt));

        return $next($request);
    }
}
