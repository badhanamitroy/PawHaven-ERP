import { cn } from '@/Lib/cn';

export interface BrandLogoProps {
    name?: string;
    subtitle?: string;
    className?: string;
}

export function BrandLogo({ name = 'PawHaven', subtitle, className }: BrandLogoProps) {
    return (
        <div className={cn('inline-flex items-center gap-2.5', className)}>
            <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-[#245c45] text-white shadow-xs">
                <svg
                    viewBox="0 0 24 24"
                    fill="currentColor"
                    aria-hidden="true"
                    className="h-5 w-5"
                >
                    <circle cx="7.5" cy="7.5" r="2" />
                    <circle cx="12" cy="5.5" r="2" />
                    <circle cx="16.5" cy="7.5" r="2" />
                    <path d="M12 10.5c-3.1 0-5.5 2.4-5.5 5.2 0 1.8 1.3 3.1 3.1 3.1 1 0 1.7-.4 2.4-.4s1.4.4 2.4.4c1.8 0 3.1-1.3 3.1-3.1 0-2.8-2.4-5.2-5.5-5.2z" />
                </svg>
            </span>
            <div className="leading-tight">
                <span className="block text-base font-bold tracking-tight text-[#173f32]">
                    {name}
                </span>
                {subtitle && <span className="block text-xs text-[#69736b]">{subtitle}</span>}
            </div>
        </div>
    );
}
