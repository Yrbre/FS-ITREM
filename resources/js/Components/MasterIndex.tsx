import { Head, router } from '@inertiajs/react';
import { Pencil, Plus, Search, Trash } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import Button from '@/Components/Button';
import Card from '@/Components/Card';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import Input from '@/Components/Input';
import Pagination from '@/Components/Pagination';
import SortableTh, { SortChips, tbodyClass, thClass } from '@/Components/SortableTh';
import type { Paginated } from '@/types';

export type Column<T> = {
    label: string;
    cell: (row: T) => ReactNode;
    /** Kunci `sort` di server; kolom tanpa kunci tidak bisa di-sort. */
    sort?: string;
};

type Row = { id: number; name: string };

export type MasterIndexProps<T extends Row> = {
    /** Prefix nama route, mis. `master.categories`. */
    base: string;
    title: string;
    /** Kata benda huruf kecil untuk teks, mis. "kategori". */
    noun: string;
    rows: Paginated<T>;
    filters: { q: string | null; sort?: string | null };
    /** Kolom pertama = judul baris (juga judul kartu di layar <768px). */
    columns: Column<T>[];
    deleteMessage?: (row: T) => ReactNode;
    canDelete?: (row: T) => boolean;
    /** false = tanpa tombol Tambah (route `create` tidak ada). */
    creatable?: boolean;
    /** Urutan server bila URL tanpa `sort`. */
    defaultSort?: string;
};

/** Tanpa `page`: ganti pencarian/urutan kembali ke halaman 1. */
const visit = (base: string, q: string, sort: string) =>
    router.get(route(`${base}.index`), { ...(q && { q }), ...(sort && { sort }) }, { preserveState: true, preserveScroll: true, replace: true });

