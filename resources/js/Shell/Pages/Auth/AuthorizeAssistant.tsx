import { Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/Shell/Components/AuthLayout';

interface Props {
    client: { name: string; host: string };
    form: {
        action: string;
        state: string;
        client_id: string;
        auth_token: string;
        csrf: string;
    };
}

/**
 * Plain forms, not Inertia visits: approving answers with a redirect to the assistant's own
 * site, which only a real form submission follows.
 */
export default function AuthorizeAssistant({ client, form }: Props) {
    const fields = (
        <>
            <input type="hidden" name="_token" value={form.csrf} />
            <input type="hidden" name="state" value={form.state} />
            <input type="hidden" name="client_id" value={form.client_id} />
            <input type="hidden" name="auth_token" value={form.auth_token} />
        </>
    );

    return (
        <AuthLayout
            title={`Let ${client.name} act for you?`}
            subtitle={`It will go back to ${client.host}.`}
        >
            <Head title="Connect an assistant" />

            <div className="mt-6 space-y-3 text-[14px] text-(--muted-foreground)">
                <p>
                    It will be able to read whatever you can see here, and add,
                    change and delete things as you. Everyone else sees what it
                    does as done by you.
                </p>
                <p>
                    Only approve an assistant you set up yourself. You can
                    disconnect it any time in Settings, under Assistants.
                </p>
            </div>

            <div className="mt-6 flex flex-col gap-2">
                <form method="post" action={form.action}>
                    {fields}
                    <Button
                        type="submit"
                        className="shell-auth-submit shell-press w-full font-medium"
                    >
                        Approve
                    </Button>
                </form>
                <form method="post" action={form.action}>
                    {fields}
                    <input type="hidden" name="_method" value="DELETE" />
                    <Button type="submit" variant="ghost" className="w-full">
                        Don&apos;t allow
                    </Button>
                </form>
            </div>
        </AuthLayout>
    );
}
