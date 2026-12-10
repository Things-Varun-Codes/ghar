<?php

namespace App\Shell\Controllers;

use App\Http\Middleware\AddSecurityHeaders;
use App\Shell\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Passport\Client;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * The page where a member approves an assistant (Passport's authorization view). It answers
 * with a plain form: approving redirects to the assistant's own site, which an Inertia visit
 * can't follow.
 */
class AuthorizeAssistantController
{
    /** @param  array{client: Client, user: User, request: Request, authToken: string}  $parameters */
    public static function show(array $parameters): SymfonyResponse
    {
        $request = $parameters['request'];
        $client = $parameters['client'];

        // Reached by an Inertia visit (right after signing in), the page would keep the sign-in
        // page's CSP, whose form-action blocks the way back to the assistant: load it whole.
        if ($request->header('X-Inertia')) {
            return Inertia::location($request->fullUrl());
        }

        // Already checked against the client's registered addresses by Passport.
        $redirect = (string) ($request->query('redirect_uri') ?: ($client->redirect_uris[0] ?? ''));
        $host = (string) parse_url($redirect, PHP_URL_HOST);

        // The approve and deny forms answer with a redirect to the assistant; the browser
        // checks that against form-action.
        $scheme = parse_url($redirect, PHP_URL_SCHEME);
        $port = parse_url($redirect, PHP_URL_PORT);
        if (is_string($scheme) && $host !== '') {
            $request->attributes->set(AddSecurityHeaders::FORM_ACTION_ORIGIN, "{$scheme}://{$host}".($port ? ":{$port}" : ''));
        }

        return Inertia::render('Shell/Pages/Auth/AuthorizeAssistant', [
            'client' => ['name' => $client->name, 'host' => $host],
            'form' => [
                'action' => route('passport.authorizations.approve'),
                'state' => (string) $request->query('state'),
                'client_id' => (string) $client->getKey(),
                'auth_token' => $parameters['authToken'],
                'csrf' => csrf_token(),
            ],
        ])->toResponse($request);
    }
}
