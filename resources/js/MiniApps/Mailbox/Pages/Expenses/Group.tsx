import { Link, usePage } from '@inertiajs/react';
import {
    ChevronRight,
    HandCoins,
    Plus,
    ReceiptText,
    StickyNote,
    Undo2,
    UserRound,
} from 'lucide-react';
import { lazy, Suspense, useEffect, useMemo } from 'react';

import { Button } from '@/components/ui/button';
import { useSheetSession } from '@/hooks/use-sheet-session';
import { formatPlainDate } from '@/lib/dates';
import { scrollBehavior } from '@/lib/motion';
import { cn } from '@/lib/utils';
import ExpenseActivityList from '@/MiniApps/Mailbox/Components/ExpenseActivityList';
import ExpenseFaces from '@/MiniApps/Mailbox/Components/ExpenseFaces';
import ExpenseGroupMenu from '@/MiniApps/Mailbox/Components/ExpenseGroupMenu';
import type { ExpenseGroupAbilities } from '@/MiniApps/Mailbox/Components/ExpenseGroupMenu';
import type { ExpenseGroup } from '@/MiniApps/Mailbox/Components/ExpenseGroupSheet';
import ExpensePeriodPicker, {
    periodName,
} from '@/MiniApps/Mailbox/Components/ExpensePeriodPicker';
import type { ExpensePeriod } from '@/MiniApps/Mailbox/Components/ExpensePeriodPicker';
import ExpenseSettleSheet from '@/MiniApps/Mailbox/Components/ExpenseSettleSheet';
import type { ExpensePayment } from '@/MiniApps/Mailbox/Components/ExpenseSettleSheet';
import ExpenseSheet from '@/MiniApps/Mailbox/Components/ExpenseSheet';
import type { ExpensePayload } from '@/MiniApps/Mailbox/Components/ExpenseSheet';
import type { ExpenseSpendingData } from '@/MiniApps/Mailbox/Components/ExpenseSpending';
import MailboxLayout, {
    MAILBOX_ROOM,
} from '@/MiniApps/Mailbox/Layouts/MailboxLayout';
import type { ExpenseActivity } from '@/MiniApps/Mailbox/lib/expenseActivity';
import { NO_CATEGORY_ICON } from '@/MiniApps/Mailbox/lib/expenseCategories';
import { categoryLabel as labelOf } from '@/MiniApps/Mailbox/lib/expenseCategories';
import type { ExpenseCategory } from '@/MiniApps/Mailbox/lib/expenseCategories';
import { formatMoney } from '@/MiniApps/Mailbox/lib/money';
import { namesFor } from '@/MiniApps/Mailbox/lib/names';
import {
    index,
    show as showExpense,
} from '@/routes/apps/our-exchange/expenses';
import { show } from '@/routes/apps/our-exchange/expenses/groups';
import CursorListBody from '@/Shell/Components/CursorListBody';
import EmptyState from '@/Shell/Components/EmptyState';
import Fab from '@/Shell/Components/Fab';
import ListNavBand from '@/Shell/Components/ListNavBand';
import LoadingState from '@/Shell/Components/LoadingState';
import Page from '@/Shell/Components/Page';
import PersonAvatar from '@/Shell/Components/PersonAvatar';
import SegmentedTabs from '@/Shell/Components/SegmentedTabs';
import { useListNavigation } from '@/Shell/Hooks/useListNavigation';
import { usePrefetchPages } from '@/Shell/lib/prefetch-pages';
import LinkableIcon from '@/Shell/linkables/LinkableIcon';
import type { Paginated } from '@/types/paginated';
import type { Person } from '@/types/person';

type Tab = 'expenses' | 'activity' | 'spending';

const loadSpending = () =>
    import('@/MiniApps/Mailbox/Components/ExpenseSpending');

// The charts are most of this page's code, and only this tab draws one.
const ExpenseSpending = lazy(loadSpending);

const TABS: { key: Tab; label: string }[] = [
    { key: 'expenses', label: 'Expenses' },
    { key: 'spending', label: 'Spending' },
    { key: 'activity', label: 'Activity' },
];

