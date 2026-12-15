import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, TextInput } from '@/Components';
import { AuthLayout } from '@/Layouts/AuthLayout';

export default function ForgotPassword() {
    const { data, setData, post, processing, errors } = useForm({
        email: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/forgot-password');
    }

    return (
        <AuthLayout
            title="Forgot password"
            subtitle="Enter your email address and we will send you a password reset link."
        >
            <form onSubmit={submit} className="space-y-4">
                <TextInput
                    label="Email address"
                    type="email"
                    name="email"
                    autoComplete="email"
                    autoFocus
                    required
                    value={data.email}
                    onChange={(event) => setData('email', event.target.value)}
                    error={errors.email}
                    placeholder="you@example.com"
                />

                <Button type="submit" variant="primary" className="w-full" loading={processing}>
                    Send reset link
                </Button>
            </form>

            <p className="mt-5 text-center text-sm text-[#69736b]">
                Remembered your password?{' '}
                <Link href="/login" className="font-semibold text-[#245c45] hover:underline">
                    Back to sign in
                </Link>
            </p>
        </AuthLayout>
    );
}
