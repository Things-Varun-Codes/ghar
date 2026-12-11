<?php

namespace Tests\Feature\Mcp;

use App\Actions\Fortify\ResetUserPassword;
use App\Shell\Actions\RemoveMember;
use App\Shell\Mcp\HouseholdServer;
use App\Shell\Mcp\WhoAmI;
use App\Shell\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;
use Tests\Feature\Mcp\Concerns\MakesAssistantTokens;
use Tests\TestCase;

class McpServerTest extends TestCase
{
    use MakesAssistantTokens;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassportKeys();
    }

    private function listTools(): array
    {
        return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertOk()
            ->json('result.tools');
    }

    public function test_without_a_token_it_answers_401_with_where_to_sign_in(): void
    {
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized()
            ->assertHeader('WWW-Authenticate');

        $this->getJson('/.well-known/oauth-protected-resource')->assertOk()->assertJsonPath('scopes_supported', ['mcp:use']);
    }

    public function test_a_session_is_not_enough(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertUnauthorized();
    }

    public function test_a_member_sees_whoami_and_the_tools_of_rooms_that_are_on(): void
    {
        Passport::actingAs(User::factory()->create(), ['mcp:use']);

        $names = array_column($this->listTools(), 'name');
        $this->assertContains('whoami', $names);
        $this->assertContains('shelf_add_item', $names);

        $this->setRoom('our-shelf', false);
        $this->assertNotContains('shelf_add_item', array_column($this->listTools(), 'name'));

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'shelf_lists', 'arguments' => []]])
            ->assertJsonPath('error.message', 'Tool [shelf_lists] not found.');
    }

    public function test_whoami_names_the_member_and_the_rest_of_the_household_by_first_name(): void
    {
        $meera = User::factory()->create(['name' => 'Meera Rao']);
        User::factory()->create(['name' => 'Ravi Rao']);

        HouseholdServer::actingAs($meera)->tool(WhoAmI::class)
            ->assertOk()
            ->assertStructuredContentPath('you.name', 'Meera')
            ->assertStructuredContentPath('household.0.name', 'Ravi')
            ->assertStructuredContentMissingPath('you.avatar_key');
    }

    public function test_removing_a_member_disconnects_their_assistants(): void
    {
        $this->seed(RoleSeeder::class);
        $member = User::factory()->create();
        $token = $this->tokenFor($member);

        app(RemoveMember::class)($member);

        $this->assertTrue($token->fresh()->revoked);
    }

    /** A real signed token, so the api guard's checks run (Passport::actingAs skips them). */
    private function bearerFor(User $user): string
    {
        app(ClientRepository::class)->createPersonalAccessGrantClient('Test', 'users');

        return $user->createToken('Claude', ['mcp:use'])->accessToken;
    }

    private function toolsListAs(string $token): \Illuminate\Testing\TestResponse
    {
        return $this->withToken($token)->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
    }

    public function test_a_revoked_token_is_refused(): void
    {
        $member = User::factory()->create();
        $token = $this->bearerFor($member);
        $this->toolsListAs($token)->assertOk();

        $member->tokens()->update(['revoked' => true]);
        $this->app['auth']->forgetGuards();

        $this->toolsListAs($token)->assertUnauthorized();
    }

    public function test_a_former_members_token_is_refused(): void
    {
        $member = User::factory()->create();
        $token = $this->bearerFor($member);

        // Straight to the column, so the token itself stays valid: the guard must still refuse.
        $member->forceFill(['removed_at' => now()])->saveQuietly();

        $this->toolsListAs($token)->assertUnauthorized();
    }

    public function test_a_new_password_or_two_step_sign_in_disconnects_assistants(): void
    {
        $member = User::factory()->create();
        $first = $this->tokenFor($member);

        $this->actingAs($member)->put('/settings/password', [
            'current_password' => 'password',
            'password' => 'a-brand-new-password',
            'password_confirmation' => 'a-brand-new-password',
        ])->assertSessionHasNoErrors();
        $this->assertTrue($first->fresh()->revoked);

        $second = $this->tokenFor($member);
        app(ResetUserPassword::class)->reset($member, ['password' => 'another-new-password', 'password_confirmation' => 'another-new-password']);
        $this->assertTrue($second->fresh()->revoked);

        $third = $this->tokenFor($member);
        event(new TwoFactorAuthenticationConfirmed($member));
        $this->assertTrue($third->fresh()->revoked);
    }

    public function test_signing_in_while_the_password_is_quietly_rehashed_keeps_assistants(): void
    {
        $member = User::factory()->create();
        // Hashed at a cost the app no longer uses, so signing in rehashes it.
        $oldHash = password_hash('password', PASSWORD_BCRYPT, ['cost' => 5]);
        DB::table('users')->where('id', $member->id)->update(['password' => $oldHash]);
        $token = $this->tokenFor($member);

        $this->post('/login', ['email' => $member->email, 'password' => 'password'])->assertRedirect();

        $this->assertNotSame($oldHash, $member->fresh()->password);
        $this->assertFalse($token->fresh()->revoked);
    }
}
