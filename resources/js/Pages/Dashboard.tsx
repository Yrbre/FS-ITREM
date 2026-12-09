import { Head, Link, usePage } from "@inertiajs/react";
import {
    ArrowRight,
    CalendarClock,
    ChevronRight,
    Crosshair,
    Folder,
    FolderOpen,
    Plus,
    TriangleAlert,
} from "lucide-react";
import Avatar from "@/Components/Avatar";
import Button from "@/Components/Button";
import Calendar, { DOT } from "@/Components/Calendar";
import Card from "@/Components/Card";
import CategoryBadge from "@/Components/CategoryBadge";
import EmptyState from "@/Components/EmptyState";
import { DaysLeft, DueDate, Pic } from "@/Components/ItemMeta";
import { tbodyClass, thClass } from "@/Components/SortableTh";
import Stat from "@/Components/Stat";
import StatusBadge from "@/Components/StatusBadge";
import type {
    BoardColumn,
    CalendarData,
    DashboardKpi,
    FocusItem,
    ItemBrief,
    ItemsByDate,
} from "@/types/models";

type BoardKey = "overdue" | "due_soon" | "in_progress" | "active";

type Props = {
    kpi: DashboardKpi;
    upcoming: ItemBrief[];
    board: Record<BoardKey, BoardColumn>;
    calendar: CalendarData;
    items_by_date: ItemsByDate;
    focus: FocusItem | null;
};

const BOARD: BoardKey[] = ["overdue", "due_soon", "in_progress", "active"];

const linkFocus =
    "focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent";

const daysLeft = (n: number) =>
    n === 0 ? "Hari ini" : n > 0 ? `${n} hari` : `lewat ${-n} hari`;

function SectionTitle({
    title,
    subtitle,
}: {
    title: string;
    subtitle?: string;
}) {
    return (
        <div className="mb-3">
            <h2 className="text-h2 font-medium text-ink">{title}</h2>
            {subtitle && <p className="text-caption text-muted">{subtitle}</p>}
        </div>
    );
}

