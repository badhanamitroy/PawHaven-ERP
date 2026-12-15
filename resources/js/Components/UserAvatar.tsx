import { cn } from '@/Lib/cn';

export type AvatarSize = 'sm' | 'md' | 'lg';

export interface UserAvatarProps {
    name: string;
    src?: string | null;
    size?: AvatarSize;
    className?: string;
}

const sizeClasses: Record<AvatarSize, string> = {
    sm: 'h-8 w-8 text-xs',
    md: 'h-10 w-10 text-sm',
    lg: 'h-12 w-12 text-base',
};

function getInitials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) {
        return 'PH';
    }
    const first = parts[0]?.charAt(0) ?? '';
    const last = parts.length > 1 ? (parts[parts.length - 1]?.charAt(0) ?? '') : '';
    return `${first}${last}`.toUpperCase();
}

export function UserAvatar({ name, src, size = 'md', className }: UserAvatarProps) {
    if (src) {
        return (
            <img
                src={src}
                alt={name}
                className={cn(
                    'rounded-full border border-[#d6ddd6] object-cover',
                    sizeClasses[size],
                    className,
                )}
            />
        );
    }

    return (
        <span
            aria-label={name}
            className={cn(
                'inline-flex items-center justify-center rounded-full bg-[#245c45] font-semibold text-white',
                sizeClasses[size],
                className,
            )}
        >
            {getInitials(name)}
        </span>
    );
}
