import { router, usePage } from '@inertiajs/react';
import { CalendarRange, ChevronDown, PieChart } from 'lucide-react';
import { useRef, useState } from 'react';
import type { DateRange } from 'react-day-picker';
import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from 'recharts';

import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useIsPhone } from '@/hooks/use-breakpoint';
import { formatPlainDate, weekStart } from '@/lib/dates';
import { scrollBehavior } from '@/lib/motion';
import { cn } from '@/lib/utils';
import { NO_CATEGORY_ICON } from '@/MiniApps/Mailbox/lib/expenseCategories';
import type { ExpenseCategory } from '@/MiniApps/Mailbox/lib/expenseCategories';
import { formatMoney, formatMoneyShort } from '@/MiniApps/Mailbox/lib/money';
import { show } from '@/routes/apps/our-exchange/expenses/groups';
import EmptyState from '@/Shell/Components/EmptyState';
import LinkableIcon from '@/Shell/linkables/LinkableIcon';

/* Minor units, repayments left out. Shaped by ExpenseSpending on the server. */
export type ExpenseSpendingData = {
    period: string;
    periods: { key: string; label: string }[];
    from: string;
    to: string;
    bucket: 'day' | 'month' | 'year';
    total: number;
    yours: number;
    over_time: { period: string; amount: number }[];
    categories: { key: string | null; amount: number }[];
};

/* Past five, the smaller categories fold into one "Other" block. */
const SHOWN_CATEGORIES = 5;

const overTimeConfig = {
    amount: { label: 'Spent', color: 'var(--mailbox-chart-1)' },
} satisfies ChartConfig;

/* A bucket's name on the axis, and in full for the tooltip. */
function periodLabel(
    period: string,
    bucket: ExpenseSpendingData['bucket'],
    full: boolean,
    acrossYears = false,
): string {
    if (bucket === 'year') {
        return period;
    }

    if (bucket === 'day') {
        return formatPlainDate(period, {
            intl: full ? { day: 'numeric', month: 'long' } : { day: 'numeric' },
        });
    }

    return formatPlainDate(`${period}-01`, {
        intl: full
            ? { month: 'long', year: 'numeric' }
            : // Across years every month carries its year: ticks skip, so January may not show.
              acrossYears
              ? { month: 'short', year: '2-digit' }
              : { month: 'short' },
    });
}

/* The picker works in local midnights; the server works in YYYY-MM-DD. */
function dayOf(date: string): Date {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(year, month - 1, day);
}