function Upcoming({ items }: { items: ItemBrief[] }) {
    if (items.length === 0)
        return <EmptyState icon={FolderOpen} title="Belum ada item" />;
    return (
        <>
            <div className="overflow-x-auto max-md:hidden">
                <table className="w-full">
                    <thead>
                        <tr className="border-b border-line">
                            {[
                                "Nama Item",
                                "Vendor",
                                "Kategori",
                                "Status",
                                "Tanggal Expired",
                            ].map((h) => (
                                <th key={h} scope="col" className={thClass}>
                                    {h}
                                </th>
                            ))}
                            <th scope="col" className={`${thClass} text-right`}>
                                Sisa Hari
                            </th>
                            <th scope="col" className={thClass}>
                                PIC
                            </th>
                            <th scope="col" className={thClass}>
                                <span className="sr-only">Aksi</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody className={tbodyClass}>
                        {items.map((item) => (
                            <tr
                                key={item.id}
                                className="transition-colors duration-150 ease-out hover:bg-surface-2/60"
                            >
                                <td className="max-w-[14rem]">
                                    <p
                                        className="truncate font-medium text-ink"
                                        title={item.name}
                                    >
                                        {item.name}
                                    </p>
                                </td>
                                <td className="max-w-[12rem]">
                                    <p
                                        className="truncate"
                                        title={item.vendor?.name}
                                    >
                                        {item.vendor?.name ?? (
                                            <span className="text-muted">
                                                –
                                            </span>
                                        )}
                                    </p>
                                </td>
                                <td>
                                    <CategoryBadge category={item.category} />
                                </td>
                                <td>
                                    <StatusBadge value={item.status} />
                                </td>
                                <td>
                                    <DueDate item={item} />
                                </td>
                                <td className="text-right">
                                    <DaysLeft item={item} />
                                </td>
                                <td className="max-w-[11rem]">
                                    <Pic
                                        name={item.pic.name}
                                        avatarClass="size-6"
                                    />
                                </td>
                                <td className="text-right">
                                    <Button
                                        href={route("items.show", item.id)}
                                        variant="compact"
                                        icon={ChevronRight}
                                        aria-label={`Lihat ${item.name}`}
                                    />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <ul className="flex flex-col gap-2 md:hidden">
                {items.map((item) => (
                    <li key={item.id}>
                        <Link
                            href={route("items.show", item.id)}
                            className={`flex flex-col gap-2.5 rounded-ctrl border border-line bg-surface-2 p-4 transition duration-150 ease-out active:scale-[0.99] ${linkFocus}`}
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="break-words text-h3 font-medium text-ink">
                                        {item.name}
                                    </p>
                                    <p className="truncate text-caption text-muted">
                                        {item.vendor?.name ?? "–"}
                                    </p>
                                </div>
                                <ChevronRight
                                    className="mt-1 size-5 shrink-0 text-muted"
                                    strokeWidth={1.75}
                                    aria-hidden
                                />
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                                <CategoryBadge category={item.category} />
                                <StatusBadge value={item.status} />
                            </div>
                            <div className="flex items-center justify-between gap-3 text-caption">
                                <DueDate item={item} />
                                <Pic name={item.pic.name} />
                            </div>
                        </Link>
                    </li>
                ))}
            </ul>
        </>
    );
}

function Board({ board }: { board: Props["board"] }) {
    const { enums } = usePage().props;
    return (
        <div className="-mx-1 flex snap-x gap-3 overflow-x-auto px-1 pb-1 md:grid md:grid-cols-2 md:overflow-visible lg:grid-cols-4">
            {BOARD.map((key) => {
                const status = enums.item_status.find((s) => s.value === key);
                const { items, count } = board[key];
                return (
                    <section
                        key={key}
                        aria-label={status?.label ?? key}
                        className="flex w-64 shrink-0 snap-start flex-col gap-2 md:w-auto"
                    >
                        <header className="flex h-11 items-center justify-between gap-2 rounded-ctrl border border-line bg-surface-2 pl-3 pr-2">
                            <span className="flex min-w-0 items-center gap-2">
                                <span
                                    className={`size-2 shrink-0 rounded-full ${status?.color && status.color !== "neutral" ? DOT[status.color] : "bg-muted"}`}
                                    aria-hidden
                                />
                                <span className="truncate text-body text-ink">
                                    {status?.label ?? key}
                                </span>
                            </span>
                            <span className="grid h-6 min-w-6 place-items-center rounded-full bg-shell px-1.5 text-badge tabular-nums text-ink-2">
                                {count}
                            </span>
                        </header>
                        {items.length === 0 ? (
                            <p className="px-1 py-2 text-caption text-muted">
                                Tidak ada
                            </p>
                        ) : (
                            <ul className="flex flex-col gap-2">
                                {items.map((item) => (
                                    <li key={item.id}>
                                        <Link
                                            href={route("items.show", item.id)}
                                            className={`flex flex-col gap-2 rounded-[14px] border border-line bg-surface-2 p-3 transition duration-150 ease-out hover:border-ink/15 active:scale-[0.99] ${linkFocus}`}
                                        >
                                            <p className="line-clamp-2 break-words text-h3 font-medium text-ink">
                                                {item.name}
                                            </p>
                                            <span>
                                                <CategoryBadge
                                                    category={item.category}
                                                />
                                            </span>
                                            <span className="flex items-center justify-between gap-2 text-caption">
                                                <DueDate item={item} />
                                                <Avatar
                                                    name={item.pic.name}
                                                    className="size-7 text-badge"
                                                />
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                );
            })}
        </div>
    );
}

function Focus({ item }: { item: FocusItem | null }) {
    if (!item)
        return <EmptyState icon={Crosshair} title="Tidak ada item mendesak" />;
    const stats = [
        {
            label: "Days Left",
            value: daysLeft(item.days_left),
            danger: item.days_left < 0,
        },
        { label: "Reminders Sent", value: item.reminders_sent },
    ];
    return (
        <div className="flex flex-col gap-4 rounded-[14px] border border-line bg-surface-2 p-4">
            <div className="flex items-start justify-between gap-3">
                <div className="flex min-w-0 flex-col gap-1.5">
                    <p className="break-words text-h3 font-medium text-ink">
                        {item.name}
                    </p>
                    <span>
                        <CategoryBadge category={item.category} />
                    </span>
                </div>
                <StatusBadge value={item.status} />
            </div>
            <dl className="grid grid-cols-2 divide-x divide-line border-y border-line py-3">
                {stats.map((s) => (
                    <div
                        key={s.label}
                        className="flex min-w-0 flex-col-reverse items-center gap-0.5 px-2 text-center"
                    >
                        <dt className="text-caption text-muted">{s.label}</dt>
                        <dd
                            className={`break-words text-h3 font-medium tabular-nums ${s.danger ? "text-danger-fg" : "text-ink"}`}
                        >
                            {s.value}
                        </dd>
                    </div>
                ))}
            </dl>
            <div className="flex items-center justify-between gap-3 text-caption">
                <DueDate item={item} />
                <Pic name={item.pic.name} />
            </div>
            <Button
                variant="secondary"
                href={route("items.show", item.id)}
                className="w-full"
            >
                View Details
                <ArrowRight className="size-5" strokeWidth={1.75} aria-hidden />
            </Button>
        </div>
    );
}

export default function Dashboard({
    kpi,
    upcoming,
    board,
    calendar,
    items_by_date,
    focus,
}: Props) {
    const { auth, can } = usePage().props;
    const firstName = auth.user?.name.split(" ")[0] ?? "";

    return (
        <>
            <Head title="Dashboard" />
            <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-display text-ink">
                        Welcome back, {firstName}
                    </h1>
                    <p className="text-caption text-muted">
                        Ringkasan kewajiban IT hari ini.
                    </p>
                </div>
                {/* {can.manage_items && (
                    <Button href={route("items.create")} icon={Plus}>
                        Add Item
                    </Button>
                )} */}
            </div>

            <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="flex min-w-0 flex-col gap-6">
                    {/* Di HP angka diperkecil agar 3 KPI muat satu baris. */}
                    <div className="grid grid-cols-3 gap-x-4 max-sm:[&_.text-kpi]:text-h2 sm:gap-x-6">
                        <Stat
                            icon={Folder}
                            value={kpi.total}
                            label="Total Items"
                        />
                        <Stat
                            icon={CalendarClock}
                            value={kpi.due30}
                            label="Due in 30 Days"
                        />
                        <Stat
                            icon={TriangleAlert}
                            value={kpi.overdue}
                            label="Overdue"
                            danger={kpi.overdue > 0}
                        />
                    </div>

                    <Card
                        title="Upcoming Renewals"
                        subtitle="Kewajiban yang akan jatuh tempo"
                    >
                        <Upcoming items={upcoming} />
                    </Card>

                    <section>
                        <SectionTitle title="Renewal Board" />
                        <Board board={board} />
                    </section>
                </div>

                <div className="grid min-w-0 grid-cols-1 content-start gap-6 md:grid-cols-2 xl:grid-cols-1">
                    <section>
                        <SectionTitle
                            title="Calendar"
                            subtitle="Jatuh tempo per tanggal"
                        />
                        <Calendar
                            calendar={calendar}
                            itemsByDate={items_by_date}
                        />
                    </section>
                    <section>
                        <SectionTitle title="Upcoming Focus" />
                        <Focus item={focus} />
                    </section>
                </div>
            </div>
        </>
    );
}
