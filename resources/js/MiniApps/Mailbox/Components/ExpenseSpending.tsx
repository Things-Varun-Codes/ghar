import { Link, router } from '@inertiajs/react';
import { PieChart } from 'lucide-react';
import { useState } from 'react';
import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from 'recharts';

import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { formatPlainDate } from '@/lib/dates';
import { cn } from '@/lib/utils';
import ExpensePeriodPicker, {
    periodName,
    periodQuery,
} from '@/MiniApps/Mailbox/Components/ExpensePeriodPicker';
import type { ExpensePeriod } from '@/MiniApps/Mailbox/Components/ExpensePeriodPicker';
import { NO_CATEGORY_ICON } from '@/MiniApps/Mailbox/lib/expenseCategories';
import type { ExpenseCategory } from '@/MiniApps/Mailbox/lib/expenseCategories';
import { formatMoney, formatMoneyShort } from '@/MiniApps/Mailbox/lib/money';
import { show } from '@/routes/apps/our-exchange/expenses/groups';
import EmptyState from '@/Shell/Components/EmptyState';
import PersonAvatar from '@/Shell/Components/PersonAvatar';
import LinkableIcon from '@/Shell/linkables/LinkableIcon';
import type { Person } from '@/types/person';

/* Minor units, repayments left out. Shaped by ExpenseSpending on the server. */
export type ExpenseSpendingData = ExpensePeriod & {
    /* "me" counts the viewer's share of each expense in the chart and categories. */
    whose: 'everyone' | 'me';
    bucket: 'day' | 'month' | 'year';
    total: number;
    yours: number;
    over_time: { period: string; amount: number }[];
    categories: { key: string | null; amount: number }[];
    /* What each person paid, refunds netted, against their share of the same expenses. */
    people: { user_id: number; paid: number; share: number }[];
};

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

/* A row's bar, as a share of the largest; a sliver still shows for anything above nothing. */
function barWidth(amount: number, largest: number): string {
    return largest <= 0
        ? '0%'
        : `${Math.max((Math.max(amount, 0) / largest) * 100, amount > 0 ? 2 : 0)}%`;
}

