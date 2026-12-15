import { usePage } from '@inertiajs/react';
import type { SharedProps } from '@/Types';

export function useSharedProps(): SharedProps {
    return usePage<SharedProps>().props;
}
