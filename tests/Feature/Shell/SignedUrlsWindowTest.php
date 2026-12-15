<?php

namespace Tests\Feature\Shell;

use App\MiniApps\History\Models\Event;
use App\Shell\Support\SignedUrls;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class SignedUrlsWindowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'filesystems.disks.s3.key' => 'test-key',
            'filesystems.disks.s3.secret' => 'test-secret',
            'filesystems.disks.s3.bucket' => 'test-bucket',
            'filesystems.disks.s3.endpoint' => 'https://bucket.example.test',
        ]);
        Storage::forgetDisk('s3');
    }

    public function test_the_same_file_keeps_one_url_for_the_whole_window(): void
    {
        $this->travelTo('2026-03-01 10:00:05');
        $first = app(SignedUrls::class)->forDiskObject('s3', 'photos/a.webp');

        $this->travelTo('2026-03-01 10:59:59');
        $late = app(SignedUrls::class)->forDiskObject('s3', 'photos/a.webp');

        $this->travelTo('2026-03-01 11:00:00');
        $next = app(SignedUrls::class)->forDiskObject('s3', 'photos/a.webp');

        $this->assertSame($first, $late, 'A re-signed URL defeats the browser cache.');
        $this->assertNotSame($first, $next);
    }

    public function test_a_url_issued_at_the_end_of_a_window_still_lives_a_full_ttl(): void
    {
        $this->travelTo('2026-03-01 10:59:59');
        $url = app(SignedUrls::class)->forDiskObject('s3', 'photos/a.webp');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertSame('20260301T100000Z', $query['X-Amz-Date']);
        $this->assertSame('7200', $query['X-Amz-Expires']);
        $this->assertSame('private, max-age=3600, immutable', $query['response-cache-control']);
    }

    private static function photo(): Media
    {
        return (new Media)->forceFill([
            'id' => 7, 'model_type' => Event::class, 'model_id' => 1, 'collection_name' => 'photos', 'name' => 'a', 'file_name' => 'a.jpg',
            'mime_type' => 'image/jpeg', 'disk' => 's3', 'conversions_disk' => 's3', 'size' => 1, 'manipulations' => [],
            'custom_properties' => [], 'responsive_images' => [], 'generated_conversions' => ['thumb' => true],
        ]);
    }

    public function test_small_copies_keep_their_link_for_the_day_and_originals_for_the_hour(): void
    {
        $this->travelTo('2026-03-01 10:59:59');
        $first = app(SignedUrls::class)->forMedia(self::photo());

        $this->travelTo('2026-03-01 23:59:59');
        $late = app(SignedUrls::class)->forMedia(self::photo());

        $this->travelTo('2026-03-02 00:00:00');
        $next = app(SignedUrls::class)->forMedia(self::photo());

        $this->assertSame($first['thumb'], $late['thumb']);
        $this->assertNotSame($first['original'], $late['original']);
        $this->assertNotSame($first['thumb'], $next['thumb']);
        parse_str((string) parse_url((string) $late['thumb'], PHP_URL_QUERY), $query);
        $this->assertSame('172800', $query['X-Amz-Expires']);
        $this->assertSame('private, max-age=86400, immutable', $query['response-cache-control']);
    }

    public function test_a_bucket_link_is_signed_once_an_hour_and_again_when_a_copy_is_ready(): void
    {
        $this->travelTo('2026-03-01 10:00:00');
        $photo = self::photo();
        $signed = app(SignedUrls::class)->forMedia($photo);

        // Other keys would sign differently, so the same links prove nothing was signed again.
        config(['filesystems.disks.s3.secret' => 'another-secret']);
        Storage::forgetDisk('s3');
        $this->assertSame($signed, app(SignedUrls::class)->forMedia($photo));

        $photo->generated_conversions = ['thumb' => true, 'medium' => true];
        $this->assertNotNull(app(SignedUrls::class)->forMedia($photo)['medium']);

        $this->travelTo('2026-03-01 11:00:00');
        $this->assertNotSame($signed['original'], app(SignedUrls::class)->forMedia(self::photo())['original']);
    }

    public function test_covers_are_the_smallest_copy_and_signed_once_an_hour(): void
    {
        $this->travelTo('2026-03-01 10:00:00');
        $pending = self::photo()->forceFill(['id' => 8, 'generated_conversions' => []]);
        $small = self::photo()->forceFill(['id' => 9, 'generated_conversions' => ['card' => true, 'thumb' => true]]);
        $shown = ['a' => [self::photo(), null], 'b' => [$pending, null], 'c' => [$small, null]];
        $covers = app(SignedUrls::class)->covers($shown);

        $this->assertStringContainsString('a-thumb', (string) $covers['a']);
        $this->assertNull($covers['b']);
        $this->assertStringContainsString('a-card', (string) $covers['c']);

        config(['filesystems.disks.s3.secret' => 'another-secret']);
        Storage::forgetDisk('s3');
        $this->assertSame($covers, app(SignedUrls::class)->covers($shown));

        $pending->generated_conversions = ['thumb' => true];
        $this->assertStringContainsString('a-thumb', (string) app(SignedUrls::class)->covers($shown)['b']);
    }

    public function test_the_local_disk_url_is_stable_too(): void
    {
        $this->travelTo('2026-03-01 10:00:05');
        $first = app(SignedUrls::class)->forDiskObject('local', 'photos/a.webp');

        $this->travelTo('2026-03-01 10:40:00');

        $this->assertSame($first, app(SignedUrls::class)->forDiskObject('local', 'photos/a.webp'));
    }
}
