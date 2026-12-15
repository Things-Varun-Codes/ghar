<?php

namespace App\MiniApps\Corner\Support;

use App\Shell\Support\DiskCache;
use App\Shell\Support\Http\SafeFetcher;
use Illuminate\Support\Facades\Cache;

/**
 * Pictures shown in Corner are fetched from where they live and kept on disk for a while, so
 * pages never make the browser contact another site and a repeat view is instant. The cache is
 * bounded and disposable: losing it only means fetching again.
 */
class PictureCache
{
    public const TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'];

    private const MAX_BYTES = 5 * 1024 * 1024;

    private const BUDGET_BYTES = 64 * 1024 * 1024;

    /** A picture that couldn't be fetched isn't tried again for this long. */
    private const MISS_SECONDS = 600;

    private readonly DiskCache $disk;

    public function __construct(private readonly SafeFetcher $fetcher)
    {
        $this->disk = new DiskCache('corner-pictures', self::BUDGET_BYTES);
    }

    /** @return array{path: string, type: string}|null */
    public function get(string $url): ?array
    {
        $stored = $this->disk->get($url);
        if ($stored !== null) {
            return $stored;
        }

        $hash = hash('sha256', $url);

        // One fetch per picture: a page full of the same cold picture waits for the first, then
        // finds what it stored.
        return Cache::lock("corner-picture:{$hash}", 20)->block(15, function () use ($url, $hash): ?array {
            return $this->disk->get($url) ?? $this->fetch($url, $hash);
        });
    }

    /** @return array{path: string, type: string}|null */
    private function fetch(string $url, string $hash): ?array
    {
        if (Cache::has("corner-picture-miss:{$hash}")) {
            return null;
        }

        $fetched = $this->fetcher->get($url, self::TYPES, self::MAX_BYTES);
        // What the bytes are, not what the server called them.
        $type = $fetched === null ? null : (new \finfo(FILEINFO_MIME_TYPE))->buffer($fetched->body);

        if ($fetched === null || ! in_array($type, self::TYPES, true)) {
            Cache::put("corner-picture-miss:{$hash}", true, self::MISS_SECONDS);

            return null;
        }

        return $this->put($url, $fetched->body, $type);
    }

    /**
     * Keeps a picture as if it had been fetched. The sample data uses this so pages show
     * pictures without reaching the network.
     *
     * @return array{path: string, type: string}
     */
    public function put(string $url, string $bytes, string $type): array
    {
        $stored = $this->disk->put($url, $bytes, $type);
        Cache::forget('corner-picture-miss:'.hash('sha256', $url));

        return $stored;
    }

    public function directory(): string
    {
        return $this->disk->directory();
    }
}
