import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, FieldError, TextInput } from '@/Components';
import { AuthLayout } from '@/Layouts/AuthLayout';

interface InvitationRegisterProps {
    token: string;
    submitUrl: string;
    invitation: {
        email: string;
        role: string;
        company_name: string;
        branch_name?: string | null;
        expires_at?: string | null;
    };
}

export default function InvitationRegister({
    submitUrl,
    invitation,
}: InvitationRegisterProps) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        password: '',
        password_confirmation: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(submitUrl, {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    }

    const roleLabel = invitation.role.replace(/_/g, ' ');

    return (
        <AuthLayout
            title="Accept your invitation"
            subtitle={`Complete your ${roleLabel} account for ${invitation.company_name}.`}
            badge="Invitation"
        >
            <div className="mb-4 rounded-xl border border-[#e3e8e2] bg-[#faf8f2] p-3.5 text-xs text-[#202820]">
                <p>
                    <span className="font-semibold">Invited email:</span> {invitation.email}
                </p>
                {invitation.branch_name && (
                    <p className="mt-1">
                        <span className="font-semibold">Branch:</span> {invitation.branch_name}
                    </p>
                )}
            </div>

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

                <FieldError message={(errors as Record<string, string | undefined>).email} />

                <Button type="submit" variant="primary" className="w-full" loading={processing}>
                    Complete registration
                </Button>
            </form>
        </AuthLayout>
    );
}
