import MasterIndex, { RowTitle, clip } from '@/Components/MasterIndex';
import type { Paginated } from '@/types';
import type { Vendor } from '@/types/models';

type Props = { rows: Paginated<Vendor>; filters: { q: string | null; sort?: string | null } };

export default function Index({ rows, filters }: Props) {
    return (
        <MasterIndex
            base="master.vendors"
            title="Vendor"
            noun="vendor"
            rows={rows}
            filters={filters}
            columns={[
                { label: 'Vendor', sort: 'name', cell: (v) => <RowTitle name={v.name} /> },
                { label: 'Catatan', cell: (v) => clip(v.notes) },
            ]}
        />
    );
}
