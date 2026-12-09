import { Head, Link, router, usePage } from '@inertiajs/react';
import { RotateCcw, RotateCw, Search, Send } from 'lucide-react';
import { useEffect, useState } from 'react';
import Button from '@/Components/Button';
import Card from '@/Components/Card';
import EmptyState from '@/Components/EmptyState';
import Field from '@/Components/Field';
import Input from '@/Components/Input';
import Pagination from '@/Components/Pagination';
import Select from '@/Components/Select';
import SortableTh, { SortChips, tbodyClass, thClass } from '@/Components/SortableTh';
import StatusBadge from '@/Components/StatusBadge';
import { formatDate, formatDateTime } from '@/lib/format';
import type { Paginated } from '@/types';
import type { ReminderLogIndexRow } from '@/types/models';

const KEYS = ['status', 'type', 'date_from', 'date_to', 'sort'] as const;
type Filters = Record<(typeof KEYS)[number], string>;

type Props = {
    logs: Paginated<ReminderLogIndexRow>;
    filters: Partial<Record<keyof Filters, string | null>>;
};

const POLL_MS = 30_000;

const fromProps = (f: Props['filters']) => Object.fromEntries(KEYS.map((k) => [k, f[k] ?? ''])) as Filters;
/** Merah hanya untuk kegagalan; log `cancelled` memakai kolom error untuk alasan (mis. catch-up). */
const errorTone = (log: ReminderLogIndexRow) => (log.status === 'failed' ? 'text-danger-fg' : 'text-muted');
const compact = (f: Filters) => Object.fromEntries(Object.entries(f).filter(([, v]) => v !== ''));

function ItemLink({ item, className = 'break-words text-h3' }: { item: ReminderLogIndexRow['item']; className?: string }) {
    if (!item) return <span className="text-muted">—</span>;
    return (
        <Link
            href={route('items.show', item.id)}
            title={item.name}
            className={`rounded-sm font-medium text-ink underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent ${className}`}
        >
            {item.name}
        </Link>
    );
}

