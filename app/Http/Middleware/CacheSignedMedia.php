<?php

namespace App\Http\Middleware;

use App\Shell\Support\SignedUrls;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel serves the local media disk with `no-store`, which throws away the stable signed
 * URLs SignedUrls builds: every visit downloads every photo again. A signed media response
 * may be kept for as long as its link still works, and carries validators.
 *
 * Global, because the framework registers the /storage route outside every group.
 */
class CacheSignedMedia
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->routeIs('storage.local') || $response->getStatusCode() !== 200) {
            return $response;
        }

        $response->headers->set('Cache-Control', SignedUrls::cacheControl(max(0, $request->integer('expires') - now()->getTimestamp())));

        $path = (string) $request->route('path');
        $disk = Storage::disk('local');

        $lastModified = $disk->lastModified($path);
        $response->setLastModified((new \DateTimeImmutable)->setTimestamp($lastModified));
        // The disk's response already carries the size; stat again only if it doesn't.
        $size = $response->headers->get('Content-Length') ?? $disk->size($path);
        $response->setEtag(sha1($path.'|'.$lastModified.'|'.$size));

        $response->isNotModified($request);

        return $response;
    }
}
