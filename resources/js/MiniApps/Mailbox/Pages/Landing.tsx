import { Mail } from 'lucide-react';
import type { ReactNode } from 'react';
import { Settle } from '@/components/motion';
import { count } from '@/lib/plural';

import { cn } from '@/lib/utils';
import ExpenseStanding from '@/MiniApps/Mailbox/Components/ExpenseStanding';
import MailboxLayout, {
    MAILBOX_ROOM,
} from '@/MiniApps/Mailbox/Layouts/MailboxLayout';
import { monogram } from '@/MiniApps/Mailbox/lib/monogram';
import { landing } from '@/routes/apps/our-exchange';
import { index as citationsIndex } from '@/routes/apps/our-exchange/citations';
import { index as couponsIndex } from '@/routes/apps/our-exchange/coupons';
import { index as expensesIndex } from '@/routes/apps/our-exchange/expenses';
import { index as postcardsIndex } from '@/routes/apps/our-exchange/postcards';
import EmptyState from '@/Shell/Components/EmptyState';
import Page from '@/Shell/Components/Page';
import RoomDoor from '@/Shell/Components/RoomDoor';
import { usePrefetchPages } from '@/Shell/lib/prefetch-pages';

type EntryType = 'postcards' | 'citations' | 'coupons' | 'expenses';

type Counts = Record<Exclude<EntryType, 'expenses'>, number>;

type MailboxSummary = {
    counts: Counts;
    unread_postcards: number;
    citations_action_needed: number;
    coupons_action_needed: number;
    /* Minor units, both zero or more: what the viewer is owed and what they owe. */
    expenses: { owed: number; owing: number };
    expenses_action_needed: number;
};

type PostcardPeek = {
    image_url: string | null;
    note: string | null;
    from: string;
};
type CitationPeek = {
    ref_no: string | null;
    status: 'issued' | 'paid';
    offence: string;
    issuer: string;
    recipient: string;
};
type CouponPeek = {
    title: string;
    remaining: number;
    quantity: number;
    status: 'issued' | 'requested' | 'depleted';
    is_expired: boolean;
    issuer: string;
    recipient: string;
};
/* `net` is minor units: positive when they owe the viewer, negative when the viewer owes them. */
type MailboxPeeks = {
    postcards: PostcardPeek | null;
    citations: CitationPeek | null;
    coupons: CouponPeek | null;
};

type Props = {
    /* The entry types switched on, in landing order. */
    types: { key: EntryType; label: string }[];
    mailboxSummary: MailboxSummary;
    mailboxPeeks: MailboxPeeks;
};

type Live = { text: string; alert: boolean };

type Door = {
    href: string;
    prefetch: boolean;
    live: Live;
    peek: ReactNode;
};

const MAX_PIPS = 10;

function waiting(n: number, text: string): Live | null {
    return n > 0 ? { text: `${n} ${text}`, alert: true } : null;
}

function tally(n: number, one: string, many: string, empty: string): Live {
    return { text: n > 0 ? count(n, one, many) : empty, alert: false };
}

function MailboxDoor({
    title,
    href,
    prefetch,
    live,
    peek,
    index,
}: Door & { title: string; index: number }) {
    return (
        <RoomDoor
            href={href}
            // Postcards mark themselves read when fetched: never prefetched.
            prefetch={prefetch ? 'hover' : false}
            name={title}
            settleIndex={index}
            peek={peek}
            live={live.text}
            className="mailbox-card mailbox-door"
            liveClassName={cn(live.alert && 'mailbox-door-live--alert')}
        />
    );
}

/* The newest postcard: its picture, or with none, the start of what was written. */
function PostcardGlimpse({ postcard }: { postcard: PostcardPeek | null }) {
    if (postcard?.image_url) {
        return (
            <img
                src={postcard.image_url}
                alt=""
                loading="lazy"
                decoding="async"
                className="mailbox-door-postcard"
            />
        );
    }

    if (postcard?.note) {
        return (
            <div className="mailbox-door-note">
                <p className="mailbox-door-note-body">{postcard.note}</p>
                <p className="mailbox-door-note-from">From {postcard.from}</p>
            </div>
        );
    }

    return (
        <span className="mailbox-door-empty">
            <Mail size={28} strokeWidth={1.5} />
        </span>
    );
}

function CitationSlice({ citation }: { citation: CitationPeek | null }) {
    return (
        <div className="mailbox-door-citation">
            <div className="mailbox-citation-masthead">
                <div className="mailbox-citation-seal">
                    <span className="mailbox-citation-monogram">
                        {citation
                            ? monogram(citation.issuer, citation.recipient)
                            : 'OC'}
                    </span>
                </div>
                <div className="min-w-0">
                    <div className="mailbox-citation-title">
                        Department of the Household
                    </div>
                    <div className="mailbox-citation-sub">
                        {citation?.ref_no ?? 'Citations registry'}
                    </div>
                </div>
            </div>
            {citation && (
                <>
                    <p className="mailbox-written mailbox-door-citation-offence">
                        {citation.offence}
                    </p>
                    <div
                        className={`mailbox-citation-stamp mailbox-citation-stamp--${citation.status}`}
                    >
                        {citation.status === 'paid' ? 'Paid' : 'Issued'}
                    </div>
                </>
            )}
        </div>
    );
}

