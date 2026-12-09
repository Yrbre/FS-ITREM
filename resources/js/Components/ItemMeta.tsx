import { CalendarDays } from 'lucide-react';
import Avatar from '@/Components/Avatar';
import { daysFromToday, formatDate } from '@/lib/format';
import type { ItemStatus } from '@/types';

type DueItem = { status: ItemStatus; expiry_date: string };

/** Merah bila sudah jatuh tempo, kuning bila ≤ 7 hari (design.md §4.7); item stopped tidak diberi warna. */
const dueTone = (item: DueItem, days: number) =>
    item.status === 'stopped' ? 'text-ink-2' : days <= 0 ? 'text-danger-fg' : days <= 7 ? 'text-warning-fg' : 'text-ink-2';

export function DueDate({ item }: { item: DueItem }) {
    const days = daysFromToday(item.expiry_date);
    const tone = dueTone(item, days);
    return (
        <span className={`inline-flex items-center gap-1.5 whitespace-nowrap tabular-nums ${tone}`}>
            <CalendarDays className="size-4 shrink-0" strokeWidth={1.75} aria-hidden />
            {formatDate(item.expiry_date)}
        </span>
    );
}

/** Sisa hari sampai expired; negatif = sudah lewat. Warna sama dengan `DueDate`. */
export function DaysLeft({ item }: { item: DueItem }) {
    const days = daysFromToday(item.expiry_date);
    return <span className={`tabular-nums ${dueTone(item, days)}`}>{days}</span>;
}

export function Pic({ name, avatarClass = 'size-8' }: { name: string; avatarClass?: string }) {
    return (
        <span className="inline-flex min-w-0 max-w-full items-center gap-2">
            <Avatar name={name} className={avatarClass} />
            <span className="truncate text-caption text-ink-2" title={name}>
                {name}
            </span>
        </span>
    );
}
