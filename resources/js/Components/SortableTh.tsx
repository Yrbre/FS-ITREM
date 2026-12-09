import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';

/** Judul kolom tabel compact (juga untuk kolom yang tidak bisa di-sort). */
export const thClass = 'whitespace-nowrap px-3 py-2 text-left text-badge font-medium text-muted';
/** Isi tabel compact: sel `px-3 py-2`, teks 14px. */
export const tbodyClass = 'divide-y divide-line text-caption text-ink-2 [&_td]:px-3 [&_td]:py-2 [&_td]:align-middle';

/** Nilai `sort` di URL: `key` = naik, `-key` = turun. Kolom yang sedang naik dibalik ke turun; selain itu mulai naik. */
export const nextSort = (sort: string, key: string) => (sort === key ? `-${key}` : key);

type Props = {
    label: string;
    sortKey: string;
    /** Urutan aktif (sudah diisi default halaman bila URL kosong). */
    sort: string;
    onSort: (sort: string) => void;
    className?: string;
};

export default function SortableTh({ label, sortKey, sort, onSort, className = '' }: Props) {
    const dir = sort === sortKey ? 'ascending' : sort === `-${sortKey}` ? 'descending' : 'none';
    const Icon = dir === 'ascending' ? ArrowUp : dir === 'descending' ? ArrowDown : ArrowUpDown;

    return (
        <th scope="col" aria-sort={dir} className={`${thClass} ${className}`}>
            <button
                type="button"
                onClick={() => onSort(nextSort(sort, sortKey))}
                className={`-mx-1 inline-flex cursor-pointer items-center gap-1 rounded-sm px-1 py-0.5 transition-colors duration-150 ease-out hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent ${dir === 'none' ? '' : 'text-ink'}`}
            >
                {label}
                <Icon className={`size-3.5 shrink-0 ${dir === 'none' ? 'opacity-40' : ''}`} strokeWidth={2} aria-hidden />
            </button>
        </th>
    );
}

/**
 * Pengganti judul kolom di layar <768px (kartu): Terbaru (`-id`), Terlama (`id`), Nama (A–Z; tekan lagi Z–A).
 * `sort` = nilai URL apa adanya; kosong/kunci lain = tidak ada tombol aktif.
 */
export function SortChips({ sort, nameKey, onSort, className = '' }: { sort: string; nameKey: string; onSort: (sort: string) => void; className?: string }) {
    const nameDir = sort === nameKey ? 'asc' : sort === `-${nameKey}` ? 'desc' : null;
    const chips = [
        { label: 'Terbaru', value: '-id', active: sort === '-id' },
        { label: 'Terlama', value: 'id', active: sort === 'id' },
        { label: 'Nama', value: nextSort(sort, nameKey), active: nameDir !== null },
    ];

    return (
        <div role="group" aria-label="Urutkan" className={`grid grid-cols-3 gap-1 rounded-ctrl border border-line bg-surface p-1 md:hidden ${className}`}>
            {chips.map((c) => (
                <button
                    key={c.label}
                    type="button"
                    aria-pressed={c.active}
                    onClick={() => onSort(c.value)}
                    className={`inline-flex h-11 cursor-pointer items-center justify-center gap-1 rounded-ctrl text-caption font-medium transition duration-150 ease-out active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent ${
                        c.active ? 'bg-primary text-primary-fg' : 'text-ink-2 hover:bg-surface-2 hover:text-ink'
                    }`}
                >
                    {c.label}
                    {c.label === 'Nama' && nameDir && (
                        <>
                            {nameDir === 'asc' ? <ArrowUp className="size-4" strokeWidth={2} aria-hidden /> : <ArrowDown className="size-4" strokeWidth={2} aria-hidden />}
                            <span className="sr-only">{nameDir === 'asc' ? 'A–Z' : 'Z–A'}</span>
                        </>
                    )}
                </button>
            ))}
        </div>
    );
}
