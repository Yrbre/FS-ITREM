import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { BellOff, ChevronLeft, CreditCard, Loader, Pencil, Play, Receipt, Send, Trash, Undo2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import AttachmentsPanel, { ClipButton } from '@/Components/AttachmentsPanel';
import Badge from '@/Components/Badge';
import Button from '@/Components/Button';
import Card from '@/Components/Card';
import CategoryBadge from '@/Components/CategoryBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import Field from '@/Components/Field';
import Modal from '@/Components/Modal';
import StatusBadge from '@/Components/StatusBadge';
import Textarea from '@/Components/Textarea';
import { formatDate, formatDateTime, formatPeriod } from '@/lib/format';
import type { Color } from '@/types';
import type { ItemDetail, PaymentAttachments, PaymentRow, ReminderLogRow, ScheduleRow, ScheduleState } from '@/types/models';

type Props = {
    item: ItemDetail;
    schedules: ScheduleRow[];
    payments: (PaymentRow & PaymentAttachments)[];
    logs: ReminderLogRow[];
    overdue_interval?: number;
};

const STATE_COLOR: Record<ScheduleState, Color> = { menunggu: 'neutral', terkirim: 'success', gagal: 'danger', dilewati: 'neutral' };

type Action = 'progress' | 'cancel-progress' | 'reactivate' | 'delete';

function StopModal({ item, open, onClose }: { item: ItemDetail; open: boolean; onClose: () => void }) {
    const form = useForm({ stop_reason: '' });
    const close = () => {
        if (form.processing) return;
        form.reset();
        form.clearErrors();
        onClose();
    };
    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        form.post(route('items.stop', item.id), { preserveScroll: true, onSuccess: close });
    };

    return (
        <Modal
            open={open}
            onClose={close}
            title="Stop reminder?"
            footer={
                <>
                    <Button variant="secondary" onClick={close} disabled={form.processing}>
                        Batal
                    </Button>
                    <Button type="submit" form="stop-form" variant="danger" disabled={form.processing}>
                        {form.processing ? 'Memproses…' : 'Stop reminder'}
                    </Button>
                </>
            }
        >
            <form id="stop-form" onSubmit={submit} className="flex flex-col gap-4">
                <p className="text-body text-ink-2">Reminder “{item.name}” tidak dikirim lagi sampai diaktifkan kembali.</p>
                <Field label="Alasan" error={form.errors.stop_reason}>
                    {(c) => (
                        <Textarea
                            {...c}
                            name="stop_reason"
                            required
                            maxLength={255}
                            rows={3}
                            placeholder="mis. Layanan tidak dipakai lagi…"
                            value={form.data.stop_reason}
                            onChange={(e) => form.setData('stop_reason', e.target.value)}
                        />
                    )}
                </Field>
            </form>
        </Modal>
    );
}

