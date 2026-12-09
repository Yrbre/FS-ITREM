import { Head, Link, router, useForm } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import Badge from '@/Components/Badge';
import Button from '@/Components/Button';
import ConfirmDialog from '@/Components/ConfirmDialog';
import Field from '@/Components/Field';
import Textarea from '@/Components/Textarea';
import { formatDateTime } from '@/lib/format';

type Props = {
    chapters: { file: string; title: string; edited: boolean }[];
    file: string;
    title: string;
    content: string;
    default_content: string;
    edited: boolean;
    updated_at: string | null;
    updated_by: string | null;
};

const LEAVE_MESSAGE = 'Perubahan belum disimpan. Tinggalkan halaman ini?';

const xsrfToken = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');

const segmentClass =
    'h-9 flex-1 cursor-pointer rounded-[9px] px-3 text-caption text-muted transition-colors duration-150 ease-out hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent aria-pressed:bg-surface-2 aria-pressed:font-medium aria-pressed:text-ink aria-pressed:shadow-[0_1px_2px_rgb(0_0_0/0.06)]';

// Simpan/kembalikan bab mempertahankan state (Inertia v3); key memaksa editor dimuat ulang dengan isi baru dari server.
export default function Edit(props: Props) {
    return <Editor key={`${props.file}|${props.updated_at ?? ''}`} {...props} />;
}

