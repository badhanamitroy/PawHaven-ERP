import { router, useForm } from '@inertiajs/react';
import { KeyRound, ShieldCheck, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button, FieldError, Heading, Modal, TextInput, Toast } from '@/Components';
import { SettingsLayout } from '@/Layouts/SettingsLayout';

interface PasskeyItem {
    id: number;
    name: string;
    created_at_diff: string | null;
    last_used_at_diff: string | null;
}

interface SecurityProps {
    canManageTwoFactor: boolean;
    twoFactorEnabled: boolean;
    requiresConfirmation: boolean;
    twoFactorSetup: {
        qrCodeSvg: string;
        manualSetupKey: string;
    } | null;
    recoveryCodes: string[];
    canManagePasskeys: boolean;
    passkeys: PasskeyItem[];
    passkeyRoutes: {
        options: string;
        store: string;
    };
}

export default function Security({
    canManageTwoFactor,
    twoFactorEnabled,
    requiresConfirmation,
    twoFactorSetup,
    recoveryCodes,
    canManagePasskeys,
    passkeys,
    passkeyRoutes,
}: SecurityProps) {
    const [passkeyName, setPasskeyName] = useState('');
    const [passkeyBusy, setPasskeyBusy] = useState(false);
    const [passkeyError, setPasskeyError] = useState<string | null>(null);
    const [passkeySuccess, setPasskeySuccess] = useState<string | null>(null);
    const [deletingPasskey, setDeletingPasskey] = useState<PasskeyItem | null>(null);

    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const twoFactorConfirmForm = useForm({
        code: '',
    });

    function submitPassword(event: FormEvent) {
        event.preventDefault();
        passwordForm.put('/settings/security/password', {
            preserveScroll: true,
            onSuccess: () => passwordForm.reset(),
        });
    }

    function handleEnableTwoFactor() {
        router.post('/settings/security/two-factor', {}, { preserveScroll: true });
    }

    function submitTwoFactorConfirm(event: FormEvent) {
        event.preventDefault();
        twoFactorConfirmForm.post('/settings/security/two-factor/confirm', {
            preserveScroll: true,
            onSuccess: () => twoFactorConfirmForm.reset(),
        });
    }

    function handleDisableTwoFactor() {
        router.delete('/settings/security/two-factor', { preserveScroll: true });
    }

    function handleRegenerateCodes() {
        router.post('/settings/security/two-factor/recovery-codes', {}, { preserveScroll: true });
    }

    async function handleAddPasskey(event: FormEvent) {
        event.preventDefault();
        setPasskeyError(null);
        setPasskeySuccess(null);

        const trimmedName = passkeyName.trim();
        if (!trimmedName) {
            setPasskeyError('Enter a name for this passkey.');
            return;
        }

        setPasskeyBusy(true);
        try {
            const {
                Passkeys,
                NotSupportedError,
                UserCancelledError,
                PasskeyExistsError,
            } = await import('@laravel/passkeys');

            if (!Passkeys.isSupported()) {
                setPasskeyError('Passkeys are not supported in this browser.');
                return;
            }

            try {
                await Passkeys.register({
                    name: trimmedName,
                    routes: {
                        options: passkeyRoutes.options,
                        submit: passkeyRoutes.store,
                    },
                });
                setPasskeyName('');
                setPasskeySuccess(`Passkey "${trimmedName}" registered.`);
                router.reload({ only: ['passkeys'] });
            } catch (err) {
                if (err instanceof UserCancelledError) {
                    setPasskeyError('Passkey creation was cancelled or timed out.');
                } else if (err instanceof PasskeyExistsError) {
                    setPasskeyError('This passkey is already registered on your account.');
                } else if (err instanceof NotSupportedError) {
                    setPasskeyError('Passkeys are not supported in this browser.');
                } else {
                    setPasskeyError(
                        err instanceof Error ? err.message : 'Passkey registration failed.',
                    );
                }
            }
        } finally {
            setPasskeyBusy(false);
        }
    }

    function confirmDeletePasskey() {
        if (!deletingPasskey) {
            return;
        }
        router.delete(`/user/passkeys/${deletingPasskey.id}`, {
            preserveScroll: true,
            onFinish: () => setDeletingPasskey(null),
        });
    }

    return (
        <SettingsLayout
            title="Security settings"
            description="Manage your password, two-factor authentication, recovery codes, and passkeys."
            active="security"
        >
            <form
                onSubmit={submitPassword}
                className="rounded-2xl border border-[#e3e8e2] bg-white p-5 shadow-xs sm:p-6"
            >
                <Heading level={2}>Update password</Heading>
                <p className="mt-1 text-sm text-[#69736b]">
                    Use a strong, unique password to protect your account.
                </p>

                <div className="mt-5 max-w-md space-y-4">
                    <TextInput
                        label="Current password"
                        type="password"
                        autoComplete="current-password"
                        required
                        value={passwordForm.data.current_password}
                        onChange={(event) =>
                            passwordForm.setData('current_password', event.target.value)
                        }
                        error={passwordForm.errors.current_password}
                    />
                    <TextInput
                        label="New password"
                        type="password"
                        autoComplete="new-password"
                        required
                        value={passwordForm.data.password}
                        onChange={(event) => passwordForm.setData('password', event.target.value)}
                        error={passwordForm.errors.password}
                    />
                    <TextInput
                        label="Confirm new password"
                        type="password"
                        autoComplete="new-password"
                        required
                        value={passwordForm.data.password_confirmation}
                        onChange={(event) =>
                            passwordForm.setData('password_confirmation', event.target.value)
                        }
                        error={passwordForm.errors.password_confirmation}
                    />
                    <Button type="submit" variant="primary" loading={passwordForm.processing}>
                        Update password
                    </Button>
                </div>
            </form>

            {canManageTwoFactor && (
                <section className="rounded-2xl border border-[#e3e8e2] bg-white p-5 shadow-xs sm:p-6">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <Heading level={2}>Two-factor authentication</Heading>
                            <p className="mt-1 text-sm text-[#69736b]">
                                Add a second step when you sign in using an authenticator app.
                            </p>
                        </div>
                        <span
                            className={
                                twoFactorEnabled
                                    ? 'rounded-full bg-[#ecfdf3] px-3 py-1 text-xs font-semibold text-[#067647]'
                                    : 'rounded-full bg-[#eef2ec] px-3 py-1 text-xs font-semibold text-[#69736b]'
                            }
                        >
                            {twoFactorEnabled ? 'Enabled' : 'Not enabled'}
                        </span>
                    </div>

                    {twoFactorEnabled ? (
                        <div className="mt-5 space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#e3e8e2] bg-[#faf8f2] p-4">
                                <div className="flex items-center gap-2.5 text-sm font-medium text-[#173f32]">
                                    <ShieldCheck className="h-5 w-5" aria-hidden="true" />
                                    <span>Authenticator app is active.</span>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        onClick={handleRegenerateCodes}
                                    >
                                        Regenerate recovery codes
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="danger"
                                        size="sm"
                                        onClick={handleDisableTwoFactor}
                                    >
                                        Disable 2FA
                                    </Button>
                                </div>
                            </div>

                            {recoveryCodes.length > 0 && (
                                <div className="rounded-xl border border-[#e3e8e2] bg-[#faf8f2] p-4">
                                    <p className="text-xs font-semibold text-[#173f32]">
                                        Recovery codes (store these in a safe place)
                                    </p>
                                    <div className="mt-2 grid grid-cols-2 gap-2 font-mono text-xs sm:grid-cols-4">
                                        {recoveryCodes.map((code) => (
                                            <span
                                                key={code}
                                                className="rounded-lg border border-[#d6ddd6] bg-white px-2.5 py-1.5 text-center"
                                            >
                                                {code}
                                            </span>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className="mt-5 space-y-4">
                            {!twoFactorSetup ? (
                                <Button type="button" variant="primary" onClick={handleEnableTwoFactor}>
                                    Enable 2FA
                                </Button>
                            ) : (
                                <div className="space-y-4 rounded-xl border border-[#e3e8e2] bg-[#faf8f2] p-4">
                                    <p className="text-sm font-medium text-[#202820]">
                                        Scan this QR code with your authenticator app, or enter the setup key manually.
                                    </p>
                                    <div
                                        className="inline-block rounded-xl border border-[#d6ddd6] bg-white p-3"
                                        dangerouslySetInnerHTML={{ __html: twoFactorSetup.qrCodeSvg }}
                                    />
                                    <p className="font-mono text-xs text-[#69736b]">
                                        Manual key: <strong className="text-[#202820]">{twoFactorSetup.manualSetupKey}</strong>
                                    </p>
                                    {requiresConfirmation && (
                                        <form onSubmit={submitTwoFactorConfirm} className="flex flex-wrap items-end gap-3">
                                            <TextInput
                                                label="6-digit verification code"
                                                inputMode="numeric"
                                                maxLength={6}
                                                required
                                                containerClassName="max-w-xs"
                                                value={twoFactorConfirmForm.data.code}
                                                onChange={(event) =>
                                                    twoFactorConfirmForm.setData('code', event.target.value)
                                                }
                                                error={twoFactorConfirmForm.errors.code}
                                                placeholder="123456"
                                            />
                                            <Button
                                                type="submit"
                                                variant="primary"
                                                loading={twoFactorConfirmForm.processing}
                                            >
                                                Confirm 2FA
                                            </Button>
                                        </form>
                                    )}
                                </div>
                            )}
                        </div>
                    )}
                </section>
            )}

            {canManagePasskeys && (
                <section className="rounded-2xl border border-[#e3e8e2] bg-white p-5 shadow-xs sm:p-6">
                    <Heading level={2}>Passkeys</Heading>
                    <p className="mt-1 text-sm text-[#69736b]">
                        Manage your WebAuthn passkeys for device-bound confirmation.
                    </p>

                    {passkeySuccess && (
                        <Toast
                            tone="success"
                            message={passkeySuccess}
                            onDismiss={() => setPasskeySuccess(null)}
                            className="mt-4"
                        />
                    )}

                    <form onSubmit={handleAddPasskey} className="mt-4 flex flex-wrap items-end gap-3">
                        <TextInput
                            label="Passkey label"
                            placeholder="e.g. Work Laptop Touch ID"
                            containerClassName="max-w-xs"
                            value={passkeyName}
                            onChange={(event) => setPasskeyName(event.target.value)}
                            error={passkeyError}
                        />
                        <Button type="submit" variant="primary" loading={passkeyBusy}>
                            <KeyRound className="h-4 w-4" aria-hidden="true" />
                            Add passkey
                        </Button>
                    </form>

                    <div className="mt-5 divide-y divide-[#e3e8e2]">
                        {passkeys.length === 0 ? (
                            <p className="py-3 text-sm text-[#69736b]">No passkeys yet.</p>
                        ) : (
                            passkeys.map((pk) => (
                                <div
                                    key={pk.id}
                                    className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0"
                                >
                                    <div>
                                        <p className="text-sm font-semibold text-[#202820]">{pk.name}</p>
                                        <p className="text-xs text-[#69736b]">
                                            Added {pk.created_at_diff ?? 'recently'}
                                            {pk.last_used_at_diff
                                                ? ` · Last used ${pk.last_used_at_diff}`
                                                : ''}
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => setDeletingPasskey(pk)}
                                    >
                                        <Trash2 className="h-4 w-4 text-[#b42318]" aria-hidden="true" />
                                        Remove
                                    </Button>
                                </div>
                            ))
                        )}
                    </div>
                </section>
            )}

            <Modal
                open={Boolean(deletingPasskey)}
                onClose={() => setDeletingPasskey(null)}
                title="Remove passkey?"
                description={`Remove "${deletingPasskey?.name ?? ''}" from your account?`}
            >
                <FieldError message={null} />
                <div className="mt-4 flex justify-end gap-2">
                    <Button type="button" variant="ghost" onClick={() => setDeletingPasskey(null)}>
                        Cancel
                    </Button>
                    <Button type="button" variant="danger" onClick={confirmDeletePasskey}>
                        Remove passkey
                    </Button>
                </div>
            </Modal>
        </SettingsLayout>
    );
}
