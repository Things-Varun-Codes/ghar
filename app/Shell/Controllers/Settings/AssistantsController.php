<?php

namespace App\Shell\Controllers\Settings;

use App\Shell\Actions\DisconnectAssistant;
use App\Shell\Support\FlashToast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Passport\Passport;

/** The assistants a member has connected (MCP), and the address to connect one. */
class AssistantsController
{
    public function show(Request $request): Response
    {
        // A token row lives on after it expires; one whose refresh token could still renew it
        // is a live connection.
        $connections = Passport::token()->newQuery()
            ->with('client')
            ->where('user_id', $request->user()->id)
            ->where('revoked', false)
            ->where('expires_at', '>', now()->sub(Passport::refreshTokensExpireIn()))
            ->latest()
            ->get()
            ->unique('client_id')
            ->map(fn ($token): array => [
                'id' => (string) $token->client_id,
                'name' => (string) ($token->client->name ?? 'An assistant'),
                'connected_at' => $token->created_at?->toIso8601String(),
            ])
            ->values();

        return Inertia::render('Shell/Pages/Settings/Assistants', [
            'enabled' => (bool) config('mcp.enabled'),
            'address' => url('/mcp'),
            'assistants' => $connections,
        ]);
    }

    public function destroy(Request $request, string $client, DisconnectAssistant $disconnect): RedirectResponse
    {
        $disconnect($request->user(), $client);

        FlashToast::success('Disconnected.');

        return redirect()->route('settings.assistants.show');
    }
}
