import type { ReactNode } from 'react';

export type CardProps = {
    title?: ReactNode;
    subtitle?: ReactNode;
    action?: ReactNode;
    className?: string;
    children: ReactNode;
};

export default function Card({ title, subtitle, action, className = '', children }: CardProps) {
    return (
        <section className={`rounded-card border border-line bg-surface p-5 ${className}`}>
            {(title || action) && (
                <header className="mb-4 flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        {title && <h2 className="text-h2 font-medium text-ink">{title}</h2>}
                        {subtitle && <p className="text-caption text-muted">{subtitle}</p>}
                    </div>
                    {action}
                </header>
            )}
            {children}
        </section>
    );
}