function Editor({ chapters, file, title, content, edited, updated_at, updated_by }: Props) {
    const form = useForm({ content });
    const [tab, setTab] = useState<'text' | 'preview'>('text');
    const [preview, setPreview] = useState<{ html: string; status: 'loading' | 'ready' | 'error' }>({ html: '', status: 'loading' });
    const [confirmReset, setConfirmReset] = useState(false);
    const [resetting, setResetting] = useState(false);
    const dirty = form.isDirty;

    useEffect(() => {
        const controller = new AbortController();
        setPreview((p) => ({ ...p, status: 'loading' }));
        const timer = setTimeout(() => {
            fetch(route('manual.preview'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
                body: JSON.stringify({ content: form.data.content }),
                signal: controller.signal,
            })
                .then((res) => (res.ok ? res.json() : Promise.reject(res)))
                .then((json: { html: string }) => setPreview({ html: json.html, status: 'ready' }))
                .catch(() => !controller.signal.aborted && setPreview((p) => ({ ...p, status: 'error' })));
        }, 400);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [form.data.content]);

    useEffect(() => {
        if (!dirty) return;
        // Simpan & kembalikan memakai URL bab ini; selain itu (pindah bab, Batal, menu) minta konfirmasi.
        const ownPath = new URL(route('manual.update', file), window.location.origin).pathname;
        const offBefore = router.on('before', (event) => {
            if (event.detail.visit.url.pathname !== ownPath && !window.confirm(LEAVE_MESSAGE)) event.preventDefault();
        });
        const onUnload = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', onUnload);
        return () => {
            offBefore();
            window.removeEventListener('beforeunload', onUnload);
        };
    }, [dirty, file]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put(route('manual.update', file), { preserveScroll: true });
    };

    const reset = () =>
        router.delete(route('manual.reset', file), {
            preserveScroll: true,
            onStart: () => setResetting(true),
            onFinish: () => {
                setResetting(false);
                setConfirmReset(false);
            },
        });

    return (
        <>
            <Head title={`Edit Panduan · ${title}`} />

            <form onSubmit={submit}>
                <header className="mb-5 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div className="min-w-0">
                        <h1 className="text-display text-ink">Edit Panduan</h1>
                        <p className="text-caption text-muted">
                            {title}
                            {updated_at && ` · Terakhir diedit ${formatDateTime(updated_at)}${updated_by ? ` oleh ${updated_by}` : ''}`}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        {edited && (
                            <Button variant="ghost" icon={RotateCcw} onClick={() => setConfirmReset(true)} disabled={form.processing}>
                                Kembalikan ke bawaan
                            </Button>
                        )}
                        <Button variant="secondary" href={route('manual.show')}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing || !dirty}>
                            {form.processing ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                    </div>
                </header>

                <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-[15rem_minmax(0,1fr)]">
                    <nav aria-label="Bab panduan" className="rounded-card border border-line bg-surface p-3 lg:sticky lg:top-6 lg:max-h-[calc(100dvh-3rem)] lg:overflow-y-auto">
                        <p className="px-3 pb-2 pt-1 text-caption font-medium text-ink">Bab</p>
                        <ol className="flex flex-col">
                            {chapters.map((c) => (
                                <li key={c.file}>
                                    <Link
                                        href={route('manual.edit', { bab: c.file })}
                                        aria-current={c.file === file ? 'page' : undefined}
                                        className="flex items-center justify-between gap-2 rounded-ctrl px-3 py-2 text-caption text-ink-2 transition-colors duration-150 ease-out hover:bg-surface-2 hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent aria-[current=page]:bg-surface-2 aria-[current=page]:font-medium aria-[current=page]:text-ink aria-[current=page]:shadow-[inset_3px_0_0_var(--color-accent)]"
                                    >
                                        <span className="min-w-0">{c.title}</span>
                                        {c.edited && <Badge>Diedit</Badge>}
                                    </Link>
                                </li>
                            ))}
                        </ol>
                    </nav>

                    <section className="min-w-0 rounded-card border border-line bg-surface p-4 md:p-5">
                        <div role="group" aria-label="Tampilan editor" className="mb-4 flex rounded-ctrl border border-line bg-surface p-1 lg:hidden">
                            <button type="button" aria-pressed={tab === 'text'} onClick={() => setTab('text')} className={segmentClass}>
                                Teks
                            </button>
                            <button type="button" aria-pressed={tab === 'preview'} onClick={() => setTab('preview')} className={segmentClass}>
                                Pratinjau
                            </button>
                        </div>

                        <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
                            <Field label="Isi Markdown" error={form.errors.content} className={tab === 'text' ? '' : 'max-lg:hidden'}>
                                {(c) => (
                                    <Textarea
                                        {...c}
                                        value={form.data.content}
                                        onChange={(e) => form.setData('content', e.target.value)}
                                        spellCheck={false}
                                        className="h-[70dvh] min-h-80 resize-y font-mono leading-relaxed"
                                    />
                                )}
                            </Field>

                            <div className={`flex min-w-0 flex-col gap-2 ${tab === 'preview' ? '' : 'max-lg:hidden'}`}>
                                <div className="flex items-center justify-between gap-3">
                                    <h2 className="text-caption text-ink-2">Pratinjau</h2>
                                    <p aria-live="polite" className={`text-caption ${preview.status === 'error' ? 'text-danger-fg' : 'text-muted'}`}>
                                        {preview.status === 'loading' ? 'Memperbarui…' : preview.status === 'error' ? 'Pratinjau gagal dimuat.' : ''}
                                    </p>
                                </div>
                                {/* HTML dari server: Markdown dirender dengan html_input=escape, jadi HTML mentah tidak dijalankan. */}
                                <div
                                    className={`manual-prose h-[70dvh] min-h-80 overflow-y-auto rounded-ctrl border border-line px-5 py-4 transition-opacity duration-150 ${preview.status === 'loading' ? 'opacity-60' : ''}`}
                                    dangerouslySetInnerHTML={{ __html: preview.html }}
                                />
                            </div>
                        </div>
                    </section>
                </div>
            </form>

            <ConfirmDialog
                open={confirmReset}
                onClose={() => !resetting && setConfirmReset(false)}
                onConfirm={reset}
                title="Kembalikan ke bawaan?"
                message={`Isi bab “${title}” kembali ke isi bawaan. Hasil edit bab ini tidak dipakai lagi.`}
                confirmLabel="Kembalikan"
                danger
                processing={resetting}
            />
        </>
    );
}
