import { Head, Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, FileSpreadsheet, FolderOpen, Plus, RotateCcw, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Button, { buttonClass } from '@/Components/Button';
import Card from '@/Components/Card';
import CategoryBadge from '@/Components/CategoryBadge';
import EmptyState from '@/Components/EmptyState';
import Field from '@/Components/Field';
import Input from '@/Components/Input';
import { DaysLeft, DueDate, Pic } from '@/Components/ItemMeta';
import Pagination from '@/Components/Pagination';
import SortableTh, { SortChips, tbodyClass, thClass } from '@/Components/SortableTh';
import StatusBadge from '@/Components/StatusBadge';
import type { Paginated } from '@/types';
import type { ItemRow } from '@/types/models';

const KEYS = ['q', 'expiry_from', 'expiry_to', 'sort'] as const;
type Filters = Record<(typeof KEYS)[number], string>;

type Props = {
    items: Paginated<ItemRow>;
    filters: Partial<Record<keyof Filters, string | number | null>>;
};

const DEFAULT_SORT = 'expiry_date';

const fromProps = (f: Props['filters']) => Object.fromEntries(KEYS.map((k) => [k, f[k]?.toString() ?? ''])) as Filters;
/** Hanya filter yang terisi masuk ke query string (tanpa `page`, jadi ganti filter/urutan kembali ke halaman 1). */
const compact = (f: Filters) => Object.fromEntries(Object.entries(f).filter(([, v]) => v.trim() !== ''));
const visit = (f: Filters) => router.get(route('items.index'), compact(f), { preserveState: true, preserveScroll: true, replace: true });

export default function Index({ items, filters }: Props) {
    const { can } = usePage().props;
    const [f, setF] = useState(() => fromProps(filters));
    const timer = useRef<number | undefined>(undefined);
    useEffect(() => () => window.clearTimeout(timer.current), []);

    const update = (patch: Partial<Filters>, delay = 0) => {
        const next = { ...f, ...patch };
        setF(next);
        // Satu timer bersama: perubahan lain membatalkan pencarian yang masih menunggu debounce.
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => visit(next), delay);
    };
    const reset = () => update(fromProps({ sort: f.sort }));
    const sort = f.sort || DEFAULT_SORT;
    const onSort = (s: string) => update({ sort: s });

    const filtered = KEYS.some((k) => k !== 'sort' && f[k].trim() !== '');

    const addButton = can.manage_items && (
        <Button href={route('items.create')} icon={Plus}>
            Add Item
        </Button>
    );

    return (
        <>
            <Head title="Items" />
            <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-display text-ink">Items</h1>
                    <p className="text-caption text-muted">{items.total} item</p>
                </div>
                <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <span id="export-hint" className="text-caption text-muted">
                        Mengikuti filter &amp; urutan saat ini
                    </span>
                    {/* Link biasa, bukan Inertia: responsnya file unduhan. */}
                    <a href={route('items.export', compact(f))} aria-describedby="export-hint" className={buttonClass('secondary')}>
                        <FileSpreadsheet className="size-5" strokeWidth={1.75} aria-hidden />
                        Export Excel
                    </a>
                    {addButton}
                </div>
            </div>

            <Card>
                <div role="search" className="grid grid-cols-2 items-end gap-4 md:grid-cols-[minmax(0,1fr)_repeat(2,minmax(0,11rem))_auto]">
                    <div className="relative col-span-2 md:col-span-1">
                        <Search
                            className="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-muted"
                            strokeWidth={1.75}
                            aria-hidden
                        />
                        <Input
                            type="search"
                            name="q"
                            aria-label="Cari item, vendor, PIC"
                            placeholder="Cari item, vendor, PIC…"
                            autoComplete="off"
                            spellCheck={false}
                            value={f.q}
                            onChange={(e) => update({ q: e.target.value }, 300)}
                            className="pl-12"
                        />
                    </div>
                    <Field label="Expired dari">
                        {(c) => (
                            <Input
                                {...c}
                                type="date"
                                name="expiry_from"
                                max={f.expiry_to || undefined}
                                value={f.expiry_from}
                                onChange={(e) => update({ expiry_from: e.target.value })}
                            />
                        )}
                    </Field>
                    <Field label="Expired sampai">
                        {(c) => (
                            <Input
                                {...c}
                                type="date"
                                name="expiry_to"
                                min={f.expiry_from || undefined}
                                value={f.expiry_to}
                                onChange={(e) => update({ expiry_to: e.target.value })}
                            />
                        )}
                    </Field>
                    <SortChips sort={f.sort} nameKey="name" onSort={onSort} className="col-span-2" />
                    {filtered && (
                        <Button variant="ghost" icon={RotateCcw} onClick={reset} className="h-12 max-md:col-span-2">
                            Reset
                        </Button>
                    )}
                </div>

                {items.data.length === 0 ? (
                    <div className="mt-5">
                        {filtered ? (
                            <EmptyState
                                icon={Search}
                                title="Tidak ada item yang cocok"
                                description="Ubah atau hapus filter untuk melihat item lain."
                                action={
                                    <Button variant="secondary" icon={RotateCcw} onClick={reset}>
                                        Reset filter
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState
                                icon={FolderOpen}
                                title="Belum ada item"
                                description={can.manage_items ? 'Tambahkan lisensi, domain, atau kontrak yang perlu diingatkan.' : undefined}
                                action={addButton}
                            />
                        )}
                    </div>
                ) : (
                    <>
                        <div className="mt-5 overflow-x-auto max-md:hidden">
                            <table className="w-full">
                                <thead>
                                    <tr className="border-b border-line">
                                        <SortableTh label="Nama Item" sortKey="name" sort={sort} onSort={onSort} />
                                        <SortableTh label="Vendor" sortKey="vendor" sort={sort} onSort={onSort} />
                                        <SortableTh label="Kategori" sortKey="category" sort={sort} onSort={onSort} />
                                        <SortableTh label="Status" sortKey="status" sort={sort} onSort={onSort} />
                                        <SortableTh label="Tanggal Expired" sortKey="expiry_date" sort={sort} onSort={onSort} />
                                        <SortableTh label="Sisa Hari" sortKey="expiry_date" sort={sort} onSort={onSort} className="text-right" />
                                        <SortableTh label="PIC" sortKey="pic" sort={sort} onSort={onSort} />
                                        <th scope="col" className={thClass}>
                                            <span className="sr-only">Aksi</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className={tbodyClass}>
                                    {items.data.map((item) => (
                                        <tr key={item.id} className="transition-colors duration-150 ease-out hover:bg-surface-2/60">
                                            <td className="max-w-[18rem]">
                                                <p className="truncate font-medium text-ink" title={item.name}>
                                                    {item.name}
                                                </p>
                                            </td>
                                            <td className="max-w-[12rem]">
                                                <p className="truncate" title={item.vendor?.name}>
                                                    {item.vendor?.name ?? <span className="text-muted">–</span>}
                                                </p>
                                            </td>
                                            <td>
                                                <CategoryBadge category={item.category} />
                                            </td>
                                            <td>
                                                <StatusBadge value={item.status} />
                                            </td>
                                            <td>
                                                <DueDate item={item} />
                                            </td>
                                            <td className="text-right">
                                                <DaysLeft item={item} />
                                            </td>
                                            <td className="max-w-[11rem]">
                                                <Pic name={item.pic.name} avatarClass="size-6" />
                                            </td>
                                            <td className="text-right">
                                                <Button href={route('items.show', item.id)} variant="compact" icon={ChevronRight} aria-label={`Lihat ${item.name}`} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <ul className="mt-4 flex flex-col gap-2 md:hidden">
                            {items.data.map((item) => (
                                <li key={item.id}>
                                    <Link
                                        href={route('items.show', item.id)}
                                        className="flex flex-col gap-2.5 rounded-ctrl border border-line bg-surface-2 p-4 transition duration-150 ease-out active:scale-[0.99] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <p className="break-words text-h3 font-medium text-ink">{item.name}</p>
                                                <p className="truncate text-caption text-muted">{item.vendor?.name ?? '–'}</p>
                                            </div>
                                            <ChevronRight className="mt-1 size-5 shrink-0 text-muted" strokeWidth={1.75} aria-hidden />
                                        </div>
                                        <div className="flex flex-wrap gap-1.5">
                                            <CategoryBadge category={item.category} />
                                            <StatusBadge value={item.status} />
                                        </div>
                                        <div className="flex items-center justify-between gap-3 text-caption">
                                            <DueDate item={item} />
                                            <Pic name={item.pic.name} />
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ul>

                        <div className="mt-4">
                            <Pagination links={items.links} />
                        </div>
                    </>
                )}
            </Card>
        </>
    );
}
