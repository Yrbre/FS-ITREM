import { Head, router } from '@inertiajs/react';
import { Download, Pencil } from 'lucide-react';
import Button, { buttonClass } from '@/Components/Button';
import { formatDateTime } from '@/lib/format';
import type { UserRole } from '@/types';

type Props = {
    role: UserRole;
    roles: UserRole[];
    html: string;
    toc: { id: string; title: string; file: string }[];
    updated_at: string;
    can_edit: boolean;
};

const ROLE_LABEL: Record<UserRole, string> = { admin: 'Admin', staff: 'Staff', manager: 'Manager' };

const tocLinkClass =
    'block rounded-ctrl px-3 py-2 text-caption text-ink-2 transition-colors duration-150 ease-out hover:bg-surface-2 hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent';

export default function Show({ role, roles, html, toc, updated_at, can_edit }: Props) {
    return (
        <>
            <Head title={`Panduan ${ROLE_LABEL[role]}`} />

            <header className="mb-5 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h1 className="text-display text-ink">Panduan</h1>
                    <p className="text-caption text-muted">
                        Manual Book {ROLE_LABEL[role]} · Diperbarui {formatDateTime(updated_at)}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-3">
                    {roles.length > 1 && (
                        <div role="group" aria-label="Lihat manual" className="flex items-center gap-2">
                            <span className="text-caption text-muted" aria-hidden>
                                Lihat manual:
                            </span>
                            <div className="flex rounded-ctrl border border-line bg-surface p-1">
                                {roles.map((r) => (
                                    <button
                                        key={r}
                                        type="button"
                                        aria-pressed={r === role}
                                        onClick={() => r !== role && router.get(route('manual.show'), { role: r })}
                                        className="h-9 cursor-pointer rounded-[9px] px-3 text-caption text-muted transition-colors duration-150 ease-out hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent aria-pressed:bg-surface-2 aria-pressed:font-medium aria-pressed:text-ink aria-pressed:shadow-[0_1px_2px_rgb(0_0_0/0.06)]"
                                    >
                                        {ROLE_LABEL[r]}
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}
                    {can_edit && (
                        <Button variant="secondary" icon={Pencil} href={route('manual.edit')}>
                            Edit panduan
                        </Button>
                    )}
                    {/* Link biasa, bukan Inertia: responsnya file unduhan. */}
                    <a href={route('manual.pdf', { role })} className={buttonClass('primary')}>
                        <Download className="size-5" strokeWidth={1.75} aria-hidden />
                        Unduh PDF
                    </a>
                </div>
            </header>

            <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-[15rem_minmax(0,1fr)]">
                <nav aria-label="Daftar isi" className="rounded-card border border-line bg-surface p-3 lg:sticky lg:top-6 lg:max-h-[calc(100dvh-3rem)] lg:overflow-y-auto">
                    <p className="px-3 pb-2 pt-1 text-caption font-medium text-ink">Daftar isi</p>
                    <ol className="flex flex-col">
                        {toc.map((t) => (
                            <li key={t.id} className="flex items-center gap-1">
                                <a href={`#${t.id}`} className={`min-w-0 flex-1 ${tocLinkClass}`}>
                                    {t.title}
                                </a>
                                {can_edit && (
                                    <Button variant="compact" icon={Pencil} href={route('manual.edit', { bab: t.file })} aria-label={`Edit bab ${t.title}`} />
                                )}
                            </li>
                        ))}
                    </ol>
                </nav>

                {/* Sumber HTML: Markdown internal di docs/manual (bukan input user), dirender server. */}
                <article className="manual-prose min-w-0 rounded-card border border-line bg-surface px-5 py-6 md:px-10 md:py-8" dangerouslySetInnerHTML={{ __html: html }} />
            </div>
        </>
    );
}
