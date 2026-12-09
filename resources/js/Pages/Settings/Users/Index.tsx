import { usePage } from '@inertiajs/react';
import MasterIndex, { RowTitle, clip, orDash } from '@/Components/MasterIndex';
import StatusBadge from '@/Components/StatusBadge';
import type { Paginated } from '@/types';
import type { UserRow } from '@/types/models';

type Props = { rows: Paginated<UserRow>; filters: { q: string | null; sort?: string | null } };

export default function Index({ rows, filters }: Props) {
    const me = usePage().props.auth.user?.id;

    return (
        <MasterIndex
            base="settings.users"
            title="User"
            noun="user"
            rows={rows}
            filters={filters}
            // User dibuat otomatis saat login pertama lewat Bausec.
            creatable={false}
            columns={[
                { label: 'Nama', sort: 'name', cell: (u) => <RowTitle name={u.name} /> },
                { label: 'Email', sort: 'email', cell: (u) => <span className="break-all">{clip(u.email)}</span> },
                { label: 'Role', sort: 'role', cell: (u) => <StatusBadge kind="user_role" value={u.role} /> },
                { label: 'Departemen', sort: 'department', cell: (u) => orDash(u.department?.name) },
                { label: 'Telepon', cell: (u) => <span className="whitespace-nowrap tabular-nums">{orDash(u.phone)}</span> },
            ]}
            // Admin tidak bisa menghapus dirinya sendiri (aturan juga dijaga di server).
            canDelete={(u) => u.id !== me}
            deleteMessage={(u) => <p>User “{u.name}” tidak bisa login lagi. Namanya tetap tampil di item & pembayaran lama.</p>}
        />
    );
}
