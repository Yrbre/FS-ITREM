import { Link, router, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { KeyboardEvent } from 'react';
import Button from '@/Components/Button';
import StatusBadge from '@/Components/StatusBadge';
import { formatDate, formatPeriod, MONTHS, today } from '@/lib/format';
import type { CalendarData, CalendarDay, ItemsByDate } from '@/types/models';

/** Warna titik status; dipakai juga di header Board dashboard. */
export const DOT: Record<CalendarDay['worst'], string> = {
    danger: 'bg-danger-fg',
    warning: 'bg-warning-fg',
    info: 'bg-info-fg',
    success: 'bg-success-fg',
};

const weekday = (style: 'short' | 'long') => new Intl.DateTimeFormat('id-ID', { weekday: style, timeZone: 'UTC' });
// 1 Jan 2023 hari Minggu → indeks 0 = Min.
const WEEKDAYS = Array.from({ length: 7 }, (_, i) => weekday('short').format(new Date(Date.UTC(2023, 0, 1 + i))));
const weekdayLong = weekday('long');

const MOVE: Record<string, number> = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };

export type CalendarProps = {
    calendar: CalendarData;
    itemsByDate: ItemsByDate;
    /** Versi halaman Calendar: sel lebih tinggi + jumlah item. */
    large?: boolean;
};

