import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, TextInput, Toast } from '@/Components';
import { AuthLayout } from '@/Layouts/AuthLayout';

interface RegisterProps {
    onlineCustomerRegistrationEnabled?: boolean;
}

export default function Register({ onlineCustomerRegistrationEnabled = true }: RegisterProps) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/register', {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    }

    return (
        <AuthLayout
            title="Create your account"
            subtitle="Join PawHaven to adopt pets, shop supplies, and track your orders."
        >
            {!onlineCustomerRegistrationEnabled ? (
                <div className="space-y-4">
                    <Toast
                        tone="warning"
                        message="Online customer registration is currently disabled."
                    />
                    <Link
                        href="/login"
                        className="inline-flex h-10 w-full items-center justify-center rounded-xl bg-[#245c45] px-4 text-sm font-medium text-white hover:bg-[#173f32]"
                    >
                        Back to sign in
                    </Link>
                </div>
            ) : (
                <form onSubmit={submit} className="space-y-4">
                    <TextInput
                        label="Full name"
                        type="text"
                        name="name"
                        autoComplete="name"
                        autoFocus
                        required
                        value={data.name}
                        onChange={(event) => setData('name', event.target.value)}
                        error={errors.name}
                        placeholder="Alex Morgan"
                    />

                    <TextInput
                        label="Email address"
                        type="email"
                        name="email"
                        autoComplete="email"
                        required
                        value={data.email}
                        onChange={(event) => setData('email', event.target.value)}
                        error={errors.email}
                        placeholder="you@example.com"
                    />

                    <TextInput
                        label="Password"
                        type="password"
                        name="password"
                        autoComplete="new-password"
                        required
                        value={data.password}
                        onChange={(event) => setData('password', event.target.value)}
                        error={errors.password}
                        hint="Use at least 8 characters."
                    />

                    <TextInput
                        label="Confirm password"
                        type="password"
                        name="password_confirmation"
                        autoComplete="new-password"
                        required
                        value={data.password_confirmation}
                        onChange={(event) => setData('password_confirmation', event.target.value)}
                        error={errors.password_confirmation}
                    />

                    <Button type="submit" variant="primary" className="w-full" loading={processing}>
                        Create account
                    </Button>
                </form>
            )}

            <p className="mt-5 text-center text-sm text-[#69736b]">
                Already have an account?{' '}
                <Link href="/login" className="font-semibold text-[#245c45] hover:underline">
                    Sign in
                </Link>
            </p>
        </AuthLayout>
    );
}
