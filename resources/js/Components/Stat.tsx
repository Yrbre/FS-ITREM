import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

export type StatProps = {
    label: ReactNode;
    value: ReactNode;
    icon?: LucideIcon;
    /** Angka diberi warna `danger-fg` (mis. Overdue > 0). */
    danger?: boolean;
};

export default function Stat({ label, value, icon: Icon, danger = false }: StatProps) {
    return (
        <div className="min-w-0">
            <div className="flex items-center gap-2">
                {Icon && <Icon className="size-3.5 shrink-0 text-muted" strokeWidth={1.75} aria-hidden />}
                <span className={`text-kpi tabular-nums ${danger ? 'text-danger-fg' : 'text-ink'}`}>{value}</span>
            </div>
            <p className="text-caption text-muted">{label}</p>
        </div>
    );
}
