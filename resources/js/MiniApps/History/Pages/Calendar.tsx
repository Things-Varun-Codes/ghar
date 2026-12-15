import { router, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useIsPhone } from '@/hooks/use-breakpoint';
import { monthNames } from '@/lib/dates';
import { count } from '@/lib/plural';
import CalendarMonth from '@/MiniApps/History/Components/CalendarMonth';
import EventSheet from '@/MiniApps/History/Components/EventSheet';
import OnThisDayStrip from '@/MiniApps/History/Components/OnThisDayStrip';
import {
    findMoment,
    useFreshMoments,
} from '@/MiniApps/History/Hooks/useFreshMoments';
import { useMomentFromUrl } from '@/MiniApps/History/Hooks/useMomentFromUrl';
import { useOpenMoment } from '@/MiniApps/History/Hooks/useOpenMoment';
import HistoryLayout from '@/MiniApps/History/Layouts/HistoryLayout';
import type {
    CalendarMoment,
    HistoryEvent,
    MemberBirthday,
} from '@/MiniApps/History/lib/types';
import { calendar } from '@/routes/apps/our-history';
import EmptyState from '@/Shell/Components/EmptyState';
import { usePrefetchPages } from '@/Shell/lib/prefetch-pages';

type Props = {
    events: CalendarMoment[];
    onThisDay: HistoryEvent[];
    year: number;
    availableYears: number[];
    birthdays: MemberBirthday[];
    moment?: HistoryEvent | null;
};

/** Bucket events into month → day → events[], parsing the 'YYYY-MM-DD' string
 *  by splitting on '-' (never new Date(str) — UTC-parse off-by-one for users ahead of UTC). */
function buildMonthMaps(
    events: CalendarMoment[],
): Map<number, Map<number, CalendarMoment[]>> {
    const byMonth = new Map<number, Map<number, CalendarMoment[]>>();

    for (const e of events) {
        const parts = e.date.split('-');
        const month = Number(parts[1]);
        const day = Number(parts[2]);

        if (!byMonth.has(month)) {
            byMonth.set(month, new Map());
        }

        const dayMap = byMonth.get(month)!;

        if (!dayMap.has(day)) {
            dayMap.set(day, []);
        }

        dayMap.get(day)!.push(e);
    }

    return byMonth;
}

const EMPTY_DAY_MAP = new Map<number, CalendarMoment[]>();

