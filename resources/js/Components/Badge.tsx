import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import type { Color } from '@/types';

export const colorClass: Record<Color, string> = {
    success: 'bg-success-bg text-success-fg',
    warning: 'bg-warning-bg text-warning-fg',
    info: 'bg-info-bg text-info-fg',
    danger: 'bg-danger-bg text-danger-fg',
    neutral: 'bg-neutral-bg text-neutral-fg',
};

export type BadgeProps = {
    color?: Color;
    icon?: LucideIcon;
    children: ReactNode;
};

export default function Badge({ color = 'neutral', icon: Icon, children }: BadgeProps) {
    return (
        <span className={`inline-flex items-center gap-1 whitespace-nowrap rounded-md px-2 py-0.5 text-badge font-medium ${colorClass[color]}`}>
            {Icon && <Icon className="size-3.5" strokeWidth={1.75} aria-hidden />}
            {children}
        </span>
    );
}
