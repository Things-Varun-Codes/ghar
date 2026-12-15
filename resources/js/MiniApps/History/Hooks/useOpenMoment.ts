import { router } from '@inertiajs/react';
import { mutationOptions } from '@/lib/mutation';
import { MOMENT_ONLY } from '@/MiniApps/History/lib/momentVisit';
import type { HistoryEvent } from '@/MiniApps/History/lib/types';

/**
 * For a page that holds only a few fields of each moment (Map, Calendar): fetches the whole one,
 * then shows it. The URL stays put: the sheet adds `?moment=` itself, so back closes it.
 */
export function useOpenMoment(
    component: string,
    show: (moment: HistoryEvent) => void,
): (id: number) => void {
    return (id) =>
        router.reload({
            ...MOMENT_ONLY,
            data: { moment: id },
            preserveUrl: true,
            ...mutationOptions({
                component,
                action: 'moment.open',
                message: "Couldn't open that moment. Try again.",
            }),
            onSuccess: (page) => {
                const fetched = page.props.moment as HistoryEvent | null;

                if (fetched?.id === id) {
                    show(fetched);
                }
            },
        });
}
