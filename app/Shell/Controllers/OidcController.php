<?php

namespace App\Shell\Controllers;

use App\Shell\Models\User;
use App\Shell\Services\Household;
use App\Shell\Support\FlashToast;
use App\Shell\Support\Sso\Sso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as Identity;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Single sign-on is another way into an account that already exists. It never creates one, and
 * the account's own two-step sign-in still applies afterwards.
 */
class OidcController
{
    private const TRIP = 'oidc.trip';

    // Long enough to sign in at the provider; short enough that a trip left open in a session
    // that lasts weeks can't be finished later with somebody else's sign-in.
    private const TRIP_SECONDS = 600;

    private const FAILED = 'Single sign-on didn\'t work. Try again, or sign in with your password.';

    public function redirect(Request $request): Response
    {
        abort_unless(Sso::enabled(), 404);

        return $this->toProvider($request, connecting: false);
    }

    /**
     * Connecting starts from a form post, so another site can't bind whichever provider session
     * is open in this browser to the account signed in here.
     */
    public function connect(Request $request): Response
    {
        abort_unless(Sso::enabled(), 404);

        return $this->toProvider($request, connecting: true);
    }

    public function callback(Request $request, Household $household): RedirectResponse
    {
        abort_unless(Sso::enabled(), 404);

        $trip = $request->session()->pull(self::TRIP);
        $state = $request->query('state');
        $fresh = is_array($trip) && $trip['at'] > time() - self::TRIP_SECONDS;
        // Only the trip Connect started, carrying its own state, may bind.
        $connecting = $fresh && is_string($trip['connect']) && is_string($state) && hash_equals($trip['connect'], $state);
        $user = $request->user();

        // Signed in already: only a connect this session asked for changes anything.
        if ($user && ! $connecting) {
            return redirect()->intended(config('fortify.home'));
        }

        if (! $fresh) {
            return $this->refuse($request, self::FAILED);
        }

        try {
            /** @var Identity $identity */
            $identity = Socialite::driver(Sso::DRIVER)->user();
        } catch (Throwable $e) {
            report($e);

            return $this->refuse($request, self::FAILED);
        }

        // The package refused the token unless it named this issuer.
        $issuer = config('services.'.Sso::DRIVER.'.issuer');
        $subject = $identity->getId();

        if (! is_string($subject) || $subject === '') {
            return $this->refuse($request, self::FAILED);
        }

        // Former members included: their link is never handed to someone else.
        $owner = User::query()->where('oidc_issuer', $issuer)->where('oidc_sub', $subject)->first();

        if ($user) {
            if ($owner && $owner->isNot($user)) {
                return $this->refuse($request, 'That sign-in is already connected to another account here.');
            }

            $user->forceFill(['oidc_issuer' => $issuer, 'oidc_sub' => $subject])->save();
            // Named, so a shared computer signed in at the provider as someone else shows.
            FlashToast::success(rtrim('Connected as '.$identity->getEmail()).'.');

            return redirect()->route('settings.security.show');
        }

        $user = $owner ?? $this->linkByEmail($household, $identity, $issuer, $subject);

        // One answer whether or not the address has an account here.
        if ($user === null || $user->isFormer()) {
            return $this->refuse($request, 'That sign-in isn\'t connected to an account here. Sign in with your password, then connect it under Settings, Two-step sign-in.');
        }

        if ($user->two_factor_confirmed_at !== null) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(config('fortify.home'));
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['oidc_issuer' => null, 'oidc_sub' => null])->save();
        // Whoever came in through the link is signed out with it.
        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $request->user()->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();
        FlashToast::success('Disconnected.');

        return back();
    }

    /**
     * Only when the install turns it on. Then the first sign-in links by email on the provider's
     * word that the address is verified, but never to an account that has two-step sign-in or
     * another link: those connect from Settings, behind their password.
     */
    private function linkByEmail(Household $household, Identity $identity, string $issuer, string $subject): ?User
    {
        $email = $identity->getEmail();

        if (! config('services.'.Sso::DRIVER.'.link_by_email')) {
            return null;
        }

        if (($identity->getRaw()['email_verified'] ?? null) !== true || ! is_string($email) || $email === '') {
            return null;
        }

        // ASCII only: Unicode case folding would match look-alike letters.
        $user = $household->query()->where('email', strtolower($email))->first();

        if ($user === null || $user->oidc_sub !== null || $user->two_factor_secret !== null) {
            return null;
        }

        $user->forceFill(['oidc_issuer' => $issuer, 'oidc_sub' => $subject])->save();

        return $user;
    }

    private function toProvider(Request $request, bool $connecting): Response
    {
        try {
            $redirect = Socialite::driver(Sso::DRIVER)->redirect();
            $request->session()->put(self::TRIP, [
                'at' => time(),
                'connect' => $connecting ? $request->session()->get('state') : null,
            ]);

            // A full-page visit: an Inertia request can't follow a redirect to another origin.
            return Inertia::location($redirect);
        } catch (Throwable $e) {
            // The provider is down or misconfigured: the password still signs in.
            report($e);

            return $this->refuse($request, self::FAILED);
        }
    }

    private function refuse(Request $request, string $message): RedirectResponse
    {
        if ($request->user()) {
            FlashToast::error($message);

            return redirect()->route('settings.security.show');
        }

        return redirect()->route('login')->withErrors(['sso' => $message]);
    }
}
