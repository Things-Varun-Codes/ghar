import { router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { formatInstant, formatPlainDate } from '@/lib/dates';
import { mutationOptions } from '@/lib/mutation';
import * as binRoutes from '@/routes/admin/bin';
import AdminCollection from '@/Shell/Components/AdminCollection';
import type { AdminColumn } from '@/Shell/Components/AdminCollection';
import EmptyState from '@/Shell/Components/EmptyState';
import Page from '@/Shell/Components/Page';

type Entry = {
    kind: string;
    id: number;
    label: string;
    /* Private mail reads as who sent it to whom, never what it says. */
    description: string;
    deleted_at: string;
    gone_on: string;
};

type Props = { entries: Entry[]; days: number };

const keyOf = (entry: Entry) => `${entry.kind}:${entry.id}`;

export default function Bin({ entries, days }: Props) {
    const [pending, setPending] = useState<string | null>(null);

    const restore = (entry: Entry) => {
        if (pending !== null) {
            return;
        }

        router.post(
            binRoutes.restore.url({ kind: entry.kind, id: entry.id }),
            {},
            {
                preserveScroll: true,
                ...mutationOptions({
                    component: 'Admin/Bin',
                    action: 'restore',
                    onPendingChange: (isPending) =>
                        setPending(isPending ? keyOf(entry) : null),
                }),
            },
        );
    };

    const renderRestore = (entry: Entry) => (
        <Button
            type="button"
            variant="outline"
            onClick={() => restore(entry)}
            disabled={pending === keyOf(entry)}
            aria-label={`Restore ${entry.label.toLowerCase()}: ${entry.description}`}
            className="os-admin-row-action os-admin-fill-accent shell-press"
        >
            Restore
        </Button>
    );

    const columns: AdminColumn<Entry>[] = [
        {
            header: 'What',
            cell: (entry) => entry.description,
            className: 'os-admin-strong max-w-[360px] truncate',
            tooltip: (entry) => entry.description,
            card: { as: 'title', className: 'truncate' },
        },
        {
            header: 'Kind',
            cell: (entry) => entry.label,
            className: 'os-admin-muted',
            card: { as: 'subtitle', className: 'mt-1' },
        },
        {
            header: 'Deleted',
            cell: (entry) => formatInstant(entry.deleted_at),
            className: 'os-admin-meta',
            card: { as: 'meta', label: 'Deleted' },
        },
        {
            header: 'Gone for good',
            cell: (entry) => formatPlainDate(entry.gone_on),
            className: 'os-admin-meta',
            card: { as: 'meta', label: 'Gone for good', className: 'mb-3' },
        },
    ];

    return (
        <Page
            title="Bin"
            subtitle={`What anyone deleted stays here for ${days} days, then goes for good. Private mail shows only who sent it to whom.`}
            room="Admin"
            backChevron
        >
            {entries.length === 0 ? (
                <EmptyState
                    icon={Trash2}
                    title="The bin is empty"
                    body={`Whatever is deleted in a room waits here for ${days} days.`}
                />
            ) : (
                <AdminCollection
                    columns={columns}
                    rows={entries}
                    rowKey={keyOf}
                    actions={{
                        cell: (entry) => (
                            <div className="flex justify-end">
                                {renderRestore(entry)}
                            </div>
                        ),
                        card: renderRestore,
                    }}
                    tableClassName="min-w-[760px]"
                />
            )}
        </Page>
    );
}
