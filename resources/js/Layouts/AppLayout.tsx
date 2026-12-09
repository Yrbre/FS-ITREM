import { Link, router, usePage } from "@inertiajs/react";
import {
    Bell,
    BookOpen,
    Calendar,
    ChevronDown,
    Database,
    Folder,
    LayoutDashboard,
    LogOut,
    PanelLeftClose,
    PanelLeftOpen,
    Receipt,
    Search,
    Settings,
    UserRound,
} from "lucide-react";
import type { LucideIcon } from "lucide-react";
import { useCallback, useEffect, useRef, useState } from "react";
import type { FormEvent, ReactNode, RefObject } from "react";
import Avatar from "@/Components/Avatar";
import Button from "@/Components/Button";
import Toast from "@/Components/Toast";
import { MASTER_LINKS } from "@/Layouts/MasterLayout";
import { formatDateTime } from "@/lib/format";
import type { ToastMessage } from "@/Components/Toast";
import type { SharedProps } from "@/types";

const SIDEBAR_KEY = "itrem.sidebar";

/** Status sidebar (default tertutup), disimpan di localStorage agar sama setelah reload. */
function useSidebar() {
    const [open, setOpen] = useState(
        () => localStorage.getItem(SIDEBAR_KEY) === "open",
    );
    useEffect(
        () => localStorage.setItem(SIDEBAR_KEY, open ? "open" : "closed"),
        [open],
    );
    return { open, toggle: () => setOpen((o) => !o) };
}

/** URL dari nama route pertama yang terdaftar; undefined bila route-nya dibuat di milestone berikutnya. */
const routeIfExists = (...names: string[]) => {
    const name = names.find((n) => route().has(n));
    return name ? route(name) : undefined;
};

type NavEntry = {
    label: string;
    icon: LucideIcon;
    routes: string[];
    match: string;
};

const NAV: NavEntry[] = [
    {
        label: "Dashboard",
        icon: LayoutDashboard,
        routes: ["dashboard"],
        match: "dashboard",
    },
    { label: "Items", icon: Folder, routes: ["items.index"], match: "items.*" },
    {
        label: "Pembayaran",
        icon: Receipt,
        routes: ["payments.index"],
        match: "payments.*",
    },
    {
        label: "Calendar",
        icon: Calendar,
        routes: ["calendar"],
        match: "calendar",
    },
];
const SETTINGS: NavEntry = {
    label: "Settings",
    icon: Settings,
    routes: ["settings.general.edit"],
    match: "settings.*",
};

const MANUAL: NavEntry = {
    label: "Panduan",
    icon: BookOpen,
    routes: ["manual.show"],
    match: "manual.*",
};

const navItemClass = (active: boolean) =>
    `flex h-12 min-w-12 shrink-0 items-center gap-3 whitespace-nowrap rounded-ctrl border px-3 transition-colors duration-150 ease-out focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent ${
        active
            ? "border-line bg-surface-2 text-ink shadow-[inset_3px_0_0_var(--color-accent)]"
            : "border-transparent text-muted hover:bg-surface-2 hover:text-ink"
    }`;

const popoverClass =
    "z-40 rounded-card border border-line bg-surface-2 shadow-[0_8px_24px_rgb(0_0_0/0.06)] transition duration-150 ease-out starting:-translate-y-1 starting:opacity-0 motion-reduce:transition-none";

const isDesktop = () => window.matchMedia("(min-width: 48rem)").matches;

/** Tutup panel saat klik di luar `box` atau Esc (fokus kembali ke pemicunya). */
function useDismiss(
    active: boolean,
    box: RefObject<HTMLElement | null>,
    close: () => void,
) {
    useEffect(() => {
        if (!active) return;
        const onDown = (e: PointerEvent) =>
            e.target instanceof Node &&
            !box.current?.contains(e.target) &&
            close();
        const onKey = (e: KeyboardEvent) => {
            if (e.key !== "Escape") return;
            close();
            box.current?.querySelector<HTMLElement>("[aria-expanded]")?.focus();
        };
        document.addEventListener("pointerdown", onDown);
        document.addEventListener("keydown", onKey);
        return () => {
            document.removeEventListener("pointerdown", onDown);
            document.removeEventListener("keydown", onKey);
        };
    }, [active, box, close]);
}

