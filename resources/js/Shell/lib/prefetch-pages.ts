import { router } from '@inertiajs/react';
import { useEffect } from 'react';

/** Behind the page just opened, whose own pictures and lists come first. */
const AFTER_ARRIVAL_MS = 200;

/**
 * Fetches the pages someone is likely to switch to next once this one has opened: the bar's and
 * sidebar's places, and a room's other views. Each arrival starts over: opening a postcard marks
 * it read, and a Home or Exchange fetched before that would still count it. The layout and a page
 * can both call it, since each drops what was there before either fetches.
 */
export function usePrefetchPages(
    hrefs: string[],
    path: string,
    /** How far behind someone else's change a page may open. Your own writes always drop it. */
    cacheFor: '30s' | '5m' = '30s',
): void {
    const places = hrefs.join(' ');

    useEffect(() => {
        router.flushAll();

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
