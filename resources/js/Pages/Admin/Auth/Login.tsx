import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, FieldError, TextInput } from '@/Components';
import { AuthLayout } from '@/Layouts/AuthLayout';

export default function AdminLogin() {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/admin/login', {
            onFinish: () => reset('password'),
        });
    }

    return (
        <AuthLayout
            title="Administration sign in"
            subtitle="Restricted to verified shop owners, administrators, and branch staff."
            badge="Admin & Staff Portal"
        >
            <form onSubmit={submit} className="space-y-4">
                <TextInput
                    label="Work email"
                    type="email"
                    name="email"
                    autoComplete="email"
                    autoFocus
                    required
                    value={data.email}
                    onChange={(event) => setData('email', event.target.value)}
                    error={errors.email}
                    placeholder="admin@pawhaven.local"
                />

                <TextInput
                    label="Password"
                    type="password"
                    name="password"
                    autoComplete="current-password"
                    required
                    value={data.password}
                    onChange={(event) => setData('password', event.target.value)}
                    error={errors.password}
                />

                <FieldError message={(errors as Record<string, string | undefined>).auth} />

                <Button type="submit" variant="primary" className="w-full" loading={processing}>
                    Continue to verification
                </Button>
            </form>
        </AuthLayout>
    );
}
