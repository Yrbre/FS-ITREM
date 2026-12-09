import { CircleAlert, CircleCheck, TriangleAlert, X } from 'lucide-react';
import { useEffect } from 'react';

export type ToastMessage = { tone: 'success' | 'warning' | 'error'; message: string };

export type ToastProps = {
    toast: ToastMessage | null;
    onDismiss: () => void;
    /** Hilang otomatis setelah n ms; error & peringatan tetap tampil sampai ditutup. */
    duration?: number;
};

export default function Toast({ toast, onDismiss, duration = 4000 }: ToastProps) {
    useEffect(() => {
        if (!toast || toast.tone !== 'success') return;
        const t = window.setTimeout(onDismiss, duration);
        return () => window.clearTimeout(t);
    }, [toast, onDismiss, duration]);

    const { Icon, color } = {
        success: { Icon: CircleCheck, color: 'text-success-fg' },
        warning: { Icon: TriangleAlert, color: 'text-warning-fg' },
        error: { Icon: CircleAlert, color: 'text-danger-fg' },
    }[toast?.tone ?? 'success'];

    // Live region selalu ada agar pembaca layar mengumumkan pesan baru.
    return (
        <div
            role="status"
            aria-live="polite"
            className="pointer-events-none fixed inset-x-0 bottom-24 z-50 flex justify-center px-4 md:bottom-6"
        >
            {toast && (
                <div
                    key={toast.message}
                    className="pointer-events-auto flex max-w-md items-center gap-3 rounded-ctrl border border-line bg-surface-2 py-2 pl-4 pr-2 text-body text-ink shadow-[0_8px_24px_rgb(0_0_0/0.06)] transition duration-200 ease-out starting:translate-y-2 starting:opacity-0"
                >
                    <Icon className={`size-5 shrink-0 ${color}`} strokeWidth={1.75} aria-hidden />
                    <span className="min-w-0 flex-1">{toast.message}</span>
                    <button
                        type="button"
                        onClick={onDismiss}
                        aria-label="Tutup notifikasi"
                        className="grid size-11 shrink-0 cursor-pointer place-items-center rounded-ctrl text-muted transition hover:bg-shell hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                    >
                        <X className="size-5" strokeWidth={1.75} aria-hidden />
                    </button>
                </div>
            )}
        </div>
    );
}
