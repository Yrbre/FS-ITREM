import type { Config } from 'ziggy-js';

// Harus sama dengan PHP Enum (ERD §5.1).
export type ItemStatus = 'active' | 'due_soon' | 'in_progress' | 'overdue' | 'stopped';
export type ReminderStatus = 'queued' | 'sent' | 'failed' | 'cancelled';
export type ReminderType = 'scheduled' | 'overdue' | 'manual' | 'test';
export type UserRole = 'admin' | 'staff' | 'manager';

export type Color = 'success' | 'warning' | 'info' | 'danger' | 'neutral';
export type EnumOption<V extends string = string> = { value: V; label: string; color?: Color };

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: UserRole;
}

export interface SharedProps {
    auth: { user: AuthUser | null };
    can: { admin: boolean; manage_items: boolean };
    flash: { success: string | null; warning: string | null; error: string | null };
    queue_stats: { queued: number; failed: number };
    /** null (tamu) atau `connected: null` = belum pernah dicek. */
    whatsapp_health: { connected: boolean | null; state: string | null; since: string | null } | null;
    enums: {
        item_status: EnumOption<ItemStatus>[];
        reminder_status: EnumOption<ReminderStatus>[];
        reminder_type: EnumOption<ReminderType>[];
        user_role: EnumOption<UserRole>[];
    };
    ziggy: Config & { location: string };
}

export interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    current_page: number;
    last_page: number;
    total: number;
}

export type PageProps<T extends object = {}> = SharedProps & T;

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
    }
}
