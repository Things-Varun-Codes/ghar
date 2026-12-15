import { router } from '@inertiajs/react';
import { renderHook } from '@testing-library/react';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { useFreshOnArrival, usePrefetchPages } from './prefetch-pages';

vi.mock('@inertiajs/react', () => ({
    router: { prefetch: vi.fn(), flushAll: vi.fn() },
}));

beforeEach(() => vi.useFakeTimers());
afterEach(() => {
    vi.useRealTimers();
    vi.clearAllMocks();
});

it('fetches each place again on every arrival', () => {
    const { rerender } = renderHook(
        ({ path }) => usePrefetchPages(['/dashboard', '/apps/a'], path),
        { initialProps: { path: '/apps/b' } },
    );

    expect(router.prefetch).not.toHaveBeenCalled();
    vi.runAllTimers();
    expect(vi.mocked(router.prefetch).mock.calls).toEqual([
        ['/dashboard', {}, { cacheFor: '30s' }],
        ['/apps/a', {}, { cacheFor: '30s' }],
    ]);

    // New props on the same page (a filter, a poll) are not an arrival.
    rerender({ path: '/apps/b' });
    vi.runAllTimers();
    expect(router.prefetch).toHaveBeenCalledTimes(2);

    rerender({ path: '/apps/b/1' });
    vi.runAllTimers();
    expect(router.prefetch).toHaveBeenCalledTimes(4);
});

it('fetches nothing for a page left straight away', () => {
    const { unmount } = renderHook(() => usePrefetchPages(['/apps/a'], '/'));

    unmount();
    vi.runAllTimers();

    expect(router.prefetch).not.toHaveBeenCalled();
});

it("drops what was fetched before an arrival, and keeps what the page's own hook fetches", () => {
    const { rerender } = renderHook(
        ({ path }) => {
            usePrefetchPages(['/apps/a/2'], path);
            useFreshOnArrival(path);
        },
        { initialProps: { path: '/apps/a' } },
    );
    vi.runAllTimers();

    expect(router.flushAll).toHaveBeenCalledTimes(1);
    expect(vi.mocked(router.flushAll).mock.invocationCallOrder[0]).toBeLessThan(
        vi.mocked(router.prefetch).mock.invocationCallOrder[0],
    );

    // A tab on the same page: what is ready stays ready.
    rerender({ path: '/apps/a' });
    expect(router.flushAll).toHaveBeenCalledTimes(1);

    rerender({ path: '/apps/b' });
    expect(router.flushAll).toHaveBeenCalledTimes(2);
});
