import { router } from '@inertiajs/react';
import { Monitor, Moon, Sun } from 'lucide-react';
import { useState } from 'react';
import { Heading } from '@/Components';
import { SettingsLayout } from '@/Layouts/SettingsLayout';
import { cn } from '@/Lib/cn';

type AppearanceMode = 'light' | 'dark' | 'system';

declare global {
    interface Window {
        __pawhavenApplyAppearance?: (mode: AppearanceMode) => void;
    }
}

interface AppearanceProps {
    appearance: AppearanceMode;
}

const modes: Array<{
    id: AppearanceMode;
    label: string;
    description: string;
    icon: typeof Sun;
}> = [
    {
        id: 'light',
        label: 'Light',
        description: 'Warm cream and crisp white surfaces.',
        icon: Sun,
    },
    {
        id: 'dark',
        label: 'Dark',
        description: 'Low-glare palette for evening browsing.',
        icon: Moon,
    },
    {
        id: 'system',
        label: 'System',
        description: 'Follow your operating system theme.',
        icon: Monitor,
    },
];

export default function Appearance({ appearance }: AppearanceProps) {
    const [selected, setSelected] = useState<AppearanceMode>(appearance);

    function handleSelect(mode: AppearanceMode) {
        setSelected(mode);
        try {
            window.localStorage.setItem('flux.appearance', mode);
        } catch {
            // ignore storage errors
        }
        if (window.__pawhavenApplyAppearance) {
            window.__pawhavenApplyAppearance(mode);
        } else {
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.classList.toggle(
                'dark',
                mode === 'dark' || (mode === 'system' && prefersDark),
            );
        }
        router.patch(
            '/settings/appearance',
            { appearance: mode },
            { preserveScroll: true },
        );
    }

    return (
        <SettingsLayout
            title="Appearance"
            description="Choose how PawHaven looks across your sessions."
            active="appearance"
        >
            <section className="rounded-2xl border border-[#e3e8e2] bg-white p-5 shadow-xs sm:p-6">
                <Heading level={2}>Theme preference</Heading>
                <p className="mt-1 text-sm text-[#69736b]">
                    Select a theme mode for your account workspace.
                </p>

                <div className="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                    {modes.map((mode) => {
                        const Icon = mode.icon;
                        const active = selected === mode.id;

                        return (
                            <button
                                key={mode.id}
                                type="button"
                                onClick={() => handleSelect(mode.id)}
                                aria-pressed={active}
                                className={cn(
                                    'flex flex-col items-start rounded-2xl border p-4 text-left transition-colors',
                                    active
                                        ? 'border-[#245c45] bg-[#f1f6f3]'
                                        : 'border-[#e3e8e2] bg-white hover:bg-[#faf8f2]',
                                )}
                            >
                                <span
                                    className={cn(
                                        'mb-3 inline-flex h-9 w-9 items-center justify-center rounded-xl',
                                        active
                                            ? 'bg-[#245c45] text-white'
                                            : 'bg-[#eef2ec] text-[#173f32]',
                                    )}
                                >
                                    <Icon className="h-4 w-4" aria-hidden="true" />
                                </span>
                                <span className="text-sm font-semibold text-[#202820]">
                                    {mode.label}
                                </span>
                                <span className="mt-1 text-xs text-[#69736b]">
                                    {mode.description}
                                </span>
                            </button>
                        );
                    })}
                </div>
            </section>
        </SettingsLayout>
    );
}
