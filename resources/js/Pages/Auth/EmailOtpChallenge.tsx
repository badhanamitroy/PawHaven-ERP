import { router, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button, OtpCodeInput } from '@/Components';
import { AuthLayout } from '@/Layouts/AuthLayout';

export interface EmailOtpChallengeProps {
    accountLabel: string;
    maskedEmail: string;
    cooldown: number;
    verifyUrl: string;
    resendUrl: string;
    cancelUrl: string;
}

export default function EmailOtpChallenge({
    accountLabel,
    maskedEmail,
    cooldown,
    verifyUrl,
    resendUrl,
    cancelUrl,
}: EmailOtpChallengeProps) {
    const [secondsLeft, setSecondsLeft] = useState(Math.max(0, cooldown));
    const [resending, setResending] = useState(false);

    const { data, setData, post, processing, errors } = useForm({
        code: '',
    });

    useEffect(() => {
        setSecondsLeft(Math.max(0, cooldown));
    }, [cooldown]);

    useEffect(() => {
        if (secondsLeft <= 0) {
            return;
        }
        const timer = window.setInterval(() => {
            setSecondsLeft((prev) => (prev > 0 ? prev - 1 : 0));
        }, 1000);
        return () => window.clearInterval(timer);
    }, [secondsLeft]);

    function submit(event: FormEvent) {
        event.preventDefault();
        if (data.code.length !== 6) {
            return;
        }
        post(verifyUrl);
    }

    function handleResend() {
        if (secondsLeft > 0 || resending) {
            return;
        }
        setResending(true);
        router.post(
            resendUrl,
            {},
            {
                preserveScroll: true,
                onFinish: () => setResending(false),
            },
        );
    }

    function handleCancel() {
        router.post(cancelUrl);
    }

    return (
        <AuthLayout
            title="Verify Your Email"
            subtitle={`Enter the 6-digit code sent to ${maskedEmail}.`}
            badge={accountLabel}
            centered
        >
            <form onSubmit={submit} className="space-y-6">
                <OtpCodeInput
                    value={data.code}
                    onChange={(next) => setData('code', next)}
                    error={errors.code}
                    disabled={processing}
                />

                <p className="text-center text-sm text-[#69736b]">
                    Didn&apos;t get the code?{' '}
                    <button
                        type="button"
                        disabled={secondsLeft > 0 || resending}
                        onClick={handleResend}
                        className="font-medium text-[#245c45] underline underline-offset-4 hover:text-[#173f32] disabled:cursor-not-allowed disabled:opacity-55"
                    >
                        {resending
                            ? 'Sending...'
                            : secondsLeft > 0
                              ? `Request a new one (${secondsLeft}s)`
                              : 'Request a new one'}
                    </button>
                </p>

                <div className="flex items-center justify-center gap-3 pt-1">
                    <Button type="button" variant="secondary" onClick={handleCancel}>
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        variant="primary"
                        disabled={data.code.length !== 6}
                        loading={processing}
                    >
                        Continue
                    </Button>
                </div>
            </form>
        </AuthLayout>
    );
}
