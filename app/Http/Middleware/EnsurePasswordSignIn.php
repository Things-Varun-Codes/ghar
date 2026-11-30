<?php

namespace App\Http\Middleware;

use App\Shell\Support\Sso\Sso;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * With single sign-on as the only way in, everything that reads, checks or changes a password
 * answers 404. It wraps every Fortify route, so one turned on later is closed too; only the
 * sign-in page and signing out stay.
 */
class EnsurePasswordSignIn
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(Sso::only() && ! $request->routeIs('login', 'logout'), 404);

        return $next($request);
    }
}
