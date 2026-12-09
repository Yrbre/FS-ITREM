import { useForm } from '@inertiajs/react';
import { FilePicker } from '@/Components/AttachmentsPanel';
import CategoryBadge from '@/Components/CategoryBadge';
import Field from '@/Components/Field';
import Input from '@/Components/Input';
import MasterForm from '@/Components/MasterForm';
import PaymentFields from '@/Components/PaymentFields';
import ScheduleInput from '@/Components/ScheduleInput';
import StatusBadge from '@/Components/StatusBadge';
import { addDays, formatDate, formatPeriod } from '@/lib/format';
import type { ItemStatus } from '@/types';
import type { Category, PaymentDefaults, PaymentRow } from '@/types/models';

type Props = {
    item: {
        id: number;
        name: string;
        expiry_date: string;
        status: ItemStatus;
        category: Pick<Category, 'name' | 'style'>;
        schedules: number[];
    };
    last_payment: Omit<PaymentRow, 'new_expiry_date'> | null;
    defaults: PaymentDefaults;
    overdue_interval: number;
};

export default function Create({ item, last_payment, defaults, overdue_interval }: Props) {
    const form = useForm({
        ...defaults,
        invoice_no: '',
        new_expiry_date: '',
        notes: '',
        schedules: [...item.schedules].sort((a, b) => b - a),
        files: [] as File[],
    });
    const { data, setData, errors } = form;

    return (
        <MasterForm
            title="Bayar & Perpanjang"
            back={route('items.show', item.id)}
            processing={form.processing}
            errors={errors}
            onSubmit={() => form.post(route('payments.store', item.id))}
            submitLabel="Simpan pembayaran"
        >
            <div className="flex flex-col gap-2 rounded-ctrl bg-shell p-4 md:col-span-2">
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                    <p className="min-w-0 break-words text-h3 font-medium text-ink">{item.name}</p>
                    <CategoryBadge category={item.category} />
                    <StatusBadge value={item.status} />
                </div>
                <dl className="flex flex-col gap-1 text-caption sm:flex-row sm:gap-6">
                    <div className="flex gap-1.5">
                        <dt className="text-muted">Expired saat ini</dt>
                        <dd className="tabular-nums text-ink">{formatDate(item.expiry_date)}</dd>
                    </div>
                    <div className="flex min-w-0 gap-1.5">
                        <dt className="shrink-0 text-muted">Pembayaran terakhir</dt>
                        <dd className="min-w-0 break-words tabular-nums text-ink">
                            {last_payment ? (
                                <>
                                    {formatPeriod(last_payment.period_month, last_payment.period_year, true)} · <span className="font-mono">{last_payment.invoice_no}</span>
                                </>
                            ) : (
                                '–'
                            )}
                        </dd>
                    </div>
                </dl>
            </div>

            <PaymentFields data={data} setData={setData} errors={errors}>
                <Field label="Tanggal expired baru" error={errors.new_expiry_date}>
                    {(c) => (
                        <Input
                            {...c}
                            type="date"
                            name="new_expiry_date"
                            required
                            min={addDays(item.expiry_date, 1)}
                            value={data.new_expiry_date}
                            onChange={(e) => setData('new_expiry_date', e.target.value)}
                        />
                    )}
                </Field>
            </PaymentFields>

            <FilePicker
                label="Bukti bayar"
                files={data.files}
                onChange={(f) => setData('files', f)}
                errors={errors}
                progress={form.progress?.percentage}
                className="md:col-span-2"
            />

            <div className="flex flex-col gap-2 border-t border-line pt-5 md:col-span-2">
                <ScheduleInput
                    value={data.schedules}
                    onChange={(v) => setData('schedules', v)}
                    expiryDate={data.new_expiry_date}
                    overdueInterval={overdue_interval}
                    errors={errors}
                    clearErrors={(...fields) => form.clearErrors(...(fields as Parameters<typeof form.clearErrors>))}
                />
                <p className="text-caption text-muted">Jadwal boleh diubah untuk periode baru.</p>
            </div>
        </MasterForm>
    );
}