function NavItem({ item, open }: { item: NavEntry; open: boolean }) {
    const href = routeIfExists(...item.routes);
    const active = href !== undefined && route().current(item.match);
    const cls = navItemClass(active);
    const content = (
        <>
            <item.icon
                className="size-6 shrink-0"
                strokeWidth={1.75}
                aria-hidden
            />
            <span className={open ? "text-body max-md:hidden" : "hidden"}>
                {item.label}
            </span>
        </>
    );
    const title = open ? undefined : item.label;

    if (!href) {
        return (
            <span
                role="link"
                aria-disabled="true"
                aria-label={item.label}
                title={title}
                className={`${cls} cursor-not-allowed opacity-50`}
            >
                {content}
            </span>
        );
    }
    return (
        <Link
            href={href}
            aria-label={item.label}
            aria-current={active ? "page" : undefined}
            title={title}
            className={cls}
        >
            {content}
        </Link>
    );
}

function SearchPill() {
    const input = useRef<HTMLInputElement>(null);

    // Shortcut "/" memfokuskan pencarian, kecuali saat sedang mengetik di field lain.
    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if (e.key !== "/" || e.ctrlKey || e.metaKey || e.altKey) return;
            const t = e.target;
            if (
                t instanceof HTMLElement &&
                (t.isContentEditable ||
                    ["INPUT", "TEXTAREA", "SELECT"].includes(t.tagName))
            )
                return;
            e.preventDefault();
            input.current?.focus();
        };
        window.addEventListener("keydown", onKey);
        return () => window.removeEventListener("keydown", onKey);
    }, []);

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const href = routeIfExists("items.index");
        const q = String(new FormData(e.currentTarget).get("q") ?? "").trim();
        if (href) router.get(href, q ? { q } : {});
    };

    return (
        <form
            role="search"
            onSubmit={submit}
            className="relative max-w-lg flex-1 max-md:hidden"
        >
            <Search
                className="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-muted"
                strokeWidth={1.75}
                aria-hidden
            />
            <input
                ref={input}
                type="search"
                name="q"
                aria-label="Cari item, vendor, PIC"
                placeholder="Search items, vendors, PIC..."
                autoComplete="off"
                className="h-12 w-full rounded-ctrl border border-transparent bg-surface pl-12 pr-4 text-body text-ink outline-none transition duration-150 ease-out placeholder:text-muted focus:border-accent focus:bg-surface-2 focus:ring-2 focus:ring-accent/25"
            />
        </form>
    );
}

/** Dot merah bila ada log `failed` atau WhatsApp terputus; panel: antre & gagal, status WhatsApp, tautan ke log (design.md §4.1, K8). */
function QueueBell({
    queued,
    failed,
    health,
}: SharedProps["queue_stats"] & { health: SharedProps["whatsapp_health"] }) {
    const [open, setOpen] = useState(false);
    const box = useRef<HTMLDivElement>(null);
    const close = useCallback(() => setOpen(false), []);
    useDismiss(open, box, close);

    const logs = routeIfExists("reminders.index");
    const connected = health?.connected ?? null; // null = belum pernah dicek, baris tidak ditampilkan
    const waText =
        connected === null
            ? null
            : connected
              ? "Tersambung"
              : `Terputus${health?.since ? ` sejak ${formatDateTime(health.since)}` : ""}`;

    return (
        <div ref={box} className="relative">
            <Button
                variant="icon"
                icon={Bell}
                aria-label={`Antrean WhatsApp: ${queued} antre, ${failed} gagal${waText ? `. WhatsApp: ${waText}` : ""}`}
                aria-expanded={open}
                aria-controls="queue-panel"
                onClick={() => setOpen((o) => !o)}
            />
            {(failed > 0 || connected === false) && (
                <span
                    className="pointer-events-none absolute right-2.5 top-2.5 size-2.5 rounded-full bg-danger-fg ring-2 ring-surface"
                    aria-hidden
                />
            )}
            {open && (
                <div
                    id="queue-panel"
                    className={`absolute right-0 top-full mt-2 w-64 p-4 ${popoverClass}`}
                >
                    <p className="text-caption text-muted">Antrean WhatsApp</p>
                    <p className="mt-1 text-body tabular-nums text-ink">
                        Antre: {queued} · Gagal:{" "}
                        <span
                            className={
                                failed > 0 ? "text-danger-fg" : undefined
                            }
                        >
                            {failed}
                        </span>
                    </p>
                    {waText && (
                        <p className="mt-2 border-t border-line pt-2 text-body text-ink">
                            WhatsApp:{" "}
                            <span
                                className={
                                    connected
                                        ? "text-success-fg"
                                        : "text-danger-fg"
                                }
                            >
                                {waText}
                            </span>
                        </p>
                    )}
                    {logs && (
                        <Link
                            href={logs}
                            className="mt-3 inline-flex text-caption text-ink-2 underline-offset-4 hover:text-ink hover:underline"
                        >
                            Lihat log
                        </Link>
                    )}
                </div>
            )}
        </div>
    );
}