export default function Calendar({ calendar, itemsByDate, large = false }: CalendarProps) {
    const url = usePage().url.split('?')[0];
    const [y, m] = calendar.month.split('-').map(Number);
    const total = new Date(Date.UTC(y, m, 0)).getUTCDate();
    const offset = new Date(Date.UTC(y, m - 1, 1)).getUTCDay();
    const now = today();
    const initial = now.startsWith(calendar.month) ? Number(now.slice(8)) : 1;
    // PHP mengirim [] untuk bulan tanpa item.
    const days: Partial<Record<string, CalendarDay>> = Array.isArray(calendar.days) ? {} : calendar.days;
    const byDate: Partial<Record<string, Exclude<ItemsByDate, []>[string]>> = Array.isArray(itemsByDate) ? {} : itemsByDate;
    const ymd = (d: number) => `${calendar.month}-${String(d).padStart(2, '0')}`;

    const [shown, setShown] = useState(calendar.month);
    const [active, setActive] = useState(initial);
    const [open, setOpen] = useState<number | null>(null);
    if (shown !== calendar.month) {
        setShown(calendar.month);
        setActive(initial);
        setOpen(null);
    }

    const root = useRef<HTMLDivElement>(null);
    const cells = useRef<(HTMLButtonElement | null)[]>([]);
    const popId = useId();

    useEffect(() => {
        if (open === null) return;
        const close = (e: PointerEvent) => root.current?.contains(e.target as Node) || setOpen(null);
        document.addEventListener('pointerdown', close);
        return () => document.removeEventListener('pointerdown', close);
    }, [open]);

    const go = (month: string) =>
        router.get(url, { month }, { only: ['calendar', 'items_by_date'], preserveState: true, preserveScroll: true, replace: true });

    const onKeyDown = (e: KeyboardEvent<HTMLDivElement>) => {
        if (e.key === 'Escape' && open !== null) {
            setOpen(null);
            cells.current[open]?.focus();
            return;
        }
        const delta = MOVE[e.key];
        if (!delta || !(e.target instanceof HTMLElement) || !e.target.dataset.day) return;
        e.preventDefault();
        // shortcut: berhenti di tepi bulan, pindah bulan lewat tombol ‹ ›.
        const next = Math.min(total, Math.max(1, active + delta));
        setActive(next);
        setOpen(null);
        cells.current[next]?.focus();
    };

    return (
        <div ref={root} onKeyDown={onKeyDown} className="rounded-card border border-line bg-surface p-4">
            <div className="mb-3 flex items-center justify-between gap-2">
                <p className="text-h3 font-medium text-ink" aria-live="polite">
                    {formatPeriod(m, y)}
                </p>
                <div className="flex gap-1.5">
                    <Button
                        variant="icon"
                        icon={ChevronLeft}
                        className="size-11 bg-surface-2"
                        aria-label={`Bulan sebelumnya, ${MONTHS[(m + 10) % 12]}`}
                        onClick={() => go(calendar.prev)}
                    />
                    <Button
                        variant="icon"
                        icon={ChevronRight}
                        className="size-11 bg-surface-2"
                        aria-label={`Bulan berikutnya, ${MONTHS[m % 12]}`}
                        onClick={() => go(calendar.next)}
                    />
                </div>
            </div>

            <div role="group" aria-label={`Kalender ${formatPeriod(m, y)}`} className="grid grid-cols-7 gap-1.5">
                {WEEKDAYS.map((w) => (
                    <div key={w} aria-hidden className="pb-1 text-center text-caption text-muted">
                        {w}
                    </div>
                ))}
                {Array.from({ length: total }, (_, i) => {
                    const d = i + 1;
                    const key = ymd(d);
                    const info = days[key];
                    const list = byDate[key] ?? [];
                    const isToday = key === now;
                    const isOpen = open === d && list.length > 0;
                    const date = new Date(`${key}T00:00:00Z`);
                    const label = `${weekdayLong.format(date)}, ${d} ${MONTHS[m - 1]} ${y}${info ? `, ${info.count} item jatuh tempo` : ''}`;
                    return (
                        <div key={key} className="relative min-w-0" style={d === 1 ? { gridColumnStart: offset + 1 } : undefined}>
                            <button
                                ref={(el) => {
                                    cells.current[d] = el;
                                }}
                                type="button"
                                data-day={d}
                                tabIndex={d === active ? 0 : -1}
                                aria-label={label}
                                aria-current={isToday ? 'date' : undefined}
                                aria-haspopup={info ? 'dialog' : undefined}
                                aria-expanded={info ? isOpen : undefined}
                                aria-controls={isOpen ? popId : undefined}
                                onClick={() => {
                                    setActive(d);
                                    setOpen(info && open !== d ? d : null);
                                }}
                                className={`flex w-full flex-col justify-between rounded-lg border text-left transition-colors duration-150 ease-out hover:bg-surface-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent ${
                                    large ? 'min-h-20 p-2 md:min-h-24 md:p-2.5' : 'aspect-square p-1.5'
                                } ${isToday ? 'border-line bg-surface-2' : 'border-transparent bg-shell'} ${isOpen ? 'ring-2 ring-accent' : ''} ${info ? 'cursor-pointer' : 'cursor-default'}`}
                            >
                                <span className={`text-caption tabular-nums ${isToday ? 'font-medium text-ink' : 'text-ink-2'}`}>
                                    {String(d).padStart(2, '0')}
                                </span>
                                {info && (
                                    <span className="flex items-center gap-1.5">
                                        <span className={`size-1.5 shrink-0 rounded-full ${DOT[info.worst]}`} />
                                        {large && <span className="truncate text-badge text-ink-2 max-sm:hidden">{info.count} item</span>}
                                    </span>
                                )}
                            </button>
                            {isOpen && (
                                <div
                                    id={popId}
                                    role="dialog"
                                    aria-label={`Item jatuh tempo ${formatDate(key)}`}
                                    className={`absolute top-full z-20 mt-1.5 w-64 rounded-ctrl border border-line bg-surface-2 p-1.5 shadow-[0_8px_24px_rgb(0_0_0/.06)] ${
                                        (offset + i) % 7 < 4 ? 'left-0' : 'right-0'
                                    }`}
                                >
                                    <p className="px-2.5 pb-1 pt-1.5 text-caption text-muted">{formatDate(key)}</p>
                                    <ul>
                                        {list.map((item) => (
                                            <li key={item.id}>
                                                <Link
                                                    href={route('items.show', item.id)}
                                                    className="flex items-start justify-between gap-2 rounded-lg px-2.5 py-2 transition-colors duration-150 ease-out hover:bg-shell focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                                                >
                                                    <span className="min-w-0">
                                                        <span className="block break-words text-body text-ink">{item.name}</span>
                                                        <span className="block truncate text-caption text-muted">{item.category.name}</span>
                                                    </span>
                                                    <StatusBadge value={item.status} />
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
