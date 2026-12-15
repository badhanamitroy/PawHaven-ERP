import { Menu, MenuButton, MenuItem, MenuItems } from '@headlessui/react';
import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/Lib/cn';

export interface DropdownOption {
    id: string;
    label: string;
    onSelect: () => void;
    destructive?: boolean;
    disabled?: boolean;
}

export interface DropdownProps {
    label: string;
    options: DropdownOption[];
    align?: 'left' | 'right';
    triggerClassName?: string;
    icon?: ReactNode;
}

export function Dropdown({
    label,
    options,
    align = 'right',
    triggerClassName,
    icon,
}: DropdownProps) {
    return (
        <Menu as="div" className="relative inline-block text-left">
            <MenuButton
                className={cn(
                    'inline-flex items-center gap-2 rounded-xl border border-[#d6ddd6] bg-white px-3.5 py-2 text-sm font-medium text-[#202820]',
                    'hover:bg-[#f4f7f3] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#245c45]',
                    triggerClassName,
                )}
            >
                {icon}
                <span>{label}</span>
                <ChevronDown className="h-4 w-4 text-[#69736b]" aria-hidden="true" />
            </MenuButton>

            <MenuItems
                transition
                anchor={align === 'right' ? 'bottom end' : 'bottom start'}
                className={cn(
                    'z-40 mt-1.5 w-52 rounded-xl border border-[#e3e8e2] bg-white p-1.5 shadow-lg',
                    'focus:outline-none transition duration-100 data-closed:scale-95 data-closed:opacity-0',
                )}
            >
                {options.map((option) => (
                    <MenuItem key={option.id} disabled={option.disabled}>
                        {({ focus }) => (
                            <button
                                type="button"
                                disabled={option.disabled}
                                onClick={option.onSelect}
                                className={cn(
                                    'flex w-full items-center rounded-lg px-3 py-2 text-left text-sm transition-colors',
                                    option.destructive ? 'text-[#b42318]' : 'text-[#202820]',
                                    focus && (option.destructive ? 'bg-[#fef3f2]' : 'bg-[#eef2ec]'),
                                    option.disabled && 'cursor-not-allowed opacity-50',
                                )}
                            >
                                {option.label}
                            </button>
                        )}
                    </MenuItem>
                ))}
            </MenuItems>
        </Menu>
    );
}
