<?php

namespace Tests\Feature\Auth;

use App\Shell\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as Identity;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Tests\TestCase;

/**
 * Who a validated identity may sign in as. Socialite's fake stands in for the provider, so the
 * token checks themselves are OidcTokenValidationTest's.
 */
class OidcSignInTest extends TestCase
{
    use RefreshDatabase;

    private const ISSUER = 'https://id.example.test';

    private const NOT_CONNECTED = 'That sign-in isn\'t connected to an account here. Sign in with your password, then connect it under Settings, Two-step sign-in.';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openidconnect' => [
            ...config('services.openidconnect'),
            'base_url' => self::ISSUER,
            'issuer' => self::ISSUER,
            'link_by_email' => true,
            'client_id' => 'ghar',
            'client_secret' => 'secret',
            'label' => 'Sign in with Authentik',
        ]]);
    }

    /** The callback as it arrives within a sign-in this browser started. */
    private function arrive(): TestResponse
    {
        return $this->withSession(['oidc.trip' => ['at' => time(), 'state' => null, 'connect' => false, 'invite' => null]])->get(route('oidc.callback'));
    }

    /** @param array<string, mixed> $claims */
    private function identity(array $claims = []): void
    {
        $raw = [...['iss' => self::ISSUER, 'sub' => 'sub-1', 'email' => 'meera@example.test', 'email_verified' => true], ...$claims];

        Socialite::fake('openidconnect', (new Identity)->setRaw($raw)->map(['id' => $raw['sub'], 'email' => $raw['email']]));
    }

    private function linked(string $sub = 'sub-1'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['oidc_issuer' => self::ISSUER, 'oidc_sub' => $sub])->save();

        return $user;
    }

    public function test_it_is_off_until_configured(): void
    {
        config(['services.openidconnect.client_secret' => null]);

        $this->get(route('oidc.redirect'))->assertNotFound();
        $this->arrive()->assertNotFound();
        $this->get(route('login'))->assertInertia(fn (AssertableInertia $page) => $page->where('sso', null));
    }

    public function test_the_sign_in_page_offers_it_and_the_button_leaves_for_the_provider(): void
    {
        Socialite::fake('openidconnect');

        $this->get(route('login'))->assertInertia(fn (AssertableInertia $page) => $page->where('sso', 'Sign in with Authentik'));
        $this->get(route('oidc.redirect'))->assertRedirect('https://socialite.fake/openidconnect/authorize');
        // An Inertia visit can't follow a redirect to another origin, so it is told to leave.
        $this->get(route('oidc.redirect'), ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion()])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', 'https://socialite.fake/openidconnect/authorize');
    }

    public function test_an_unknown_identity_creates_no_account(): void
    {
        $this->identity(['email' => 'stranger@example.test']);

        $this->arrive()
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['sso' => self::NOT_CONNECTED]);

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_a_verified_email_links_the_account_and_signs_in(): void
    {
        $user = User::factory()->create(['email' => 'meera@example.test', 'last_login_at' => null]);
        $this->identity(['email' => 'Meera@Example.test']);

        $this->arrive()->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertSame([self::ISSUER, 'sub-1'], [$user->fresh()->oidc_issuer, $user->fresh()->oidc_sub]);
        $this->assertNotNull($user->fresh()->last_login_at);
        // The session outlives the sign-in request (AuthenticateSession checks the password hash).
        $this->get(route('settings.index'))->assertOk();
    }

    public function test_a_sign_in_left_waiting_too_long_is_refused(): void
    {
        $user = $this->linked();
        $this->identity();

        $this->withSession(['oidc.trip' => ['at' => time() - 601, 'state' => null, 'connect' => false, 'invite' => null]])->get(route('oidc.callback'))
            ->assertSessionHasErrors('sso');
        $this->assertGuest();

        // And one this browser never started.
        $this->get(route('oidc.callback'))->assertSessionHasErrors('sso');
        $this->assertGuest();

        $this->arrive();
        $this->assertAuthenticatedAs($user);
    }

    public function test_linking_by_email_is_off_unless_the_install_asks_for_it(): void
    {
        config(['services.openidconnect.link_by_email' => false]);
        $user = User::factory()->create(['email' => 'meera@example.test']);
        $this->identity();

        $this->arrive()->assertSessionHasErrors(['sso' => self::NOT_CONNECTED]);

        $this->assertGuest();
        $this->assertNull($user->fresh()->oidc_sub);
    }

    public function test_an_email_the_provider_has_not_verified_links_nothing(): void
    {
        $user = User::factory()->create(['email' => 'meera@example.test']);

        foreach ([false, 'true', 1, null] as $verified) {
            $this->identity(['email_verified' => $verified]);

            $this->arrive()->assertSessionHasErrors(['sso' => self::NOT_CONNECTED]);
        }

        $this->assertGuest();
        $this->assertNull($user->fresh()->oidc_sub);
    }

    public function test_a_linked_account_signs_in_whatever_its_email_is_now(): void
    {
        $user = $this->linked();
        $this->identity(['email' => 'someone-else@example.test', 'email_verified' => false]);

        $this->arrive()->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
    }

    public function test_an_account_that_is_already_linked_is_not_relinked_by_email(): void
    {
        $user = $this->linked('sub-1');
        $this->identity(['sub' => 'sub-2', 'email' => $user->email]);

        $this->arrive()->assertSessionHasErrors(['sso' => self::NOT_CONNECTED]);

        $this->assertGuest();
        $this->assertSame('sub-1', $user->fresh()->oidc_sub);
    }

    public function test_a_link_made_at_an_earlier_provider_signs_nobody_in(): void
    {
        $this->linked();
        config(['services.openidconnect.issuer' => 'https://new.example.test']);
        $this->identity(['email' => 'nobody@example.test']);

        $this->arrive()->assertSessionHasErrors(['sso' => self::NOT_CONNECTED]);

        $this->assertGuest();
    }

    public function test_an_account_with_two_step_sign_in_is_never_linked_by_email(): void
    {
        $user = User::factory()->withTwoFactor()->create(['email' => 'meera@example.test']);
        $this->identity();

        $this->arrive()->assertSessionHasErrors(['sso' => self::NOT_CONNECTED]);

        $this->assertGuest();
        $this->assertNull($user->fresh()->oidc_sub);
    }

    public function test_two_step_sign_in_still_asks_for_its_code(): void
    {
        $user = $this->linked();
        $user->forceFill(User::factory()->withTwoFactor('JBSWY3DPEHPK3PXP')->raw())->save();
        $this->identity();

        $this->arrive()->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        $this->post(route('two-factor.login.store'), ['code' => app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP')])
            ->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_former_member_is_turned_away(): void
    {
        $this->linked()->forceFill(['removed_at' => now()])->save();
        User::factory()->former()->create(['email' => 'meera@example.test']);
        // Their link is not handed to the member who has that address now.
        $current = User::factory()->create(['email' => 'current@example.test']);
        $this->identity(['email' => 'current@example.test']);
        $this->arrive()->assertSessionHasErrors(['sso' => self::NOT_CONNECTED]);
        $this->assertNull($current->fresh()->oidc_sub);

        foreach (['sub-1', 'sub-2'] as $sub) {
            $this->identity(['sub' => $sub]);

            $this->arrive()->assertSessionHasErrors(['sso' => self::NOT_CONNECTED]);
            $this->assertGuest();
        }
    }

    public function test_a_failure_at_the_provider_says_nothing_about_why(): void
    {
        Socialite::fake('openidconnect', fn () => throw new RuntimeException('JWT: Verification failed - secret detail'));

        $this->arrive()
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['sso' => 'Single sign-on didn\'t work. Try again.']);

        $this->assertGuest();
    }

    public function test_a_callback_while_signed_in_does_not_switch_or_link_accounts(): void
    {
        $other = $this->linked();
        $user = User::factory()->create();
        $this->identity();

        $this->actingAs($user)->arrive()->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->oidc_sub);
        $this->assertSame('sub-1', $other->fresh()->oidc_sub);
    }

    public function test_signing_in_copies_the_name_birthday_and_picture_from_the_provider(): void
    {
        $disk = Storage::fake(config('shell.media_disk'));
        Http::fake([self::ISSUER.'/me.jpg' => Http::response(UploadedFile::fake()->image('me.jpg', 600, 400)->getContent())]);
        $user = $this->linked();
        $this->identity(['name' => 'Meera Rao', 'birthdate' => '1990-04-02', 'picture' => self::ISSUER.'/me.jpg']);

        $this->arrive()->assertRedirect(config('fortify.home'));

        $user->refresh();
        $this->assertSame('Meera Rao', $user->name);
        $this->assertSame('1990-04-02', $user->birthday?->toDateString());
        $disk->assertExists((string) $user->avatar_key);
    }

    public function test_what_the_provider_says_badly_or_not_at_all_changes_nothing_and_still_signs_in(): void
    {
        Storage::fake(config('shell.media_disk'));
        Http::fake([self::ISSUER.'/me.jpg' => Http::response('not a picture')]);
        $user = $this->linked();
        $user->forceFill(['name' => 'Meera', 'birthday' => '1990-04-02'])->save();
        // A birthdate without its year, as the claim allows.
        $this->identity(['name' => ['x'], 'birthdate' => '0000-04-02', 'picture' => self::ISSUER.'/me.jpg']);

        $this->arrive()->assertRedirect(config('fortify.home'));

        $this->assertAuthenticatedAs($user);
        $user->refresh();
        $this->assertSame(['Meera', '1990-04-02', null], [$user->name, $user->birthday?->toDateString(), $user->avatar_key]);
    }

    public function test_someone_stopped_for_their_two_step_code_is_not_changed(): void
    {
        $user = $this->linked();
        $user->forceFill(['name' => 'Meera', 'two_factor_secret' => encrypt('GHARLOCALDEVCODE'), 'two_factor_confirmed_at' => now()])->save();
        $this->identity(['name' => 'Somebody Else']);

        $this->arrive()->assertRedirect(route('two-factor.login'));

        $this->assertSame('Meera', $user->fresh()->name);
    }
}
