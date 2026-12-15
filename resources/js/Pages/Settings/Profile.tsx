import { router, useForm } from '@inertiajs/react';
import { Trash2, Upload } from 'lucide-react';
import { useState, type ChangeEvent, type FormEvent } from 'react';
import { Button, FieldError, Heading, Modal, TextInput, UserAvatar } from '@/Components';
import { SettingsLayout } from '@/Layouts/SettingsLayout';

interface ProfileProps {
    profile: {
        name: string;
        email: string;
        phone: string;
        city: string;
        bio: string;
        avatar_url: string | null;
        has_saved_photo: boolean;
        must_verify_email: boolean;
        email_verified: boolean;
    };
    canDeleteAccount: boolean;
}

export default function Profile({ profile, canDeleteAccount }: ProfileProps) {
    const [previewUrl, setPreviewUrl] = useState<string | null>(profile.avatar_url);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [confirmPhrase, setConfirmPhrase] = useState('');

    const { data, setData, post, processing, errors, reset } = useForm<{
        name: string;
        email: string;
        phone: string;
        city: string;
        bio: string;
        photo: File | null;
        remove_photo: boolean;
    }>({
        name: profile.name,
        email: profile.email,
        phone: profile.phone,
        city: profile.city,
        bio: profile.bio,
        photo: null,
        remove_photo: false,
    });

    const deleteForm = useForm({
        password: '',
    });

    function handlePhotoChange(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0] ?? null;
        setData('photo', file);
        setData('remove_photo', false);
        if (file) {
            setPreviewUrl(URL.createObjectURL(file));
        }
    }

    function handleRemovePhoto() {
        setData('photo', null);
        setData('remove_photo', true);
        setPreviewUrl(null);
    }

    function submitProfile(event: FormEvent) {
        event.preventDefault();
        post('/settings/profile', {
            forceFormData: true,
            preserveScroll: true,
        });
    }

    function submitDeleteAccount(event: FormEvent) {
        event.preventDefault();
        deleteForm.delete('/settings/profile', {
            preserveScroll: true,
            onFinish: () => deleteForm.reset('password'),
        });
    }

    return (
        <SettingsLayout
            title="Profile settings"
            description="Update your personal details, profile photo, and contact information."
            active="profile"
        >
            <form
                onSubmit={submitProfile}
                className="rounded-2xl border border-[#e3e8e2] bg-white p-5 shadow-xs sm:p-6"
            >
                <Heading level={2}>Profile information</Heading>
                <p className="mt-1 text-sm text-[#69736b]">
                    Keep your name, email, and location up to date.
                </p>

                <div className="mt-5 flex flex-wrap items-center gap-4 border-b border-[#e3e8e2] pb-5">
                    <UserAvatar name={data.name || profile.name} src={previewUrl} size="lg" />
                    <div className="flex flex-wrap items-center gap-2.5">
                        <label className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-xl border border-[#d6ddd6] bg-white px-3.5 text-xs font-medium text-[#202820] hover:bg-[#f4f7f3]">
                            <Upload className="h-3.5 w-3.5" aria-hidden="true" />
                            <span>Choose photo</span>
                            <input
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                className="sr-only"
                                onChange={handlePhotoChange}
                            />
                        </label>
                        {(previewUrl || profile.has_saved_photo) && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={handleRemovePhoto}
                            >
                                Remove photo
                            </Button>
                        )}
                    </div>
                    <FieldError message={errors.photo} />
                </div>

                <div className="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <TextInput
                        label="Full name"
                        name="name"
                        required
                        value={data.name}
                        onChange={(event) => setData('name', event.target.value)}
                        error={errors.name}
                    />
                    <TextInput
                        label="Email address"
                        type="email"
                        name="email"
                        required
                        value={data.email}
                        onChange={(event) => setData('email', event.target.value)}
                        error={errors.email}
                    />
                    <TextInput
                        label="Phone"
                        name="phone"
                        value={data.phone}
                        onChange={(event) => setData('phone', event.target.value)}
                        error={errors.phone}
                    />
                    <TextInput
                        label="City"
                        name="city"
                        value={data.city}
                        onChange={(event) => setData('city', event.target.value)}
                        error={errors.city}
                    />
                </div>

                <div className="mt-4">
                    <label htmlFor="profile-bio" className="mb-1.5 block text-sm font-medium text-[#202820]">
                        Bio
                    </label>
                    <textarea
                        id="profile-bio"
                        name="bio"
                        rows={3}
                        value={data.bio}
                        onChange={(event) => setData('bio', event.target.value)}
                        className="block w-full rounded-xl border border-[#d6ddd6] bg-white px-3.5 py-2.5 text-sm text-[#202820] focus:border-[#245c45] focus:outline-none focus:ring-2 focus:ring-[#245c45]/25"
                    />
                    <FieldError message={errors.bio} />
                </div>

                {profile.must_verify_email && !profile.email_verified && (
                    <div className="mt-4 rounded-xl border border-[#fedf89] bg-[#fffaeb] p-3.5 text-xs text-[#b54708]">
                        Your email address is unverified.{' '}
                        <button
                            type="button"
                            onClick={() => router.post('/email/verification-notification')}
                            className="font-semibold underline"
                        >
                            Resend verification email
                        </button>
                    </div>
                )}

                <div className="mt-5 flex flex-wrap items-center gap-3">
                    <Button type="submit" variant="primary" loading={processing}>
                        Save profile
                    </Button>
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={() => {
                            reset();
                            setPreviewUrl(profile.avatar_url);
                        }}
                    >
                        Discard changes
                    </Button>
                </div>
            </form>

            {canDeleteAccount && (
                <section className="rounded-2xl border border-[#fecdca] bg-white p-5 shadow-xs sm:p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <Heading level={2} className="text-[#b42318]">
                                Delete account
                            </Heading>
                            <p className="mt-1 text-sm text-[#69736b]">
                                Permanently delete your profile, saved pets, and account history.
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="danger"
                            onClick={() => setDeleteOpen(true)}
                        >
                            <Trash2 className="h-4 w-4" aria-hidden="true" />
                            Delete account
                        </Button>
                    </div>
                </section>
            )}

            <Modal
                open={deleteOpen}
                onClose={() => setDeleteOpen(false)}
                title="Delete your account?"
                description="Enter your current password and type DELETE to confirm permanent account removal."
            >
                <form onSubmit={submitDeleteAccount} className="space-y-4">
                    <TextInput
                        label="Current password"
                        type="password"
                        autoComplete="current-password"
                        required
                        value={deleteForm.data.password}
                        onChange={(event) => deleteForm.setData('password', event.target.value)}
                        error={deleteForm.errors.password}
                    />
                    <TextInput
                        label="Type DELETE to confirm"
                        type="text"
                        value={confirmPhrase}
                        onChange={(event) => setConfirmPhrase(event.target.value)}
                        placeholder="DELETE"
                    />
                    <FieldError
                        message={
                            (deleteForm.errors as Record<string, string>).account ||
                            (deleteForm.errors as Record<string, string>).listings ||
                            (deleteForm.errors as Record<string, string>).marketplace_orders
                        }
                    />
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="ghost" onClick={() => setDeleteOpen(false)}>
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            variant="danger"
                            disabled={confirmPhrase !== 'DELETE'}
                            loading={deleteForm.processing}
                        >
                            Confirm deletion
                        </Button>
                    </div>
                </form>
            </Modal>
        </SettingsLayout>
    );
}
