import { router, useForm } from '@inertiajs/react';
import { Laptop, ShieldAlert } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button, Heading, Modal, TextInput } from '@/Components';
import { SettingsLayout } from '@/Layouts/SettingsLayout';

interface DeviceSessionItem {
    id: number;
    device_name: string;
    browser: string | null;
    platform: string | null;
    ip_address: string | null;
    last_activity_diff: string | null;
    revoked_at: string | null;
    is_current: boolean;
}

interface DevicesProps {
    devices: DeviceSessionItem[];
}

export default function Devices({ devices }: DevicesProps) {
    const [revokeAllOpen, setRevokeAllOpen] = useState(false);
    const revokeAllForm = useForm({
        confirmation: '',
    });

    const activeDevices = devices.filter((device) => !device.revoked_at);

    function handleRevoke(id: number) {
        router.delete(`/settings/devices/${id}`, { preserveScroll: true });
    }

    function handleRevokeOthers() {
        router.delete('/settings/devices/others', { preserveScroll: true });
    }

    function submitRevokeAll(event: FormEvent) {
        event.preventDefault();
        revokeAllForm.delete('/settings/devices', {
            preserveScroll: true,
        });
    }

    return (
        <SettingsLayout
            title="Active devices"
            description="Review browsers and devices currently signed in to your account."
            active="devices"
        >
            <section className="rounded-2xl border border-[#e3e8e2] bg-white p-5 shadow-xs sm:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <Heading level={2}>Signed-in sessions</Heading>
                        <p className="mt-1 text-sm text-[#69736b]">
                            Sign out unfamiliar devices or revoke all active sessions.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" variant="secondary" size="sm" onClick={handleRevokeOthers}>
                            Sign out other devices
                        </Button>
                        <Button
                            type="button"
                            variant="danger"
                            size="sm"
                            onClick={() => setRevokeAllOpen(true)}
                        >
                            Sign out all devices
                        </Button>
                    </div>
                </div>

                <div className="mt-5 divide-y divide-[#e3e8e2]">
                    {activeDevices.length === 0 ? (
                        <p className="py-4 text-sm text-[#69736b]">No active device sessions recorded.</p>
                    ) : (
                        activeDevices.map((device) => (
                            <div
                                key={device.id}
                                className="flex flex-col gap-3 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div className="flex items-start gap-3">
                                    <span className="mt-0.5 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#eef2ec] text-[#173f32]">
                                        <Laptop className="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="text-sm font-semibold text-[#202820]">
                                                {device.device_name}
                                            </span>
                                            {device.is_current && (
                                                <span className="rounded-full bg-[#ecfdf3] px-2.5 py-0.5 text-xs font-medium text-[#067647]">
                                                    This device
                                                </span>
                                            )}
                                        </div>
                                        <p className="mt-0.5 text-xs text-[#69736b]">
                                            {[device.platform, device.browser, device.ip_address]
                                                .filter(Boolean)
                                                .join(' · ') || 'Browser session'}
                                            {device.last_activity_diff
                                                ? ` · Active ${device.last_activity_diff}`
                                                : ''}
                                        </p>
                                    </div>
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => handleRevoke(device.id)}
                                >
                                    Sign out
                                </Button>
                            </div>
                        ))
                    )}
                </div>
            </section>

            <Modal
                open={revokeAllOpen}
                onClose={() => setRevokeAllOpen(false)}
                title="Sign out all devices?"
                description="This will sign out every device including your current session."
            >
                <form onSubmit={submitRevokeAll} className="space-y-4">
                    <div className="flex items-start gap-2.5 rounded-xl border border-[#fedf89] bg-[#fffaeb] p-3 text-xs text-[#b54708]">
                        <ShieldAlert className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
                        <span>Type LOG OUT ALL DEVICES below to confirm.</span>
                    </div>
                    <TextInput
                        label="Confirmation phrase"
                        value={revokeAllForm.data.confirmation}
                        onChange={(event) => revokeAllForm.setData('confirmation', event.target.value)}
                        error={revokeAllForm.errors.confirmation}
                        placeholder="LOG OUT ALL DEVICES"
                    />
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="ghost" onClick={() => setRevokeAllOpen(false)}>
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            variant="danger"
                            disabled={revokeAllForm.data.confirmation !== 'LOG OUT ALL DEVICES'}
                            loading={revokeAllForm.processing}
                        >
                            Sign out all
                        </Button>
                    </div>
                </form>
            </Modal>
        </SettingsLayout>
    );
}
