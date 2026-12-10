<?php

namespace Database\Seeders;

use App\Shell\Models\Invitation;
use App\Shell\Models\ShortLink;
use App\Shell\Models\User;
use App\Shell\Services\Rooms;
use App\Shell\Support\Region;
use Carbon\CarbonImmutable;
use Database\Seeders\DevData\CornerData;
use Database\Seeders\DevData\FormerMemberData;
use Database\Seeders\DevData\HistoryData;
use Database\Seeders\DevData\Household;
use Database\Seeders\DevData\MailboxData;
use Database\Seeders\DevData\PlaceholderImage;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * The one sample household every local test uses: `npm run dev-setup`,
 * `npm run dev-reset`, `npm run smoke-mcp` and the smoke harnesses all seed
 * from here. CLAUDE.md "How to test locally" documents the accounts and which
 * to use for what, so change it and this file together.
 *
 * Deterministic on a fresh database: fixed Faker seed, dates relative to today,
 * ids stable because rows are always created in the same order. No network
 * calls; placeholder images are drawn locally.
 */
class DevDataSeeder extends Seeder
{
    public const PASSWORD = 'ghar-local-dev';

    public const ADMIN = 'admin@example.test';

    public const RAVI = 'ravi@example.test';

    public const MEERA = 'meera@example.test';

    public const KABIR = 'kabir@example.test';

    public const LEELA = 'leela@example.test';

    public const NISHA = 'nisha@example.test';

    // Kabir and Leela have two-step sign-in on with this authenticator secret; CLAUDE.md has
    // the line that prints its current code.
    public const TWO_FACTOR_SECRET = 'GHARLOCALDEVCODE';

    public const RECOVERY_CODES = ['ghar-recovery-one', 'ghar-recovery-two', 'ghar-recovery-three'];

    public const INVITE_EMAIL = 'invitee@example.test';

    public const INVITE_TOKEN = 'dev-invite-token-for-local-testing-only';

    private const FAKER_SEED = 20260101;

    public function run(): void
    {
        // A known password must never reach a real database.
        if (! App::environment(['local', 'testing'])) {
            throw new RuntimeException('DevDataSeeder only runs in the local and testing environments.');
        }

        // Anything else would push placeholder files to a real bucket.
        if (config('shell.media_disk') !== 'local') {
            throw new RuntimeException('DevDataSeeder needs MEDIA_DISK=local.');
        }

        if (User::query()->where('email', self::ADMIN)->exists()) {
            $this->command?->warn('The sample household is already seeded. Run `npm run dev-reset` to start over.');

            return;
        }

        // Conversions run now rather than waiting for a worker, so photos are
        // ready the moment seeding ends.
        config([
            'media-library.queue_connection_name' => 'sync',
            'media-library.queue_conversions_after_database_commit' => false,
        ]);

        $this->clearSeededFiles();

        $household = $this->seedHousehold();
        // Created here so the user ids stay in order; what she left behind is seeded last.
        $nisha = User::factory()->create(['email' => self::NISHA, 'name' => 'Nisha Rao', 'password' => Hash::make(self::PASSWORD), 'remember_token' => null]);
        $this->seedShortLinks($household);
        $this->seedInvitation($household);

        // A fresh install starts with no rooms; the seeded household has every one on.
        app(Rooms::class)->turnOnAll();

        $links = (new CornerData)->seed($household);
        (new HistoryData)->seed($household, $links);
        (new MailboxData)->seed($household);
        (new FormerMemberData)->seed($household, $nisha);
        // Settling up reads every balance in General, so it comes after the last thing seeded there.
        (new MailboxData)->settleUp($household);
        // Admin → Bin: a Shelf idea and a private postcard, deleted.
        (new CornerData)->seedBin($household);
        (new MailboxData)->seedBin($household);
    }

    /**
     * The database was just wiped, so files left by the previous seed (or
     * uploaded against it) point at nothing. A harness sets MEDIA_PREFIX and
     * clears only its own folder, leaving the developer's files alone.
     */
    private function clearSeededFiles(): void
    {
        $disk = Storage::disk('local');
        $prefix = trim((string) config('media-library.prefix'), '/');

        if ($prefix !== '') {
            $disk->deleteDirectory($prefix);

            return;
        }

        foreach ($disk->directories() as $directory) {
            if (ctype_digit($directory) || $directory === Household::FILES_DIRECTORY) {
                $disk->deleteDirectory($directory);
            }
        }

        MailboxData::clearFiles($disk);
    }