/** Tabel ringkas + pencarian + hapus yang sama untuk semua master data. */
export default function MasterIndex<T extends Row>({
    base,
    title,
    noun,
    rows,
    filters,
    columns,
    deleteMessage,
    canDelete = () => true,
    creatable = true,
    defaultSort = 'name',
}: MasterIndexProps<T>) {
    const [q, setQ] = useState(filters.q ?? '');
    const [target, setTarget] = useState<T | null>(null);
    const [deleting, setDeleting] = useState(false);

    const sort = filters.sort || defaultSort;
    const onSort = (s: string) => visit(base, q.trim(), s);

    useEffect(() => {
        const term = q.trim();
        if (term === (filters.q ?? '')) return;
        const t = window.setTimeout(() => visit(base, term, filters.sort ?? ''), 300);
        return () => window.clearTimeout(t);
    }, [q, filters.q, filters.sort, base]);

    const destroy = () => {
        if (!target) return;
        router.delete(route(`${base}.destroy`, target.id), {
            preserveScroll: true,
            onStart: () => setDeleting(true),
            onFinish: () => {
                setDeleting(false);
                setTarget(null);
            },
        });
    };

    const [first, ...rest] = columns;
    /** `compact` = tombol ikon 32px di tabel; kartu mobile tetap 44px. */
    const actions = (row: T, compact = false) => (
        <div className="flex shrink-0 justify-end gap-1">
            <Button href={route(`${base}.edit`, row.id)} variant={compact ? 'compact' : 'ghost'} icon={Pencil} aria-label={`Edit ${row.name}`} />
            {canDelete(row) && (
                <Button variant={compact ? 'compact' : 'ghost'} icon={Trash} aria-label={`Hapus ${row.name}`} onClick={() => setTarget(row)} />
            )}
        </div>
    );

    return (
        <>
            <Head title={title} />
            <Card
                title={title}
                subtitle={`${rows.total} ${noun}`}
                action={
                    creatable && (
                        <Button href={route(`${base}.create`)} icon={Plus}>
                            Tambah
                        </Button>
                    )
                }
            >
                <div role="search" className="flex max-w-sm flex-col gap-4">
                    <div className="relative">
                        <Search className="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-muted" strokeWidth={1.75} aria-hidden />
                        <Input
                            type="search"
                            name="q"
                            aria-label={`Cari ${noun}`}
                            placeholder={`Cari ${noun}…`}
                            autoComplete="off"
                            spellCheck={false}
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            className="pl-12"
                        />
                    </div>
                    <SortChips sort={filters.sort ?? ''} nameKey="name" onSort={onSort} />
                </div>

                {rows.data.length === 0 ? (
                    <div className="mt-4">
                        {filters.q ? (
                            <EmptyState title={`Tidak ada ${noun} untuk “${filters.q}”`} />
                        ) : (
                            <EmptyState
                                title={`Belum ada ${noun}`}
                                action={
                                    creatable && (
                                        <Button href={route(`${base}.create`)} variant="secondary" icon={Plus}>
                                            Tambah {noun}
                                        </Button>
                                    )
                                }
                            />
                        )}
                    </div>
                ) : (
                    <>
                        <div className="mt-4 overflow-x-auto max-md:hidden">
                            <table className="w-full">
                                <thead>
                                    <tr className="border-b border-line">
                                        {columns.map((c) =>
                                            c.sort ? (
                                                <SortableTh key={c.label} label={c.label} sortKey={c.sort} sort={sort} onSort={onSort} />
                                            ) : (
                                                <th key={c.label} scope="col" className={thClass}>
                                                    {c.label}
                                                </th>
                                            ),
                                        )}
                                        <th scope="col" className={thClass}>
                                            <span className="sr-only">Aksi</span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className={tbodyClass}>
                                    {rows.data.map((row) => (
                                        <tr key={row.id} className="transition-colors duration-150 ease-out hover:bg-surface-2/60">
                                            {columns.map((c) => (
                                                <td key={c.label}>{c.cell(row)}</td>
                                            ))}
                                            <td>{actions(row, true)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <ul className="mt-4 divide-y divide-line md:hidden">
                            {rows.data.map((row) => (
                                <li key={row.id} className="flex items-start gap-3 py-4">
                                    <div className="min-w-0 flex-1">
                                        {first.cell(row)}
                                        {rest.length > 0 && (
                                            <dl className="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-caption">
                                                {rest.map((c) => (
                                                    <div key={c.label} className="contents">
                                                        <dt className="text-muted">{c.label}</dt>
                                                        <dd className="min-w-0 break-words text-ink-2">{c.cell(row)}</dd>
                                                    </div>
                                                ))}
                                            </dl>
                                        )}
                                    </div>
                                    {actions(row)}
                                </li>
                            ))}
                        </ul>

                        <div className="mt-4">
                            <Pagination links={rows.links} />
                        </div>
                    </>
                )}
            </Card>

            <ConfirmDialog
                open={target !== null}
                onClose={() => !deleting && setTarget(null)}
                onConfirm={destroy}
                title={`Hapus ${noun}?`}
                message={target && (deleteMessage?.(target) ?? <p>“{target.name}” akan dihapus.</p>)}
                confirmLabel="Hapus"
                danger
                processing={deleting}
            />
        </>
    );
}

/** Judul baris: h3 di kartu mobile, satu baris 14px di tabel. */
export function RowTitle({ name }: { name: string }) {
    return (
        <p className="break-words text-h3 font-medium text-ink md:max-w-[20rem] md:truncate md:text-caption" title={name}>
            {name}
        </p>
    );
}

/** Tanda kosong untuk kolom tanpa nilai. */
export const orDash = (v: string | null | undefined) => v || <span className="text-muted">–</span>;

/** Teks panjang: satu baris dipotong (…) di tabel, utuh di kartu mobile; teks lengkap di `title`. */
export const clip = (v: string | null | undefined) =>
    v ? (
        <span className="block break-words md:max-w-[24rem] md:truncate" title={v}>
            {v}
        </span>
    ) : (
        orDash(v)
    );
