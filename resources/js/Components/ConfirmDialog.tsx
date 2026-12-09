import type { ReactNode } from 'react';
import Button from '@/Components/Button';
import Modal from '@/Components/Modal';

export type ConfirmDialogProps = {
    open: boolean;
    onClose: () => void;
    onConfirm: () => void;
    title: string;
    message: ReactNode;
    confirmLabel?: string;
    /** Tombol konfirmasi merah untuk aksi yang menghapus/menghentikan. */
    danger?: boolean;
    processing?: boolean;
};

export default function ConfirmDialog({
    open,
    onClose,
    onConfirm,
    title,
    message,
    confirmLabel = 'Lanjutkan',
    danger = false,
    processing = false,
}: ConfirmDialogProps) {
    return (
        <Modal
            open={open}
            onClose={onClose}
            title={title}
            footer={
                <>
                    <Button variant="secondary" onClick={onClose} disabled={processing}>
                        Batal
                    </Button>
                    <Button variant={danger ? 'danger' : 'primary'} onClick={onConfirm} disabled={processing}>
                        {processing ? 'Memproses…' : confirmLabel}
                    </Button>
                </>
            }
        >
            <div className="text-body text-ink-2">{message}</div>
        </Modal>
    );
}