type Props = {
    group: ExpenseGroup & { can: ExpenseGroupAbilities };
    members: Person[];
    /* Everyone, for naming someone in the activity who has since left the group. */
    household: Person[];
    expenses: Paginated<ExpensePayload>;
    sort: string;
    q: string | null;
    categories: ExpenseCategory[];
    /* The latest titles and their categories, newest first, whatever the list is showing. */
    category_history: { title: string; category: string; created_at: string }[];
    /* The keys this group's expenses have: what the filter offers. */
    used_categories: string[];
    /* A key, "none" or null for all. */
    category: string | null;
    /* Who paid for anything here, refunds aside, by user id: what the people filter offers. */
    payers: number[];
    paid_by: number | null;
    /* Only the rows that move the viewer's balance. */
    involving: boolean;
    /* Minor units: what the group spent, repayments aside, and the viewer's share of it. */
    totals: { spent: number; yours: number };
    /* Each person's balance in the group: positive when they are owed. */
    nets: { user_id: number; net: number }[];
    /* The fewest payments that settle the group. */
    suggestions: ExpensePayment[];
    tab: Tab;
    activity: ExpenseActivity[] | null;
    /* The list's period, on the expenses tab: "all" shows everything. */
    dates: ExpensePeriod | null;
    spending: ExpenseSpendingData | null;
    focus: number | null;
};

const ALL = 'all';
const INVOLVING = 'involving';

const SORT_ITEMS = [
    { key: 'recent', label: 'Newest first' },
    { key: 'oldest', label: 'Oldest first' },
    { key: 'largest', label: 'Largest first' },
    { key: 'smallest', label: 'Smallest first' },
];

/* The viewer's part of one expense. What they owe overall is the slip's to say, not a line's. */
function ViewerShare({
    expense,
    viewerId,
}: {
    expense: ExpensePayload;
    viewerId: number;
}) {
    const own =
        expense.shares.find((share) => share.user_id === viewerId)?.amount ?? 0;

    if (expense.refund_of_id !== null) {
        return (
            <span className="mailbox-expense-words">
                {own === 0
                    ? 'not involved'
                    : `you get back ${formatMoney(-own)}`}
            </span>
        );
    }

    return (
        <span className="mailbox-expense-words">
            {own === 0
                ? 'not involved'
                : own === expense.amount
                  ? 'all yours'
                  : `your share ${formatMoney(own)}`}
        </span>
    );
}

/* The day and month, and the year only when it isn't this one. */
function shortDate(date: string, today: string): string {
    return formatPlainDate(date, {
        intl:
            date.slice(0, 4) === today.slice(0, 4)
                ? { day: 'numeric', month: 'short' }
                : { day: 'numeric', month: 'short', year: 'numeric' },
    });
}