function couponStamp(coupon: CouponPeek): {
    label: string;
    tone: string;
} | null {
    if (coupon.status === 'requested') {
        return { label: 'Requested', tone: 'requested' };
    }

    if (coupon.status === 'depleted') {
        return { label: 'Redeemed', tone: 'depleted' };
    }

    if (coupon.is_expired) {
        return { label: 'Expired', tone: 'expired' };
    }

    return null;
}

function CouponStub({ coupon }: { coupon: CouponPeek | null }) {
    if (!coupon) {
        return (
            <div className="mailbox-door-coupon">
                <span className="mailbox-door-coupon-foot">
                    <span>Nothing to redeem yet</span>
                </span>
            </div>
        );
    }

    const stamp = couponStamp(coupon);
    const pips = Math.min(coupon.quantity, MAX_PIPS);
    const redeemed = coupon.quantity - coupon.remaining;

    return (
        <div className="mailbox-door-coupon">
            <span className="mailbox-door-coupon-title">{coupon.title}</span>
            <span className="mailbox-door-coupon-foot">
                <span className="mailbox-coupon-pips">
                    {Array.from({ length: pips }, (_, i) => (
                        <span
                            key={i}
                            className={cn(
                                'mailbox-coupon-pip',
                                i < redeemed && 'is-checked',
                            )}
                        />
                    ))}
                </span>
                <span className="tabular-nums">
                    {coupon.remaining} of {coupon.quantity} left
                </span>
                {stamp && (
                    <span
                        className={`mailbox-coupon-stamp mailbox-coupon-stamp--${stamp.tone}`}
                    >
                        {stamp.label}
                    </span>
                )}
            </span>
        </div>
    );
}

function LedgerSlip({ net }: { net: number }) {
    return (
        <div className="mailbox-door-expense">
            <p className="mailbox-expense-summary">
                <ExpenseStanding net={net} even="Nobody owes anybody" />
            </p>
        </div>
    );
}

const DOORS: Record<
    EntryType,
    (summary: MailboxSummary, peeks: MailboxPeeks) => Door
> = {
    postcards: (summary, peeks) => ({
        href: postcardsIndex.url(),
        prefetch: false,
        live:
            waiting(summary.unread_postcards, 'unseen') ??
            tally(
                summary.counts.postcards,
                'postcard received',
                'postcards received',
                'None yet. Write one?',
            ),
        peek: <PostcardGlimpse postcard={peeks.postcards} />,
    }),
    citations: (summary, peeks) => ({
        href: citationsIndex.url(),
        prefetch: true,
        live:
            waiting(summary.citations_action_needed, 'to pay') ??
            tally(
                summary.counts.citations,
                'citation received',
                'citations received',
                'No citations yet',
            ),
        peek: <CitationSlice citation={peeks.citations} />,
    }),
    coupons: (summary, peeks) => ({
        href: couponsIndex.url(),
        prefetch: true,
        live:
            waiting(summary.coupons_action_needed, 'to fulfil') ??
            tally(
                summary.counts.coupons,
                'coupon received',
                'coupons received',
                'No coupons yet',
            ),
        peek: <CouponStub coupon={peeks.coupons} />,
    }),
    expenses: (summary) => {
        // One figure, the same one Expenses opens with: what is owed to you less what you owe.
        const net = summary.expenses.owed - summary.expenses.owing;

        return {
            href: expensesIndex.url(),
            prefetch: true,
            // The peek says the figure, so the line says how many people are waiting on you.
            live:
                waiting(
                    summary.expenses_action_needed,
                    summary.expenses_action_needed === 1
                        ? 'person to pay'
                        : 'people to pay',
                ) ??
                (net === 0
                    ? { text: 'Nothing to settle', alert: false }
                    : { text: 'Nobody to pay', alert: false }),
            peek: <LedgerSlip net={net} />,
        };
    },
};

export default function Landing({
    types,
    mailboxSummary,
    mailboxPeeks,
}: Props) {
    const doors = types.map(({ key, label }) => ({
        key,
        title: label,
        ...DOORS[key](mailboxSummary, mailboxPeeks),
    }));

    usePrefetchPages(
        doors.filter((door) => door.prefetch).map((door) => door.href),
        landing.url(),
    );

    return (
        <MailboxLayout>
            <Page title={MAILBOX_ROOM} documentTitle={MAILBOX_ROOM} backChevron>
                {types.length === 0 && (
                    <EmptyState
                        title="Nothing is switched on in the Exchange"
                        body="An admin can turn on notes, postcards, coupons, citations and expenses."
                    />
                )}
                <div className="shell-doors-wrap">
                    <div className="shell-doors">
                        <Settle>
                            {doors.map(({ key, ...door }, index) => (
                                <MailboxDoor
                                    key={key}
                                    index={index}
                                    {...door}
                                />
                            ))}
                        </Settle>
                    </div>
                </div>
            </Page>
        </MailboxLayout>
    );
}
