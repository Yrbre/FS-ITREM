import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { Paginated } from '@/types';

export type PaginationProps = {
    links: Paginated<unknown>['links'];
};

const base =
    'inline-grid h-11 min-w-11 place-items-center rounded-ctrl px-3 text-body tabular-nums transition duration-150 ease-out focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent';

/** Memakai `links` dari paginator Laravel: elemen pertama = sebelumnya, terakhir = berikutnya. */
export default function Pagination({ links }: PaginationProps) {
    if (links.length <= 3) return null;

    return (
        <nav aria-label="Halaman" className="flex flex-wrap items-center justify-end gap-1">
            {links.map((link, i) => {
                const isPrev = i === 0;
                const isNext = i === links.length - 1;
                const content = isPrev ? (
                    <ChevronLeft className="size-5" strokeWidth={1.75} aria-hidden />
                ) : isNext ? (
                    <ChevronRight className="size-5" strokeWidth={1.75} aria-hidden />
                ) : (
                    link.label
                );
                const label = isPrev ? 'Halaman sebelumnya' : isNext ? 'Halaman berikutnya' : undefined;

                if (!link.url) {
                    return (
                        <span key={i} aria-label={label} aria-disabled className={`${base} text-muted opacity-50`}>
                            {content}
                        </span>
                    );
                }
                return (
                    <Link
                        key={i}
                        href={link.url}
                        preserveScroll
                        aria-label={label}
                        aria-current={link.active ? 'page' : undefined}
                        className={`${base} ${link.active ? 'border border-line bg-surface-2 text-ink' : 'text-ink-2 hover:bg-surface-2 hover:text-ink'}`}
                    >
                        {content}
                    </Link>
                );
            })}
        </nav>
    );
}
