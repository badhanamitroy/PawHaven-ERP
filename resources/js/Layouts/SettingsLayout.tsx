import { Head, Link, router } from '@inertiajs/react';
import { Bell, KeyRound, Laptop, LogOut, Palette, User } from 'lucide-react';
import type { ReactNode } from 'react';
import { BrandLogo, Heading, Toast, UserAvatar } from '@/Components';
import { useSharedProps } from '@/Hooks/useSharedProps';
import { cn } from '@/Lib/cn';

export interface SettingsLayoutProps {
    title: string;
    description?: string;
    active: 'profile' | 'appearance' | 'notifications' | 'devices' | 'security';
    children: ReactNode;
}

const navItems = [
    { id: 'profile', label: 'Profile', href: '/dashboard#account-settings', icon: User },
    { id: 'appearance', label: 'Appearance', href: '/dashboard#appearance', icon: Palette },
    { id: 'notifications', label: 'Notifications', href: '/dashboard#notifications', icon: Bell },
    { id: 'devices', label: 'Active devices', href: '/dashboard#devices', icon: Laptop },
    { id: 'security', label: 'Security', href: '/dashboard#devices', icon: KeyRound },
] as const;

export function SettingsLayout({
    title,
    description,
    active,
    children,
}: SettingsLayoutProps) {
    const { auth, brand, flash } = useSharedProps();
    const pageTitle = `${title} - ${brand.name}`;
    const dashboardHref =
        auth.user?.is_admin || auth.user?.is_staff
            ? '/admin'
            : auth.user?.is_seller
              ? '/seller/dashboard'
              : '/dashboard#overview';

    function handleLogout() {
        router.post('/logout');
    }

    return (
        <div className="account-settings min-h-screen bg-[#faf8f2] text-[#202820]">
            <Head title={pageTitle}>
                {description && <meta name="description" content={description} />}
            </Head>

            <header className="border-b border-[#e3e8e2] bg-white/95 backdrop-blur-xs">
                <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3.5 sm:px-6">
                    <a href="/" className="inline-flex">
                        <BrandLogo name={brand.name} subtitle="Account Settings" />
                    </a>

                    <div className="flex items-center gap-3">
                        <a
                            href={dashboardHref}
                            className="rounded-xl border border-[#d6ddd6] bg-white px-3 py-1.5 text-xs font-medium text-[#202820] hover:bg-[#f4f7f3]"
                        >
                            Dashboard
                        </a>
                        {auth.user && (
                            <div className="flex items-center gap-2">
                                <UserAvatar
                                    name={auth.user.name}
                                    src={auth.user.avatar_url}
                                    size="sm"
                                />
                                <span className="hidden text-sm font-medium sm:inline">
                                    {auth.user.name}
                                </span>
                            </div>
                        )}
                        <button
                            type="button"
                            onClick={handleLogout}
                            className="inline-flex items-center gap-1.5 rounded-xl px-2.5 py-1.5 text-xs font-medium text-[#69736b] hover:bg-[#eef2ec] hover:text-[#202820]"
                        >
                            <LogOut className="h-3.5 w-3.5" aria-hidden="true" />
                            <span className="hidden sm:inline">Sign out</span>
                        </button>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-6xl px-4 py-6 sm:px-6 sm:py-8">
                <div className="mb-6">
                    <Heading level={1}>{title}</Heading>
                    {description && <p className="mt-1 text-sm text-[#69736b]">{description}</p>}
                </div>

                {(flash.status || flash.success || flash.error || flash.warning || flash.info) && (
                    <div className="mb-6 space-y-2">
                        {(flash.success || flash.status) && (
                            <Toast tone="success" message={flash.success ?? flash.status ?? ''} />
                        )}
                        {flash.error && <Toast tone="error" message={flash.error} />}
                        {flash.warning && <Toast tone="warning" message={flash.warning} />}
                        {flash.info && <Toast tone="info" message={flash.info} />}
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    <aside className="lg:col-span-3">
                        <nav
                            aria-label="Settings navigation"
                            className="flex gap-1.5 overflow-x-auto rounded-2xl border border-[#e3e8e2] bg-white p-2 lg:flex-col"
                        >
                            {navItems.map((item) => {
                                const Icon = item.icon;
                                const isActive = item.id === active;

                                return (
                                    <Link
                                        key={item.id}
                                        href={item.href}
                                        className={cn(
                                            'inline-flex shrink-0 items-center gap-2.5 rounded-xl px-3.5 py-2.5 text-sm font-medium transition-colors',
                                            isActive
                                                ? 'bg-[#245c45] text-white'
                                                : 'text-[#202820] hover:bg-[#eef2ec]',
                                        )}
                                    >
                                        <Icon className="h-4 w-4 shrink-0" aria-hidden="true" />
                                        <span>{item.label}</span>
                                    </Link>
                                );
                            })}
                        </nav>
                    </aside>

                    <div className="space-y-6 lg:col-span-9">{children}</div>
                </div>
            </main>
        </div>
    );
}
