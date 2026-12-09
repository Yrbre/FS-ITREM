import { useForm } from '@inertiajs/react';
import Field from '@/Components/Field';
import Input from '@/Components/Input';
import MasterForm from '@/Components/MasterForm';
import Textarea from '@/Components/Textarea';
import type { Vendor } from '@/types/models';

export default function Form({ row }: { row: Vendor | null }) {
    const form = useForm({
        name: row?.name ?? '',
        notes: row?.notes ?? '',
    });

    return (
        <MasterForm
            title={row ? 'Edit vendor' : 'Tambah vendor'}
            back={route('master.vendors.index')}
            processing={form.processing}
            errors={form.errors}
            onSubmit={() => (row ? form.put(route('master.vendors.update', row.id)) : form.post(route('master.vendors.store')))}
        >
            <Field label="Nama" error={form.errors.name} className="md:col-span-2">
                {(c) => <Input {...c} name="name" required autoFocus autoComplete="off" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />}
            </Field>
            <Field label="Catatan" error={form.errors.notes} className="md:col-span-2">
                {(c) => <Textarea {...c} name="notes" value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />}
            </Field>
        </MasterForm>
    );
}
