import { X } from 'lucide-react';
import { useEffect, useId, useRef } from 'react';
import type { ReactNode } from 'react';
import Button from '@/Components/Button';

export type ModalProps = {
    open: boolean;
    onClose: () => void;
    title: string;
    children: ReactNode;
    footer?: ReactNode;
    className?: string;
};

/** `<dialog>` bawaan: fokus terkunci di dalam, Esc menutup, fokus kembali ke pemicu. */
export default function Modal({ open, onClose, title, children, footer, className = 'max-w-lg' }: ModalProps) {
    const ref = useRef<HTMLDialogElement>(null);
    const titleId = useId();

    useEffect(() => {
        const dialog = ref.current;
        if (!dialog) return;
        if (open && !dialog.open) dialog.showModal();
        if (!open && dialog.open) dialog.close();
    }, [open]);

    return (
        <dialog
            ref={ref}
            aria-labelledby={titleId}
            onCancel={(e) => {
                e.preventDefault();
                onClose();
            }}
            onClick={(e) => e.target === e.currentTarget && onClose()}
            className={`m-auto w-[calc(100%-2rem)] overscroll-contain rounded-[22px] bg-surface p-0 text-ink-2 shadow-[0_8px_24px_rgb(0_0_0/0.06)] backdrop:bg-ink/20 backdrop:backdrop-blur-sm ${className}`}
        >
            {/* Padding di div dalam agar klik pada area dialog tidak terbaca sebagai klik backdrop. */}
            <div className="p-6">
                <header className="mb-4 flex items-start justify-between gap-3">
                    <h2 id={titleId} className="text-h2 font-medium text-ink">
                        {title}
                    </h2>
                    <Button variant="icon" icon={X} aria-label="Tutup" onClick={onClose} className="-mr-2 -mt-2" />
                </header>
                {children}
                {footer && <footer className="mt-6 flex flex-wrap justify-end gap-2">{footer}</footer>}
            </div>
        </dialog>
    );
}
