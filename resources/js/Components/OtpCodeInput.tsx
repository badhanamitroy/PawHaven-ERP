import { useEffect, useRef, type ClipboardEvent, type KeyboardEvent } from 'react';
import { cn } from '@/Lib/cn';
import { FieldError } from './FieldError';

export interface OtpCodeInputProps {
    value: string;
    onChange: (nextValue: string) => void;
    error?: string | null;
    disabled?: boolean;
    autoFocus?: boolean;
    label?: string;
}

const DIGIT_INDICES = [0, 1, 2, 3, 4, 5] as const;

export function OtpCodeInput({
    value,
    onChange,
    error,
    disabled = false,
    autoFocus = true,
    label = '6-digit verification code',
}: OtpCodeInputProps) {
    const inputRefs = useRef<Array<HTMLInputElement | null>>([]);
    const digits = DIGIT_INDICES.map((idx) => value.charAt(idx) || '');

    useEffect(() => {
        if (autoFocus) {
            inputRefs.current[0]?.focus();
        }
    }, [autoFocus]);

    function updateAt(index: number, char: string) {
        const next = [...digits];
        next[index] = char;
        onChange(next.join('').slice(0, 6));
    }

    function handleChange(index: number, raw: string) {
        const clean = raw.replace(/\D/g, '');
        if (!clean) {
            updateAt(index, '');
            return;
        }

        if (clean.length > 1) {
            const next = [...digits];
            for (let offset = 0; offset < clean.length && index + offset < 6; offset++) {
                next[index + offset] = clean.charAt(offset);
            }
            onChange(next.join('').slice(0, 6));
            const targetIdx = Math.min(5, index + clean.length);
            inputRefs.current[targetIdx]?.focus();
            return;
        }

        updateAt(index, clean);
        if (index < 5) {
            inputRefs.current[index + 1]?.focus();
        }
    }

    function handleKeyDown(index: number, event: KeyboardEvent<HTMLInputElement>) {
        if (event.key === 'Backspace') {
            if (digits[index]) {
                updateAt(index, '');
            } else if (index > 0) {
                updateAt(index - 1, '');
                inputRefs.current[index - 1]?.focus();
            }
            event.preventDefault();
        } else if (event.key === 'ArrowLeft' && index > 0) {
            inputRefs.current[index - 1]?.focus();
            event.preventDefault();
        } else if (event.key === 'ArrowRight' && index < 5) {
            inputRefs.current[index + 1]?.focus();
            event.preventDefault();
        }
    }

    function handlePaste(event: ClipboardEvent<HTMLInputElement>) {
        const pasted = event.clipboardData.getData('text').replace(/\D/g, '').slice(0, 6);
        if (!pasted) {
            return;
        }
        event.preventDefault();
        onChange(pasted);
        const focusIdx = Math.min(5, pasted.length);
        inputRefs.current[focusIdx]?.focus();
    }

    return (
        <div className="flex flex-col items-center">
            <span className="sr-only">{label}</span>
            <div
                role="group"
                aria-label={label}
                className="flex items-center justify-center gap-1.5 sm:gap-2"
            >
                {DIGIT_INDICES.map((index) => (
                    <div key={index} className="flex items-center gap-1.5 sm:gap-2">
                        <input
                            ref={(el) => {
                                inputRefs.current[index] = el;
                            }}
                            type="text"
                            inputMode="numeric"
                            autoComplete={index === 0 ? 'one-time-code' : 'off'}
                            maxLength={1}
                            disabled={disabled}
                            aria-label={`Digit ${index + 1} of 6`}
                            aria-invalid={Boolean(error) || undefined}
                            value={digits[index]}
                            onChange={(event) => handleChange(index, event.target.value)}
                            onKeyDown={(event) => handleKeyDown(index, event)}
                            onPaste={handlePaste}
                            onFocus={(event) => event.currentTarget.select()}
                            className={cn(
                                'h-12 w-10 rounded-lg border bg-white text-center text-lg font-semibold text-[#202820] transition-all sm:h-14 sm:w-12 sm:text-xl',
                                'focus:outline-none focus:ring-2',
                                error
                                    ? 'border-[#b42318] focus:border-[#b42318] focus:ring-[#b42318]/25'
                                    : 'border-[#c6d1c6] focus:border-[#245c45] focus:ring-[#245c45]/30 focus:shadow-[0_0_0_3px_rgba(36,92,69,0.12)]',
                                'disabled:cursor-not-allowed disabled:bg-[#f4f6f3] disabled:text-[#69736b]',
                            )}
                        />
                        {index === 2 && (
                            <span
                                aria-hidden="true"
                                className="px-0.5 text-lg font-semibold text-[#69736b] select-none"
                            >
                                -
                            </span>
                        )}
                    </div>
                ))}
            </div>
            <FieldError message={error} className="mt-2.5 text-center" />
        </div>
    );
}
