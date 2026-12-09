import { Link, usePage } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import type { ReactNode } from 'react';
import Field from '@/Components/Field';
import Input from '@/Components/Input';
import Select from '@/Components/Select';
import Textarea from '@/Components/Textarea';
import { MONTHS } from '@/lib/format';
import type { PaymentForm } from '@/types/models';

export type PaymentFieldsProps = {
    data: PaymentForm;
    setData: <K extends keyof PaymentForm>(key: K, value: PaymentForm[K]) => void;
    /** `form.errors`; `existing_payment_id` hanya dipakai untuk tautan, tidak ditampilkan. */
    errors: Record<string, string | undefined>;
    /** Field tambahan sebelum Catatan (mis. tanggal expired baru di form bayar). */
    children?: ReactNode;
};

const MONTH_OPTIONS = MONTHS.map((label, i) => ({ value: i + 1, label }));

/** Tautan ke pembayaran periode yang sama: admin ke form edit, selain itu ke daftar yang dicari per invoice. */
function ExistingPaymentLink({ id, message }: { id?: string; message: string }) {
    const { can } = usePage().props;
    const invoice = /\(Invoice (.+)\)$/.exec(message)?.[1];
    const href = can.admin && id ? route('payments.edit', id) : route('payments.index', invoice ? { q: invoice } : {});
    return (
        <Link
            href={href}
            className="inline-flex w-fit items-center gap-1 rounded-sm text-caption font-medium text-ink underline underline-offset-4 transition-colors duration-150 ease-out hover:text-ink-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
        >
            Lihat pembayaran
            <ArrowUpRight className="size-4" strokeWidth={1.75} aria-hidden />
        </Link>
    );
}

/** Field pembayaran bersama Payments/Create & Payments/Edit (PRD §5.4). Dirender di dalam grid 2 kolom `MasterForm`. */
export default function PaymentFields({ data, setData, errors, children }: PaymentFieldsProps) {
    const existingId = errors.existing_payment_id;

    return (
        <>
            <div className="flex flex-col gap-2">
                <Field label="Periode bulan" error={errors.period_month}>
                    {(c) => (
                        <Select
                            {...c}
                            name="period_month"
                            required
                            options={MONTH_OPTIONS}
                            value={data.period_month}
                            onChange={(e) => setData('period_month', Number(e.target.value))}
                        />
                    )}
                </Field>
                {errors.period_month && existingId && <ExistingPaymentLink id={existingId} message={errors.period_month} />}
            </div>
            <Field label="Periode tahun" error={errors.period_year}>
                {(c) => (
                    <Input
                        {...c}
                        type="number"
                        name="period_year"
                        inputMode="numeric"
                        required
                        min={2000}
                        max={2100}
                        autoComplete="off"
                        value={data.period_year || ''}
                        onChange={(e) => setData('period_year', Number(e.target.value))}
                        className="tabular-nums"
                    />
                )}
            </Field>
            <Field label="Nomor invoice" error={errors.invoice_no}>
                {(c) => (
                    <Input
                        {...c}
                        name="invoice_no"
                        required
                        maxLength={100}
                        autoComplete="off"
                        spellCheck={false}
                        placeholder={`INV-${data.period_year}-${String(data.period_month).padStart(2, '0')}-0001`}
                        value={data.invoice_no}
                        onChange={(e) => setData('invoice_no', e.target.value)}
                        className="font-mono"
                    />
                )}
            </Field>
            <Field label="Tanggal bayar" error={errors.paid_at}>
                {(c) => (
                    <Input {...c} type="date" name="paid_at" required value={data.paid_at} onChange={(e) => setData('paid_at', e.target.value)} />
                )}
            </Field>
            {children}
            <Field label="Catatan" error={errors.notes} className="md:col-span-2">
                {(c) => (
                    <Textarea
                        {...c}
                        name="notes"
                        rows={3}
                        placeholder="mis. No. PO, keterangan lain"
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                    />
                )}
            </Field>
        </>
    );
}