export default function ExpenseSpending({
    groupId,
    spending,
    categories,
    household,
    viewerId,
}: {
    groupId: number;
    spending: ExpenseSpendingData;
    categories: ExpenseCategory[];
    household: Person[];
    viewerId: number;
}) {
    const [loading, setLoading] = useState(false);
    const mine = spending.whose === 'me';

    const visit = (query: Record<string, string | undefined>) => {
        router.get(
            show.url(groupId, {
                query: {
                    tab: 'spending',
                    ...periodQuery(spending),
                    whose: mine ? 'me' : undefined,
                    ...query,
                },
            }),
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

    const shown = mine ? spending.yours : spending.total;
    const percent = (amount: number) =>
        `${Math.round((amount / shown) * 100)}%`;
    const acrossYears = spending.from.slice(0, 4) !== spending.to.slice(0, 4);
    const name = periodName(spending);
    const largestCategory = Math.max(
        0,
        ...spending.categories.map((row) => row.amount),
    );
    const largestPaid = Math.max(
        0,
        ...spending.people.map((row) => Math.max(row.paid, row.share)),
    );
    const nameOf = (id: number) =>
        id === viewerId
            ? 'You'
            : (household.find((person) => person.id === id)?.name ?? 'Someone');

    return (
        <div className="mailbox-spending-stack">
            <div className="mailbox-spending-filters">
                <ExpensePeriodPicker
                    dates={spending}
                    onChoose={({ period, from, to }) =>
                        visit({ period, from, to })
                    }
                />
                <ToggleGroup
                    value={[spending.whose]}
                    onValueChange={(value) => {
                        if (value[0] && value[0] !== spending.whose) {
                            visit({
                                whose: value[0] === 'me' ? 'me' : undefined,
                            });
                        }
                    }}
                    aria-label="Whose spending"
                    className="mailbox-spending-presets mailbox-spending-whose"
                >
                    <ToggleGroupItem value="everyone" variant="outline">
                        Everyone
                    </ToggleGroupItem>
                    <ToggleGroupItem value="me" variant="outline">
                        Just you
                    </ToggleGroupItem>
                </ToggleGroup>
            </div>

            <div
                className={cn(
                    'mailbox-spending-stack transition-opacity',
                    loading && 'opacity-60',
                )}
                aria-busy={loading}
            >
                {shown === 0 ? (
                    <EmptyState
                        icon={PieChart}
                        title={
                            mine && spending.total > 0
                                ? 'None of this was yours.'
                                : 'Nothing spent in this period.'
                        }
                        body={
                            mine && spending.total > 0
                                ? 'Switch to Everyone to see what the group spent.'
                                : 'Choose a longer period to see more.'
                        }
                    />
                ) : (
                    <>
                        <section className="mailbox-card mailbox-spending">
                            <h3 className="mailbox-spending-title">
                                {mine ? 'Your share' : 'Spent together'} ·{' '}
                                {name}
                            </h3>
                            <p className="mailbox-spending-total">
                                {formatMoney(shown)}
                            </p>
                            <p className="mailbox-spending-sub">
                                {mine ? (
                                    <>
                                        of{' '}
                                        <strong>
                                            {formatMoney(spending.total)}
                                        </strong>{' '}
                                        spent together
                                    </>
                                ) : (
                                    <>
                                        Your share{' '}
                                        <strong>
                                            {formatMoney(spending.yours)}
                                        </strong>
                                    </>
                                )}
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

                        {spending.people.length > 0 && (
                            <section className="mailbox-card mailbox-spending">
                                <h3 className="mailbox-spending-title">
                                    Who paid
                                </h3>
                                <ul className="mailbox-spending-list">
                                    {spending.people.map((row) => {
                                        const person = household.find(
                                            (one) => one.id === row.user_id,
                                        );

                                        return (
                                            <li
                                                key={row.user_id}
                                                className="mailbox-spending-person"
                                            >
                                                {person && (
                                                    <PersonAvatar
                                                        person={person}
                                                        size={32}
                                                    />
                                                )}
                                                <span className="mailbox-spending-label">
                                                    {nameOf(row.user_id)}
                                                </span>
                                                <span className="mailbox-spending-paid">
                                                    paid{' '}
                                                    <strong className="mailbox-expense-amount">
                                                        {formatMoney(row.paid)}
                                                    </strong>
                                                </span>
                                                <span
                                                    className="mailbox-spending-meter mailbox-spending-meter--pair"
                                                    aria-hidden="true"
                                                >
                                                    <span
                                                        style={{
                                                            width: barWidth(
                                                                row.paid,
                                                                largestPaid,
                                                            ),
                                                        }}
                                                    />
                                                    <span
                                                        data-share
                                                        style={{
                                                            width: barWidth(
                                                                row.share,
                                                                largestPaid,
                                                            ),
                                                        }}
                                                    />
                                                </span>
                                                <span className="mailbox-spending-share">
                                                    share{' '}
                                                    {formatMoney(row.share)}
                                                </span>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </section>
                        )}

                        <section className="mailbox-card mailbox-spending">
                            <h3 className="mailbox-spending-title">
                                By category
                            </h3>
                            <ul className="mailbox-spending-list">
                                {spending.categories.map((row) => {
                                    const category = categories.find(
                                        (one) => one.key === row.key,
                                    );

                                    return (
                                        <li key={row.key ?? 'none'}>
                                            <Link
                                                href={show.url(groupId, {
                                                    query: {
                                                        category:
                                                            row.key ?? 'none',
                                                        ...periodQuery(
                                                            spending,
                                                        ),
                                                        involving: mine
                                                            ? 'me'
                                                            : undefined,
                                                    },
                                                })}
                                                className="mailbox-spending-row"
                                            >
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
                                                <span
                                                    className="mailbox-spending-meter"
                                                    aria-hidden="true"
                                                >
                                                    <span
                                                        style={{
                                                            width: barWidth(
                                                                row.amount,
                                                                largestCategory,
                                                            ),
                                                        }}
                                                    />
                                                </span>
                                            </Link>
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
