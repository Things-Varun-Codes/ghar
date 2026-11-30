<?php

namespace App\Shell\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Shell\Models\Invitation;
use App\Shell\Models\User;
use App\Shell\Support\Sso\Sso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class InvitationAcceptController
{
    use PasswordValidationRules;

    public function show(string $token): Response|RedirectResponse
    {
        $invitation = $this->findUsableInvitation($token);

        if (! $invitation) {
            return redirect()->route('login')->withErrors(['token' => Invitation::UNUSABLE]);
        }

        return Inertia::render('Shell/Pages/Auth/InviteAccept', [
            'email' => $invitation->email,
            'token' => $token,
            // Set when single sign-on is the only way in: no password is chosen.
            'sso' => Sso::only() ? Sso::label() : null,
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        if (! $this->findUsableInvitation($token)) {
            return redirect()->route('login')->withErrors(['token' => Invitation::UNUSABLE]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            ...(Sso::only() ? [] : ['password' => $this->passwordRules()]),
        ]);

        if (Sso::only()) {
            // The account is made when the provider answers, already linked, so a trip that is
            // abandoned leaves the invite unused instead of an account nobody can sign in to.
            Auth::logout();
            $request->session()->put(OidcController::INVITE, ['token' => $token, 'name' => $validated['name']]);

            return redirect()->route('oidc.redirect');
        }

        $user = Invitation::accept($token, $validated['name'], $validated['password']);

        if (! $user instanceof User) {
            return redirect()->route('login')->withErrors([$user === Invitation::UNUSABLE ? 'token' : 'email' => $user]);
        }

        Auth::login($user);

        return redirect()->route('dashboard');
    }

    private function findUsableInvitation(string $token): ?Invitation
    {
        return Invitation::pending()
            ->where('token_hash', hash('sha256', $token))
            ->first();
    }
}
