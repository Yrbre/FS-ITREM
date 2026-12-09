import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, FileSpreadsheet, Pencil, Receipt, RotateCcw, Search, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import AttachmentsPanel, { ClipButton } from '@/Components/AttachmentsPanel';
import Button, { buttonClass } from '@/Components/Button';
import Card from '@/Components/Card';
import CategoryBadge from '@/Components/CategoryBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import Field from '@/Components/Field';
import Input from '@/Components/Input';
import Pagination from '@/Components/Pagination';
import Select from '@/Components/Select';
import SortableTh, { SortChips, tbodyClass, thClass } from '@/Components/SortableTh';
import { MONTHS, formatDate, formatPeriod } from '@/lib/format';
import { toOptions } from '@/lib/options';
import type { Paginated } from '@/types';
import type { PaymentIndexRow, PaymentOptions } from '@/types/models';

const KEYS = ['q', 'year', 'month', 'category_id', 'vendor_id', 'sort'] as const;
type Filters = Record<(typeof KEYS)[number], string>;

type Props = {
    payments: Paginated<PaymentIndexRow>;
    filters: Partial<Record<keyof Filters, string | number | null>>;
    options: PaymentOptions;
};

const fromProps = (f: Props['filters']) => Object.fromEntries(KEYS.map((k) => [k, f[k]?.toString() ?? ''])) as Filters;
const compact = (f: Filters) => Object.fromEntries(Object.entries(f).filter(([, v]) => v.trim() !== ''));
const visit = (f: Filters) => router.get(route('payments.index'), compact(f), { preserveState: true, preserveScroll: true, replace: true });

const MONTH_OPTIONS = MONTHS.map((label, i) => ({ value: i + 1, label }));

