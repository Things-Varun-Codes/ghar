import { router } from '@inertiajs/react';
import { Bot } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { copyLink } from '@/lib/clipboard';
import { formatInstant } from '@/lib/dates';
import { mutationOptions } from '@/lib/mutation';
import * as assistantRoutes from '@/routes/settings/assistants';
import EmptyState from '@/Shell/Components/EmptyState';
import Page from '@/Shell/Components/Page';

interface Assistant {
    id: string;
    name: string;
    connected_at: string | null;
}

interface Props {
    enabled: boolean;
    address: string;
    assistants: Assistant[];
}

export default function AssistantsSettings({
    enabled,
    address,
    assistants,
}: Props) {
    const [disconnecting, setDisconnecting] = useState<string | null>(null);

    const disconnect = (assistant: Assistant) => {
        setDisconnecting(assistant.id);
        router.delete(assistantRoutes.destroy.url(assistant.id), {
            preserveScroll: true,
            ...mutationOptions({
                component: 'Settings/Assistants',
                action: 'assistant.disconnect',
                onPendingChange: (pending) => {
                    if (!pending) {
                        setDisconnecting(null);
                    }
                },
            }),
        });
    };

    return (
        <Page tier="prose" title="Assistants" room="Settings" backChevron>
            <div className="space-y-6">
                <p className="text-[15px] text-(--muted-foreground)">
                    An AI assistant, like Claude or ChatGPT, can read and change
                    things here for you, such as putting a film on a list. It
                    acts as you, with what you may see and do, and the household
                    sees what it does as done by you.
                </p>

                {enabled ? (
                    <div className="space-y-2">
                        <p className="text-[15px]">
                            In your assistant, add a connector (also called an
                            MCP server) with this address. It will ask you to
                            sign in here and approve it.
                        </p>
                        <div className="flex items-center gap-2">
                            <code className="min-w-0 flex-1 truncate rounded-(--radius-field) border border-(--border) px-3 py-2 text-[14px]">
                                {address}
                            </code>
                            <Button
                                type="button"
                                variant="outline"
                                className="shell-press shrink-0"
                                onClick={() => copyLink(address)}
                            >
                                Copy
                            </Button>
                        </div>
                    </div>
                ) : (
                    <p className="text-[15px]">
                        Connecting an assistant isn&apos;t turned on for this
                        home. Whoever runs it can turn it on (MCP_ENABLED).
                    </p>
                )}

                {assistants.length === 0 ? (
                    <EmptyState
                        icon={Bot}
                        title="No assistants connected"
                        body="One you approve shows here, and you can disconnect it at any time."
                    />
                ) : (
                    <ul className="divide-y divide-(--border) rounded-(--radius-card) bg-(--card) shadow-(--shell-card-shadow)">
                        {assistants.map((assistant) => (
                            <li
                                key={assistant.id}
                                className="flex items-center gap-3 px-4 py-3"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="truncate font-medium">
                                        {assistant.name}
                                    </p>
                                    {assistant.connected_at && (
                                        <p className="text-[13px] text-(--muted-foreground)">
                                            Last signed in{' '}
                                            {formatInstant(
                                                assistant.connected_at,
                                            )}
                                        </p>
                                    )}
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="shell-press shrink-0"
                                    disabled={disconnecting === assistant.id}
                                    onClick={() => disconnect(assistant)}
                                >
                                    Disconnect
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </Page>
    );
}
