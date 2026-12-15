import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, FieldError, TextInput } from '@/Components';
import { AuthLayout } from '@/Layouts/AuthLayout';

interface LoginProps {
    canRegister: boolean;
    canResetPassword: boolean;
    roleHint?: string | null;
}

export default function Login({ canRegister, canResetPassword, roleHint }: LoginProps) {
    const isSeller = roleHint === 'seller';
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/login', {
            onFinish: () => reset('password'),
        });
    }

    return (
        <AuthLayout
            title={isSeller ? 'Seller sign in' : 'Sign in to your account'}
            subtitle={
                isSeller
                    ? 'Access your marketplace seller workspace and listings.'
                    : 'Welcome back. Enter your email and password to continue.'
            }
            badge={isSeller ? 'Marketplace Seller' : undefined}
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

                <div>
                    <div className="mb-1.5 flex items-center justify-between">
                        <label htmlFor="login-password" className="text-sm font-medium text-[#202820]">
                            Password
                        </label>
                        {canResetPassword && (
                            <Link
                                href="/forgot-password"
                                className="text-xs font-medium text-[#245c45] hover:underline"
                            >
                                Forgot password?
                            </Link>
                        )}
                    </div>
                    <TextInput
                        id="login-password"
                        type="password"
                        name="password"
                        autoComplete="current-password"
                        required
                        value={data.password}
                        onChange={(event) => setData('password', event.target.value)}
                        error={errors.password}
                        placeholder="Enter your password"
                    />
                </div>

                <label className="flex items-center gap-2 text-sm text-[#202820]">
                    <input
                        type="checkbox"
                        name="remember"
                        checked={data.remember}
                        onChange={(event) => setData('remember', event.target.checked)}
                        className="h-4 w-4 rounded border-[#d6ddd6] text-[#245c45] focus:ring-[#245c45]"
                    />
                    <span>Remember this device</span>
                </label>

                <FieldError message={(errors as Record<string, string | undefined>).auth} />

                <Button type="submit" variant="primary" className="w-full" loading={processing}>
                    Sign in
                </Button>
            </form>

            {canRegister && (
                <p className="mt-5 text-center text-sm text-[#69736b]">
                    New to PawHaven?{' '}
                    <Link href="/register" className="font-semibold text-[#245c45] hover:underline">
                        Create an account
                    </Link>
                </p>
            )}
        </AuthLayout>
    );
}
