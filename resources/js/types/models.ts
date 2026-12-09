import type { Color, ItemStatus, ReminderStatus, ReminderType, UserRole } from '@/types';

// Tipe model yang dikirim ke React; ditambah tiap milestone sesuai kontraknya.
export interface UserLite {
    id: number;
    name: string;
    role?: UserRole;
}

export interface CategoryStyle {
    icon: string;
    color: Color;
}

export interface Category {
    id: number;
    name: string;
    code: string;
    description: string | null;
    style: CategoryStyle;
}

/** Baris di Master/Categories/Index. */
export interface CategoryRow extends Category {
    items_count: number;
}

export interface Vendor {
    id: number;
    name: string;
    notes: string | null;
}

export interface Department {
    id: number;
    name: string;
    code: string;
}

/** Baris & data form Settings/Users (tanpa password). */
export interface UserRow {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    phone: string | null;
    department_id: number | null;
    department: { id: number; name: string } | null;
}

/** `user` di Profile/Edit; role hanya ditampilkan. */
export interface ProfileUser {
    name: string;
    email: string;
    phone: string | null;
    department_id: number | null;
    role: UserRole;
}

/** Pilihan select di form & filter item; `deleted` = master terhapus yang masih dipakai item ini. */
export interface Option {
    id: number;
    name: string;
    deleted?: boolean;
}

export interface ItemOptions {
    categories: Option[];
    vendors: Option[];
    departments: Option[];
    pics: Option[];
}

type Ref = { id: number; name: string };

/** Baris di Items/Index. */
export interface ItemRow {
    id: number;
    name: string;
    status: ItemStatus;
    expiry_date: string;
    category: Pick<Category, 'id' | 'name' | 'style'>;
    vendor: Ref | null;
    pic: Ref;
}

/** `item` di Items/Show & Items/Form (edit menambah `schedules`). */
export interface ItemDetail extends ItemRow {
    category_id: number;
    vendor_id: number | null;
    department_id: number | null;
    pic_id: number;
    start_date: string | null;
    notes: string | null;
    department: Ref | null;
    stopped_at: string | null;
    stop_reason: string | null;
    can: { update: boolean; delete: boolean };
}

export type ScheduleState = 'menunggu' | 'terkirim' | 'gagal' | 'dilewati';

export interface ScheduleRow {
    days_before: number;
    send_date: string;
    state: ScheduleState;
}

export interface PaymentRow {
    id: number;
    period_month: number;
    period_year: number;
    invoice_no: string;
    paid_at: string;
    new_expiry_date: string;
}

/** Bukti bayar aktif satu pembayaran; `uploaded_by` = nama pengunggah. */
export interface Attachment {
    id: number;
    original_name: string;
    mime: string;
    size: number;
    created_at: string;
    uploaded_by: string | null;
}

/** Bukti bayar di backup (soft delete); `purge_at` = kapan dihapus permanen. */
export interface TrashedAttachment {
    id: number;
    original_name: string;
    deleted_at: string;
    purge_at: string;
}

/** Tambahan baris pembayaran di Items/Show & Payments/Index (M11). */
export interface PaymentAttachments {
    attachments_count: number;
    attachments: Attachment[];
    trashed_attachments: TrashedAttachment[];
}

export interface ReminderLogRow {
    id: number;
    type: ReminderType;
    scheduled_for: string;
    status: ReminderStatus;
    attempts: number;
    error: string | null;
    sent_at: string | null;
}

/** Baris di Reminders/Index; `item` null bila item sudah dihapus permanen. */
export interface ReminderLogIndexRow extends ReminderLogRow {
    item: Ref | null;
}

/** `settings` di Settings/General; `check_time` "HH:MM". */
export interface GeneralSettings {
    check_time: string;
    overdue_interval_days: number;
    enabled: boolean;
}

/** `health` di Settings/General; `connected: null` = belum pernah dicek. */
export interface WhatsAppHealth {
    connected: boolean | null;
    state: string | null;
    message: string | null;
    since: string | null;
    checked_at: string | null;
}

/** Field pembayaran yang sama di form bayar & edit. */
export interface PaymentForm {
    period_month: number;
    period_year: number;
    invoice_no: string;
    paid_at: string;
    notes: string;
}

/** `defaults` di Payments/Create. */
export interface PaymentDefaults {
    period_month: number;
    period_year: number;
    paid_at: string;
}

/** Baris di Payments/Index. */
export interface PaymentIndexRow extends PaymentRow, PaymentAttachments {
    previous_expiry_date: string;
    notes?: string | null;
    item: Ref & { category: Pick<Category, 'name' | 'style'> };
    creator: { name: string };
}

export interface PaymentOptions {
    categories: Option[];
    vendors: Option[];
    years: number[];
}

/** Dashboard `kpi`. */
export interface DashboardKpi {
    total: number;
    due30: number;
    overdue: number;
}

/** Item ringkas di Dashboard (`upcoming`, `board`, `focus`). */
export interface ItemBrief {
    id: number;
    name: string;
    status: ItemStatus;
    expiry_date: string;
    category: Pick<Category, 'name' | 'style'>;
    vendor: { name: string } | null;
    pic: { name: string };
}

export interface BoardColumn {
    items: ItemBrief[];
    count: number;
}

/** `days_left` negatif = sudah lewat jatuh tempo. */
export type FocusItem = ItemBrief & { days_left: number; reminders_sent: number };

export interface CalendarDay {
    count: number;
    worst: Exclude<Color, 'neutral'>;
}

/** `days` dikirim `[]` oleh PHP bila bulan itu kosong. */
export interface CalendarData {
    month: string;
    prev: string;
    next: string;
    days: Record<string, CalendarDay> | [];
}

/** Kunci "Y-m-d"; `[]` bila bulan itu kosong. */
export type ItemsByDate = Record<string, { id: number; name: string; status: ItemStatus; category: Pick<Category, 'name' | 'style'> }[]> | [];
