<?php

namespace Tests\Feature\Settings;

use App\Shell\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as Identity;
use Tests\TestCase;

class OidcConnectTest extends TestCase
{
    use RefreshDatabase;

    private const ISSUER = 'https://id.example.test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.openidconnect' => [
            ...config('services.openidconnect'),
            'base_url' => self::ISSUER,
            'issuer' => self::ISSUER,
            'client_id' => 'ghar',
            'client_secret' => 'secret',
        ]]);

        Socialite::fake('openidconnect', (new Identity)
            ->setRaw(['iss' => self::ISSUER, 'sub' => 'sub-1', 'email' => 'x@example.test', 'email_verified' => true])
            ->map(['id' => 'sub-1', 'email' => 'x@example.test']));
    }

    private function confirmed(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    public function test_connecting_asks_for_the_password_first_then_leaves_for_the_provider(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('settings.security.oidc.connect'))->assertRedirect(route('password.confirm'));
        $this->confirmed($user)->post(route('settings.security.oidc.connect'))
            ->assertRedirect('https://socialite.fake/openidconnect/authorize');
    }

    public function test_the_callback_binds_only_the_trip_that_connect_started(): void
    {
        $user = User::factory()->withTwoFactor()->create();

        $this->actingAs($user)->withSession(['oidc.trip' => ['at' => time(), 'state' => 'state-1', 'connect' => true, 'invite' => null]])->get(route('oidc.callback', ['state' => 'other']));
        $this->assertNull($user->fresh()->oidc_sub);

        // The mismatch above used the flag up.
        $this->get(route('oidc.callback', ['state' => 'state-1']));
        $this->assertNull($user->fresh()->oidc_sub);

        $this->withSession(['oidc.trip' => ['at' => time(), 'state' => 'state-1', 'connect' => true, 'invite' => null]])->get(route('oidc.callback', ['state' => 'state-1']))
            ->assertRedirect(route('settings.security.show'))
            ->assertInertiaFlash('toast.message', 'Connected as x@example.test.');
        $this->assertSame([self::ISSUER, 'sub-1'], [$user->fresh()->oidc_issuer, $user->fresh()->oidc_sub]);
    }

    public function test_a_sign_in_that_belongs_to_another_account_is_refused(): void
    {
        User::factory()->former()->create()->forceFill(['oidc_issuer' => self::ISSUER, 'oidc_sub' => 'sub-1'])->save();
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['oidc.trip' => ['at' => time(), 'state' => 's', 'connect' => true, 'invite' => null]])->get(route('oidc.callback', ['state' => 's']))
            ->assertRedirect(route('settings.security.show'))
            ->assertInertiaFlash('toast.message', 'That sign-in already belongs to an account here.');

        $this->assertNull($user->fresh()->oidc_sub);
    }

    public function test_starting_a_sign_in_drops_a_connect_left_waiting(): void
    {
        $this->withSession(['oidc.trip' => ['at' => time(), 'state' => 's', 'connect' => true, 'invite' => null]])->get(route('oidc.redirect'))
            ->assertSessionHas('oidc.trip', fn (array $trip) => $trip['connect'] === false);
    }

    public function test_a_connect_left_waiting_too_long_binds_nothing(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['oidc.trip' => ['at' => time() - 601, 'state' => 's', 'connect' => true, 'invite' => null]])
            ->get(route('oidc.callback', ['state' => 's']));

        $this->assertNull($user->fresh()->oidc_sub);
    }

    public function test_disconnecting_signs_out_the_other_devices(): void
    {
        $user = User::factory()->create();
        $row = fn (string $id) => ['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()];
        DB::table('sessions')->insert([$row('other-device')]);

        $this->confirmed($user)->delete(route('settings.security.oidc.disconnect'));

        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
    }

    public function test_disconnecting_clears_the_link(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['oidc_issuer' => self::ISSUER, 'oidc_sub' => 'sub-1'])->save();

        $this->actingAs($user)->delete(route('settings.security.oidc.disconnect'))->assertRedirect(route('password.confirm'));
        $this->confirmed($user)->get(route('settings.security.show'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('sso.connected', true));

        $this->confirmed($user)->delete(route('settings.security.oidc.disconnect'));

        $this->assertNull($user->fresh()->oidc_issuer);
        $this->assertNull($user->fresh()->oidc_sub);
    }

    public function test_a_link_from_an_earlier_provider_reads_as_not_connected(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['oidc_issuer' => 'https://old.example.test', 'oidc_sub' => 'sub-1'])->save();

        $this->confirmed($user)->get(route('settings.security.show'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('sso.connected', false));

        config(['services.openidconnect.client_id' => null]);
        $this->confirmed($user)->get(route('settings.security.show'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('sso', null));
        $this->confirmed($user)->post(route('settings.security.oidc.connect'))->assertNotFound();
    }
}