export default function Show({ item, schedules, payments, logs, overdue_interval }: Props) {
    const { can, enums } = usePage().props;
    const [action, setAction] = useState<Action | null>(null);
    const [stopOpen, setStopOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [attachmentsFor, setAttachmentsFor] = useState<number | null>(null);

    const stopped = item.status === 'stopped';
    const inProgress = item.status === 'in_progress';
    const typeLabel = (t: ReminderLogRow['type']) => enums.reminder_type.find((o) => o.value === t)?.label ?? t;

    const opts = {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => {
            setProcessing(false);
            setAction(null);
        },
    };
    const actions: Record<Action, { title: string; message: string; label: string; danger?: boolean; run: () => void }> = {
        progress: {
            title: 'Tandai In Progress?',
            message: 'Perpanjangan ditandai sedang diproses. Reminder tetap dikirim sampai item dibayar atau di-stop.',
            label: 'Tandai In Progress',
            run: () => router.post(route('items.in-progress', item.id), {}, opts),
        },
        'cancel-progress': {
            title: 'Batalkan In Progress?',
            message: 'Status item dihitung ulang dari tanggal expired dan jadwalnya.',
            label: 'Batalkan In Progress',
            run: () => router.delete(route('items.cancel-progress', item.id), opts),
        },
        reactivate: {
            title: 'Aktifkan kembali reminder?',
            message: 'Reminder dikirim lagi sesuai jadwal dan status item dihitung ulang.',
            label: 'Aktifkan kembali',
            run: () => router.post(route('items.reactivate', item.id), {}, opts),
        },
        delete: {
            title: 'Hapus item?',
            message: `“${item.name}” akan dihapus dan reminder-nya tidak dikirim lagi.`,
            label: 'Hapus',
            danger: true,
            run: () => router.delete(route('items.destroy', item.id), opts),
        },
    };
    const current = action && actions[action];

    const info: [string, string | null | undefined][] = [
        ['Vendor', item.vendor?.name],
        ['PIC', item.pic.name],
        ['Departemen', item.department?.name],
        ['Tanggal mulai', item.start_date && formatDate(item.start_date)],
        ['Tanggal expired', formatDate(item.expiry_date)],
    ];

    return (
        <>
            <Head title={item.name} />

            <Link
                href={route('items.index')}
                className="-ml-1 mb-3 inline-flex h-11 items-center gap-1 rounded-ctrl px-1 text-caption text-muted transition-colors duration-150 ease-out hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
            >
                <ChevronLeft className="size-4" strokeWidth={1.75} aria-hidden />
                Items
            </Link>

            <header className="mb-5 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div className="min-w-0">
                    <div className="mb-2 flex flex-wrap gap-1.5">
                        <CategoryBadge category={item.category} />
                        <StatusBadge value={item.status} />
                    </div>
                    <h1 className="break-words text-balance text-display text-ink">{item.name}</h1>
                </div>
                <div className="flex flex-wrap gap-2">
                    {item.can.update &&
                        (stopped ? (
                            <Button icon={Play} onClick={() => setAction('reactivate')}>
                                Aktifkan kembali
                            </Button>
                        ) : (
                            <>
                                {can.manage_items && (
                                    <Button href={route('payments.create', item.id)} icon={CreditCard}>
                                        Bayar & Perpanjang
                                    </Button>
                                )}
                                <Button
                                    variant="secondary"
                                    icon={inProgress ? Undo2 : Loader}
                                    onClick={() => setAction(inProgress ? 'cancel-progress' : 'progress')}
                                >
                                    {inProgress ? 'Batalkan In Progress' : 'Tandai In Progress'}
                                </Button>
                                <Button variant="danger" icon={BellOff} onClick={() => setStopOpen(true)}>
                                    Stop reminder
                                </Button>
                            </>
                        ))}
                    {item.can.update && (
                        <Button href={route('items.edit', item.id)} variant="secondary" icon={Pencil}>
                            Edit
                        </Button>
                    )}
                    {item.can.delete && (
                        <Button variant="ghost" icon={Trash} onClick={() => setAction('delete')}>
                            Hapus
                        </Button>
                    )}
                </div>
            </header>

            {stopped && (
                <div className="mb-5 flex flex-col gap-3 rounded-card bg-neutral-bg p-4 text-body text-neutral-fg sm:flex-row sm:items-center">
                    <div className="flex min-w-0 flex-1 items-start gap-3">
                        <BellOff className="mt-0.5 size-5 shrink-0" strokeWidth={1.75} aria-hidden />
                        <p className="min-w-0 break-words">
                            <span className="font-medium">Reminder di-stop</span>
                            {item.stopped_at && ` sejak ${formatDateTime(item.stopped_at)}`}
                            {item.stop_reason && ` — ${item.stop_reason}`}
                        </p>
                    </div>
                    {item.can.update && (
                        <Button icon={Play} onClick={() => setAction('reactivate')} className="shrink-0 self-start sm:self-auto">
                            Aktifkan kembali
                        </Button>
                    )}
                </div>
            )}

            <div className="grid grid-cols-1 gap-5 lg:grid-cols-[3fr_2fr]">
                <Card title="Info item">
                    <dl className="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
                        {info.map(([label, value]) => (
                            <div key={label} className="min-w-0">
                                <dt className="text-caption text-muted">{label}</dt>
                                <dd className="mt-0.5 break-words text-body text-ink">{value || <span className="text-muted">–</span>}</dd>
                            </div>
                        ))}
                        {item.notes && (
                            <div className="min-w-0 sm:col-span-2">
                                <dt className="text-caption text-muted">Catatan</dt>
                                <dd className="mt-0.5 whitespace-pre-line break-words text-body text-ink">{item.notes}</dd>
                            </div>
                        )}
                    </dl>
                </Card>

                <Card title="Jadwal reminder" subtitle={`Periode expired ${formatDate(item.expiry_date)}`}>
                    {schedules.length === 0 ? (
                        <EmptyState title="Belum ada jadwal" />
                    ) : (
                        <ul className="divide-y divide-line">
                            {schedules.map((s) => (
                                <li key={s.days_before} className="flex items-center gap-3 py-3 text-body">
                                    <span className="w-14 shrink-0 font-medium tabular-nums text-ink">H-{s.days_before}</span>
                                    <span className="min-w-0 flex-1 tabular-nums text-ink-2">{formatDate(s.send_date)}</span>
                                    <Badge color={STATE_COLOR[s.state]}>{s.state}</Badge>
                                </li>
                            ))}
                        </ul>
                    )}
                    {overdue_interval !== undefined && (
                        <p className="mt-3 border-t border-line pt-3 text-caption tabular-nums text-danger-fg">
                            Overdue: mulai {formatDate(item.expiry_date)}, tiap {overdue_interval} hari
                        </p>
                    )}
                </Card>

                <Card title="Riwayat pembayaran" subtitle={`${payments.length} pembayaran`} className="lg:col-span-2">
                    {payments.length === 0 ? (
                        <EmptyState icon={Receipt} title="Belum ada pembayaran" />
                    ) : (
                        <div className="-mx-5 overflow-x-auto px-5">
                            <table className="w-full min-w-[600px]">
                                <thead>
                                    <tr className="border-b border-line">
                                        {['Periode', 'No. Invoice', 'Tgl bayar', 'Expired baru', 'Bukti'].map((h) => (
                                            <th key={h} scope="col" className="px-3 py-3 text-left text-caption font-normal text-muted">
                                                {h}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line text-body text-ink-2">
                                    {payments.map((p) => (
                                        <tr key={p.id}>
                                            <td className="px-3 py-3 text-ink">{formatPeriod(p.period_month, p.period_year, true)}</td>
                                            <td className="px-3 py-3 font-mono">{p.invoice_no}</td>
                                            <td className="px-3 py-3 tabular-nums">{formatDate(p.paid_at)}</td>
                                            <td className="px-3 py-3 tabular-nums">{formatDate(p.new_expiry_date)}</td>
                                            <td className="px-3 py-1">
                                                <ClipButton count={p.attachments_count} invoice={p.invoice_no} onClick={() => setAttachmentsFor(p.id)} />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>

                <Card title="Log reminder" subtitle="20 terakhir" className="lg:col-span-2">
                    {logs.length === 0 ? (
                        <EmptyState icon={Send} title="Belum ada log reminder" />
                    ) : (
                        <ul className="divide-y divide-line">
                            {logs.map((l) => (
                                <li key={l.id} className="flex items-start gap-3 py-3">
                                    <span className="w-24 shrink-0 pt-0.5">
                                        <StatusBadge kind="reminder_status" value={l.status} />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="text-body text-ink">{typeLabel(l.type)}</p>
                                        <p className="text-caption text-muted tabular-nums">
                                            Jadwal {formatDate(l.scheduled_for)}
                                            {l.sent_at && ` · terkirim ${formatDateTime(l.sent_at)}`} · percobaan {l.attempts}
                                        </p>
                                        {l.error && <p className="break-words text-caption text-danger-fg">{l.error}</p>}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>

            <ConfirmDialog
                open={current !== null}
                onClose={() => !processing && setAction(null)}
                onConfirm={() => current?.run()}
                title={current?.title ?? ''}
                message={current?.message}
                confirmLabel={current?.label}
                danger={current?.danger}
                processing={processing}
            />
            <AttachmentsPanel payment={payments.find((p) => p.id === attachmentsFor) ?? null} onClose={() => setAttachmentsFor(null)} />
            {item.can.update && <StopModal item={item} open={stopOpen} onClose={() => setStopOpen(false)} />}
        </>
    );
}
