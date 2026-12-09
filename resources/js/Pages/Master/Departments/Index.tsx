import MasterIndex, { RowTitle } from '@/Components/MasterIndex';
import type { Paginated } from '@/types';
import type { Department } from '@/types/models';

type Props = { rows: Paginated<Department>; filters: { q: string | null; sort?: string | null } };

export default function Index({ rows, filters }: Props) {
    return (
        <MasterIndex
            base="master.departments"
            title="Departemen"
            noun="departemen"
            rows={rows}
            filters={filters}
            columns={[
                { label: 'Departemen', sort: 'name', cell: (d) => <RowTitle name={d.name} /> },
                { label: 'Kode', sort: 'code', cell: (d) => <span translate="no" className="font-medium tabular-nums text-ink">{d.code}</span> },
            ]}
        />
    );
}
