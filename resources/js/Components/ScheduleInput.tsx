import { Plus, X } from 'lucide-react';
import { useId, useState } from 'react';
import type { KeyboardEvent } from 'react';
import Button from '@/Components/Button';
import Input from '@/Components/Input';
import { addDays, formatDate, today } from '@/lib/format';

const PRESETS = [30, 14, 7, 3, 1];

export type ScheduleInputProps = {
    /** Hari sebelum expired, selalu diurutkan menurun agar indeks `schedules.N` cocok dengan chip. */
    value: number[];
    onChange: (value: number[]) => void;
    /** "Y-m-d" atau '' bila belum diisi. */
    expiryDate: string;
    overdueInterval: number;
    /** `form.errors`; yang dibaca hanya `schedules` dan `schedules.N`. */
    errors: Record<string, string | undefined>;
    /** `form.clearErrors`; error server `schedules.N` berbasis indeks, jadi basi begitu daftar chip berubah. */
    clearErrors: (...fields: string[]) => void;
};

/** Editor jadwal reminder H-n + preview tanggal kirim (PRD §5.2). Dipakai di form item & Bayar & Perpanjang. */
export default function ScheduleInput({ value, onChange, expiryDate, overdueInterval, errors, clearErrors }: ScheduleInputProps) {
    const id = useId();
    const [draft, setDraft] = useState('');
    const [localError, setLocalError] = useState<string | null>(null);

    const change = (next: number[]) => {
        const stale = Object.keys(errors).filter((k) => k === 'schedules' || k.startsWith('schedules.'));
        if (stale.length) clearErrors(...stale);
        onChange(next);
    };
    const add = (n: number): boolean => {
        const problem = !Number.isInteger(n) || n < 0 || n > 365 ? 'Isi angka bulat 0–365.' : value.includes(n) ? `H-${n} sudah ada.` : null;
        setLocalError(problem);
        if (!problem) change([...value, n].sort((a, b) => b - a));
        return !problem;
    };
    const addDraft = () => add(draft.trim() === '' ? NaN : Number(draft)) && setDraft('');
    const onKeyDown = (e: KeyboardEvent<HTMLInputElement>) => {
        if (e.key !== 'Enter') return;
        e.preventDefault(); // Enter menambah jadwal, bukan submit form induk.
        addDraft();
    };

    const itemErrors = Object.entries(errors).flatMap(([key, msg]) => {
        const m = /^schedules\.(\d+)$/.exec(key);
        return m && msg ? [{ index: Number(m[1]), msg }] : [];
    });
    const messages = [
        localError,
        errors.schedules,
        ...itemErrors.map((e) => (value[e.index] !== undefined ? `H-${value[e.index]}: ${e.msg}` : e.msg)),
    ].filter(Boolean);
    const now = today();

    return (
        <fieldset className="flex flex-col gap-3" aria-describedby={messages.length ? `${id}-error` : undefined}>
            <legend className="mb-2 text-caption text-ink-2">Jadwal reminder (hari sebelum expired)</legend>

            <ul className="flex min-h-8 flex-wrap gap-2" aria-label="Jadwal terpilih">
                {value.length === 0 && <li className="text-caption text-muted">Belum ada jadwal. Minimal 1.</li>}
                {value.map((d, i) => (
                    <li
                        key={d}
                        className={`inline-flex h-8 items-center gap-1 rounded-md pl-2.5 text-badge font-medium tabular-nums ${
                            itemErrors.some((e) => e.index === i) ? 'bg-danger-bg text-danger-fg' : 'bg-primary text-primary-fg'
                        }`}
                    >
                        H-{d}
                        <button
                            type="button"
                            onClick={() => change(value.filter((x) => x !== d))}
                            aria-label={`Hapus H-${d}`}
                            className="grid h-8 w-8 cursor-pointer place-items-center rounded-md opacity-70 transition-opacity duration-150 ease-out hover:opacity-100 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-current"
                        >
                            <X className="size-3.5" strokeWidth={2} aria-hidden />
                        </button>
                    </li>
                ))}
            </ul>

            <div className="flex flex-wrap items-center gap-2">
                <Input
                    type="number"
                    inputMode="numeric"
                    min={0}
                    max={365}
                    step={1}
                    aria-label="Hari sebelum expired"
                    autoComplete="off"
                    placeholder="mis. 14"
                    value={draft}
                    onChange={(e) => setDraft(e.target.value)}
                    onKeyDown={onKeyDown}
                    className="max-w-32"
                />
                <Button variant="secondary" icon={Plus} onClick={addDraft}>
                    Tambah
                </Button>
                <span className="text-caption text-muted">Cepat:</span>
                {PRESETS.map((d) => (
                    <button
                        key={d}
                        type="button"
                        onClick={() => add(d)}
                        disabled={value.includes(d)}
                        className="h-11 min-w-11 cursor-pointer rounded-ctrl border border-line bg-surface-2 px-3 text-caption tabular-nums text-ink-2 transition duration-150 ease-out hover:border-ink/30 hover:text-ink active:scale-[0.98] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent disabled:cursor-default disabled:opacity-40"
                    >
                        H-{d}
                    </button>
                ))}
            </div>

            {messages.length > 0 && (
                <div id={`${id}-error`} role="alert" className="flex flex-col gap-1 text-caption text-danger-fg">
                    {messages.map((m) => (
                        <p key={m}>{m}</p>
                    ))}
                </div>
            )}

            <div className="rounded-ctrl bg-shell p-4 text-caption text-ink-2">
                {expiryDate && value.length > 0 ? (
                    <>
                        <p className="mb-2 text-muted">Preview tanggal kirim</p>
                        <dl className="flex flex-col gap-1">
                            {value.map((d) => {
                                const send = addDays(expiryDate, -d);
                                const past = send < now;
                                return (
                                    <div key={d} className="flex justify-between gap-3">
                                        <dt className="tabular-nums">H-{d}</dt>
                                        <dd className={`text-right tabular-nums ${past ? 'text-muted line-through' : 'text-ink'}`}>
                                            {formatDate(send)}
                                            {past && <span className="sr-only"> (sudah lewat)</span>}
                                        </dd>
                                    </div>
                                );
                            })}
                            <div className="flex justify-between gap-3 text-danger-fg">
                                <dt>Overdue</dt>
                                <dd className="text-right tabular-nums">
                                    mulai {formatDate(expiryDate)}, tiap {overdueInterval} hari
                                </dd>
                            </div>
                        </dl>
                    </>
                ) : (
                    <p className="text-muted">Isi tanggal expired dan jadwal untuk melihat preview tanggal kirim.</p>
                )}
            </div>
        </fieldset>
    );
}
