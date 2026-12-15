import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { BrandLogo, Toast, UserAvatar } from '@/Components';
import { useSharedProps } from '@/Hooks/useSharedProps';

export interface FoundationLayoutProps {
    title?: string;
    description?: string;
    children: ReactNode;
}

export function FoundationLayout({ title, description, children }: FoundationLayoutProps) {
    const { auth, brand, flash } = useSharedProps();
    const pageTitle = title ? `${title} - ${brand.name}` : brand.name;

    return (
        <div className="min-h-screen bg-[#faf8f2] text-[#202820]">
            <Head title={pageTitle}>
                {description && <meta name="description" content={description} />}
            </Head>

            <header className="border-b border-[#e3e8e2] bg-white/95 backdrop-blur-xs">
                <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3.5 sm:px-6">
                    <BrandLogo name={brand.name} subtitle={brand.tagline} />
                    <div className="flex items-center gap-3">
                        {auth.user ? (
                            <div className="flex items-center gap-2.5">
                                <UserAvatar
                                    name={auth.user.name}
                                    src={auth.user.avatar_url}
                                    size="sm"
                                />
                                <span className="hidden text-sm font-medium text-[#202820] sm:inline">
                                    {auth.user.name}
                                </span>
                            </div>
                        ) : (
                            <span className="rounded-full bg-[#eef2ec] px-3 py-1 text-xs font-medium text-[#173f32]">
                                React + Inertia Foundation
                            </span>
                        )}
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-6xl px-4 py-6 sm:px-6 sm:py-8">
                {(flash.success || flash.error || flash.warning || flash.info || flash.status) && (
                    <div className="mb-6 space-y-2">
                        {flash.success && <Toast tone="success" message={flash.success} />}
                        {flash.error && <Toast tone="error" message={flash.error} />}
                        {flash.warning && <Toast tone="warning" message={flash.warning} />}
                        {(flash.info || flash.status) && (
                            <Toast tone="info" message={flash.info ?? flash.status ?? ''} />
                        )}
                    </div>
                )}

                {children}
            </main>
        </div>
    );
}
