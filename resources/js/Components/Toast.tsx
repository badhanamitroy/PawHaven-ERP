import { AlertCircle, CheckCircle2, Info, TriangleAlert, X } from 'lucide-react';
import { cn } from '@/Lib/cn';

export type ToastTone = 'success' | 'error' | 'warning' | 'info';

export interface ToastProps {
    tone?: ToastTone;
    title?: string;
    message: string;
    onDismiss?: () => void;
    className?: string;
}

const toneStyles: Record<ToastTone, { container: string; icon: typeof Info }> = {
    success: {
        container: 'border-[#abefc6] bg-[#ecfdf3] text-[#067647]',
        icon: CheckCircle2,
    },
    error: {
        container: 'border-[#fecdca] bg-[#fef3f2] text-[#b42318]',
        icon: AlertCircle,
    },
    warning: {
        container: 'border-[#fedf89] bg-[#fffaeb] text-[#b54708]',
        icon: TriangleAlert,
    },
    info: {
        container: 'border-[#cde0d6] bg-[#f1f6f3] text-[#173f32]',
        icon: Info,
    },
};

export function Toast({
    tone = 'info',
    title,
    message,
    onDismiss,
    className,
}: ToastProps) {
    const { container, icon: Icon } = toneStyles[tone];

    return (
        <div
            role={tone === 'error' ? 'alert' : 'status'}
            className={cn(
                'flex items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-xs',
                container,
                className,
            )}
        >
            <Icon className="mt-0.5 h-4 w-4 shrink-0" aria-hidden="true" />
            <div className="min-w-0 flex-1">
                {title && <p className="font-semibold">{title}</p>}
                <p className={cn(title && 'mt-0.5')}>{message}</p>
            </div>
            {onDismiss && (
                <button
                    type="button"
                    onClick={onDismiss}
                    aria-label="Dismiss notification"
                    className="rounded-md p-0.5 opacity-75 hover:opacity-100"
                >
                    <X className="h-4 w-4" />
                </button>
            )}
        </div>
    );
}
