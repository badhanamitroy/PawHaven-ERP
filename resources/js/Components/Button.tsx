import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { cn } from '@/Lib/cn';

export type ButtonVariant = 'primary' | 'secondary' | 'ghost' | 'danger' | 'coral';
export type ButtonSize = 'sm' | 'md' | 'lg';

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: ButtonVariant;
    size?: ButtonSize;
    loading?: boolean;
    children: ReactNode;
}

const variantClasses: Record<ButtonVariant, string> = {
    primary:
        'bg-[#245c45] text-white hover:bg-[#173f32] focus-visible:outline-[#245c45] shadow-xs',
    secondary:
        'bg-white text-[#202820] border border-[#d6ddd6] hover:bg-[#f4f7f3] focus-visible:outline-[#245c45]',
    ghost:
        'bg-transparent text-[#202820] hover:bg-[#eef2ec] focus-visible:outline-[#245c45]',
    danger:
        'bg-[#b42318] text-white hover:bg-[#912018] focus-visible:outline-[#b42318] shadow-xs',
    coral:
        'bg-[#f28c75] text-[#202820] hover:bg-[#ea7a61] focus-visible:outline-[#f28c75] shadow-xs',
};

const sizeClasses: Record<ButtonSize, string> = {
    sm: 'h-8 px-3 text-xs rounded-lg gap-1.5',
    md: 'h-10 px-4 text-sm rounded-xl gap-2',
    lg: 'h-11 px-5 text-base rounded-xl gap-2',
};

export function Button({
    variant = 'primary',
    size = 'md',
    loading = false,
    disabled,
    type = 'button',
    className,
    children,
    ...props
}: ButtonProps) {
    return (
        <button
            type={type}
            disabled={disabled || loading}
            aria-busy={loading || undefined}
            className={cn(
                'inline-flex items-center justify-center font-medium transition-colors duration-150',
                'focus-visible:outline-2 focus-visible:outline-offset-2',
                'disabled:cursor-not-allowed disabled:opacity-55',
                variantClasses[variant],
                sizeClasses[size],
                className,
            )}
            {...props}
        >
            {loading && (
                <span
                    aria-hidden="true"
                    className="h-3.5 w-3.5 animate-spin rounded-full border-2 border-current border-t-transparent"
                />
            )}
            {children}
        </button>
    );
}
