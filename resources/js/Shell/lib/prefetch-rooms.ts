import { router } from '@inertiajs/react';
import { useEffect } from 'react';

/** Behind the page just opened, whose own pictures and lists come first. */
const AFTER_ARRIVAL_MS = 200;

/**
 * Fetches the places the bar and sidebar lead to once a page has opened, so switching rooms is
 * instant. Each arrival starts over: opening a postcard marks it read, and a Home or Exchange
 * fetched before that would still count it.
 */
export function usePrefetchRooms(hrefs: string[], path: string): void {
    const places = hrefs.join(' ');

    useEffect(() => {
        router.flushAll();

        const timer = setTimeout(
            () =>
                places
                    .split(' ')
                    .filter(Boolean)
                    .forEach((href) => router.prefetch(href)),
            AFTER_ARRIVAL_MS,
        );

        return () => clearTimeout(timer);
    }, [places, path]);
}
