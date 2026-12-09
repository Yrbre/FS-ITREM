import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import type { ResolvedComponent } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import AppLayout from '@/Layouts/AppLayout';
import GuestLayout from '@/Layouts/GuestLayout';
import MasterLayout from '@/Layouts/MasterLayout';
import SettingsLayout from '@/Layouts/SettingsLayout';

type PageModule = { default: ResolvedComponent };

createInertiaApp({
    title: (title) => (title ? `${title} · ITREM` : 'ITREM'),
    resolve: (name) => resolvePageComponent<PageModule>(`./Pages/${name}.tsx`, import.meta.glob<PageModule>('./Pages/**/*.tsx')).then((m) => m.default),
    // Layout default, persisten antar halaman sehingga sidebar tidak berkedip.
    layout: (name) =>
        name.startsWith('Auth/')
            ? GuestLayout
            : name.startsWith('Settings/')
              ? [AppLayout, SettingsLayout]
              : name.startsWith('Master/')
                ? [AppLayout, MasterLayout]
                : AppLayout,
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: '#41B34A' },
});
