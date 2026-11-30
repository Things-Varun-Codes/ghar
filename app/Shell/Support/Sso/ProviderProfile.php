<?php

namespace App\Shell\Support\Sso;

use App\Shell\Actions\ProfilePicture;
use App\Shell\Models\User;
use App\Shell\Support\Http\SafeFetcher;
use App\Shell\Support\Region;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as Identity;
use Throwable;

/**
 * What the provider says about a person, copied onto their account when they come in through it:
 * name, birthday and picture. Not the email: here it is also what a password signs in with, and
 * changing it asks the new address to confirm. Nothing in here may stop a sign-in.
 */
class ProviderProfile
{
    public function __construct(
        private readonly SafeFetcher $fetcher,
        private readonly ProfilePicture $pictures,
    ) {}

    public function sync(User $user, Identity $identity): void
    {
        try {
            $claims = $this->claims($identity);

            $found = [
                'name' => $claims['name'] ?? trim(($claims['given_name'] ?? '').' '.($claims['family_name'] ?? '')),
                'birthday' => $claims['birthdate'] ?? null,
            ];
            // The profile form's own rules. A birthdate may come without its year (0000-03-15).
            $rules = [
                'name' => ['string', 'max:255'],
                'birthday' => ['date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.Region::today()->toDateString()],
            ];

            foreach ($rules as $field => $rule) {
                if (filled($found[$field]) && Validator::make($found, [$field => $rule])->passes()) {
                    $user->forceFill([$field => $found[$field]]);
                }
            }

            $user->save();

            $picture = is_string($claims['picture'] ?? null) ? $this->picture($claims['picture']) : null;

            if ($picture !== null) {
                $scratch = (string) tempnam(sys_get_temp_dir(), 'sso-picture');

                try {
                    file_put_contents($scratch, $picture);
                    $this->pictures->store($user, $scratch);
                } finally {
                    @unlink($scratch);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The ID token's claims, filled in from the UserInfo endpoint: with the code flow a provider
     * may keep the profile claims there alone (OpenID Connect Core 5.4), and its answer counts
     * only when it is about the same subject (5.3.2).
     *
     * @return array<string, mixed>
     */
    private function claims(Identity $identity): array
    {
        $claims = array_filter($identity->getRaw(), fn (mixed $value) => $value !== null);
        $token = $identity->token;
        $driver = Socialite::driver(Sso::DRIVER);

        if (! is_string($token) || $token === '' || ! $driver instanceof AbstractProvider) {
            return $claims;
        }

        $info = rescue(fn () => $driver->userFromToken($token)->getRaw(), []);

        return is_array($info) && ($info['sub'] ?? null) === $identity->getId() ? $claims + $info : $claims;
    }

    private function picture(string $url): ?string
    {
        $max = ProfilePicture::MAX_KILOBYTES * 1024;
        $issuer = (string) config('services.'.Sso::DRIVER.'.issuer');
        $origin = fn (string $address) => [parse_url($address, PHP_URL_SCHEME), parse_url($address, PHP_URL_HOST)];

        // The provider's own host is one the server already talks to, also on a home network,
        // where SafeFetcher would refuse it. A picture kept anywhere else is an address somebody typed.
        if ($origin($url) !== $origin($issuer)) {
            return $this->fetcher->get($url, ['image/*'], $max)?->body;
        }

        $body = Http::connectTimeout(3)->timeout(6)->withOptions(['allow_redirects' => false])->get($url)->throw()->body();

        return strlen($body) <= $max ? $body : null;
    }
}
