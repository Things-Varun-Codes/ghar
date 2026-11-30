<?php

namespace App\Shell\Controllers;

use App\Shell\Models\Invitation;
use App\Shell\Models\User;
use App\Shell\Services\Household;
use App\Shell\Support\FlashToast;
use App\Shell\Support\Sso\ProviderProfile;
use App\Shell\Support\Sso\Sso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as Identity;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Single sign-on is another way into an account that already exists, and the account's own
 * two-step sign-in still applies afterwards. It makes an account only for an invite, and only
 * when it is the one way in (Sso::only()), where two-step sign-in is the provider's too.
 */
class OidcController
{
    private const TRIP = 'oidc.trip';

    // Long enough to sign in at the provider; short enough that a trip left open in a session
    // that lasts weeks can't be finished later with somebody else's sign-in.
    private const TRIP_SECONDS = 600;

    /** Where accepting an invite leaves it for the trip to the provider. */
    public const INVITE = 'oidc.invite';

    private const FAILED = 'Single sign-on didn\'t work. Try again.';

    private const TAKEN = 'That sign-in already belongs to an account here.';

    public function redirect(Request $request): Response
    {
        abort_unless(Sso::enabled(), 404);

        return $this->toProvider($request, connecting: false, invite: Sso::only() ? $request->session()->pull(self::INVITE) : null);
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

    public function callback(Request $request, Household $household, ProviderProfile $profile): RedirectResponse
    {
        abort_unless(Sso::enabled(), 404);

        $trip = $request->session()->pull(self::TRIP);
        $state = $request->query('state');
        $fresh = is_array($trip) && $trip['at'] > time() - self::TRIP_SECONDS;
        // Only the trip that Connect or an invite started, carrying its own state, may bind.
        $mine = $fresh && is_string($trip['state']) && is_string($state) && hash_equals($trip['state'], $state);
        $connecting = $mine && $trip['connect'] && ! Sso::only();
        $invite = $mine && Sso::only() ? $trip['invite'] : null;
        $user = $request->user();

        // Signed in already: only a connect this session asked for changes anything.
        if ($user && ! $connecting && ! $invite) {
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

        if ($invite) {
            return $this->join($request, $invite, $identity, $owner, $issuer, $subject, $profile);
        }

        if ($user) {
            if ($owner && $owner->isNot($user)) {
                return $this->refuse($request, self::TAKEN);
            }

            $user->forceFill(['oidc_issuer' => $issuer, 'oidc_sub' => $subject])->save();
            $profile->sync($user, $identity);
            // Named, so a shared computer signed in at the provider as someone else shows.
            FlashToast::success(rtrim('Connected as '.$identity->getEmail()).'.');

            return redirect()->route('settings.security.show');
        }

        $user = $owner ?? $this->linkByEmail($household, $identity, $issuer, $subject);

        // One answer whether or not the address has an account here.
        if ($user === null || $user->isFormer()) {
            return $this->refuse($request, 'That sign-in isn\'t connected to an account here. '.(Sso::only()
                ? 'Ask whoever runs this home for an invite, or to check your email address.'
                : 'Sign in with your password, then connect it under Settings, Two-step sign-in.'));
        }

        if ($user->two_factor_confirmed_at !== null && ! Sso::only()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();
        // shortcut: someone stopped for their two-step code above keeps the profile they had; copy
        // it after the code too if that is missed.
        $profile->sync($user, $identity);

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
     * An invite accepted with single sign-on as the only way in: the account is made here, linked
     * to whoever the provider says came back.
     *
     * @param  array{token: string, name: string}  $invite
     */
    private function join(Request $request, array $invite, Identity $identity, ?User $owner, string $issuer, string $subject, ProviderProfile $profile): RedirectResponse
    {
        Auth::logout();

        // Someone else's provider session, open on a shared computer, isn't the invited person.
        if ($owner || User::where('email', strtolower((string) $identity->getEmail()))->exists()) {
            return $this->refuse($request, self::TAKEN);
        }

        $user = Invitation::accept($invite['token'], $invite['name'], Str::password(), $issuer, $subject);

        if (! $user instanceof User) {
            return $this->refuse($request, $user);
        }

        Auth::login($user);
        $request->session()->regenerate();
        // Reloaded: a user made in this request has no picture column to read yet.
        $profile->sync($user->refresh(), $identity);

        return redirect()->route('dashboard');
    }

    /**
     * Only when the install turns it on. Then the first sign-in links by email on the provider's
     * word that the address is verified, but never to an account that has another link, nor one
     * with two-step sign-in while Ghar still asks for it: those connect from Settings, behind
     * their password.
     */
    private function linkByEmail(Household $household, Identity $identity, string $issuer, string $subject): ?User
    {
        $email = $identity->getEmail();

        if (! Sso::linksByEmail()) {
            return null;
        }

        if (($identity->getRaw()['email_verified'] ?? null) !== true || ! is_string($email) || $email === '') {
            return null;
        }

        // ASCII only: Unicode case folding would match look-alike letters.
        $user = $household->query()->where('email', strtolower($email))->first();

        if ($user === null || $user->oidc_sub !== null || ($user->two_factor_secret !== null && ! Sso::only())) {
            return null;
        }

        $user->forceFill(['oidc_issuer' => $issuer, 'oidc_sub' => $subject])->save();

        return $user;
    }

    /** @param array{token: string, name: string}|null $invite */
    private function toProvider(Request $request, bool $connecting, ?array $invite = null): Response
    {
        try {
            $driver = Socialite::driver(Sso::DRIVER);

            // An invite asks the provider to sign the person in afresh, not reuse an open session.
            if ($invite && $driver instanceof AbstractProvider) {
                $driver->with(['prompt' => 'login']);
            }

            $redirect = $driver->redirect();
            $request->session()->put(self::TRIP, [
                'at' => time(),
                'state' => $request->session()->get('state'),
                'connect' => $connecting,
                'invite' => $invite,
            ]);

            // A full-page visit: an Inertia request can't follow a redirect to another origin.
            return Inertia::location($redirect);
        } catch (Throwable $e) {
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
