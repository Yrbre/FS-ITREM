import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

const TABS = [
    { label: 'Umum', route: 'settings.general.edit', match: 'settings.general.*' },
    { label: 'User', route: 'settings.users.index', match: 'settings.users.*' },
];

const tabClass =
    'inline-flex h-11 shrink-0 items-center whitespace-nowrap rounded-ctrl border px-4 text-body transition-colors duration-150 ease-out focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent';

/** Dipasang di dalam AppLayout untuk semua page `Settings/*` (lihat app.tsx), jadi tab tidak berkedip saat pindah. */
export default function SettingsLayout({ children }: { children: ReactNode }) {
    return (
        <>
            <h1 className="text-display text-ink">Settings</h1>
            <nav aria-label="Bagian settings" className="-mx-1 mt-4 flex gap-2 overflow-x-auto px-1 pb-1">
                {TABS.map((tab) =>
                    route().has(tab.route) ? (
                        <Link
                            key={tab.route}
                            href={route(tab.route)}
                            aria-current={route().current(tab.match) ? 'page' : undefined}
                            className={`${tabClass} border-transparent text-muted hover:bg-surface-2 hover:text-ink aria-[current=page]:border-line aria-[current=page]:bg-surface-2 aria-[current=page]:text-ink`}
                        >
                            {tab.label}
                        </Link>
                    ) : (
                        <span key={tab.route} role="link" aria-disabled="true" className={`${tabClass} cursor-not-allowed border-transparent text-muted opacity-50`}>
                            {tab.label}
                        </span>
                    ),
                )}
            </nav>
            <div className="mt-6">{children}</div>
        </>
    );
}
