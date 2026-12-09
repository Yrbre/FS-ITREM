import { Link, useForm } from '@inertiajs/react';
import { Info } from 'lucide-react';
import MasterForm from '@/Components/MasterForm';
import PaymentFields from '@/Components/PaymentFields';
import type { PaymentForm } from '@/types/models';

type Props = {
    payment: Omit<PaymentForm, 'notes'> & { id: number; notes: string | null; item: { id: number; name: string } };
};

export default function Edit({ payment }: Props) {
    const form = useForm<PaymentForm>({
        period_month: payment.period_month,
        period_year: payment.period_year,
        invoice_no: payment.invoice_no,
        paid_at: payment.paid_at,
        notes: payment.notes ?? '',
    });

    return (
        <MasterForm
            title="Edit pembayaran"
            back={route('payments.index')}
            processing={form.processing}
            errors={form.errors}
            onSubmit={() => form.put(route('payments.update', payment.id))}
        >
            <div className="flex flex-col gap-2 rounded-ctrl bg-shell p-4 md:col-span-2">
                <Link
                    href={route('items.show', payment.item.id)}
                    className="w-fit break-words rounded-sm text-h3 font-medium text-ink underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent"
                >
                    {payment.item.name}
                </Link>
                <p className="flex items-start gap-2 text-caption text-ink-2">
                    <Info className="mt-0.5 size-4 shrink-0" strokeWidth={1.75} aria-hidden />
                    Mengubah pembayaran tidak mengubah tanggal expired item.
                </p>
            </div>
            <PaymentFields data={form.data} setData={form.setData} errors={form.errors} />
        </MasterForm>
    );
}
