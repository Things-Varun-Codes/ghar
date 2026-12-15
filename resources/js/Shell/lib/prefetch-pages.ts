import { router } from '@inertiajs/react';
import { useEffect } from 'react';

/** Behind the page just opened, whose own pictures and lists come first. */
const AFTER_ARRIVAL_MS = 200;

/**
 * Fetches the pages someone is likely to open next once this one has: the bar's and sidebar's
 * places, a room's other views, a page's few doors. Only pages whose GET changes nothing.
 */
export function usePrefetchPages(
    hrefs: string[],
    path: string,
    /** How far behind someone else's change a page may open. Your own writes always drop it. */
    cacheFor: '30s' | '5m' = '30s',
): void {
    const places = hrefs.join(' ');

    useEffect(() => {
        const timer = setTimeout(
            () =>
                places
                    .split(' ')
                    .filter(Boolean)
                    .forEach((href) => router.prefetch(href, {}, { cacheFor })),
            AFTER_ARRIVAL_MS,
        );

        return () => clearTimeout(timer);
    }, [places, path, cacheFor]);
}

/**
 * Drops what was fetched ahead on the page before. Opening a postcard marks it read, and a Home
 * or Exchange fetched before that would still count it. The layout's alone: it runs after the
 * page's own effects and before any of them has fetched.
 */
export function useFreshOnArrival(path: string): void {
    useEffect(() => router.flushAll(), [path]);
}