export default function Index({ logs, filters }: Props) {
    const { can, enums } = usePage().props;
    const [f, setF] = useState(() => fromProps(filters));
    const [retrying, setRetrying] = useState<number | null>(null);

    // Angka antrean & status log diperbarui selama halaman terbuka; dilewati saat tab tidak terlihat.
    useEffect(() => {
        const id = window.setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: ['logs', 'queue_stats'] });
        }, POLL_MS);
        return () => window.clearInterval(id);
    }, []);

    const update = (patch: Partial<Filters>) => {
        const next = { ...f, ...patch };
        setF(next);
        router.get(route('reminders.index'), compact(next), { preserveState: true, preserveScroll: true, replace: true });
    };
    const reset = () => update(fromProps({ sort: f.sort }));
    const filtered = KEYS.some((k) => k !== 'sort' && f[k] !== '');
    const onSort = (s: string) => update({ sort: s });

    const typeLabel = (t: ReminderLogIndexRow['type']) => enums.reminder_type.find((o) => o.value === t)?.label ?? t;
    const retry = (id: number) =>
        router.post(route('reminders.retry', id), {}, { preserveScroll: true, onStart: () => setRetrying(id), onFinish: () => setRetrying(null) });

    const retryButton = (log: ReminderLogIndexRow) =>
        can.admin &&
        log.status === 'failed' && (
            <Button variant="secondary" icon={RotateCw} onClick={() => retry(log.id)} disabled={retrying !== null}>
                {retrying === log.id ? 'Memproses…' : 'Kirim ulang'}
            </Button>
        );
    const retryIcon = (log: ReminderLogIndexRow) =>
        can.admin &&
        log.status === 'failed' && (
            <Button
                variant="compact"
                icon={RotateCw}
                onClick={() => retry(log.id)}
                disabled={retrying !== null}
                aria-label={retrying === log.id ? 'Memproses…' : `Kirim ulang reminder ${log.item?.name ?? ''}`.trim()}
                title="Kirim ulang"
            />
        );

    return (
        <>
            <Head title="Log Reminder WhatsApp" />
            <div className="mb-5">
                <h1 className="text-display text-ink">Log Reminder WhatsApp</h1>
                <p className="text-caption text-muted tabular-nums">{logs.total} log</p>
            </div>

            <Card>
                <div role="search" className="grid grid-cols-1 items-end gap-4 sm:grid-cols-2 lg:grid-cols-[repeat(4,minmax(0,1fr))_auto]">
                    <Field label="Status">
                        {(c) => (
                            <Select
                                {...c}
                                name="status"
                                placeholder="Semua status"
                                options={enums.reminder_status}
                                value={f.status}
                                onChange={(e) => update({ status: e.target.value })}
                            />
                        )}
                    </Field>
                    <Field label="Tipe">
                        {(c) => (
                            <Select
                                {...c}
                                name="type"
                                placeholder="Semua tipe"
                                options={enums.reminder_type}
                                value={f.type}
                                onChange={(e) => update({ type: e.target.value })}
                            />
                        )}
                    </Field>
                    <Field label="Jadwal dari">
                        {(c) => (
                            <Input
                                {...c}
                                type="date"
                                name="date_from"
                                max={f.date_to || undefined}
                                value={f.date_from}
                                onChange={(e) => update({ date_from: e.target.value })}
                            />
                        )}
                    </Field>
                    <Field label="Jadwal sampai">
                        {(c) => (
                            <Input
                                {...c}
                                type="date"
                                name="date_to"
                                min={f.date_from || undefined}
                                value={f.date_to}
                                onChange={(e) => update({ date_to: e.target.value })}
                            />
                        )}
                    </Field>
                    <SortChips sort={f.sort} nameKey="item" onSort={onSort} />
                    {filtered && (
                        <Button variant="ghost" icon={RotateCcw} onClick={reset} className="h-12">
                            Reset
                        </Button>
                    )}
                </div>

                {logs.data.length === 0 ? (
                    <div className="mt-5">
                        {filtered ? (
                            <EmptyState
                                icon={Search}
                                title="Tidak ada log yang cocok"
                                description="Ubah atau hapus filter untuk melihat log lain."
                                action={
                                    <Button variant="secondary" icon={RotateCcw} onClick={reset}>
                                        Reset filter
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState icon={Send} title="Belum ada log reminder" />
                        )}
                    </div>
                ) : (
                    <>
                        <div className="mt-5 overflow-x-auto max-md:hidden">
                            <table className="w-full">
                                <thead>
                                    <tr className="border-b border-line">
                                        <SortableTh label="Item" sortKey="item" sort={f.sort} onSort={onSort} />
                                        <SortableTh label="Tipe" sortKey="type" sort={f.sort} onSort={onSort} />
                                        <SortableTh label="Jadwal Kirim" sortKey="scheduled_for" sort={f.sort} onSort={onSort} />
                                        <SortableTh label="Status" sortKey="status" sort={f.sort} onSort={onSort} />
                                        <SortableTh label="Percobaan" sortKey="attempts" sort={f.sort} onSort={onSort} className="text-right" />
                                        <th scope="col" className={thClass}>
                                            Error
                                        </th>
                                        <SortableTh label="Terkirim" sortKey="sent_at" sort={f.sort} onSort={onSort} />
                                        {can.admin && (
                                            <th scope="col" className={thClass}>
                                                <span className="sr-only">Aksi</span>
                                            </th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody className={tbodyClass}>
                                    {logs.data.map((log) => (
                                        <tr key={log.id} className="transition-colors duration-150 ease-out hover:bg-surface-2/60">
                                            <td className="max-w-[16rem]">
                                                <ItemLink item={log.item} className="block truncate" />
                                            </td>
                                            <td className="whitespace-nowrap">{typeLabel(log.type)}</td>
                                            <td className="whitespace-nowrap tabular-nums">{formatDate(log.scheduled_for)}</td>
                                            <td>
                                                <StatusBadge kind="reminder_status" value={log.status} />
                                            </td>
                                            <td className="text-right tabular-nums">{log.attempts}</td>
                                            <td className="max-w-[16rem]">
                                                {log.error ? (
                                                    <p className={`truncate ${errorTone(log)}`} title={log.error}>
                                                        {log.error}
                                                    </p>
                                                ) : (
                                                    <span className="text-muted">—</span>
                                                )}
                                            </td>
                                            <td className="whitespace-nowrap tabular-nums">
                                                {log.sent_at ? formatDateTime(log.sent_at) : <span className="text-muted">—</span>}
                                            </td>
                                            {can.admin && <td className="text-right">{retryIcon(log)}</td>}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <ul className="mt-4 flex flex-col gap-2 md:hidden">
                            {logs.data.map((log) => (
                                <li key={log.id} className="flex flex-col gap-2 rounded-ctrl border border-line bg-surface-2 p-4">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <ItemLink item={log.item} />
                                        </div>
                                        <StatusBadge kind="reminder_status" value={log.status} />
                                    </div>
                                    <p className="text-caption text-ink-2 tabular-nums">
                                        {typeLabel(log.type)} · Jadwal {formatDate(log.scheduled_for)} · percobaan {log.attempts}
                                    </p>
                                    {log.sent_at && <p className="text-caption text-muted tabular-nums">Terkirim {formatDateTime(log.sent_at)}</p>}
                                    {log.error && <p className={`break-words text-caption ${errorTone(log)}`}>{log.error}</p>}
                                    {retryButton(log)}
                                </li>
                            ))}
                        </ul>

                        <div className="mt-4">
                            <Pagination links={logs.links} />
                        </div>
                    </>
                )}
            </Card>
        </>
    );
}