const DEFAULT_SORT = '-period';
function ItemLink({ item, className = 'break-words text-body' }: { item: PaymentIndexRow['item']; className?: string }) {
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

function Expiry({ p }: { p: PaymentIndexRow }) {
    return (
        <span className="inline-flex flex-wrap items-center gap-x-1.5 tabular-nums text-muted">
            <span className="whitespace-nowrap">{formatDate(p.previous_expiry_date)}</span>
            <ArrowRight className="size-3.5 shrink-0" strokeWidth={1.75} aria-hidden />
            <span className="sr-only">menjadi</span>
            <span className="whitespace-nowrap text-ink">{formatDate(p.new_expiry_date)}</span>
        </span>
    );
}

export default function Index({ payments, filters, options }: Props) {
    const { can } = usePage().props;
    const [f, setF] = useState(() => fromProps(filters));
    const [deleting, setDeleting] = useState<PaymentIndexRow | null>(null);
    const [processing, setProcessing] = useState(false);
    const [attachmentsFor, setAttachmentsFor] = useState<number | null>(null);
    const timer = useRef<number | undefined>(undefined);
    useEffect(() => () => window.clearTimeout(timer.current), []);

    const update = (patch: Partial<Filters>, delay = 0) => {
        const next = { ...f, ...patch };
        setF(next);
        // Satu timer bersama: perubahan select membatalkan pencarian yang masih menunggu debounce.
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => visit(next), delay);
    };
    const reset = () => update(fromProps({ sort: f.sort }));
    const filtered = KEYS.some((k) => k !== 'sort' && f[k].trim() !== '');
    const sort = f.sort || DEFAULT_SORT;
    const onSort = (s: string) => update({ sort: s });

    const destroy = () =>
        deleting &&
        router.delete(route('payments.destroy', deleting.id), {
            preserveScroll: true,
            onStart: () => setProcessing(true),
            onFinish: () => {
                setProcessing(false);
                setDeleting(null);
            },
        });

    const actions = (p: PaymentIndexRow, variant: 'icon' | 'compact' = 'icon') =>
        can.admin && (
            <div className="flex justify-end gap-1">
                <Button href={route('payments.edit', p.id)} variant={variant} icon={Pencil} aria-label={`Edit pembayaran ${p.invoice_no}`} />
                <Button variant={variant} icon={Trash2} onClick={() => setDeleting(p)} aria-label={`Hapus pembayaran ${p.invoice_no}`} />
            </div>
        );

    const selects = [
        { key: 'year', label: 'Tahun', placeholder: 'Semua tahun', options: options.years.map((y) => ({ value: y, label: String(y) })) },
        { key: 'month', label: 'Bulan', placeholder: 'Semua bulan', options: MONTH_OPTIONS },
        { key: 'category_id', label: 'Kategori', placeholder: 'Semua kategori', options: toOptions(options.categories) },
        { key: 'vendor_id', label: 'Vendor', placeholder: 'Semua vendor', options: toOptions(options.vendors) },
    ] as const;

    return (
        <>
            <Head title="Pembayaran" />
            <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-display text-ink">Pembayaran</h1>
                    <p className="text-caption text-muted tabular-nums">{payments.total} pembayaran</p>
                </div>
                <div className="flex flex-wrap items-center gap-x-3 gap-y-2">
                    <span id="export-hint" className="text-caption text-muted">
                        Mengikuti filter &amp; urutan saat ini
                    </span>
                    {/* Link biasa, bukan Inertia: responsnya file unduhan. */}
                    <a href={route('payments.export', compact(f))} aria-describedby="export-hint" className={buttonClass('secondary')}>
                        <FileSpreadsheet className="size-5" strokeWidth={1.75} aria-hidden />
                        Export Excel
                    </a>
                </div>
            </div>

            <Card>
                <div role="search" className="flex flex-col gap-4">
                    <div className="flex gap-2">
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-muted" strokeWidth={1.75} aria-hidden />
                            <Input
                                type="search"
                                name="q"
                                aria-label="Cari nomor invoice atau nama item"
                                placeholder="Cari nomor invoice atau nama item…"
                                autoComplete="off"
                                spellCheck={false}
                                value={f.q}
                                onChange={(e) => update({ q: e.target.value }, 300)}
                                className="pl-12"
                            />
                        </div>
                        {filtered && (
                            <Button variant="ghost" icon={RotateCcw} onClick={reset} className="h-12">
                                Reset
                            </Button>
                        )}
                    </div>
                    <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                        {selects.map((s) => (
                            <Field key={s.key} label={s.label}>
                                {(c) => (
                                    <Select
                                        {...c}
                                        name={s.key}
                                        placeholder={s.placeholder}
                                        options={s.options}
                                        value={f[s.key]}
                                        onChange={(e) => update({ [s.key]: e.target.value })}
                                    />
                                )}
                            </Field>
                        ))}
                        <SortChips sort={f.sort} nameKey="item" onSort={onSort} className="col-span-2" />
                    </div>
                </div>

                {payments.data.length === 0 ? (
                    <div className="mt-5">
                        {filtered ? (
                            <EmptyState
                                icon={Search}
                                title="Tidak ada pembayaran yang cocok"
                                description="Ubah atau hapus filter untuk melihat pembayaran lain."
                                action={
                                    <Button variant="secondary" icon={RotateCcw} onClick={reset}>
                                        Reset filter
                                    </Button>
                                }
                            />
                        ) : (
                            <EmptyState icon={Receipt} title="Belum ada pembayaran" description="Pembayaran dicatat dari tombol Bayar & Perpanjang di detail item." />
                        )}
                    </div>
                ) : (
                    <>
                        <div className="-mx-5 mt-5 overflow-x-auto px-5 max-md:hidden">
                            <table className="w-full">
                                <thead>
                                    <tr className="border-b border-line">
                                        <SortableTh label="Periode" sortKey="period" sort={sort} onSort={onSort} />
                                        <SortableTh label="No. Invoice" sortKey="invoice_no" sort={sort} onSort={onSort} />
                                        <SortableTh label="Item" sortKey="item" sort={sort} onSort={onSort} />
                                        <SortableTh label="Kategori" sortKey="category" sort={sort} onSort={onSort} />
                                        <SortableTh label="Tgl Bayar" sortKey="paid_at" sort={sort} onSort={onSort} />
                                        <SortableTh label="Expired Lama" sortKey="previous_expiry_date" sort={sort} onSort={onSort} />
                                        <SortableTh label="Expired Baru" sortKey="new_expiry_date" sort={sort} onSort={onSort} />
                                        <SortableTh label="Diinput Oleh" sortKey="creator" sort={sort} onSort={onSort} />
                                        <SortableTh label="Bukti" sortKey="attachments_count" sort={sort} onSort={onSort} />
                                        {can.admin && (
                                            <th scope="col" className={thClass}>
                                                <span className="sr-only">Aksi</span>
                                            </th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody className={tbodyClass}>
                                    {payments.data.map((p) => (
                                        <tr key={p.id} className="transition-colors duration-150 ease-out hover:bg-surface-2/60">
                                            <td className="whitespace-nowrap text-ink">{formatPeriod(p.period_month, p.period_year)}</td>
                                            <td className="whitespace-nowrap font-mono">{p.invoice_no}</td>
                                            <td className="max-w-[16rem]">
                                                <ItemLink item={p.item} className="block truncate" />
                                            </td>
                                            <td>
                                                <CategoryBadge category={p.item.category} />
                                            </td>
                                            <td className="whitespace-nowrap tabular-nums">{formatDate(p.paid_at)}</td>
                                            <td className="whitespace-nowrap tabular-nums">{formatDate(p.previous_expiry_date)}</td>
                                            <td className="whitespace-nowrap tabular-nums text-ink">{formatDate(p.new_expiry_date)}</td>
                                            <td className="max-w-[10rem]">
                                                <p className="truncate" title={p.creator.name}>
                                                    {p.creator.name}
                                                </p>
                                            </td>
                                            <td>
                                                <ClipButton compact count={p.attachments_count} invoice={p.invoice_no} onClick={() => setAttachmentsFor(p.id)} />
                                            </td>
                                            {can.admin && <td>{actions(p, 'compact')}</td>}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <ul className="mt-4 flex flex-col gap-2 md:hidden">
                            {payments.data.map((p) => (
                                <li key={p.id} className="flex flex-col gap-2.5 rounded-ctrl border border-line bg-surface-2 p-4">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="text-caption text-muted">{formatPeriod(p.period_month, p.period_year)}</p>
                                            <ItemLink item={p.item} />
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <CategoryBadge category={p.item.category} />
                                        <span className="break-all font-mono text-caption text-ink-2">{p.invoice_no}</span>
                                    </div>
                                    <dl className="flex flex-col gap-1 text-caption">
                                        <div className="flex justify-between gap-3">
                                            <dt className="text-muted">Tgl bayar</dt>
                                            <dd className="tabular-nums text-ink-2">{formatDate(p.paid_at)}</dd>
                                        </div>
                                        <div className="flex justify-between gap-3">
                                            <dt className="text-muted">Expired</dt>
                                            <dd className="flex justify-end text-right">
                                                <Expiry p={p} />
                                            </dd>
                                        </div>
                                        <div className="flex justify-between gap-3">
                                            <dt className="text-muted">Diinput oleh</dt>
                                            <dd className="truncate text-ink-2">{p.creator.name}</dd>
                                        </div>
                                    </dl>
                                    <div className="flex items-center justify-between gap-2">
                                        <ClipButton count={p.attachments_count} invoice={p.invoice_no} onClick={() => setAttachmentsFor(p.id)} />
                                        {actions(p)}
                                    </div>
                                </li>
                            ))}
                        </ul>

                        <div className="mt-4">
                            <Pagination links={payments.links} />
                        </div>
                    </>
                )}
            </Card>

            <AttachmentsPanel payment={payments.data.find((p) => p.id === attachmentsFor) ?? null} onClose={() => setAttachmentsFor(null)} />
            <ConfirmDialog
                open={deleting !== null}
                onClose={() => !processing && setDeleting(null)}
                onConfirm={destroy}
                title="Hapus pembayaran?"
                message={
                    deleting && (
                        <>
                            Pembayaran {formatPeriod(deleting.period_month, deleting.period_year)} (<span className="font-mono">{deleting.invoice_no}</span>) akan
                            dihapus. Tanggal expired item TIDAK dikembalikan otomatis.
                        </>
                    )
                }
                confirmLabel="Hapus"
                danger
                processing={processing}
            />
        </>
    );
}
