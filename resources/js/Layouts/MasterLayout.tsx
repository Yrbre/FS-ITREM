import type { ReactNode } from 'react';

/** Submenu Master Data; dipakai juga oleh sidebar di AppLayout. */
export const MASTER_LINKS = [
    { label: 'Kategori', route: 'master.categories.index', match: 'master.categories.*' },
    { label: 'Vendor', route: 'master.vendors.index', match: 'master.vendors.*' },
    { label: 'Departemen', route: 'master.departments.index', match: 'master.departments.*' },
];

/** Dipasang di dalam AppLayout untuk semua page `Master/*` (lihat app.tsx): judul saja, tanpa tab. */
export default function MasterLayout({ children }: { children: ReactNode }) {
    const current = MASTER_LINKS.find((l) => route().current(l.match));
    return (
        <>
            <h1 className="text-display text-ink">
                Master Data{current && <span className="text-muted"> · {current.label}</span>}
            </h1>
            <div className="mt-6">{children}</div>
        </>
    );
}
