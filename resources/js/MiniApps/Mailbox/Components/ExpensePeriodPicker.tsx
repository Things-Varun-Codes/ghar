import { usePage } from '@inertiajs/react';
import { CalendarRange, ChevronDown } from 'lucide-react';
import { useRef, useState } from 'react';
import type { DateRange } from 'react-day-picker';

import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useIsPhone } from '@/hooks/use-breakpoint';
import { formatPlainDate, weekStart } from '@/lib/dates';
import { scrollBehavior } from '@/lib/motion';

/* A period as ExpenseSpending::period shapes it: a preset key or "custom", and its days. */
export type ExpensePeriod = {
    period: string;
    periods: { key: string; label: string }[];
    from: string;
    to: string;
};

/* The picker works in local midnights; the server works in YYYY-MM-DD. */
function dayOf(date: string): Date {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(year, month - 1, day);
}

function keyOf(date: Date): string {
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function periodName(dates: ExpensePeriod): string {
    return dates.period === 'custom'
        ? `${formatPlainDate(dates.from)} – ${formatPlainDate(dates.to)}`
        : (dates.periods.find((one) => one.key === dates.period)?.label ?? '');
}

/* The period query for a link or visit: a custom range carries its days. */
export function periodQuery(dates: ExpensePeriod): Record<string, string> {
    return dates.period === 'custom'
        ? { period: 'custom', from: dates.from, to: dates.to }
        : { period: dates.period };
}

/* One control for the period: it reads like a select and opens the presets and a calendar. */
export default function ExpensePeriodPicker({
    dates,
    onChoose,
    iconOnly = false,
}: {
    dates: ExpensePeriod;
    onChoose: (query: { period: string; from?: string; to?: string }) => void;
    /* In a list's toolbar: a round button like its filters, dotted once a period narrows it. */
    iconOnly?: boolean;
}) {
    const { today } = usePage().props;
    const firstYear = Math.min(
        Number(today.slice(0, 4)),
        ...dates.periods.map((one) => Number(one.key)).filter(Boolean),
    );
    const isPhone = useIsPhone();
    const trigger = useRef<HTMLButtonElement>(null);
    const custom = dates.period === 'custom';
    const [picking, setPicking] = useState(false);
    const [range, setRange] = useState<DateRange | undefined>(
        custom ? { from: dayOf(dates.from), to: dayOf(dates.to) } : undefined,
    );

    // Opening starts from what's showing, so a half-picked range doesn't linger.
    const open = (next: boolean) => {
        if (next) {
            setRange(
                custom
                    ? { from: dayOf(dates.from), to: dayOf(dates.to) }
                    : undefined,
            );
        }

        setPicking(next);

        // A phone has no room for the picker mid-page: bring the control up so it opens below.
        if (next && isPhone) {
            trigger.current?.scrollIntoView({
                block: 'start',
                behavior: scrollBehavior(),
            });
        }
    };

    const applyRange = () => {
        if (!range?.from) {
            return;
        }

        setPicking(false);
        onChoose({
            period: 'custom',
            from: keyOf(range.from),
            to: keyOf(range.to ?? range.from),
        });
    };

    return (
        <Popover open={picking} onOpenChange={open}>
            {iconOnly ? (
                <PopoverTrigger
                    ref={trigger}
                    className="shell-sort-trigger mailbox-spending-period"
                    aria-label={`Dates: ${periodName(dates)}`}
                    data-icon-only=""
                    data-changed={dates.period === 'all' ? undefined : ''}
                >
                    <CalendarRange
                        aria-hidden="true"
                        size={18}
                        strokeWidth={1.5}
                    />
                </PopoverTrigger>
            ) : (
                <PopoverTrigger
                    ref={trigger}
                    className="mailbox-field mailbox-spending-period"
                >
                    <CalendarRange aria-hidden="true" />
                    <span>{periodName(dates)}</span>
                    <ChevronDown aria-hidden="true" />
                </PopoverTrigger>
            )}
            <PopoverContent
                align={iconOnly ? 'end' : 'start'}
                collisionPadding={16}
                className="mailbox-spending-picker w-auto p-0"
                aria-label="Choose a period"
            >
                <ToggleGroup
                    value={custom ? [] : [dates.period]}
                    onValueChange={(value) => {
                        if (value[0]) {
                            setPicking(false);

                            if (value[0] !== dates.period) {
                                onChoose({ period: value[0] });
                            }
                        }
                    }}
                    className="mailbox-spending-presets"
                >
                    {dates.periods.map((one) => (
                        <ToggleGroupItem
                            key={one.key}
                            value={one.key}
                            size="sm"
                            variant="outline"
                        >
                            {one.label}
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
                <Calendar
                    mode="range"
                    resetOnSelect
                    selected={range}
                    onSelect={setRange}
                    captionLayout="dropdown"
                    defaultMonth={
                        range?.from ?? dayOf(today.slice(0, 8) + '01')
                    }
                    startMonth={dayOf(`${firstYear}-01-01`)}
                    endMonth={dayOf(today)}
                    disabled={{ after: dayOf(today) }}
                    weekStartsOn={weekStart() as 0 | 1 | 2 | 3 | 4 | 5 | 6}
                />
                <div className="mailbox-spending-picker-foot">
                    <span aria-live="polite">
                        {!range?.from
                            ? 'Tap the first day'
                            : !range.to
                              ? 'Now the last day'
                              : `${formatPlainDate(keyOf(range.from))} – ${formatPlainDate(keyOf(range.to))}`}
                    </span>
                    <Button onClick={applyRange} disabled={!range?.from}>
                        Show these dates
                    </Button>
                </div>
            </PopoverContent>
        </Popover>
    );
}
