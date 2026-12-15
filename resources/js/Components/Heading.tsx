import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '@/Lib/cn';

export type HeadingLevel = 1 | 2 | 3 | 4;

export interface HeadingProps extends HTMLAttributes<HTMLHeadingElement> {
    level?: HeadingLevel;
    children: ReactNode;
}

const levelClasses: Record<HeadingLevel, string> = {
    1: 'text-2xl sm:text-3xl font-bold tracking-tight text-[#173f32]',
    2: 'text-xl sm:text-2xl font-semibold tracking-tight text-[#173f32]',
    3: 'text-lg font-semibold text-[#202820]',
    4: 'text-base font-semibold text-[#202820]',
};

export function Heading({ level = 2, className, children, ...props }: HeadingProps) {
    const Tag = `h${level}` as const;

    return (
        <Tag className={cn(levelClasses[level], className)} {...props}>
            {children}
        </Tag>
    );
}
