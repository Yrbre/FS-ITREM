import { router, useForm } from '@inertiajs/react';
import { ChevronRight, Download, Eye, FileImage, FileText, Paperclip, Trash2, Undo2, Upload, X } from 'lucide-react';
import { useState } from 'react';
import type { ChangeEvent, FormEvent } from 'react';
import Button, { buttonClass } from '@/Components/Button';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import Field from '@/Components/Field';
import Modal from '@/Components/Modal';
import { formatDateTime, formatPeriod, formatSize } from '@/lib/format';
import type { Attachment, PaymentAttachments, PaymentRow } from '@/types/models';

const MAX_BYTES = 5 * 1024 * 1024;
const ACCEPT = '.pdf,.jpg,.jpeg';

/** Pesan error `files` dan `files.N` dari server, digabung untuk satu Field. */
const fileErrors = (errors: Record<string, string | undefined>, files: File[]) =>
    Object.entries(errors)
        .filter(([k]) => k === 'files' || k.startsWith('files.'))
        .map(([k, msg]) => {
            const name = files[Number(k.split('.')[1])]?.name;
            return k !== 'files' && name ? `${name}: ${msg}` : msg;
        });

type FilePickerProps = {
    label: string;
    files: File[];
    onChange: (files: File[]) => void;
    errors: Record<string, string | undefined>;
    /** Persen upload dari `form.progress`. */
    progress?: number;
    className?: string;
};

/** Pilih beberapa PDF/JPG. Cek ukuran & ekstensi di browser hanya bantuan; validasi utama di server. */
export function FilePicker({ label, files, onChange, errors, progress, className }: FilePickerProps) {
    const [rejected, setRejected] = useState<string[]>([]);

    const pick = (e: ChangeEvent<HTMLInputElement>) => {
        const picked = Array.from(e.target.files ?? []);
        const bad: string[] = [];
        const ok = picked.filter((f) => {
            if (!/\.(pdf|jpe?g)$/i.test(f.name)) bad.push(`${f.name} ditolak: hanya PDF atau JPG.`);
            else if (f.size > MAX_BYTES) bad.push(`${f.name} ditolak: lebih dari 5 MB.`);
            else return true;
            return false;
        });
        setRejected(bad);
        onChange([...files, ...ok]);
        e.target.value = ''; // agar file yang sama bisa dipilih lagi setelah dihapus dari daftar
    };

    const messages = [...rejected, ...fileErrors(errors, files)];

    return (
        <Field label={label} hint="PDF atau JPG, maks 5 MB per file, boleh lebih dari satu." error={messages.join(' ') || undefined} className={className}>
            {(c) => (
                <div className="flex flex-col gap-2">
                    <input
                        {...c}
                        type="file"
                        name="files[]"
                        multiple
                        accept={ACCEPT}
                        onChange={pick}
                        className="w-full cursor-pointer rounded-ctrl border border-dashed border-line bg-surface-2 p-2 text-caption text-muted transition duration-150 ease-out file:mr-3 file:h-9 file:cursor-pointer file:rounded-[10px] file:border-0 file:bg-surface file:px-4 file:text-caption file:font-medium file:text-ink hover:border-ink/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent aria-[invalid=true]:border-danger-fg"
                    />
                    {files.length > 0 && (
                        <ul className="flex flex-col divide-y divide-line rounded-ctrl border border-line">
                            {files.map((f, i) => (
                                <li key={`${f.name}-${f.size}-${i}`} className="flex items-center gap-3 py-1 pl-3 pr-1 text-caption">
                                    <FileIcon mime={f.type} />
                                    <span className="min-w-0 flex-1 truncate text-ink" title={f.name}>
                                        {f.name}
                                    </span>
                                    <span className="shrink-0 tabular-nums text-muted">{formatSize(f.size)}</span>
                                    <Button
                                        variant="icon"
                                        icon={X}
                                        className="size-10"
                                        aria-label={`Batalkan ${f.name}`}
                                        onClick={() => onChange(files.filter((_, j) => j !== i))}
                                    />
                                </li>
                            ))}
                        </ul>
                    )}
                    {progress !== undefined && (
                        <progress value={progress} max={100} aria-label="Progres upload" className="h-1.5 w-full overflow-hidden rounded-full accent-ink">
                            {progress}%
                        </progress>
                    )}
                </div>
            )}
        </Field>
    );
}

