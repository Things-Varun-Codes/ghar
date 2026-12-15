import { act, renderHook } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import { testMoment } from '@/MiniApps/History/lib/testMoment';
import { useOpenMoment } from './useOpenMoment';

const { reload, error, listeners } = vi.hoisted(() => ({
    reload: vi.fn(),
    error: vi.fn(),
    listeners: new Set<(event: unknown) => void>(),
}));

vi.mock('@inertiajs/react', () => ({
    router: {
        reload,
        on: (_: string, fn: (event: unknown) => void) => {
            listeners.add(fn);

            return () => listeners.delete(fn);
        },
    },
}));
vi.mock('sonner', () => ({ toast: { error } }));
vi.mock('@sentry/react', () => ({ captureException: vi.fn() }));

const day = (id: number) => ({ id, date_label: '4 Jun 2024', title: 'Lake' });
const mount = () => renderHook(() => useOpenMoment('History/Calendar', null));
/* The sheet's own push, once Inertia has finished it. */
const addressSet = (id: number) =>
    [...listeners].forEach((fn) =>
        fn({ detail: { page: { url: `/calendar?moment=${id}` } } }),
    );
const visit = (n: number) => reload.mock.calls[n][0];

beforeEach(() => {
    vi.clearAllMocks();
    listeners.clear();
});

it('opens at once on what the page knows, then fills in', () => {
    const { result } = mount();
    act(() => result.current.openPreview(day(7)));

    expect(result.current.sheet).toMatchObject({
        open: true,
        editingEvent: null,
        preview: { id: 7, title: 'Lake' },
    });
    // Overlapping the sheet's push would lose `?moment=` from the address.
    expect(reload).not.toHaveBeenCalled();
    addressSet(7);
    expect(reload).toHaveBeenCalledOnce();

    const whole = testMoment({ id: 7 });
    act(() => visit(0).onSuccess({ props: { moment: whole } }));

    expect(result.current.sheet.editingEvent).toBe(whole);
});

it('closes and says so when the moment is gone or the request fails', () => {
    const { result } = mount();

    act(() => result.current.openPreview(day(7)));
    addressSet(7);
    act(() => visit(0).onSuccess({ props: { moment: null } }));
    expect(result.current.sheet.open).toBe(false);

    act(() => result.current.openPreview(day(7)));
    addressSet(7);
    act(() => void visit(1).onNetworkError(new Error('offline')));
    expect(result.current.sheet.open).toBe(false);
    expect(error).toHaveBeenCalledTimes(2);
});

it('ignores a late answer for a moment opened before this one', () => {
    const { result } = mount();
    act(() => result.current.openPreview(day(7)));
    addressSet(7);
    act(() => result.current.openPreview(day(8)));
    addressSet(8);

    const whole = testMoment({ id: 8 });
    act(() => visit(1).onSuccess({ props: { moment: whole } }));
    act(() => visit(0).onSuccess({ props: { moment: testMoment({ id: 7 }) } }));
    act(() => void visit(0).onNetworkError(new Error('offline')));

    expect(result.current.sheet.editingEvent).toBe(whole);
    expect(result.current.sheet.open).toBe(true);
});
