<?php

namespace Tests\Feature\Auth;

use App\Shell\Models\User;
use Firebase\JWT\JWT;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

/**
 * The whole trip against a stand-in provider that signs real tokens, so the checks a forged or
 * replayed response must fail are the real ones, not Socialite's fake.
 */
class OidcTokenValidationTest extends TestCase
{
    use RefreshDatabase;

    private const ISSUER = 'https://id.example.test';

    private \OpenSSLAsymmetricKey $key;

    /** @var array<string, mixed> */
    private array $discovery;

    /** What the token endpoint answers; set per test once the redirect has made a nonce. */
    private string $idToken = '';

    private ?RequestInterface $tokenRequest = null;

    /** @var array<string, mixed> */
    private array $userInfo = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->discovery = [
            'issuer' => self::ISSUER,
            'authorization_endpoint' => self::ISSUER.'/authorize',
            'token_endpoint' => self::ISSUER.'/token',
            'userinfo_endpoint' => self::ISSUER.'/userinfo',
            'jwks_uri' => self::ISSUER.'/jwks',
            'id_token_signing_alg_values_supported' => ['RS256', 'none', 'HS256'],
        ];

        config(['services.openidconnect' => [
            ...config('services.openidconnect'),
            'base_url' => self::ISSUER,
            'issuer' => self::ISSUER,
            'client_id' => 'ghar',
            'client_secret' => 'secret',
            'link_by_email' => true,
            'guzzle' => ['handler' => fn (RequestInterface $request) => Create::promiseFor($this->answer($request))],
        ]]);
    }

    private function answer(RequestInterface $request): Response
    {
        $body = match ($request->getUri()->getPath()) {
            '/.well-known/openid-configuration' => $this->discovery,
            '/jwks' => ['keys' => [$this->jwk($this->key)]],
            '/token' => ['access_token' => 'at', 'token_type' => 'Bearer', 'id_token' => $this->idToken],
            '/userinfo' => $this->userInfo,
            default => [],
        };

        if ($request->getUri()->getPath() === '/token') {
            $this->tokenRequest = $request;
        }

        return new Response(200, ['Content-Type' => 'application/json'], json_encode($body));
    }

    /** @return array<string, string> */
    private function jwk(\OpenSSLAsymmetricKey $key): array
    {
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $encode = fn (string $bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

        return ['kty' => 'RSA', 'kid' => 'k1', 'use' => 'sig', 'alg' => 'RS256', 'n' => $encode($rsa['n']), 'e' => $encode($rsa['e'])];
    }

    /**
     * Starts a sign-in and returns the query the browser was sent to the provider with.
     *
     * @return array<string, string>
     */
    private function start(): array
    {
        $location = $this->get(route('oidc.redirect'))->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
        // A test's requests share one application, and Socialite keeps the driver with the
        // request it was built for; a real callback is a new process.
        Socialite::forgetDrivers();

        return $query;
    }

    /** @param array<string, mixed> $claims */
    private function token(array $claims, ?\OpenSSLAsymmetricKey $key = null): string
    {
        return JWT::encode([
            'iss' => self::ISSUER,
            'aud' => 'ghar',
            'sub' => 'sub-1',
            'iat' => time(),
            'exp' => time() + 300,
            'email' => 'meera@example.test',
            'email_verified' => true,
            ...$claims,
        ], $key ?? $this->key, 'RS256', 'k1');
    }

    private function assertRefused(string $state): void
    {
        $this->get(route('oidc.callback', ['code' => 'c', 'state' => $state]))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['sso' => 'Single sign-on didn\'t work. Try again.']);
        $this->assertGuest();
    }

    public function test_the_request_follows_current_practice(): void
    {
        $query = $this->start();

        $this->assertSame('code', $query['response_type']);
        $this->assertSame('ghar', $query['client_id']);
        $this->assertSame(rtrim(config('app.url'), '/').'/auth/oidc/callback', $query['redirect_uri']);
        $this->assertSame('openid email profile', $query['scope']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertGreaterThanOrEqual(40, strlen($query['state']));
        $this->assertGreaterThanOrEqual(40, strlen($query['nonce']));
        $this->assertNotSame($query['state'], $this->start()['state']);
    }

    public function test_a_genuine_token_signs_in_and_proves_the_code_was_ours(): void
    {
        $user = User::factory()->create(['email' => 'meera@example.test']);
        $query = $this->start();
        $this->idToken = $this->token(['nonce' => $query['nonce']]);

        $this->get(route('oidc.callback', ['code' => 'c', 'state' => $query['state']]))
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        $this->assertSame([self::ISSUER, 'sub-1'], [$user->fresh()->oidc_issuer, $user->fresh()->oidc_sub]);

        parse_str((string) $this->tokenRequest?->getBody(), $sent);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $sent['code_verifier'], true)), '+/', '-_'), '=');
        $this->assertSame($query['code_challenge'], $challenge);
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['sub-1', 'Meera Rao'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['sub-2', 'Meera'])]
    public function test_the_profile_also_comes_from_userinfo_but_only_about_the_same_subject(string $sub, string $name): void
    {
        $user = User::factory()->create(['email' => 'meera@example.test', 'name' => 'Meera']);
        $this->userInfo = ['sub' => $sub, 'name' => 'Meera Rao'];
        $query = $this->start();
        $this->idToken = $this->token(['nonce' => $query['nonce']]);

        $this->get(route('oidc.callback', ['code' => 'c', 'state' => $query['state']]));

        $this->assertAuthenticatedAs($user);
        $this->assertSame($name, $user->fresh()->name);
    }

    public function test_a_response_is_good_once(): void
    {
        User::factory()->create(['email' => 'meera@example.test']);
        $query = $this->start();
        $this->idToken = $this->token(['nonce' => $query['nonce']]);

        $this->get(route('oidc.callback', ['code' => 'c', 'state' => $query['state']]));
        $this->post(route('logout'));
        Socialite::forgetDrivers();

        $this->assertRefused($query['state']);
    }

    public function test_a_response_this_browser_did_not_ask_for_is_refused(): void
    {
        User::factory()->create(['email' => 'meera@example.test']);
        $this->idToken = $this->token([]);

        // No sign-in was started here: someone else's link, opened in this browser.
        $this->assertRefused('made-up');

        $query = $this->start();
        $this->assertRefused('not-'.$query['state']);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function badClaims(): array
    {
        return [
            'another issuer' => [['iss' => 'https://evil.example.test']],
            'another client' => [['aud' => 'someone-else']],
            'another authorised party' => [['aud' => ['ghar', 'other'], 'azp' => 'other']],
            'expired' => [['exp' => time() - 600]],
            'issued in the future' => [['iat' => time() + 600]],
            'another sign-in\'s nonce' => [['nonce' => 'replayed']],
            'no subject' => [['sub' => '']],
        ];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('badClaims')]
    public function test_a_token_with_a_wrong_claim_is_refused(array $claims): void
    {
        User::factory()->create(['email' => 'meera@example.test']);
        $query = $this->start();
        $this->idToken = $this->token(['nonce' => $query['nonce'], ...$claims]);

        $this->assertRefused($query['state']);
    }

    public function test_a_token_without_a_nonce_is_refused(): void
    {
        User::factory()->create(['email' => 'meera@example.test']);
        $query = $this->start();
        $this->idToken = $this->token([]);

        $this->assertRefused($query['state']);
    }

    public function test_a_token_nobody_or_somebody_else_signed_is_refused(): void
    {
        User::factory()->create(['email' => 'meera@example.test']);
        $encode = fn (array $part) => rtrim(strtr(base64_encode(json_encode($part)), '+/', '-_'), '=');

        $query = $this->start();
        $claims = ['iss' => self::ISSUER, 'aud' => 'ghar', 'sub' => 'sub-1', 'exp' => time() + 300, 'nonce' => $query['nonce'], 'email' => 'meera@example.test', 'email_verified' => true];
        $this->idToken = $encode(['alg' => 'none', 'typ' => 'JWT']).'.'.$encode($claims).'.';
        $this->assertRefused($query['state']);

        // Signed with the public key as an HMAC secret: the classic way past a careless check.
        $query = $this->start();
        $this->idToken = JWT::encode([...$claims, 'nonce' => $query['nonce']], openssl_pkey_get_details($this->key)['key'], 'HS256', 'k1');
        $this->assertRefused($query['state']);

        $query = $this->start();
        $this->idToken = $this->token(['nonce' => $query['nonce']], openssl_pkey_new(['private_key_bits' => 2048]));
        $this->assertRefused($query['state']);
    }

    public function test_an_issuer_over_plain_http_is_refused(): void
    {
        config(['services.openidconnect.base_url' => 'http://id.example.test']);

        $this->get(route('oidc.redirect'))->assertRedirect(route('login'))->assertSessionHasErrors('sso');
    }
}
