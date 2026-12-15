import { router, useForm } from '@inertiajs/react';
import { KeyRound } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button, FieldError, TextInput } from '@/Components';
import { AuthLayout } from '@/Layouts/AuthLayout';

interface ConfirmPasswordProps {
    canConfirmWithPasskey: boolean;
    passkeyConfirmOptionsUrl: string;
    passkeyConfirmUrl: string;
}

export default function ConfirmPassword({
    canConfirmWithPasskey,
    passkeyConfirmOptionsUrl,
    passkeyConfirmUrl,
}: ConfirmPasswordProps) {
    const [passkeyError, setPasskeyError] = useState<string | null>(null);
    const [passkeyBusy, setPasskeyBusy] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        password: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/user/confirm-password', {
            onFinish: () => reset('password'),
        });
    }

    async function handlePasskeyConfirm() {
        setPasskeyError(null);
        setPasskeyBusy(true);
        try {
            const { Passkeys, NotSupportedError, UserCancelledError } = await import(
                '@laravel/passkeys'
            );
            if (!Passkeys.isSupported()) {
                setPasskeyError('Passkeys are not supported in this browser.');
                return;
            }

            try {
                const result = await Passkeys.verify({
                    routes: {
                        options: passkeyConfirmOptionsUrl,
                        submit: passkeyConfirmUrl,
                    },
                });
                router.visit(result.redirect ?? '/settings/security');
            } catch (err) {
                if (err instanceof UserCancelledError) {
                    setPasskeyError('Passkey prompt was cancelled or timed out.');
                } else if (err instanceof NotSupportedError) {
                    setPasskeyError('Passkeys are not supported in this browser.');
                } else {
                    setPasskeyError(
                        err instanceof Error ? err.message : 'Passkey confirmation failed.',
                    );
                }
            }
        } finally {
            setPasskeyBusy(false);
        }
    }

    return (
        <AuthLayout
            title="Confirm your password"
            subtitle="This is a secure area of your account. Please confirm your password before continuing."
        >
            <form onSubmit={submit} className="space-y-4">
                <TextInput
                    label="Password"
                    type="password"
                    name="password"
                    autoComplete="current-password"
                    autoFocus
                    required
                    value={data.password}
                    onChange={(event) => setData('password', event.target.value)}
                    error={errors.password}
                />

                <Button type="submit" variant="primary" className="w-full" loading={processing}>
                    Confirm password
                </Button>
            </form>

            {canConfirmWithPasskey && (
                <div className="mt-4 border-t border-[#e3e8e2] pt-4">
                    <Button
                        type="button"
                        variant="secondary"
                        className="w-full"
                        loading={passkeyBusy}
                        onClick={handlePasskeyConfirm}
                    >
                        <KeyRound className="h-4 w-4" aria-hidden="true" />
                        Confirm with passkey
                    </Button>
                    <FieldError message={passkeyError} />
                </div>
            )}
        </AuthLayout>
    );
}
