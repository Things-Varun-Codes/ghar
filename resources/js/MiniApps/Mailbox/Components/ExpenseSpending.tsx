import { PieChart } from 'lucide-react';
import type { ReactNode } from 'react';

import { formatPlainDate } from '@/lib/dates';
import { NO_CATEGORY_ICON } from '@/MiniApps/Mailbox/lib/expenseCategories';
import type { ExpenseCategory } from '@/MiniApps/Mailbox/lib/expenseCategories';
import { formatMoney } from '@/MiniApps/Mailbox/lib/money';
import EmptyState from '@/Shell/Components/EmptyState';
import PersonAvatar from '@/Shell/Components/PersonAvatar';
import LinkableIcon from '@/Shell/linkables/LinkableIcon';
import type { Person } from '@/types/person';

/* Minor units, repayments left out. Months are YYYY-MM, newest first. */
export type ExpenseSpendingData = {
    categories: { key: string | null; amount: number }[];
    people: { user_id: number; amount: number }[];
    months: { month: string; amount: number }[];
};

type Row = { key: string; label: ReactNode; amount: number };

/* One measure as bars: each bar's length against the largest, its amount always written beside it. */
function Bars({ title, rows }: { title: string; rows: Row[] }) {
    const largest = Math.max(...rows.map((row) => row.amount), 1);

    return (
        <section className="mailbox-card mailbox-spending">
            <h3 className="mailbox-spending-title">{title}</h3>
            <ul className="mailbox-spending-list">
                {rows.map((row) => (
                    <li key={row.key} className="mailbox-spending-row">
                        <span className="mailbox-spending-label">
                            {row.label}
                        </span>
                        <span
                            className="mailbox-spending-track"
                            aria-hidden="true"
                        >
                            <span
                                className="mailbox-spending-bar"
                                style={{
                                    width: `${(row.amount / largest) * 100}%`,
                                }}
                            />
                        </span>
                        <span className="mailbox-expense-amount">
                            {formatMoney(row.amount)}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}

export default function ExpenseSpending({
    spending,
    categories,
    household,
    viewerId,
    today,
}: {
    spending: ExpenseSpendingData;
    categories: ExpenseCategory[];
    household: Person[];
    viewerId: number;
    today: string;
}) {
    if (spending.categories.length === 0) {
        return (
            <EmptyState
                icon={PieChart}
                title="Nothing spent yet."
                body="Where the money goes shows here once there are expenses."
            />
        );
    }

    return (
        <div className="mailbox-spending-stack">
            <Bars
                title="By category"
                rows={spending.categories.map(({ key, amount }) => {
                    const category = categories.find((one) => one.key === key);

                    return {
                        key: key ?? 'none',
                        amount,
                        label: (
                            <>
                                <LinkableIcon
                                    name={category?.icon ?? NO_CATEGORY_ICON}
                                    size={16}
                                    strokeWidth={1.5}
                                    aria-hidden="true"
                                />
                                <span className="truncate">
                                    {category?.label ?? 'No category'}
                                </span>
                            </>
                        ),
                    };
                })}
            />
            <Bars
                title="Each person's share"
                rows={spending.people.map(({ user_id, amount }) => {
                    const person = household.find((one) => one.id === user_id);

                    return {
                        key: String(user_id),
                        amount,
                        label: (
                            <>
                                {person && (
                                    <PersonAvatar person={person} size={20} />
                                )}
                                <span className="truncate">
                                    {user_id === viewerId
                                        ? 'You'
                                        : (person?.name ?? 'Someone')}
                                </span>
                            </>
                        ),
                    };
                })}
            />
            <Bars
                title="By month"
                rows={spending.months.map(({ month, amount }) => ({
                    key: month,
                    amount,
                    label: formatPlainDate(`${month}-01`, {
                        intl:
                            month.slice(0, 4) === today.slice(0, 4)
                                ? { month: 'long' }
                                : { month: 'short', year: 'numeric' },
                    }),
                }))}
            />
        </div>
    );
}