export default function Calendar({
    events,
    onThisDay,
    year,
    availableYears,
    birthdays,
    moment,
}: Props) {
    const isMobile = useIsPhone();

    const lastTriggerRef = useRef<HTMLElement | null>(null);
    const [sheetOpen, setSheetOpen] = useState(false);
    // The id, not a copy: the sheet reads the moment from the current props, so a reaction or
    // a comment shows as soon as the fresh moment comes back. The copy is for while it closes.
    const [openId, setOpenId] = useState<number | null>(null);
    const [openedCopy, setOpenedCopy] = useState<HistoryEvent | null>(null);
    const fresh = useFreshMoments(moment, [], onThisDay);
    const selectedEvent =
        findMoment(openId, [], fresh.others, moment) ?? openedCopy;
    const show = (event: HistoryEvent) => {
        setOpenId(event.id);
        setOpenedCopy(event);
        setSheetOpen(true);
    };
    const fetchMoment = useOpenMoment('History/Calendar', show);
    // The menu row unmounts on close, so multi-event days return focus to the day cell passed in
    // here.
    const openDay = (day: CalendarMoment, triggerEl?: HTMLElement | null) => {
        lastTriggerRef.current =
            triggerEl !== undefined
                ? triggerEl
                : (document.activeElement as HTMLElement | null);
        fetchMoment(day.id);
    };

    useMomentFromUrl(moment, onThisDay, show);

    const byMonth = useMemo(() => buildMonthMaps(events), [events]);

    // The household's day, not this device's.
    const [todayYear, todayMonth, todayDay] = usePage()
        .props.today.split('-')
        .map(Number);

    const todayMonthDay =
        todayYear === year ? { month: todayMonth, day: todayDay } : null;

    const monthsWithEvents = Array.from(byMonth.keys()).sort((a, b) => b - a);
    const defaultMonth =
        monthsWithEvents.length > 0
            ? monthsWithEvents[0]
            : todayYear === year
              ? todayMonth
              : 1;

    const [selMonth, setSelMonth] = useState(defaultMonth);

    const [trackedYear, setTrackedYear] = useState(year);

    if (trackedYear !== year) {
        setTrackedYear(year);
        setSelMonth(defaultMonth);
    }

    const selChipRef = useRef<HTMLButtonElement | null>(null);
    useEffect(() => {
        selChipRef.current?.scrollIntoView({
            inline: 'center',
            block: 'nearest',
        });
    }, [selMonth, isMobile]);

    const minYear = availableYears.length ? Math.min(...availableYears) : year;
    const prevDisabled = year <= minYear;
    const nextDisabled = year >= todayYear;
    usePrefetchPages(
        prevDisabled ? [] : [calendar.url({ query: { year: year - 1 } })],
        String(year),
        '5m',
    );
    const goYear = (y: number) =>
        router.get(
            calendar.url({ query: { year: y } }),
            {},
            { preserveScroll: true, preserveState: false },
        );

    const hasAnyEvents = availableYears.length > 0;
    const yearIsEmpty = events.length === 0;

    const momentCount = events.length > 0 ? count(events.length, 'moment') : '';

    return (
        <HistoryLayout
            activeTab="calendar"
            count={
                <span className="font-sans text-(length:--text-body) text-(--history-ink-soft)">
                    {momentCount}
                </span>
            }
            controls={
                <div className="history-cal-yearnav">
                    <button
                        type="button"
                        className="history-cal-navbtn shell-press"
                        onClick={() => goYear(year - 1)}
                        disabled={prevDisabled}
                        aria-label="Previous year"
                    >
                        <ChevronLeft
                            size={18}
                            strokeWidth={1.5}
                            aria-hidden="true"
                        />
                    </button>
                    <span className="history-cal-year-label">{year}</span>
                    <button
                        type="button"
                        className="history-cal-navbtn shell-press"
                        onClick={() => goYear(year + 1)}
                        disabled={nextDisabled}
                        aria-label="Next year"
                    >
                        <ChevronRight
                            size={18}
                            strokeWidth={1.5}
                            aria-hidden="true"
                        />
                    </button>
                </div>
            }
        >
            <OnThisDayStrip
                events={fresh.others}
                onOpen={(e) => {
                    lastTriggerRef.current =
                        document.activeElement as HTMLElement | null;
                    show(e);
                }}
            />

            {yearIsEmpty ? (
                <EmptyState
                    title={
                        hasAnyEvents
                            ? `Nothing from ${year} yet`
                            : 'No moments yet'
                    }
                    body={
                        hasAnyEvents
                            ? 'Use the year arrows to find a year with moments.'
                            : 'Add a moment from the Timeline and it will show on its date here.'
                    }
                />
            ) : isMobile ? (
                // Real tabs: arrows move between months, Enter or a tap picks one.
                <Tabs
                    value={selMonth}
                    onValueChange={(m) => setSelMonth(m as number)}
                    className="contents"
                >
                    <TabsList
                        aria-label="Pick a month"
                        className="history-cal-picker flex w-full items-center"
                    >
                        {monthNames('short').map((abbr, i) => {
                            const m = i + 1;
                            const hasEvents = (byMonth.get(m)?.size ?? 0) > 0;
                            const selected = m === selMonth;

                            return (
                                <TabsTrigger
                                    key={m}
                                    value={m}
                                    ref={selected ? selChipRef : undefined}
                                    className={[
                                        'history-cal-chip shell-press',
                                        selected && 'history-cal-chip--sel',
                                        !hasEvents && 'history-cal-chip--none',
                                    ]
                                        .filter(Boolean)
                                        .join(' ')}
                                >
                                    {abbr}
                                    {hasEvents && (
                                        <>
                                            <span
                                                className="history-cal-chip-dot"
                                                aria-hidden="true"
                                            />
                                            <span className="sr-only">
                                                {' '}
                                                (has moments)
                                            </span>
                                        </>
                                    )}
                                </TabsTrigger>
                            );
                        })}
                    </TabsList>
                    <TabsContent value={selMonth}>
                        <CalendarMonth
                            year={year}
                            month={selMonth}
                            eventsByDay={byMonth.get(selMonth) ?? EMPTY_DAY_MAP}
                            size="large"
                            todayMonthDay={todayMonthDay}
                            onOpen={openDay}
                        />
                    </TabsContent>
                </Tabs>
            ) : (
                <div className="history-cal-year">
                    {Array.from({ length: 12 }, (_, i) => {
                        const m = i + 1;

                        return (
                            <CalendarMonth
                                key={m}
                                year={year}
                                month={m}
                                eventsByDay={byMonth.get(m) ?? EMPTY_DAY_MAP}
                                size="compact"
                                todayMonthDay={todayMonthDay}
                                onOpen={openDay}
                            />
                        );
                    })}
                </div>
            )}

            <EventSheet
                open={sheetOpen}
                onOpenChange={setSheetOpen}
                mode="read"
                editingEvent={selectedEvent}
                triggerRef={lastTriggerRef}
                birthdays={birthdays}
            />
        </HistoryLayout>
    );
}
