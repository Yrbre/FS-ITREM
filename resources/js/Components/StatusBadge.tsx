import { usePage } from '@inertiajs/react';
import Badge from '@/Components/Badge';
import type { EnumOption, SharedProps } from '@/types';

type EnumKey = keyof SharedProps['enums'];

export type StatusBadgeProps<K extends EnumKey = 'item_status'> = {
    /** Daftar di shared prop `enums`; default `item_status`. */
    kind?: K;
    value: SharedProps['enums'][K][number]['value'];
};

/** Label & warna dari PHP lewat shared prop `enums`, jadi tidak ada daftar ganda di React. */
export default function StatusBadge<K extends EnumKey = 'item_status'>({ kind, value }: StatusBadgeProps<K>) {
    const options: EnumOption[] = usePage().props.enums[kind ?? 'item_status'];
    const option = options.find((o) => o.value === value);

    return <Badge color={option?.color ?? 'neutral'}>{option?.label ?? value}</Badge>;
}
