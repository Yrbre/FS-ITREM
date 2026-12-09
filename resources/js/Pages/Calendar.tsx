import { Head, Link } from '@inertiajs/react';
import { CalendarDays, ChevronRight } from 'lucide-react';
import CalendarGrid from '@/Components/Calendar';
import Card from '@/Components/Card';
import CategoryBadge from '@/Components/CategoryBadge';
import EmptyState from '@/Components/EmptyState';
import StatusBadge from '@/Components/StatusBadge';
import { formatDate } from '@/lib/format';
import type { CalendarData, ItemsByDate } from '@/types/models';

type Props = { calendar: CalendarData; items_by_date: ItemsByDate };

export default function Calendar({ calendar, items_by_date }: Props) {
    // Kunci "Y-m-d" diurutkan agar daftar mengikuti tanggal; [] dari PHP → kosong.
    const dates = Object.entries(items_by_date).sort(([a], [b]) => a.localeCompare(b));

    return (
        <>
            <Head title="Calendar" />
            <h1 className="mb-5 text-display text-ink">Calendar</h1>

            <div className="flex flex-col gap-6">
                <CalendarGrid calendar={calendar} itemsByDate={items_by_date} large />

                <Card title="Jatuh tempo bulan ini">
                    {dates.length === 0 ? (
                        <EmptyState icon={CalendarDays} title="Tidak ada item jatuh tempo di bulan ini" />
                    ) : (
                        <div className="flex flex-col gap-5">
                            {dates.map(([date, items]) => (
                                <section key={date} aria-label={formatDate(date)}>
                                    <h3 className="mb-2 text-caption text-muted">{formatDate(date)}</h3>
                                    <ul className="divide-y divide-line rounded-ctrl border border-line bg-surface-2">
                                        {items.map((item) => (
                                            <li key={item.id}>
                                                <Link
                                                    href={route('items.show', item.id)}
                                                    className="flex items-center justify-between gap-3 px-4 py-3 transition-colors duration-150 ease-out hover:bg-shell focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                                                >
                                                    <span className="flex min-w-0 flex-col gap-1.5 sm:flex-row sm:items-center sm:gap-3">
                                                        <span className="break-words text-h3 font-medium text-ink">{item.name}</span>
                                                        <span className="flex flex-wrap gap-1.5">
                                                            <CategoryBadge category={item.category} />
                                                            <StatusBadge value={item.status} />
                                                        </span>
                                                    </span>
                                                    <ChevronRight className="size-5 shrink-0 text-muted" strokeWidth={1.75} aria-hidden />
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            ))}
                        </div>
                    )}
                </Card>
            </div>
        </>
    );
}