function FileIcon({ mime }: { mime: string }) {
    const Icon = mime.startsWith('image/') ? FileImage : FileText;
    return <Icon className="size-5 shrink-0 text-muted" strokeWidth={1.75} aria-hidden />;
}

/** Tombol klip + jumlah bukti bayar; membuka `AttachmentsPanel`. */
export function ClipButton({ count, invoice, onClick, compact = false }: { count: number; invoice: string; onClick: () => void; compact?: boolean }) {
    return (
        <button
            type="button"
            onClick={onClick}
            aria-label={`Bukti bayar ${invoice}: ${count} file`}
            className={buttonClass(compact ? 'compact' : 'ghost', `${compact ? 'gap-1' : 'h-10 gap-1.5 px-2.5'} tabular-nums ${count ? 'text-ink' : 'text-muted'}`)}
        >
            <Paperclip className={compact ? 'size-4' : 'size-[18px]'} strokeWidth={1.75} aria-hidden />
            {count}
        </button>
    );
}

type Props = {
    /** Pembayaran yang dibuka; `null` = panel tertutup. Ambil dari props halaman agar ikut segar setelah reload. */
    payment: (PaymentRow & PaymentAttachments) | null;
    onClose: () => void;
};

const visit = { preserveScroll: true, preserveState: true };

