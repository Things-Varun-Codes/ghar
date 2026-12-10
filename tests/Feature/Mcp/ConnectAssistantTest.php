<?php

namespace Tests\Feature\Mcp;

use App\Shell\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Tests\Feature\Mcp\Concerns\MakesAssistantTokens;
use Tests\TestCase;

/** Connecting an assistant: sign in as usual, approve it, and it can be disconnected. */
class ConnectAssistantTest extends TestCase
{
    use MakesAssistantTokens;
    use RefreshDatabase;

    private const CALLBACK = 'https://claude.ai/api/mcp/auth_callback';

    protected function setUp(): void
    {
        parent::setUp();

        // Keys of its own, so the test needs no storage/oauth-*.key.
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $private);
        config([
            'passport.private_key' => $private,
            'passport.public_key' => openssl_pkey_get_details($key)['key'],
        ]);
    }

    private function client(): Client
    {
        return app(ClientRepository::class)->createAuthorizationCodeGrantClient('Claude', [self::CALLBACK], confidential: false);
    }

    private function authorizeUrl(Client $client): string
    {
        return '/oauth/authorize?'.http_build_query([
            'client_id' => $client->id,
            'redirect_uri' => self::CALLBACK,
            'response_type' => 'code',
            'scope' => 'mcp:use',
            'state' => 'abc',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('v', 64), true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
    }

    public function test_a_guest_signs_in_first(): void
    {
        $this->get($this->authorizeUrl($this->client()))->assertRedirect('/login');
    }

    public function test_after_signing_in_the_consent_page_loads_whole_for_its_own_csp(): void
    {
        $url = $this->authorizeUrl($this->client());

        $this->actingAs(User::factory()->create())
            ->get($url, ['X-Inertia' => 'true'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location');
    }

    public function test_a_member_approves_and_is_sent_back_with_a_code(): void
    {
        $client = $this->client();
        $member = User::factory()->create();

        $page = $this->actingAs($member)->get($this->authorizeUrl($client))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Shell/Pages/Auth/AuthorizeAssistant')
                ->where('client.name', 'Claude')
                ->where('client.host', 'claude.ai')
                ->where('form.state', 'abc'));

        // The approve form answers with a redirect to the assistant; the browser checks it.
        $this->assertStringContainsString("form-action 'self' https://claude.ai", $page->headers->get('Content-Security-Policy'));

        $this->post('/oauth/authorize', [
            'state' => 'abc',
            'client_id' => $client->id,
            'auth_token' => session('authToken'),
        ])->assertRedirectContains(self::CALLBACK.'?code=');
    }

    public function test_only_listed_sites_may_register_a_client(): void
    {
        $this->postJson('/oauth/register', ['client_name' => 'Look-alike', 'redirect_uris' => ['https://evil.example/cb']])
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_redirect_uri');

        $this->postJson('/oauth/register', ['client_name' => 'ChatGPT', 'redirect_uris' => ['https://chatgpt.com/connector_platform_oauth_redirect']])
            ->assertCreated();
    }

    public function test_settings_lists_a_members_own_assistants_and_disconnects_one(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $client = $this->client();
        $mine = $this->tokenFor($member, $client);
        $theirs = $this->tokenFor($other, $client);

        $this->actingAs($member)->get('/settings/assistants')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Shell/Pages/Settings/Assistants')
                ->where('enabled', true)
                ->where('address', url('/mcp'))
                ->has('assistants', 1)
                ->where('assistants.0.name', 'Claude'));

        $this->delete("/settings/assistants/{$client->id}")->assertRedirect('/settings/assistants');

        $this->assertTrue($mine->fresh()->revoked);
        $this->assertFalse($theirs->fresh()->revoked);
        $this->get('/settings/assistants')->assertInertia(fn (AssertableInertia $page) => $page->has('assistants', 0));
    }
}
