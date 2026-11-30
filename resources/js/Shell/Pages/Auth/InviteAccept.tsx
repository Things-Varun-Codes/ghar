import { Head, useForm } from '@inertiajs/react';
import type { FormEventHandler } from 'react';
import PasswordInput from '@/components/password-input';
import { Input } from '@/components/ui/input';
import * as accept from '@/routes/invitations/accept';
import AuthLayout from '@/Shell/Components/AuthLayout';
import FormField from '@/Shell/Components/FormField';
import SubmitButton from '@/Shell/Components/SubmitButton';

interface Props {
    email: string;
    token: string;
    /** The provider button's text when single sign-on is the only way in; no password is chosen. */
    sso: string | null;
    errors?: Record<string, string>;
}

export default function InviteAccept({ email, token, sso }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        password: '',
        password_confirmation: '',
        token: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(accept.store.url({ token }));
    };

    return (
        <AuthLayout
            title="Make yourself at home"
            subtitle={
                <>
                    Joining as{' '}
                    <span className="font-medium text-(--foreground)">
                        {email}
                    </span>
                </>
            }
            tagline={
                sso
                    ? "Glad you're joining us. Choose a name, sign in, and you're in."
                    : "Glad you're joining us. Choose a name and a password and you're in."
            }
        >
            <Head title="Accept your invitation" />

            <form onSubmit={submit} noValidate className="mt-6 space-y-4">
                <FormField label="Your name" name="name" error={errors.name}>
                    <Input
                        id="name"
                        name="name"
                        type="text"
                        autoComplete="name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        className="shell-auth-field"
                        placeholder="Your name"
                        required
                    />
                </FormField>

                {!sso && (
                    <>
                        <FormField
                            label="Password"
                            name="password"
                            error={errors.password}
                        >
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="new-password"
                                value={data.password}
                                onChange={(e) =>
                                    setData('password', e.target.value)
                                }
                                className="shell-auth-field"
                                required
                            />
                        </FormField>

                        <FormField
                            label="Confirm password"
                            name="password_confirmation"
                        >
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                autoComplete="new-password"
                                value={data.password_confirmation}
                                onChange={(e) =>
                                    setData(
                                        'password_confirmation',
                                        e.target.value,
                                    )
                                }
                                className="shell-auth-password"
                                required
                            />
                        </FormField>
                    </>
                )}

                <SubmitButton
                    processing={processing}
                    busyText={sso ? 'One moment…' : 'Creating account…'}
                    className="shell-auth-submit shell-press w-full font-medium"
                >
                    {sso ?? 'Create account'}
                </SubmitButton>

                {errors.token && (
                    <div aria-live="polite">
                        <p className="text-[14px] text-(--destructive)">
                            {errors.token}
                        </p>
                    </div>
                )}
            </form>
        </AuthLayout>
    );
}
