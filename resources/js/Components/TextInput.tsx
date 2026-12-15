import { useId, type InputHTMLAttributes } from 'react';
import { cn } from '@/Lib/cn';
import { FieldError } from './FieldError';

export interface TextInputProps extends InputHTMLAttributes<HTMLInputElement> {
    label?: string;
    hint?: string;
    error?: string | null;
    containerClassName?: string;
}

export function TextInput({
    label,
    hint,
    error,
    id,
    className,
    containerClassName,
    ...props
}: TextInputProps) {
    const generatedId = useId();
    const inputId = id ?? generatedId;
    const errorId = `${inputId}-error`;
    const hintId = `${inputId}-hint`;

    const describedBy =
        [error ? errorId : null, hint ? hintId : null].filter(Boolean).join(' ') || undefined;

    return (
        <div className={cn('w-full', containerClassName)}>
            {label && (
                <label
                    htmlFor={inputId}
                    className="mb-1.5 block text-sm font-medium text-[#202820]"
                >
                    {label}
                </label>
            )}
            <input
                id={inputId}
                aria-invalid={Boolean(error) || undefined}
                aria-describedby={describedBy}
                className={cn(
                    'block w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-[#202820]',
                    'placeholder:text-[#69736b] transition-colors',
                    'focus:outline-none focus:ring-2 focus:ring-[#245c45]/25',
                    error
                        ? 'border-[#b42318] focus:border-[#b42318] focus:ring-[#b42318]/20'
                        : 'border-[#d6ddd6] focus:border-[#245c45]',
                    'disabled:cursor-not-allowed disabled:bg-[#f4f6f3] disabled:text-[#69736b]',
                    className,
                )}
                {...props}
            />
            {hint && !error && (
                <p id={hintId} className="mt-1.5 text-xs text-[#69736b]">
                    {hint}
                </p>
            )}
            <FieldError id={errorId} message={error} />
        </div>
    );
}
