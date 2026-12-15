import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Button, OtpCodeInput, TextInput } from '@/Components';
import { AuthLayout } from '@/Layouts/AuthLayout';

export default function TwoFactorChallenge() {
    const [useRecovery, setUseRecovery] = useState(false);
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        code: '',
        recovery_code: '',
    });

    function toggleMode() {
        clearErrors();
        setUseRecovery((prev) => {
            const next = !prev;
            setData(next ? 'code' : 'recovery_code', '');
            return next;
        });
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/two-factor-challenge');
    }

    const canSubmit = useRecovery
        ? data.recovery_code.trim().length > 0
        : data.code.length === 6;

    return (
        <AuthLayout
            title="Two-Factor Authentication"
            subtitle={
                useRecovery
                    ? 'Enter one of your emergency recovery codes to access your account.'
                    : 'Enter the 6-digit code from your authenticator app.'
            }
            centered
        >
            <form onSubmit={submit} className="space-y-6">
                {useRecovery ? (
                    <TextInput
                        label="Recovery code"
                        type="text"
                        name="recovery_code"
                        autoComplete="one-time-code"
                        autoFocus
                        required
                        value={data.recovery_code}
                        onChange={(event) => setData('recovery_code', event.target.value)}
                        error={errors.recovery_code}
                        placeholder="xxxxx-xxxxx"
                    />
                ) : (
                    <OtpCodeInput
                        value={data.code}
                        onChange={(next) => setData('code', next)}
                        error={errors.code}
                        disabled={processing}
                        label="Authenticator code"
                    />
                )}

                <p className="text-center text-sm text-[#69736b]">
                    <button
                        type="button"
                        onClick={toggleMode}
                        className="font-medium text-[#245c45] underline underline-offset-4 hover:text-[#173f32]"
                    >
                        {useRecovery ? 'Use an authentication code' : 'Use a recovery code'}
                    </button>
                </p>

                <div className="flex items-center justify-center gap-3 pt-1">
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={() => router.visit('/login')}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        variant="primary"
                        disabled={!canSubmit}
                        loading={processing}
                    >
                        Continue
                    </Button>
                </div>
            </form>
        </AuthLayout>
    );
}
