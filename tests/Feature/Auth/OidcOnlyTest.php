<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsurePasswordSignIn;
use App\Shell\Models\Invitation;
use App\Shell\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as Identity;
use Tests\TestCase;

/** OIDC_ONLY: the provider is the one way in, and Ghar's passwords and two-step sign-in step aside. */
class OidcOnlyTest extends TestCase
{
    use RefreshDatabase;

    private const ISSUER = 'https://id.example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Notification::fake();

        config(['services.openidconnect' => [
            ...config('services.openidconnect'),
            'base_url' => self::ISSUER,
            'issuer' => self::ISSUER,
            'client_id' => 'ghar',
            'client_secret' => 'secret',
            'label' => 'Sign in with Pocket ID',
            'only' => true,
        ]]);
    }

    /** @param array<string, mixed> $claims */
    private function identity(array $claims = []): void
    {
        $raw = [...['sub' => 'sub-1', 'email' => 'meera@example.test', 'email_verified' => true], ...$claims];

        Socialite::fake('openidconnect', (new Identity)->setRaw($raw)->map(['id' => $raw['sub'], 'email' => $raw['email']]));
    }

    /**
     * The callback as it arrives within a trip this browser started.
     *
     * @param  array{token: string, name: string}|null  $invite
     */
    private function arrive(?array $invite = null, int $age = 0): TestResponse
    {
        return $this->withSession(['oidc.trip' => ['at' => time() - $age, 'state' => 's', 'connect' => false, 'invite' => $invite]])
            ->get(route('oidc.callback', ['state' => 's']));
    }

    private function invite(string $email = 'new@example.test', string $role = 'user'): string
    {
        Invitation::factory()->create([
            'email' => $email,
            'role_name' => $role,
            'token_hash' => hash('sha256', $token = str_repeat('t', 64)),
            'invited_by_user_id' => User::factory()->admin()->create()->id,
        ]);

        return $token;
    }

    public function test_every_password_route_is_closed(): void
    {
        $user = User::factory()->create();
        $closed = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => in_array(EnsurePasswordSignIn::class, $route->gatherMiddleware(), true))
            ->reject(fn (RoutingRoute $route) => in_array($route->getName(), ['login', 'logout'], true));

        // Every route Fortify registers goes through it, so one it adds later is closed too.
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->getActionName(), 'Laravel\\Fortify\\')) {
                $this->assertContains(EnsurePasswordSignIn::class, $route->gatherMiddleware(), $route->uri());
            }
        }

        foreach (['login.store', 'password.request', 'password.email', 'password.update', 'password.confirm', 'two-factor.login', 'two-factor.enable', 'settings.password.show', 'settings.password.update', 'settings.security.show', 'settings.security.oidc.connect', 'settings.security.oidc.disconnect'] as $name) {
            $this->assertTrue($closed->contains(fn (RoutingRoute $route) => $route->getName() === $name), $name);
        }

        foreach ($closed as $route) {
            $uri = '/'.preg_replace('/\{[^}]+\}/', 'x', $route->uri());

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
                    ->call($method, $uri)->assertNotFound();
            }
        }

        $this->assertGreaterThan(15, $closed->count());
    }

    public function test_a_right_password_no_longer_signs_in(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertNotFound();
        $this->assertGuest();

        $this->get(route('login'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('passwords', false)
            ->where('passwordSignIn', false)
            ->where('sso', 'Sign in with Pocket ID'));
        $this->actingAs($user)->get(route('settings.profile.show'))->assertOk();
        $this->post(route('logout'))->assertRedirect();
    }

    public function test_the_switch_does_nothing_until_single_sign_on_is_configured(): void
    {
        config(['services.openidconnect.client_secret' => null]);
        $user = User::factory()->create();

        $this->get(route('login'))->assertInertia(fn (AssertableInertia $page) => $page->where('passwords', true)->where('sso', null));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_everyone_links_by_email_and_ghars_own_code_is_not_asked(): void
    {
        $user = User::factory()->withTwoFactor()->create(['email' => 'meera@example.test']);
        $before = $user->only(['password', 'two_factor_secret', 'two_factor_confirmed_at']);
        $this->identity();

        $this->arrive()->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('sub-1', $user->fresh()->oidc_sub);
        // Untouched, so unsetting the switch brings the password and the code back as they were.
        $this->assertEquals($before, $user->fresh()->only(['password', 'two_factor_secret', 'two_factor_confirmed_at']));
    }

    public function test_turning_the_switch_off_brings_the_password_and_the_code_back(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        config(['services.openidconnect.only' => false]);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
    }

    public function test_an_unverified_email_or_an_account_linked_to_someone_else_is_still_refused(): void
    {
        $user = User::factory()->create(['email' => 'meera@example.test']);
        $this->identity(['email_verified' => false]);

        $this->arrive()->assertSessionHasErrors(['sso' => 'That sign-in isn\'t connected to an account here. Ask whoever runs this home for an invite, or to check your email address.']);
        $this->assertNull($user->fresh()->oidc_sub);

        $user->forceFill(['oidc_issuer' => self::ISSUER, 'oidc_sub' => 'someone-else'])->save();
        $this->identity();

        $this->arrive()->assertSessionHasErrors('sso');
        $this->assertGuest();
        $this->assertSame('someone-else', $user->fresh()->oidc_sub);
    }

    public function test_an_invite_asks_for_a_name_only_and_leaves_for_the_provider(): void
    {
        $token = $this->invite();
        Socialite::fake('openidconnect');

        $this->get(route('invitations.accept.show', ['token' => $token]))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('sso', 'Sign in with Pocket ID'));
        $this->post(route('invitations.accept.store', ['token' => $token]), ['name' => ''])->assertSessionHasErrors('name');

        $this->post(route('invitations.accept.store', ['token' => $token]), ['name' => 'Tara'])
            ->assertRedirect(route('oidc.redirect'));
        // Nothing is made until the provider answers.
        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);

        $this->get(route('oidc.redirect'))
            ->assertSessionHas('oidc.trip', fn (array $trip) => $trip['invite'] === ['token' => $token, 'name' => 'Tara'])
            ->assertSessionMissing('oidc.invite');
    }

    public function test_the_provider_answering_an_invite_makes_the_account_already_linked(): void
    {
        $token = $this->invite(role: 'admin');
        $this->identity(['sub' => 'tara-sub', 'email' => 'tara@elsewhere.test', 'email_verified' => false]);

        $this->arrive(['token' => $token, 'name' => 'Tara'])->assertRedirect(route('dashboard'));

        $user = User::where('email', 'new@example.test')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['Tara', self::ISSUER, 'tara-sub'], [$user->name, $user->oidc_issuer, $user->oidc_sub]);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->hasRole('admin'));
        $this->assertNotNull(Invitation::sole()->accepted_at);

        // The invite is used up.
        $this->post(route('logout'));
        $this->identity(['sub' => 'another', 'email' => 'another@elsewhere.test']);
        $this->arrive(['token' => $token, 'name' => 'Mallory'])->assertSessionHasErrors(['sso' => Invitation::UNUSABLE]);
        $this->assertSame(2, User::count());
    }

    public function test_an_invite_never_takes_an_identity_that_is_someone_elses(): void
    {
        $token = $this->invite();
        $member = User::factory()->create(['email' => 'meera@example.test']);
        $former = User::factory()->former()->create();
        $former->forceFill(['oidc_issuer' => self::ISSUER, 'oidc_sub' => 'former-sub'])->save();
        $users = User::count();

        // A former member's link, then a member who hasn't signed in this way yet.
        foreach ([['sub' => 'former-sub', 'email' => 'x@elsewhere.test'], ['sub' => 'fresh', 'email' => 'Meera@example.test']] as $claims) {
            $this->identity($claims);

            $this->arrive(['token' => $token, 'name' => 'Tara'])
                ->assertSessionHasErrors(['sso' => 'That sign-in already belongs to an account here.']);
            $this->assertGuest();
        }

        $this->assertSame($users, User::count());
        $this->assertNull(Invitation::sole()->accepted_at);
        $this->assertNull($member->fresh()->oidc_sub);
    }

    public function test_an_invite_trip_left_too_long_or_not_this_browsers_makes_nothing(): void
    {
        $token = $this->invite();
        $this->identity(['email' => 'tara@elsewhere.test']);
        $users = User::count();

        $this->arrive(['token' => $token, 'name' => 'Tara'], age: 601)->assertSessionHasErrors('sso');
        $this->withSession(['oidc.trip' => ['at' => time(), 'state' => 's', 'connect' => false, 'invite' => ['token' => $token, 'name' => 'Tara']]])
            ->get(route('oidc.callback', ['state' => 'other']))->assertSessionHasErrors('sso');

        $this->assertSame($users, User::count());
        $this->assertNull(Invitation::sole()->accepted_at);
    }

    public function test_with_passwords_on_an_invite_in_the_session_is_ignored(): void
    {
        config(['services.openidconnect.only' => false]);
        $token = $this->invite();
        $this->identity(['email' => 'tara@elsewhere.test']);

        $this->arrive(['token' => $token, 'name' => 'Tara'])->assertSessionHasErrors('sso');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
    }
}