/** Modal bukti bayar satu pembayaran: lihat/unduh/hapus, tambah file, dan backup yang bisa dipulihkan. */
export default function AttachmentsPanel({ payment, onClose }: Props) {
    const form = useForm<{ files: File[] }>({ files: [] });
    const [deleting, setDeleting] = useState<Attachment | null>(null);
    const [busy, setBusy] = useState(false);

    const close = () => {
        if (form.processing) return;
        form.reset();
        form.clearErrors();
        onClose();
    };
    const upload = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        if (!payment) return;
        form.post(route('payments.attachments.store', payment.id), { ...visit, forceFormData: true, onSuccess: () => form.reset() });
    };
    const destroy = () =>
        deleting &&
        router.delete(route('attachments.destroy', deleting.id), {
            ...visit,
            onStart: () => setBusy(true),
            onFinish: () => {
                setBusy(false);
                setDeleting(null);
            },
        });
    const restore = (id: number) =>
        router.post(route('attachments.restore', id), {}, { ...visit, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <>
            <Modal open={payment !== null} onClose={close} title="Bukti bayar" className="max-w-2xl">
                {payment && (
                    <div className="flex flex-col gap-5">
                        <p className="-mt-3 text-caption text-muted">
                            {formatPeriod(payment.period_month, payment.period_year)} · <span className="font-mono">{payment.invoice_no}</span>
                        </p>

                        {payment.attachments.length === 0 ? (
                            <EmptyState icon={Paperclip} title="Belum ada bukti bayar" description="Tambahkan PDF atau JPG di bawah." />
                        ) : (
                            <ul className="flex flex-col divide-y divide-line">
                                {payment.attachments.map((a) => (
                                    <li key={a.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:gap-3">
                                        <div className="flex min-w-0 flex-1 items-start gap-3">
                                            <span className="mt-0.5">
                                                <FileIcon mime={a.mime} />
                                            </span>
                                            <div className="min-w-0">
                                                <p className="truncate text-body text-ink" title={a.original_name}>
                                                    {a.original_name}
                                                </p>
                                                <p className="text-caption tabular-nums text-muted">
                                                    {formatSize(a.size)} · {formatDateTime(a.created_at)}
                                                    {a.uploaded_by && ` · ${a.uploaded_by}`}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex shrink-0 gap-1 pl-8 sm:pl-0">
                                            <a
                                                href={route('attachments.show', a.id)}
                                                target="_blank"
                                                rel="noopener"
                                                className={buttonClass('ghost', 'h-10 px-2.5')}
                                                aria-label={`Lihat ${a.original_name}`}
                                            >
                                                <Eye className="size-[18px]" strokeWidth={1.75} aria-hidden />
                                                Lihat
                                            </a>
                                            <a
                                                href={route('attachments.download', a.id)}
                                                download
                                                className={buttonClass('ghost', 'h-10 px-2.5')}
                                                aria-label={`Unduh ${a.original_name}`}
                                            >
                                                <Download className="size-[18px]" strokeWidth={1.75} aria-hidden />
                                                Unduh
                                            </a>
                                            <Button
                                                variant="icon"
                                                icon={Trash2}
                                                className="size-10"
                                                aria-label={`Hapus ${a.original_name}`}
                                                onClick={() => setDeleting(a)}
                                            />
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}

                        <form onSubmit={upload} className="flex flex-col gap-3 border-t border-line pt-5">
                            <FilePicker
                                label="Tambah bukti"
                                files={form.data.files}
                                onChange={(f) => form.setData('files', f)}
                                errors={form.errors}
                                progress={form.progress?.percentage}
                            />
                            <Button type="submit" variant="secondary" icon={Upload} disabled={form.processing || form.data.files.length === 0} className="self-end">
                                {form.processing ? 'Mengunggah…' : 'Unggah'}
                            </Button>
                        </form>

                        {payment.trashed_attachments.length > 0 && (
                            <details className="group rounded-ctrl border border-line">
                                <summary className="flex h-11 cursor-pointer list-none items-center gap-2 rounded-ctrl px-3 text-caption text-ink-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent [&::-webkit-details-marker]:hidden">
                                    <ChevronRight className="size-4 transition-transform duration-150 ease-out group-open:rotate-90 motion-reduce:transition-none" strokeWidth={1.75} aria-hidden />
                                    Backup (dihapus)
                                    <span className="tabular-nums text-muted">{payment.trashed_attachments.length}</span>
                                </summary>
                                <ul className="flex flex-col divide-y divide-line border-t border-line px-3">
                                    {payment.trashed_attachments.map((t) => (
                                        <li key={t.id} className="flex items-center gap-3 py-2">
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-body text-ink-2" title={t.original_name}>
                                                    {t.original_name}
                                                </p>
                                                <p className="text-caption tabular-nums text-muted">
                                                    Dihapus {formatDateTime(t.deleted_at)} · dihapus permanen {formatDateTime(t.purge_at)}
                                                </p>
                                            </div>
                                            <Button
                                                variant="ghost"
                                                icon={Undo2}
                                                className="h-10 px-2.5"
                                                disabled={busy}
                                                aria-label={`Pulihkan ${t.original_name}`}
                                                onClick={() => restore(t.id)}
                                            >
                                                Pulihkan
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        )}
                    </div>
                )}
            </Modal>

            {/* Sibling, bukan anak Modal: event cancel/klik dialog konfirmasi tidak ikut menutup panel. */}
            <ConfirmDialog
                open={deleting !== null}
                onClose={() => !busy && setDeleting(null)}
                onConfirm={destroy}
                title="Hapus bukti bayar?"
                message={
                    deleting && (
                        <>
                            <span className="break-words font-medium text-ink">{deleting.original_name}</span> — File dipindah ke backup dan dihapus permanen setelah 30
                            hari.
                        </>
                    )
                }
                confirmLabel="Hapus"
                danger
                processing={busy}
            />
        </>
    );
}
