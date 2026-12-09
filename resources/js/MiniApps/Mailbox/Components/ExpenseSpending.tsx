import { router } from '@inertiajs/react';
import { PieChart } from 'lucide-react';
import { useState } from 'react';
import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from 'recharts';

import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
} from '@/components/ui/select';
import { formatPlainDate } from '@/lib/dates';
import { cn } from '@/lib/utils';
import { NO_CATEGORY_ICON } from '@/MiniApps/Mailbox/lib/expenseCategories';
import type { ExpenseCategory } from '@/MiniApps/Mailbox/lib/expenseCategories';
import { formatMoney, formatMoneyShort } from '@/MiniApps/Mailbox/lib/money';
import { show } from '@/routes/apps/our-exchange/expenses/groups';
import EmptyState from '@/Shell/Components/EmptyState';
import PersonAvatar from '@/Shell/Components/PersonAvatar';
import LinkableIcon from '@/Shell/linkables/LinkableIcon';
import type { Person } from '@/types/person';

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
    people: { user_id: number; paid: number; share: number }[];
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
    const name = (id: number) =>
        id === viewerId
            ? 'You'
            : (household.find((person) => person.id === id)?.name ?? 'Someone');

    const choose = (period: string | null) => {
        if (!period || period === spending.period) {
            return;
        }

        router.get(
            show.url(groupId, { query: { tab: 'spending', period } }),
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

    const person = (id: number) => household.find((one) => one.id === id);
    // Most put in first; the bars scale to whoever is furthest from even.
    const balances = spending.people
        .map((row) => ({ ...row, net: row.paid - row.share }))
        .sort((a, b) => b.net - a.net);
    const widest = Math.max(1, ...balances.map((row) => Math.abs(row.net)));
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
    const periodName =
        spending.periods.find((one) => one.key === spending.period)?.label ??
        '';

    return (
        <div className="mailbox-spending-stack">
            <div className="mailbox-spending-filters">
                <Select value={spending.period} onValueChange={choose}>
                    <SelectTrigger
                        aria-label="Period"
                        className="mailbox-field"
                    >
                        {periodName}
                    </SelectTrigger>
                    <SelectContent>
                        {spending.periods.map((one) => (
                            <SelectItem key={one.key} value={one.key}>
                                {one.label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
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

                        <section className="mailbox-card mailbox-spending">
                            <h3 className="mailbox-spending-title">
                                Who put in more than their share
                            </h3>
                            <ul className="mailbox-spending-list">
                                {balances.map((row) => (
                                    <li
                                        key={row.user_id}
                                        className="mailbox-spending-person"
                                    >
                                        {person(row.user_id) && (
                                            <PersonAvatar
                                                person={person(row.user_id)!}
                                                size={24}
                                            />
                                        )}
                                        <span className="mailbox-spending-label">
                                            {name(row.user_id)}
                                        </span>
                                        <strong
                                            className="mailbox-expense-amount"
                                            data-direction={
                                                row.net > 0
                                                    ? 'in'
                                                    : row.net < 0
                                                      ? 'out'
                                                      : undefined
                                            }
                                        >
                                            {row.net === 0
                                                ? 'Even'
                                                : `${row.net > 0 ? '+' : '−'}${formatMoney(Math.abs(row.net))}`}
                                        </strong>
                                        <span
                                            className="mailbox-spending-diverge"
                                            aria-hidden="true"
                                        >
                                            <span
                                                data-direction={
                                                    row.net >= 0 ? 'in' : 'out'
                                                }
                                                style={{
                                                    width: `${(Math.abs(row.net) / widest) * 50}%`,
                                                }}
                                            />
                                        </span>
                                        <span className="mailbox-spending-paid">
                                            Paid {formatMoney(row.paid)}, share{' '}
                                            {formatMoney(row.share)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <p className="mailbox-field-helper">
                                Right of the line put in more than their share
                                in this period, left put in less. Repayments
                                aren&apos;t counted, so this isn&apos;t who owes
                                whom.
                            </p>
                        </section>
                    </>
                )}
            </div>
        </div>
    );
}