/** "Master Data": accordion saat sidebar terbuka, flyout saat rail, popover di bottom nav mobile. */
function MasterNav({ open }: { open: boolean }) {
    const active = route().current("master.*");
    const [expanded, setExpanded] = useState(
        () => active && open && isDesktop(),
    );
    const box = useRef<HTMLDivElement>(null);
    const close = useCallback(() => setExpanded(false), []);
    // Buka/tutup sidebar: accordion terbuka bila di halaman master, flyout tidak dibiarkan menggantung.
    useEffect(
        () => setExpanded(route().current("master.*") && open && isDesktop()),
        [open],
    );
    const inline = open && isDesktop();
    useDismiss(expanded && !inline, box, close);

    return (
        <div ref={box} className="relative flex md:flex-col">
            <button
                type="button"
                aria-label="Master Data"
                aria-expanded={expanded}
                aria-controls="master-menu"
                title={open ? undefined : "Master Data"}
                onClick={() => setExpanded((e) => !e)}
                className={`${navItemClass(active)} cursor-pointer`}
            >
                <Database
                    className="size-6 shrink-0"
                    strokeWidth={1.75}
                    aria-hidden
                />
                <span className={open ? "text-body max-md:hidden" : "hidden"}>
                    Master Data
                </span>
                {open && (
                    <ChevronDown
                        className={`ml-auto size-5 transition-transform duration-200 ease-out motion-reduce:transition-none max-md:hidden ${expanded ? "rotate-180" : ""}`}
                        strokeWidth={1.75}
                        aria-hidden
                    />
                )}
            </button>
            {expanded && (
                <ul
                    id="master-menu"
                    className={`absolute bottom-full right-0 mb-3 flex w-48 flex-col gap-1 p-2 ${popoverClass} ${
                        open
                            ? "md:static md:mb-0 md:ml-6 md:mt-1 md:w-auto md:rounded-none md:border-0 md:border-l md:bg-transparent md:p-0 md:pl-3 md:shadow-none"
                            : "md:bottom-auto md:left-full md:right-auto md:top-0 md:mb-0 md:ml-3"
                    }`}
                >
                    {MASTER_LINKS.map((link) => (
                        <li key={link.route}>
                            <Link
                                href={route(link.route)}
                                aria-current={
                                    route().current(link.match)
                                        ? "page"
                                        : undefined
                                }
                                onClick={() => !inline && close()}
                                className="flex h-11 items-center whitespace-nowrap rounded-ctrl px-3 text-body text-muted transition-colors duration-150 ease-out hover:bg-shell hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent aria-[current=page]:bg-shell aria-[current=page]:font-medium aria-[current=page]:text-ink aria-[current=page]:shadow-[inset_3px_0_0_var(--color-accent)]"
                            >
                                {link.label}
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

const menuItemClass =
    "flex h-11 w-full cursor-pointer items-center gap-3 rounded-ctrl px-3 text-left text-body text-ink-2 transition-colors duration-150 ease-out hover:bg-shell hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent";

function UserMenu({ name, roleLabel }: { name: string; roleLabel?: string }) {
    const [open, setOpen] = useState(false);
    const box = useRef<HTMLDivElement>(null);
    const close = useCallback(() => setOpen(false), []);
    useDismiss(open, box, close);

    return (
        <div ref={box} className="relative">
            <button
                type="button"
                aria-expanded={open}
                aria-controls="user-menu"
                onClick={() => setOpen((o) => !o)}
                className="flex cursor-pointer items-center gap-2.5 rounded-ctrl text-left transition-colors duration-150 ease-out hover:bg-surface-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent xl:py-0.5 xl:pl-0.5 xl:pr-3"
            >
                <Avatar name={name} />
                <span className="sr-only xl:not-sr-only">
                    <span className="block text-h3 font-medium text-ink">
                        {name}
                    </span>
                    {roleLabel && (
                        <span className="block text-caption text-muted">
                            {roleLabel}
                        </span>
                    )}
                </span>
                <ChevronDown
                    className={`size-4 text-muted transition-transform duration-200 ease-out motion-reduce:transition-none max-xl:hidden ${open ? "rotate-180" : ""}`}
                    strokeWidth={1.75}
                    aria-hidden
                />
            </button>
            {open && (
                <div
                    id="user-menu"
                    className={`absolute right-0 top-full mt-2 flex w-52 flex-col gap-1 p-2 ${popoverClass}`}
                >
                    <Link
                        href={route("profile.edit")}
                        onClick={close}
                        className={menuItemClass}
                    >
                        <UserRound
                            className="size-5"
                            strokeWidth={1.75}
                            aria-hidden
                        />
                        Profil saya
                    </Link>
                    <Link
                        href={route("logout")}
                        method="post"
                        as="button"
                        className={menuItemClass}
                    >
                        <LogOut
                            className="size-5"
                            strokeWidth={1.75}
                            aria-hidden
                        />
                        Keluar
                    </Link>
                </div>
            )}
        </div>
    );
}

export default function AppLayout({ children }: { children: ReactNode }) {
    const { auth, can, flash, queue_stats, whatsapp_health, enums } =
        usePage().props;
    const { open, toggle } = useSidebar();
    const user = auth.user;
    const roleLabel = enums.user_role.find(
        (r) => r.value === user?.role,
    )?.label;
    const settingsHref = routeIfExists(...SETTINGS.routes);

    const [toast, setToast] = useState<ToastMessage | null>(null);
    const dismissToast = useCallback(() => setToast(null), []);
    // `flash` objek baru di setiap respons, jadi pesan yang sama tetap tampil lagi bila dikirim ulang.
    useEffect(() => {
        if (flash.error) setToast({ tone: "error", message: flash.error });
        else if (flash.warning)
            setToast({ tone: "warning", message: flash.warning });
        else if (flash.success)
            setToast({ tone: "success", message: flash.success });
    }, [flash]);

    return (
        <div className="min-h-dvh bg-shell px-4 pb-28 pt-4 md:p-6">
            <a
                href="#konten"
                className="sr-only rounded-ctrl bg-primary px-4 py-2 text-body text-primary-fg focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50"
            >
                Langsung ke konten
            </a>
            <header className="flex items-center gap-3 lg:gap-6">
                <Button
                    variant="icon"
                    icon={open ? PanelLeftClose : PanelLeftOpen}
                    aria-label={open ? "Tutup sidebar" : "Buka sidebar"}
                    aria-expanded={open}
                    aria-controls="main-nav"
                    onClick={toggle}
                    className="max-md:hidden"
                />
                <Link
                    href={route("dashboard")}
                    className="flex shrink-0 items-center gap-2.5 rounded-ctrl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                >
                    {/* Sidebar terbuka (desktop): logo lengkap; terlipat & mobile: simbol saja. */}
                    <img
                        src="/images/baracoal-logo.png"
                        alt="Baracoal — PT. Bara Alam Utama"
                        width={56}
                        height={48}
                        className={open ? "h-12 w-14 max-md:hidden" : "hidden"}
                    />
                    <img
                        src="/images/baracoal-mark.png"
                        alt="Baracoal — PT. Bara Alam Utama"
                        width={44}
                        height={44}
                        className={open ? "size-11 md:hidden" : "size-11"}
                    />
                    <span className="text-h2 font-medium tracking-tight text-ink">
                        IT-REM
                    </span>
                </Link>

                <SearchPill />

                <div className="ml-auto flex items-center gap-2 md:gap-3">
                    <QueueBell
                        queued={queue_stats.queued}
                        failed={queue_stats.failed}
                        health={whatsapp_health}
                    />
                    {can.admin &&
                        (settingsHref ? (
                            <Button
                                href={settingsHref}
                                variant="icon"
                                icon={Settings}
                                aria-label="Settings"
                                className="max-md:hidden"
                            />
                        ) : (
                            <Button
                                variant="icon"
                                icon={Settings}
                                aria-label="Settings"
                                disabled
                                className="max-md:hidden"
                            />
                        ))}
                    {user && (
                        <UserMenu name={user.name} roleLabel={roleLabel} />
                    )}
                </div>
            </header>

            <div className="mt-6 flex gap-6">
                {/* <768px: bottom nav ikon; ≥768px: rail 48px / 240px yang bisa dibuka-tutup. */}
                <nav
                    id="main-nav"
                    aria-label="Menu utama"
                    className={`fixed inset-x-0 bottom-0 z-30 flex justify-around gap-1 border-t border-line bg-surface-2 px-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] pt-2 transition-[width] duration-200 ease-out motion-reduce:transition-none md:sticky md:top-6 md:z-20 md:h-[calc(100dvh-7.5rem)] md:flex-col md:justify-start md:gap-2.5 md:self-start md:border-0 md:bg-transparent md:p-0 ${
                        // Rail tanpa overflow-hidden agar flyout Master Data tidak terpotong; label rail memang tersembunyi.
                        open ? "md:w-[240px] md:overflow-hidden" : "md:w-12"
                    }`}
                >
                    {NAV.map((item) => (
                        <NavItem key={item.label} item={item} open={open} />
                    ))}
                    <MasterNav open={open} />
                    <div className="flex gap-1 md:mt-auto md:flex-col md:gap-2.5">
                        {can.admin && <NavItem item={SETTINGS} open={open} />}
                        <NavItem item={MANUAL} open={open} />
                    </div>
                </nav>

                <main id="konten" className="min-w-0 flex-1">
                    {children}
                </main>
            </div>
            <Toast toast={toast} onDismiss={dismissToast} />
        </div>
    );
}
