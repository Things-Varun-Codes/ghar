<?php

namespace App\Shell\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class SignedUrls
{
    /** The least time a link still has to live when a page gets it; it lives at most twice this. */
    private const TTL_MINUTES = 60;

    /**
     * Small copies of photos, and avatars: most of what a page shows, so their links change once
     * a day and browsers keep them. Originals and private pictures stay on the hour.
     */
    public const SMALL_TTL_MINUTES = 24 * 60;

    /** The Cache-Control a file fetched through a signed URL is served with, on any disk. */
    public static function cacheControl(int $seconds): string
    {
        return "private, max-age={$seconds}, immutable";
    }

    /**
     * @return array{
     *     id: int,
     *     kind: 'photo'|'video',
     *     card: string|null,
     *     thumb: string|null,
     *     medium: string|null,
     *     large: string|null,
     *     original: string,
     *     poster: string|null,
     *     pending: bool,
     *     width: int|null,
     *     height: int|null,
     *     mime_type: string|null,
     *     alt: string,
     * }
     */
    public function forMedia(Media $media, ?Media $poster = null): array
    {
        // collection_name, not mime_type: UploadedFile::fake() reports application/x-empty.
        $isVideo = $media->collection_name === 'videos';
        $isPhoto = $media->collection_name === 'photos';

        $sized = $this->urlsOf($media, $poster);

        // Conversions are queued, so thumb and medium may not exist right after upload.
        // `pending` lets the client show a placeholder instead of the full-size original.
        // card and large are left out: photos from before they existed lack them until
        // regenerated, and every reader falls back to thumb or medium.
        $pending = $isPhoto && ($sized['thumb'] === null || $sized['medium'] === null);

        return [
            'id' => $media->id,
            'kind' => $isVideo ? 'video' : 'photo',
            'card' => $sized['card'],
            'thumb' => $sized['thumb'],
            'medium' => $sized['medium'],
            'large' => $sized['large'],
            'original' => $sized['original'],
            'poster' => $sized['poster'],
            'pending' => $pending,
            'width' => $media->custom_properties['width'] ?? null,
            'height' => $media->custom_properties['height'] ?? null,
            'mime_type' => $media->mime_type,
            'alt' => $media->custom_properties['alt'] ?? '',
        ];
    }

    /**
     * Presigning for a bucket costs over a millisecond a link and a page has a hundred or more, so
     * each item's links are kept until the hour's window moves on. The local disk signs faster than
     * a cache answers.
     *
     * @return array{card: string|null, thumb: string|null, medium: string|null, large: string|null, original: string, poster: string|null}
     */
    private function urlsOf(Media $media, ?Media $poster): array
    {
        if (config("filesystems.disks.{$media->disk}.driver") !== 's3') {
            return $this->sign($media, $poster);
        }

        $window = $this->window(self::TTL_MINUTES);
        $files = array_map(
            fn (?Media $file): ?array => $file === null ? null : [$file->id, $file->disk, $file->conversions_disk, $file->file_name, $file->generated_conversions],
            [$media, $poster],
        );

        return Cache::remember(
            'signed-media:'.sha1((string) json_encode([$window['starts']->getTimestamp(), $files])),
            $window['starts']->addMinutes(self::TTL_MINUTES),
            fn (): array => $this->sign($media, $poster),
        );
    }

    /** @return array{card: string|null, thumb: string|null, medium: string|null, large: string|null, original: string, poster: string|null} */
    private function sign(Media $media, ?Media $poster): array
    {
        $sized = fn (string $conversion): ?string => $media->collection_name === 'photos' && $media->hasGeneratedConversion($conversion)
            ? $this->urlFor($media, $conversion)
            : null;

        return [
            'card' => $sized('card'),
            'thumb' => $sized('thumb'),
            'medium' => $sized('medium'),
            'large' => $sized('large'),
            'original' => $this->urlFor($media),
            'poster' => $poster === null ? null : $this->urlFor($poster, $poster->hasGeneratedConversion('medium') ? 'medium' : ''),
        ];
    }

    public function forDiskObject(string $disk, string $key, int $ttlMinutes = self::TTL_MINUTES): string
    {
        return Storage::disk($disk)->temporaryUrl($key, $this->window($ttlMinutes)['expires'], $this->options($ttlMinutes));
    }

    private function urlFor(Media $media, string $conversion = ''): string
    {
        $ttl = $conversion === '' ? self::TTL_MINUTES : self::SMALL_TTL_MINUTES;

        return $media->getTemporaryUrl($this->window($ttl)['expires'], $conversion, $this->options($ttl));
    }

    /**
     * A signature covers its start and expiry times, so signing from "now" gives every page
     * view a new URL for the same file and the browser downloads it again each time. Signing
     * from the top of a fixed window keeps the URL identical for the whole window. A URL
     * therefore lives between one and two TTLs, never less than the TTL.
     *
     * @return array{starts: CarbonImmutable, expires: CarbonImmutable}
     */
    private function window(int $ttlMinutes): array
    {
        $seconds = max(1, $ttlMinutes) * 60;
        $starts = CarbonImmutable::createFromTimestamp(intdiv(now()->getTimestamp(), $seconds) * $seconds);

        return ['starts' => $starts, 'expires' => $starts->addSeconds($seconds * 2)];
    }

    /**
     * `start_time` pins the S3 signature date to the window; `ResponseCacheControl` is signed
     * into the URL and makes the bucket answer with that header. The local disk ignores both:
     * its URL depends only on the expiry.
     *
     * @return array<string, mixed>
     */
    private function options(int $ttlMinutes): array
    {
        return [
            'start_time' => $this->window($ttlMinutes)['starts'],
            'ResponseCacheControl' => self::cacheControl($ttlMinutes * 60),
        ];
    }
}
