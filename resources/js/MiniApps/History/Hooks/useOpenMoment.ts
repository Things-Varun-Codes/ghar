import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { transportFailureOptions } from '@/lib/mutation';
import { findMoment } from '@/MiniApps/History/Hooks/useFreshMoments';
import { momentIdFromUrl } from '@/MiniApps/History/lib/momentUrl';
import { MOMENT_ONLY } from '@/MiniApps/History/lib/momentVisit';
import type { HistoryEvent, MomentPreview } from '@/MiniApps/History/lib/types';

const FAILED = "Couldn't open that moment. Try again.";

/**
 * The read sheet of a page that holds only a few fields of each moment (Map, Calendar). It opens
 * at once on those fields, and fills in when the whole moment arrives.
 */
export function useOpenMoment(
    component: string,
    moment: HistoryEvent | null | undefined,
    /* Whole moments the page does hold. */
    held: HistoryEvent[] = [],
) {
    const triggerRef = useRef<HTMLElement | null>(null);
    // A late answer for a moment someone has since left must not touch the one now open.
    const wanted = useRef<number | null>(null);
    const [open, setOpen] = useState(false);
    const [preview, setPreview] = useState<MomentPreview | null>(null);
    // For while it closes: the page's own `moment` can be gone by then.
    const [copy, setCopy] = useState<HistoryEvent | null>(null);

    const id = preview?.id ?? null;
    // Read from the current props, so a reaction or a comment shows as soon as it lands.
    const event =
        findMoment(id, [], held, moment) ?? (copy?.id === id ? copy : null);

    const show = (next: MomentPreview) => {
        wanted.current = next.id;
        setPreview(next);
        setOpen(true);
    };

    const openWhole = (whole: HistoryEvent) => {
        setCopy(whole);
        show(whole);
    };

    const fetchWhole = (id: number) =>
        router.reload({
            ...MOMENT_ONLY,
            data: { moment: id },
            // The sheet has put `?moment=` there itself, so back closes it.
            preserveUrl: true,
            ...transportFailureOptions({
                component,
                action: 'moment.open',
                message: FAILED,
                onFailed: () => wanted.current === id && setOpen(false),
            }),
            onSuccess: (page) => {
                if (wanted.current !== id) {
                    return;
                }

                const whole = page.props.moment as HistoryEvent | null;

                if (whole?.id === id) {
                    setCopy(whole);
                } else {
                    // Deleted since this page was drawn.
                    setOpen(false);
                    toast.error(FAILED);
                }
            },
        });

    // Inertia drops one of two page updates that overlap, so the fetch waits until the opening
    // sheet's `?moment=` is in the address; without it a reaction would save and not show.
    const stopWaiting = useRef(() => {});
    useEffect(() => () => stopWaiting.current(), []);

    const openPreview = (next: MomentPreview) => {
        stopWaiting.current();
        stopWaiting.current = router.on('clientVisit', ({ detail }) => {
            if (momentIdFromUrl(detail.page.url) === next.id) {
                stopWaiting.current();
                fetchWhole(next.id);
            }
        });
        show(next);
    };

    return {
        openWhole,
        openPreview,
        triggerRef,
        sheet: {
            open,
            onOpenChange: setOpen,
            mode: 'read' as const,
            editingEvent: event,
            preview,
            triggerRef,
        },
    };
}
