<?php

namespace App\Shell\Services;

use App\Shell\Support\DiskCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The map's style, fonts, icons and tiles, fetched from the tile host (OpenFreeMap unless
 * MAP_TILES_URL says otherwise) so the host never sees who in the household looked where.
 * JSON documents name the host in their URLs; those are rewritten to come back through here.
 */
class MapTiles
{
    private const DOWN_KEY = 'map-tiles:down';

    private const BUDGET_BYTES = 64 * 1024 * 1024;

    /** Tile paths are dated, but the fonts' aren't, so nothing is kept for good. */
    private const KEEP_SECONDS = 30 * 86400;

    private readonly DiskCache $disk;

    public function __construct()
    {
        $this->disk = new DiskCache('map-tiles', self::BUDGET_BYTES, self::KEEP_SECONDS);
    }

    /** @return array{status: int, body: string, type: string}|null Null while the host is down. */
    public function fetch(string $path): ?array
    {
        $url = self::upstream().'/'.implode('/', array_map(rawurlencode(...), explode('/', $path)));

        $key = 'map-tiles:json:'.sha1($url);
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return self::pointedHere($cached);
        }

        $kept = $this->disk->get($url);
        // False when the file was pruned in between.
        $body = $kept === null ? false : @file_get_contents($kept['path']);
        if ($kept !== null && $body !== false) {
            return ['status' => 200, 'body' => $body, 'type' => $kept['type']];
        }

        if (Cache::has(self::DOWN_KEY)) {
            return null;
        }

        try {
            // Short, so a hung host can't hold the few php-fpm workers the app shares with it.
            $response = Http::timeout(3)->get($url);
        } catch (Throwable) {
            $response = null;
        }

        if ($response === null || $response->serverError()) {
            Cache::put(self::DOWN_KEY, true, 60);

            return null;
        }

        $type = $response->header('Content-Type') ?: 'application/octet-stream';
        $found = ['status' => $response->status(), 'body' => $response->body(), 'type' => $type];

        if (! $response->successful()) {
            return $found;
        }

        if (str_contains($type, 'json')) {
            // The style and tile index name dated tile paths, so they're kept only an hour.
            Cache::put($key, $found, 3600);

            return self::pointedHere($found);
        }

        $this->disk->put($url, $found['body'], $type);

        return $found;
    }

    /**
     * Done on the way out, never cached: the address is the one this viewer opened Ghar at, and a
     * home can have several. Absolute, because the map's worker can't resolve a relative URL.
     *
     * @param  array{status: int, body: string, type: string}  $json
     * @return array{status: int, body: string, type: string}
     */
    private static function pointedHere(array $json): array
    {
        $upstream = self::upstream();
        $here = url('/api/map');
        $json['body'] = str_replace([$upstream, str_replace('/', '\/', $upstream)], [$here, str_replace('/', '\/', $here)], $json['body']);

        return $json;
    }

    private static function upstream(): string
    {
        return rtrim((string) config('services.map.url'), '/');
    }
}
