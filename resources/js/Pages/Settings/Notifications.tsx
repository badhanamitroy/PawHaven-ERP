import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button, Heading } from '@/Components';
import { SettingsLayout } from '@/Layouts/SettingsLayout';

interface NotificationPreferences {
    order_updates: boolean;
    adoption_alerts: boolean;
    saved_pet_updates: boolean;
    tips_and_offers: boolean;
}

interface NotificationsProps {
    preferences: NotificationPreferences;
}

const rows: Array<{
    key: keyof NotificationPreferences;
    label: string;
    description: string;
}> = [
    {
        key: 'order_updates',
        label: 'Order and request updates',
        description: 'Status changes on your purchase and adoption requests.',
    },
    {
        key: 'adoption_alerts',
        label: 'Adoption alerts',
        description: 'Updates on adoption applications and shelter follow-ups.',
    },
    {
        key: 'saved_pet_updates',
        label: 'Saved pet updates',
        description: 'Availability and price updates on pets you bookmarked.',
    },
    {
        key: 'tips_and_offers',
        label: 'Tips and offers',
        description: 'Seasonal care guides and PawHaven promotions.',
    },
];

export default function Notifications({ preferences }: NotificationsProps) {
    const { data, setData, patch, processing } = useForm<NotificationPreferences>({
        order_updates: preferences.order_updates,
        adoption_alerts: preferences.adoption_alerts,
        saved_pet_updates: preferences.saved_pet_updates,
        tips_and_offers: preferences.tips_and_offers,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        patch('/settings/notifications', { preserveScroll: true });
    }

    return (
        <SettingsLayout
            title="Notification settings"
            description="Choose what PawHaven emails you about."
            active="notifications"
        >
            <form
                onSubmit={submit}
                className="rounded-2xl border border-[#e3e8e2] bg-white p-5 shadow-xs sm:p-6"
            >
                <Heading level={2}>Notifications</Heading>
                <p className="mt-1 text-sm text-[#69736b]">
                    Choose which email notifications you want to receive.
                </p>

                <div className="mt-5 divide-y divide-[#e3e8e2]">
                    {rows.map((row) => (
                        <label
                            key={row.key}
                            className="flex cursor-pointer items-center justify-between gap-4 py-4 first:pt-0 last:pb-0"
                        >
                            <div>
                                <span className="block text-sm font-semibold text-[#202820]">
                                    {row.label}
                                </span>
                                <span className="mt-0.5 block text-xs text-[#69736b]">
                                    {row.description}
                                </span>
                            </div>
                            <input
                                type="checkbox"
                                checked={data[row.key]}
                                onChange={(event) => setData(row.key, event.target.checked)}
                                className="h-5 w-5 rounded border-[#d6ddd6] text-[#245c45] focus:ring-[#245c45]"
                            />
                        </label>
                    ))}
                </div>

                <div className="mt-6">
                    <Button type="submit" variant="primary" loading={processing}>
                        Save preferences
                    </Button>
                </div>
            </form>
        </SettingsLayout>
    );
}
