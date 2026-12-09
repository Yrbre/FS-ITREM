import CategoryBadge from '@/Components/CategoryBadge';
import MasterIndex, { clip } from '@/Components/MasterIndex';
import type { Paginated } from '@/types';
import type { CategoryRow } from '@/types/models';

type Props = { rows: Paginated<CategoryRow>; filters: { q: string | null; sort?: string | null } };

export default function Index({ rows, filters }: Props) {
    return (
        <MasterIndex
            base="master.categories"
            title="Kategori"
            noun="kategori"
            rows={rows}
            filters={filters}
            columns={[
                { label: 'Kategori', sort: 'name', cell: (c) => <CategoryBadge category={c} /> },
                { label: 'Kode', sort: 'code', cell: (c) => <span translate="no" className="font-medium tabular-nums text-ink">{c.code}</span> },
                { label: 'Deskripsi', cell: (c) => clip(c.description) },
                { label: 'Jumlah Item', sort: 'items_count', cell: (c) => <span className="tabular-nums">{c.items_count}</span> },
            ]}
            deleteMessage={(c) =>
                c.items_count > 0 ? (
                    <p>
                        Kategori “{c.name}” dipakai <span className="font-medium tabular-nums text-ink">{c.items_count} item</span>. Item lama tetap
                        menampilkan kategori ini, tetapi kategori tidak bisa dipilih untuk item baru.
                    </p>
                ) : (
                    <p>Kategori “{c.name}” belum dipakai item mana pun dan akan dihapus.</p>
                )
            }
        />
    );
}
