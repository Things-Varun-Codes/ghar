import { fireEvent, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import type { CalendarMoment } from '@/MiniApps/History/lib/types';
import DayEventMenu from './DayEventMenu';

const moment = (id: number, title: string): CalendarMoment => ({
    id,
    date: '2026-06-04',
    date_label: '4 Jun 2026',
    title,
    location_name: null,
    thumb: null,
    media_count: 0,
});

it('opens on a day with several moments and opens the one picked', async () => {
    const onOpen = vi.fn();
    render(
        <DayEventMenu
            month={6}
            day={4}
            size="compact"
            todayClass=""
            onOpen={onOpen}
            events={[moment(1, 'Breakfast'), moment(2, 'Dinner')]}
        />,
    );

    fireEvent.click(screen.getByRole('button'));
    fireEvent.click(await screen.findByRole('menuitem', { name: /Dinner/ }));

    expect(onOpen).toHaveBeenCalledWith(
        expect.objectContaining({ id: 2 }),
        expect.anything(),
    );
});
