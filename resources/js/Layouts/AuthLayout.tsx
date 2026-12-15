import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { BrandLogo, Heading, Toast } from '@/Components';
import { useSharedProps } from '@/Hooks/useSharedProps';

export interface AuthLayoutProps {
    title: string;
    subtitle?: string;
    description?: string;
    badge?: string;
    centered?: boolean;
    children: ReactNode;
}

export function AuthLayout({
    title,
    subtitle,
    description,
    badge,
    centered = false,
    children,
}: AuthLayoutProps) {
    const { brand, flash } = useSharedProps();
    const pageTitle = `${title} - ${brand.name}`;

    return (
        <div className="flex min-h-screen flex-col justify-center bg-[#faf8f2] px-4 py-8 text-[#202820] sm:px-6">
            <Head title={pageTitle}>
                {description && <meta name="description" content={description} />}
            </Head>

            <div className="mx-auto w-full max-w-md">
                <div className="mb-6 flex flex-col items-center text-center">
                    <a href="/" className="inline-flex focus:outline-none">
                        <BrandLogo name={brand.name} subtitle={brand.tagline} />
                    </a>
                    {badge && (
                        <span className="mt-3 inline-flex items-center rounded-full bg-[#eef2ec] px-3 py-1 text-xs font-semibold text-[#173f32]">
                            {badge}
                        </span>
                    )}
                </div>

                <div className="rounded-2xl border border-[#e3e8e2] bg-white p-6 shadow-xs sm:p-8">
                    <div className={centered ? 'mb-6 text-center' : 'mb-5'}>
                        <Heading level={1} className="text-xl sm:text-2xl">
                            {title}
                        </Heading>
                        {subtitle && (
                            <p className="mt-1.5 text-sm leading-relaxed text-[#69736b]">
                                {subtitle}
                            </p>
                        )}
                    </div>

                    {(flash.status || flash.success || flash.error || flash.warning || flash.info) && (
                        <div className="mb-4 space-y-2">
                            {(flash.success || flash.status) && (
                                <Toast tone="success" message={flash.success ?? flash.status ?? ''} />
                            )}
                            {flash.error && <Toast tone="error" message={flash.error} />}
                            {flash.warning && <Toast tone="warning" message={flash.warning} />}
                            {flash.info && <Toast tone="info" message={flash.info} />}
                        </div>
                    )}

                    {children}
                </div>

                <div className="mt-5 text-center text-xs text-[#69736b]">
                    <a href="/" className="font-medium text-[#245c45] hover:underline">
                        Return to {brand.name} storefront
                    </a>
                </div>
            </div>
        </div>
    );
}
