import { Inbox } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

export type EmptyStateProps = {
    title: string;
    description?: ReactNode;
    icon?: LucideIcon;
    action?: ReactNode;
};

export default function EmptyState({ title, description, icon: Icon = Inbox, action }: EmptyStateProps) {
    return (
        <div className="flex flex-col items-start gap-3 rounded-card border border-dashed border-line px-6 py-10 sm:items-center sm:text-center">
            <span className="grid size-12 place-items-center rounded-ctrl bg-surface-2 text-muted">
                <Icon className="size-6" strokeWidth={1.5} aria-hidden />
            </span>
            <div>
                <p className="text-h3 font-medium text-ink">{title}</p>
                {description && <p className="mt-1 max-w-[52ch] text-caption text-muted">{description}</p>}
            </div>
            {action}
        </div>
    );
}