export default function ExpensesGroup({
    group,
    members,
    household,
    expenses,
    sort,
    q,
    categories,
    category_history: categoryHistory,
    used_categories: usedCategories,
    category: categoryFilter,
    payers,
    paid_by: paidBy,
    involving,
    nets,
    totals,
    suggestions,
    tab,
    activity,
    dates,
    spending,
    focus,
}: Props) {
    const { auth, today } = usePage().props;
    const viewerId = auth.user?.id ?? 0;
    const navigation = useListNavigation();
    const adding = useSheetSession<true>();
    const history = useMemo(
        () =>
            categoryHistory.map(({ title, category, created_at }) => ({
                title,
                categoryId: category,
                at: Date.parse(created_at),
            })),
        [categoryHistory],
    );
    /* By date, the list is grouped: largest or smallest first, a day's heading would repeat. */
    const byDate = sort === 'recent' || sort === 'oldest';
    /* The first entry of each month and of each day as listed: they carry the headings. */
    const starts = useMemo(() => {
        const first = (length: number) =>
            new Set(
                expenses.data
                    .filter(
                        (expense, at) =>
                            expense.spent_on.slice(0, length) !==
                            expenses.data[at - 1]?.spent_on.slice(0, length),
                    )
                    .map((expense) => expense.id),
            );

        return { month: first(7), day: first(10) };
    }, [expenses.data]);
    const settling = useSheetSession<ExpensePayment>();
    const canWrite = group.can.write;
    const net = nets.find((entry) => entry.user_id === viewerId)?.net ?? 0;
    /* The payments the viewer makes or receives: what others owe each other isn't theirs to see here. */
    const own = suggestions.filter(
        (payment) => payment.from_id === viewerId || payment.to_id === viewerId,
    );

    const { who, Who } = namesFor(household, viewerId);
    const categoryLabel = (key: string | null) => labelOf(categories, key);
    const dated = dates !== null && dates.period !== 'all';
    const filtered =
        categoryFilter !== null || paidBy !== null || involving || dated;
    const clearFilters = () =>
        navigation.navigate({
            category: undefined,
            paid_by: undefined,
            involving: undefined,
            period: undefined,
            from: undefined,
            to: undefined,
        });

    useEffect(() => {
        if (focus === null) {
            return;
        }

        const id = window.setTimeout(() => {
            const el = document.getElementById(`mailbox-expense-${focus}`);

            if (el) {
                el.scrollIntoView({
                    behavior: scrollBehavior(),
                    block: 'center',
                });
                el.focus({ preventScroll: true });
            }
        }, 100);

        return () => window.clearTimeout(id);
    }, [focus]);

    const renderEntry = (expense: ExpensePayload) => {
        const category = categories.find(
            (item) => item.key === expense.category,
        );
        const date = shortDate(expense.spent_on, today);

        return (
            <article
                id={`mailbox-expense-${expense.id}`}
                tabIndex={-1}
                className={cn(
                    'mailbox-expense-item shell-card-stretch',
                    expense.is_settlement && 'mailbox-expense-item--payment',
                    expense.id === focus && 'focused',
                )}
            >
                <span className="mailbox-expense-icon">
                    {expense.is_settlement ? (
                        <HandCoins aria-hidden="true" strokeWidth={1.5} />
                    ) : expense.refund_of_id !== null ? (
                        <Undo2 aria-hidden="true" strokeWidth={1.5} />
                    ) : (
                        <LinkableIcon
                            name={category?.icon ?? NO_CATEGORY_ICON}
                            size={22}
                            aria-hidden="true"
                            strokeWidth={1.5}
                        />
                    )}
                    {category && (
                        <span className="sr-only">{category.label}: </span>
                    )}
                </span>
                <div className="mailbox-expense-item-main">
                    <Link
                        href={showExpense.url(expense.id)}
                        prefetch="hover"
                        className="shell-card-link mailbox-expense-title"
                    >
                        {expense.is_settlement
                            ? `${Who(expense.paid_by_id)} paid ${who(expense.shares[0]?.user_id ?? 0)}`
                            : expense.title}
                    </Link>
                    <span className="mailbox-expense-meta">
                        {/* Under its day's heading, the date would only repeat it. */}
                        {!byDate && `${date} · `}
                        {expense.is_settlement
                            ? 'Repayment'
                            : expense.refund_of_id !== null
                              ? `Came back to ${who(expense.paid_by_id)}`
                              : `${Who(expense.paid_by_id)} paid`}
                        {expense.notes && (
                            <StickyNote
                                role="img"
                                aria-label="Has notes"
                                size={14}
                                strokeWidth={1.5}
                                className="ml-1.5 inline-block align-[-2px]"
                            />
                        )}
                    </span>
                </div>
                <span className="mailbox-expense-figure">
                    <strong
                        className="mailbox-expense-amount"
                        data-direction={expense.amount < 0 ? 'in' : undefined}
                    >
                        {expense.amount < 0
                            ? `+${formatMoney(-expense.amount)}`
                            : formatMoney(expense.amount)}
                    </strong>
                    {!expense.is_settlement && (
                        <ViewerShare expense={expense} viewerId={viewerId} />
                    )}
                </span>
                <ChevronRight
                    aria-hidden="true"
                    size={16}
                    strokeWidth={1.5}
                    className="mailbox-expense-chevron"
                />
            </article>
        );
    };

    const renderExpense = (expense: ExpensePayload) => (
        <>
            {byDate && starts.month.has(expense.id) && (
                <h3 className="mailbox-expense-month">
                    {formatPlainDate(expense.spent_on, {
                        intl:
                            expense.spent_on.slice(0, 4) === today.slice(0, 4)
                                ? { month: 'long' }
                                : { month: 'long', year: 'numeric' },
                    })}
                </h3>
            )}
            {byDate && starts.day.has(expense.id) && (
                <p className="mailbox-expense-day">
                    {formatPlainDate(expense.spent_on, {
                        intl: {
                            weekday: 'long',
                            day: 'numeric',
                            month: 'long',
                        },
                    })}
                </p>
            )}
            {renderEntry(expense)}
        </>
    );

    const tabHref = (key: Tab) =>
        show.url(
            group.id,
            key === 'expenses' ? undefined : { query: { tab: key } },
        );

    useEffect(() => {
        // Best effort: opening Spending asks for it again, and reports a failure.
        loadSpending().catch(() => undefined);
    }, []);

    usePrefetchPages(
        TABS.filter(({ key }) => key !== tab).map(({ key }) => tabHref(key)),
        `${group.id} ${tab}`,
    );

    const tabs = (
        <SegmentedTabs
            mode="nav"
            keepScroll
            prefetch
            ariaLabel="Group tabs"
            active={tab}
            items={TABS}
            hrefFor={tabHref}
        />
    );

    return (
        <MailboxLayout>
            <Page
                title={group.name}
                room={MAILBOX_ROOM}
                back={{ href: index.url(), label: 'Expenses' }}
                tabs={tabs}
                fab={
                    canWrite ? (
                        <Fab
                            onClick={() => adding.show(true)}
                            ariaLabel="Add expense"
                            icon={
                                <Plus
                                    aria-hidden="true"
                                    size={24}
                                    strokeWidth={2.5}
                                />
                            }
                        />
                    ) : undefined
                }
            >
                <div className="mailbox-expense-layout" data-tab={tab}>
                    <section
                        className="mailbox-expense-aside mailbox-slip"
                        aria-labelledby="expense-group-standing"
                    >
                        <div className="mailbox-slip-paper">
                            <div className="mailbox-slip-head">
                                <ExpenseFaces
                                    people={household.filter((person) =>
                                        group.member_ids.includes(person.id),
                                    )}
                                    total={group.member_ids.length}
                                />
                                <ExpenseGroupMenu
                                    group={group}
                                    household={household}
                                    viewerId={viewerId}
                                />
                            </div>

                            <h2
                                id="expense-group-standing"
                                className="mailbox-expense-summary"
                            >
                                {totals.spent === 0 &&
                                suggestions.length === 0 ? (
                                    'Nothing spent yet.'
                                ) : net === 0 ? (
                                    suggestions.length === 0 ? (
                                        'Everyone is settled up.'
                                    ) : (
                                        'You are settled up.'
                                    )
                                ) : (
                                    <>
                                        {net > 0 ? 'You are owed' : 'You owe'}{' '}
                                        <strong
                                            className="mailbox-expense-amount"
                                            data-direction={
                                                net > 0 ? 'in' : 'out'
                                            }
                                        >
                                            {formatMoney(Math.abs(net))}
                                        </strong>
                                    </>
                                )}
                            </h2>

                            {group.archived && (
                                <p className="mailbox-expense-quiet">
                                    This group is archived: nothing in it can
                                    change until someone unarchives it.
                                </p>
                            )}

                            {own.length > 0 ? (
                                <ul
                                    className="mailbox-slip-lines"
                                    aria-label="To settle up"
                                >
                                    {own.map((payment) => {
                                        const from = household.find(
                                            (person) =>
                                                person.id === payment.from_id,
                                        );

                                        return (
                                            <li
                                                key={`${payment.from_id}-${payment.to_id}`}
                                            >
                                                {from && (
                                                    <PersonAvatar
                                                        person={from}
                                                        size={24}
                                                    />
                                                )}
                                                <span className="mailbox-expense-row-main">
                                                    {Who(payment.from_id)}{' '}
                                                    {payment.from_id ===
                                                    viewerId
                                                        ? 'pay'
                                                        : 'pays'}{' '}
                                                    {who(payment.to_id)}
                                                </span>
                                                <strong
                                                    className="mailbox-expense-amount"
                                                    data-direction={
                                                        payment.to_id ===
                                                        viewerId
                                                            ? 'in'
                                                            : payment.from_id ===
                                                                viewerId
                                                              ? 'out'
                                                              : undefined
                                                    }
                                                >
                                                    {formatMoney(
                                                        payment.amount,
                                                    )}
                                                </strong>
                                                {canWrite && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            settling.show(
                                                                payment,
                                                            )
                                                        }
                                                        aria-label={`Mark paid: ${who(payment.from_id)} ${payment.from_id === viewerId ? 'pay' : 'pays'} ${who(payment.to_id)}`}
                                                        className="mailbox-btn-neutral"
                                                    >
                                                        Mark paid
                                                    </Button>
                                                )}
                                            </li>
                                        );
                                    })}
                                </ul>
                            ) : (
                                totals.spent > 0 &&
                                suggestions.length === 0 && (
                                    <span className="mailbox-coupon-stamp mailbox-expense-stamp">
                                        Settled
                                    </span>
                                )
                            )}

                            {totals.spent > 0 && (
                                <dl className="mailbox-slip-totals">
                                    <div>
                                        <dt>Spent together</dt>
                                        <dd>{formatMoney(totals.spent)}</dd>
                                    </div>
                                    <div>
                                        <dt>Your share</dt>
                                        <dd>{formatMoney(totals.yours)}</dd>
                                    </div>
                                </dl>
                            )}
                        </div>
                    </section>

                    <div className="mailbox-expense-main">
                        {/* Nothing to search or sort in a group with nothing in it. */}
                        {tab === 'expenses' &&
                        (expenses.data.length > 0 || q || filtered) ? (
                            <ListNavBand
                                navigating={navigation.navigating}
                                sort={sort}
                                sortItems={SORT_ITEMS}
                                onSortSelect={(key) =>
                                    navigation.navigate({ sort: key })
                                }
                                query={q ?? ''}
                                searchPlaceholder="Search"
                                onSearch={(value) =>
                                    navigation.navigate({ q: value })
                                }
                                extraControls={
                                    dates && (
                                        <ExpensePeriodPicker
                                            iconOnly
                                            dates={dates}
                                            onChoose={({ period, from, to }) =>
                                                navigation.navigate({
                                                    period:
                                                        period === 'all'
                                                            ? undefined
                                                            : period,
                                                    from,
                                                    to,
                                                })
                                            }
                                        />
                                    )
                                }
                                filters={[
                                    ...(usedCategories.length > 0
                                        ? [
                                              {
                                                  label: 'Category',
                                                  value: categoryFilter ?? ALL,
                                                  items: [
                                                      {
                                                          key: ALL,
                                                          label: 'All categories',
                                                      },
                                                      ...categories
                                                          .filter((item) =>
                                                              usedCategories.includes(
                                                                  item.key,
                                                              ),
                                                          )
                                                          .map(
                                                              ({
                                                                  key,
                                                                  label,
                                                              }) => ({
                                                                  key,
                                                                  label,
                                                              }),
                                                          ),
                                                      {
                                                          key: 'none',
                                                          label: 'No category',
                                                      },
                                                  ],
                                                  onSelect: (key: string) =>
                                                      navigation.navigate({
                                                          category:
                                                              key === ALL
                                                                  ? undefined
                                                                  : key,
                                                      }),
                                              },
                                          ]
                                        : []),
                                    {
                                        label: 'People',
                                        icon: UserRound,
                                        value: involving
                                            ? INVOLVING
                                            : paidBy === null
                                              ? ALL
                                              : String(paidBy),
                                        items: [
                                            { key: ALL, label: 'Anyone' },
                                            {
                                                key: INVOLVING,
                                                label: 'Involving you',
                                                hint: 'Paid by you or split with you',
                                            },
                                            // "You paid" sits with "Involving you".
                                            ...[
                                                ...payers.filter(
                                                    (id) => id === viewerId,
                                                ),
                                                ...payers.filter(
                                                    (id) => id !== viewerId,
                                                ),
                                            ].map((id) => ({
                                                key: String(id),
                                                label: `${Who(id)} paid`,
                                            })),
                                        ],
                                        onSelect: (key: string) =>
                                            navigation.navigate({
                                                involving:
                                                    key === INVOLVING
                                                        ? 'me'
                                                        : undefined,
                                                paid_by:
                                                    key === ALL ||
                                                    key === INVOLVING
                                                        ? undefined
                                                        : key,
                                            }),
                                    },
                                ]}
                            />
                        ) : null}

                        {tab === 'expenses' && dates && dated && (
                            <p className="mailbox-expense-quiet mailbox-expense-dates">
                                {periodName(dates)} ·{' '}
                                <button
                                    type="button"
                                    className="mailbox-inline-link"
                                    onClick={() =>
                                        navigation.navigate({
                                            period: undefined,
                                            from: undefined,
                                            to: undefined,
                                        })
                                    }
                                >
                                    Show all
                                </button>
                            </p>
                        )}

                        {tab === 'expenses' && (
                            <h2 className="sr-only">Expenses</h2>
                        )}

                        {tab === 'expenses' ? (
                            <CursorListBody
                                prop="expenses"
                                items={expenses.data}
                                navigation={navigation}
                                query={q ?? ''}
                                noMatchesNoun="expenses"
                                noMatchesBody={
                                    filtered
                                        ? 'Try another word, or clear the search and filters to see everything.'
                                        : 'Try another word, or clear the search to see everything.'
                                }
                                empty={
                                    filtered ? (
                                        <EmptyState
                                            icon={ReceiptText}
                                            title="Nothing matches these filters."
                                            action={
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    className="shell-press"
                                                    onClick={clearFilters}
                                                >
                                                    Clear filters
                                                </Button>
                                            }
                                        />
                                    ) : (
                                        <EmptyState
                                            icon={ReceiptText}
                                            title="Nothing to split yet."
                                            body={
                                                canWrite
                                                    ? 'Tap the plus button to add the first expense.'
                                                    : undefined
                                            }
                                        />
                                    )
                                }
                                renderItem={renderExpense}
                                listClassName="mailbox-card mailbox-expense-rows mailbox-expense-feed"
                            />
                        ) : tab === 'spending' && spending ? (
                            <Suspense
                                fallback={<LoadingState variant="card" />}
                            >
                                <ExpenseSpending
                                    groupId={group.id}
                                    spending={spending}
                                    categories={categories}
                                />
                            </Suspense>
                        ) : (
                            <ExpenseActivityList
                                entries={activity ?? []}
                                who={who}
                                categoryLabel={categoryLabel}
                            />
                        )}
                    </div>
                </div>
            </Page>

            {adding.value && (
                <ExpenseSheet
                    key={adding.key}
                    open={adding.open}
                    onOpenChange={adding.onOpenChange}
                    groupId={group.id}
                    members={members}
                    viewerId={viewerId}
                    categories={categories}
                    categoryHistory={history}
                />
            )}

            {settling.value && (
                <ExpenseSettleSheet
                    key={settling.key}
                    open={settling.open}
                    onOpenChange={settling.onOpenChange}
                    groupId={group.id}
                    members={members}
                    viewerId={viewerId}
                    payment={settling.value}
                />
            )}
        </MailboxLayout>
    );
}
