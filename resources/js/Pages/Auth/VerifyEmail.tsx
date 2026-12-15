import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/Components';
import { AuthLayout } from '@/Layouts/AuthLayout';

export default function VerifyEmail() {
    const { post, processing } = useForm({});

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/email/verification-notification');
    }

    return (
        <AuthLayout
            title="Verify your email address"
            subtitle="Before continuing, please verify your email address by clicking the link we sent to your inbox."
        >
            <div className="space-y-4">
                <form onSubmit={submit}>
                    <Button type="submit" variant="primary" className="w-full" loading={processing}>
                        Resend verification email
                    </Button>
                </form>

                <div className="text-center">
                    <button
                        type="button"
                        onClick={() => router.post('/logout')}
                        className="text-sm font-medium text-[#69736b] hover:text-[#202820] hover:underline"
                    >
                        Sign out
                    </button>
                </div>
            </div>
        </AuthLayout>
    );
}