function keyOf(date: Date): string {
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export default function ExpenseSpending({
    groupId,
    spending,
    categories,
}: {
    groupId: number;
    spending: ExpenseSpendingData;
    categories: ExpenseCategory[];
}) {
    const { today } = usePage().props;
    const firstYear = Math.min(
        Number(today.slice(0, 4)),
        ...spending.periods.map((one) => Number(one.key)).filter(Boolean),
    );
    const isPhone = useIsPhone();
    const trigger = useRef<HTMLButtonElement>(null);
    const [loading, setLoading] = useState(false);
    const custom = spending.period === 'custom';
    const [picking, setPicking] = useState(false);
    const [range, setRange] = useState<DateRange | undefined>(
        custom
            ? { from: dayOf(spending.from), to: dayOf(spending.to) }
            : undefined,
    );

    const visit = (query: Record<string, string>) => {
        router.get(
            show.url(groupId, { query: { tab: 'spending', ...query } }),
            {},
            {
                only: ['spending'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    };

    // Opening starts from what's showing, so a half-picked range doesn't linger.
    const open = (next: boolean) => {
        if (next) {
            setRange(
                custom
                    ? { from: dayOf(spending.from), to: dayOf(spending.to) }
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

    const choose = (period: string | null) => {
        if (period && period !== spending.period) {
            visit({ period });
        }
    };

    const applyRange = () => {
        if (!range?.from) {
            return;
        }

        setPicking(false);
        visit({
            period: 'custom',
            from: keyOf(range.from),
            to: keyOf(range.to ?? range.from),
        });
    };

    const shown = spending.categories.slice(0, SHOWN_CATEGORIES);
    const rest = spending.categories.slice(SHOWN_CATEGORIES);
    const blocks = [
        ...shown.map((row, index) => ({
            key: row.key ?? 'none',
            amount: row.amount,
            color: `var(--mailbox-chart-${index + 1})`,
        })),
        ...(rest.length > 0
            ? [
                  {
                      key: 'other',
                      amount: rest.reduce((sum, row) => sum + row.amount, 0),
                      color: 'var(--mailbox-chart-other)',
                  },
              ]
            : []),
    ];
    const percent = (amount: number) =>
        `${Math.round((amount / spending.total) * 100)}%`;
    const acrossYears = spending.from.slice(0, 4) !== spending.to.slice(0, 4);
    const periodName = custom
        ? `${formatPlainDate(spending.from)} – ${formatPlainDate(spending.to)}`
        : (spending.periods.find((one) => one.key === spending.period)?.label ??
          '');

    return (
        <div className="mailbox-spending-stack">
            <div className="mailbox-spending-filters">
                <Popover open={picking} onOpenChange={open}>
                    <PopoverTrigger
                        ref={trigger}
                        className="mailbox-field mailbox-spending-period"
                    >
                        <CalendarRange aria-hidden="true" />
                        <span>{periodName}</span>
                        <ChevronDown aria-hidden="true" />
                    </PopoverTrigger>
                    <PopoverContent
                        align="start"
                        collisionPadding={16}
                        className="mailbox-spending-picker w-auto p-0"
                        aria-label="Choose a period"
                    >
                        <ToggleGroup
                            value={custom ? [] : [spending.period]}
                            onValueChange={(value) => {
                                if (value[0]) {
                                    setPicking(false);
                                    choose(value[0]);
                                }
                            }}
                            className="mailbox-spending-presets"
                        >
                            {spending.periods.map((one) => (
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
                            weekStartsOn={
                                weekStart() as 0 | 1 | 2 | 3 | 4 | 5 | 6
                            }
                        />
                        <div className="mailbox-spending-picker-foot">
                            <span aria-live="polite">
                                {!range?.from
                                    ? 'Tap the first day'
                                    : !range.to
                                      ? 'Now the last day'
                                      : `${formatPlainDate(keyOf(range.from))} – ${formatPlainDate(keyOf(range.to))}`}
                            </span>
                            <Button
                                onClick={applyRange}
                                disabled={!range?.from}
                            >
                                Show these dates
                            </Button>
                        </div>
                    </PopoverContent>
                </Popover>
            </div>

            <div
                className={cn(
                    'mailbox-spending-stack transition-opacity',
                    loading && 'opacity-60',
                )}
                aria-busy={loading}
            >
                {spending.total === 0 ? (
                    <EmptyState
                        icon={PieChart}
                        title="Nothing spent in this period."
                        body="Choose a longer period to see more."
                    />
                ) : (
                    <>
                        <section className="mailbox-card mailbox-spending">
                            <h3 className="mailbox-spending-title">
                                Spent together · {periodName}
                            </h3>
                            <p className="mailbox-spending-total">
                                {formatMoney(spending.total)}
                            </p>
                            <p className="mailbox-spending-sub">
                                Your share{' '}
                                <strong>{formatMoney(spending.yours)}</strong>
                            </p>
                            <ChartContainer
                                config={overTimeConfig}
                                className="mailbox-spending-chart aspect-auto h-52 w-full"
                            >
                                <BarChart
                                    accessibilityLayer
                                    data={spending.over_time}
                                    margin={{ left: 4, right: 4, top: 8 }}
                                >
                                    <CartesianGrid vertical={false} />
                                    <XAxis
                                        dataKey="period"
                                        tickLine={false}
                                        axisLine={false}
                                        tickMargin={8}
                                        minTickGap={12}
                                        tickFormatter={(value: string) =>
                                            periodLabel(
                                                value,
                                                spending.bucket,
                                                false,
                                                acrossYears,
                                            )
                                        }
                                    />
                                    <YAxis
                                        tickLine={false}
                                        axisLine={false}
                                        width={56}
                                        tickFormatter={(value: number) =>
                                            formatMoneyShort(value)
                                        }
                                    />
                                    <ChartTooltip
                                        cursor={false}
                                        content={
                                            <ChartTooltipContent
                                                labelFormatter={(_, payload) =>
                                                    periodLabel(
                                                        String(
                                                            payload[0]?.payload
                                                                ?.period ?? '',
                                                        ),
                                                        spending.bucket,
                                                        true,
                                                    )
                                                }
                                                formatter={(value) =>
                                                    formatMoney(Number(value))
                                                }
                                            />
                                        }
                                    />
                                    <Bar
                                        dataKey="amount"
                                        fill="var(--color-amount)"
                                        radius={[4, 4, 0, 0]}
                                        maxBarSize={40}
                                    />
                                </BarChart>
                            </ChartContainer>
                        </section>

                        <section className="mailbox-card mailbox-spending">
                            <h3 className="mailbox-spending-title">
                                By category
                            </h3>
                            <div
                                className="mailbox-spending-split"
                                role="img"
                                aria-label={blocks
                                    .map(
                                        (block) =>
                                            `${
                                                block.key === 'other'
                                                    ? 'Other'
                                                    : (categories.find(
                                                          (one) =>
                                                              one.key ===
                                                              block.key,
                                                      )?.label ?? 'No category')
                                            } ${percent(block.amount)}`,
                                    )
                                    .join(', ')}
                            >
                                {blocks.map((block) => (
                                    <span
                                        key={block.key}
                                        style={{
                                            flexGrow: block.amount,
                                            background: block.color,
                                        }}
                                    />
                                ))}
                            </div>
                            <ul className="mailbox-spending-list">
                                {spending.categories.map((row, index) => {
                                    const category = categories.find(
                                        (one) => one.key === row.key,
                                    );

                                    return (
                                        <li
                                            key={row.key ?? 'none'}
                                            className="mailbox-spending-row"
                                        >
                                            <span
                                                className="mailbox-spending-swatch"
                                                aria-hidden="true"
                                                style={{
                                                    background:
                                                        index < SHOWN_CATEGORIES
                                                            ? `var(--mailbox-chart-${index + 1})`
                                                            : 'var(--mailbox-chart-other)',
                                                }}
                                            />
                                            <LinkableIcon
                                                name={
                                                    category?.icon ??
                                                    NO_CATEGORY_ICON
                                                }
                                                size={16}
                                                strokeWidth={1.5}
                                                aria-hidden="true"
                                            />
                                            <span className="mailbox-spending-label">
                                                {category?.label ??
                                                    'No category'}
                                            </span>
                                            <span className="mailbox-spending-percent">
                                                {percent(row.amount)}
                                            </span>
                                            <span className="mailbox-expense-amount">
                                                {formatMoney(row.amount)}
                                            </span>
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                    </>
                )}
            </div>
        </div>
    );
}