    private function seedHousehold(): Household
    {
        $password = Hash::make(self::PASSWORD);

        $member = fn (string $email, string $name, string $role, bool $twoFactor = false): User => tap(
            User::factory()->when($twoFactor, fn ($f) => $f->withTwoFactor(self::TWO_FACTOR_SECRET, self::RECOVERY_CODES))->create([
                'email' => $email,
                'name' => $name,
                'password' => $password,
                'remember_token' => null,
            ]),
            fn (User $user) => $user->assignRole($role),
        );

        $faker = Faker::create('en_US');
        $faker->seed(self::FAKER_SEED);

        $household = new Household(
            admin: $member(self::ADMIN, 'Asha Rao', 'admin'),
            ravi: $member(self::RAVI, 'Ravi Rao', 'user'),
            meera: $member(self::MEERA, 'Meera Rao', 'user'),
            kabir: $member(self::KABIR, 'Kabir Rao', 'user', twoFactor: true),
            // The household's date, as Region::today() gives it, so "Meera's birthday is today"
            // and the on-this-day moments hold on any GHAR_TIMEZONE; midnight UTC, as stored.
            today: CarbonImmutable::parse(Region::today()->toDateString(), 'UTC'),
            faker: $faker,
        );

        // Outside the Household: an account that only exists to sign in with two steps.
        $member(self::LEELA, 'Leela Rao', 'user', twoFactor: true);

        $this->seedProfiles($household);

        // Kabir and the admin stay unsubscribed, so "a member with no device"
        // is covered too. The endpoints can't deliver; they exercise the
        // recipient and subscription-count paths.
        $this->seedPushSubscription($household->ravi);
        $this->seedPushSubscription($household->meera);

        return $household;
    }

    /**
     * Ravi and Meera have pictures and Asha and Kabir show their initials, so both faces of
     * an avatar are on screen in a sender/recipient pair and on Admin -> People. Meera's
     * birthday is today; Kabir has none set and morning memories off.
     */
    private function seedProfiles(Household $household): void
    {
        foreach ([[$household->ravi, 3], [$household->meera, 5]] as [$user, $seed]) {
            $key = $household->storeImage(
                "avatar-{$user->id}.jpg",
                PlaceholderImage::jpeg('', $seed, 256, 256),
            );
            $user->forceFill(['avatar_key' => $key])->save();
        }

        $household->admin->update(['birthday' => '1968-03-14']);
        $household->ravi->update(['birthday' => '1990-07-02']);
        $household->meera->update(['birthday' => $household->today->setYear(1992)->toDateString()]);
        $household->kabir->update(['morning_memories' => false]);
    }

    private function seedPushSubscription(User $user): void
    {
        $encode = fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');

        // A real P-256 key, so a push can be encrypted and only the unreachable endpoint fails.
        // With QUEUE_CONNECTION=sync a key that doesn't parse throws inside the request.
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $ec = $key === false ? null : (openssl_pkey_get_details($key)['ec'] ?? null);
        if ($ec === null) {
            throw new RuntimeException('OpenSSL could not make a P-256 key for the seed push subscription.');
        }

        $user->pushSubscriptions()->create([
            'endpoint' => "https://example.invalid/dev-seed-{$user->id}",
            'public_key' => $encode("\x04".$ec['x'].$ec['y']),
            'auth_token' => $encode(hash_hkdf('sha256', $user->email, 16, 'auth')),
            'content_encoding' => 'aesgcm',
        ]);
    }

    private function seedShortLinks(Household $household): void
    {
        $links = [
            ['pantry23', 'Pantry shopping list', url('/apps/our-shelf/activities'), true],
            ['garage23', 'Directions to the cabin', 'https://www.google.com/maps/dir/?api=1&destination=15.2993,74.1240', true],
            ['bench789', 'Old garden tag (retired)', url('/apps/our-history'), false],
        ];

        foreach ($links as [$code, $label, $destination, $enabled]) {
            ShortLink::factory()->create([
                'code' => $code,
                'label' => $label,
                'destination' => $destination,
                'enabled' => $enabled,
                'created_by' => $household->admin->id,
            ]);
        }
    }

    private function seedInvitation(Household $household): void
    {
        Invitation::forceCreate([
            'email' => self::INVITE_EMAIL,
            'role_name' => 'user',
            'token_hash' => hash('sha256', self::INVITE_TOKEN),
            'expires_at' => $household->today->addDays(7),
            'invited_by_user_id' => $household->admin->id,
        ]);
    }
}
