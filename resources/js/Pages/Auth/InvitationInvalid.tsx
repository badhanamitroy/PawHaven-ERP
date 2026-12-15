import { Link } from '@inertiajs/react';
import { AuthLayout } from '@/Layouts/AuthLayout';

interface InvitationInvalidProps {
    reason: string;
}

const reasonMessages: Record<string, { title: string; body: string }> = {
    not_found: {
        title: 'Invitation not found',
        body: 'This invitation link is invalid or could not be located.',
    },
    revoked: {
        title: 'Invitation revoked',
        body: 'This invitation has been revoked by an administrator.',
    },
    accepted: {
        title: 'Invitation already used',
        body: 'This invitation has already been accepted. Please sign in with your account.',
    },
    expired: {
        title: 'Invitation expired',
        body: 'This invitation link has expired. Ask your administrator to send a new invitation.',
    },
    user_exists: {
        title: 'Account already exists',
        body: 'An account with this email address already exists. Please sign in instead.',
    },
    company_unavailable: {
        title: 'Organization unavailable',
        body: 'The organization associated with this invitation is currently inactive.',
    },
    branch_unavailable: {
        title: 'Branch unavailable',
        body: 'The branch associated with this invitation is currently inactive.',
    },
    channel_disabled: {
        title: 'Channel disabled',
        body: 'Marketplace seller onboarding is currently disabled for this organization.',
    },
};

export default function InvitationInvalid({ reason }: InvitationInvalidProps) {
    const info = reasonMessages[reason] ?? reasonMessages.not_found!;

    return (
        <AuthLayout title={info.title} subtitle={info.body} badge="Invitation">
            <div className="flex flex-col gap-3">
                <Link
                    href="/login"
                    className="inline-flex h-10 w-full items-center justify-center rounded-xl bg-[#245c45] px-4 text-sm font-medium text-white hover:bg-[#173f32]"
                >
                    Go to sign in
                </Link>
            </div>
        </AuthLayout>
    );
}
