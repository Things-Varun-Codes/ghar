<?php

namespace Tests\Feature\Shell;

use App\Shell\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MapTilesTest extends TestCase
{
    use RefreshDatabase;

    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        // Tiles are kept under storage/; keep this test's out of the real one.
        $this->storage = sys_get_temp_dir().'/ghar-tiles-test-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->storage);
        $this->app->useStoragePath($this->storage);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);

        parent::tearDown();
    }

    public function test_a_kept_style_points_at_whichever_address_asks_for_it(): void
    {
        Http::fake(['*' => Http::response(['url' => 'https://tiles.openfreemap.org/planet'], 200, ['Content-Type' => 'application/json'])]);
        $user = User::factory()->create();

        foreach (['http://192.168.1.5:8080', 'http://ghar.example.test'] as $home) {
            $this->actingAs($user)->get("{$home}/api/map/styles/positron")->assertOk()->assertJsonPath('url', "{$home}/api/map/planet");
        }

        Http::assertSentCount(1);
    }

    public function test_a_tile_is_fetched_once_for_everyone_and_survives_an_outage_for_a_month(): void
    {
        Http::fakeSequence()
            ->push('tile-bytes', 200, ['Content-Type' => 'application/x-protobuf'])
            ->push('down', 503)
            ->push('new-bytes', 200, ['Content-Type' => 'application/x-protobuf']);
        $tile = '/api/map/planet/1/2/3.pbf';

        $this->actingAs(User::factory()->create())->get($tile)->assertOk();
        $this->actingAs(User::factory()->create())->get('/api/map/planet/1/2/4.pbf')->assertStatus(502);
        $this->actingAs(User::factory()->create())->get($tile)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/x-protobuf')
            ->assertContent('tile-bytes');
        Http::assertSentCount(2);

        // The file's own clock is the real one, so it is aged rather than travelled past.
        foreach (File::glob($this->storage.'/framework/cache/data/map-tiles/*.bin') as $file) {
            touch($file, time() - 31 * 86400);
        }
        Cache::flush();
        $this->get($tile)->assertOk()->assertContent('new-bytes');
    }

    public function test_the_style_comes_back_pointing_at_this_app(): void
    {
        Http::fake(['tiles.openfreemap.org/styles/positron' => Http::response(
            ['sources' => ['openmaptiles' => ['url' => 'https://tiles.openfreemap.org/planet']], 'glyphs' => 'https://tiles.openfreemap.org/fonts/{fontstack}/{range}.pbf'],
            200,
            ['Content-Type' => 'application/json'],
        )]);

        $response = $this->actingAs(User::factory()->create())->get('/api/map/styles/positron');

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('sources.openmaptiles.url', url('/api/map/planet'))
            ->assertJsonPath('glyphs', url('/api/map/fonts/{fontstack}/{range}.pbf'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    public function test_a_tile_passes_through_and_the_browser_keeps_it(): void
    {
        Http::fake(['tiles.openfreemap.org/planet/1/2/3.pbf' => Http::response('tile-bytes', 200, ['Content-Type' => 'application/x-protobuf'])]);

        $this->actingAs(User::factory()->create())
            ->get('/api/map/planet/1/2/3.pbf')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/x-protobuf')
            ->assertHeader('Cache-Control', 'max-age=604800, private')
            ->assertContent('tile-bytes');
    }

    public function test_font_names_with_spaces_reach_the_host_encoded(): void
    {
        Http::fake(['*' => Http::response('glyphs', 200, ['Content-Type' => 'application/x-protobuf'])]);

        $this->actingAs(User::factory()->create())->get('/api/map/fonts/Noto%20Sans%20Regular/0-255.pbf')->assertOk();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://tiles.openfreemap.org/fonts/Noto%20Sans%20Regular/0-255.pbf');
    }

    public function test_a_failing_host_is_left_alone_for_a_minute(): void
    {
        Http::fake(['*' => Http::response('down', 503)]);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/api/map/planet/1/2/3.pbf')->assertStatus(502);
        $this->actingAs($user)->get('/api/map/planet/1/2/4.pbf')->assertStatus(502);

        Http::assertSentCount(1);
    }

    public function test_a_missing_tile_is_a_miss_not_an_outage(): void
    {
        Http::fake(['*' => Http::response('', 404)]);
        $user = User::factory()->create();

        $this->actingAs($user)->get('/api/map/planet/1/2/3.pbf')->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($user)->get('/api/map/planet/1/2/4.pbf')->assertNotFound();

        Http::assertSentCount(2);
    }

    public function test_paths_cannot_climb_out(): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create())->get('/api/map/planet/../../etc')->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_guests_get_nothing(): void
    {
        Http::fake();

        $this->get('/api/map/styles/positron')->assertUnauthorized();

        Http::assertNothingSent();
    }
}
