import { Dialog, DialogBackdrop, DialogPanel, DialogTitle } from '@headlessui/react';
import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/Lib/cn';

export type ModalSize = 'sm' | 'md' | 'lg' | 'xl';

export interface ModalProps {
    open: boolean;
    onClose: () => void;
    title?: string;
    description?: string;
    size?: ModalSize;
    children: ReactNode;
}

const sizeClasses: Record<ModalSize, string> = {
    sm: 'max-w-sm',
    md: 'max-w-lg',
    lg: 'max-w-2xl',
    xl: 'max-w-4xl',
};

export function Modal({
    open,
    onClose,
    title,
    description,
    size = 'md',
    children,
}: ModalProps) {
    return (
        <Dialog open={open} onClose={onClose} className="relative z-50">
            <DialogBackdrop
                transition
                className="fixed inset-0 bg-[#173f32]/40 backdrop-blur-[2px] transition-opacity duration-150 data-closed:opacity-0"
            />
            <div className="fixed inset-0 overflow-y-auto p-4 sm:p-6">
                <div className="flex min-h-full items-center justify-center">
                    <DialogPanel
                        transition
                        className={cn(
                            'w-full rounded-2xl border border-[#e3e8e2] bg-white p-6 shadow-xl',
                            'transition duration-150 data-closed:scale-95 data-closed:opacity-0',
                            sizeClasses[size],
                        )}
                    >
                        {(title || description) && (
                            <div className="mb-4 flex items-start justify-between gap-4">
                                <div>
                                    {title && (
                                        <DialogTitle className="text-lg font-semibold text-[#173f32]">
                                            {title}
                                        </DialogTitle>
                                    )}
                                    {description && (
                                        <p className="mt-1 text-sm text-[#69736b]">{description}</p>
                                    )}
                                </div>
                                <button
                                    type="button"
                                    onClick={onClose}
                                    aria-label="Close modal"
                                    className="rounded-lg p-1.5 text-[#69736b] hover:bg-[#eef2ec] hover:text-[#202820]"
                                >
                                    <X className="h-4 w-4" />
                                </button>
                            </div>
                        )}
                        {children}
                    </DialogPanel>
                </div>
            </div>
        </Dialog>
    );
}
