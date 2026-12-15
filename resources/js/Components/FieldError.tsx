import { cn } from '@/Lib/cn';

export interface FieldErrorProps {
    message?: string | null;
    id?: string;
    className?: string;
}

export function FieldError({ message, id, className }: FieldErrorProps) {
    if (!message) {
        return null;
    }

    return (
        <p
            id={id}
            role="alert"
            className={cn('mt-1.5 text-xs font-medium text-[#b42318]', className)}
        >
            {message}
        </p>
    );
}
