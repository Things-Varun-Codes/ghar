<?php

namespace App\Shell\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * Files fetched from elsewhere and kept under storage/ for a while. Bounded and disposable:
 * losing one only means fetching it again.
 */
final class DiskCache
{
    /** Measuring the whole cache is a directory scan, so it happens at most this often. */
    private const PRUNE_EVERY_SECONDS = 60;

    /** A hit marks a file as recently used, but rewrites that mark at most this often. */
    private const TOUCH_EVERY_SECONDS = 86400;

    /**
     * @param  int  $budgetBytes  Kept under this; the oldest files go first, down to three quarters of it.
     * @param  int|null  $maxAgeSeconds  How long a file is good for. Null keeps it for as long as it is used.
     */
    public function __construct(
        private readonly string $name,
        private readonly int $budgetBytes,
        private readonly ?int $maxAgeSeconds = null,
    ) {}

    /** @return array{path: string, type: string}|null */
    public function get(string $key): ?array
    {
        $base = $this->base($key);

        if (! is_file("{$base}.bin") || ! is_file("{$base}.type")) {
            return null;
        }

        $age = time() - (int) @filemtime("{$base}.bin");

        if ($this->maxAgeSeconds !== null) {
            if ($age > $this->maxAgeSeconds) {
                return null;
            }
        } elseif ($age > self::TOUCH_EVERY_SECONDS) {
            @touch("{$base}.bin");
        }

        return ['path' => "{$base}.bin", 'type' => (string) file_get_contents("{$base}.type")];
    }

    /** @return array{path: string, type: string} */
    public function put(string $key, string $bytes, string $type): array
    {
        $base = $this->base($key);

        $temp = "{$base}.".bin2hex(random_bytes(4)).'.tmp';
        file_put_contents($temp, $bytes);
        rename($temp, "{$base}.bin");
        file_put_contents("{$base}.type", $type);

        if (Cache::add("{$this->name}:pruned", true, self::PRUNE_EVERY_SECONDS)) {
            $this->prune();
        }

        return ['path' => "{$base}.bin", 'type' => $type];
    }

    public function directory(): string
    {
        $directory = storage_path("framework/cache/data/{$this->name}");
        File::ensureDirectoryExists($directory);

        return $directory;
    }

    private function base(string $key): string
    {
        return $this->directory().'/'.hash('sha256', $key);
    }

    private function prune(): void
    {
        $files = glob($this->directory().'/*.bin') ?: [];
        $total = array_sum(array_map(fn (string $f): int => (int) @filesize($f), $files));

        if ($total <= $this->budgetBytes) {
            return;
        }

        usort($files, fn (string $a, string $b): int => (int) @filemtime($a) <=> (int) @filemtime($b));

        foreach ($files as $file) {
            if ($total <= $this->budgetBytes * 3 / 4) {
                break;
            }

            $total -= (int) @filesize($file);
            @unlink($file);
            @unlink(substr($file, 0, -4).'.type');
        }
    }
}
