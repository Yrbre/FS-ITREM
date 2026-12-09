import { useForm } from '@inertiajs/react';
import Field from '@/Components/Field';
import Input from '@/Components/Input';
import MasterForm from '@/Components/MasterForm';
import type { Department } from '@/types/models';

export default function Form({ row }: { row: Department | null }) {
    const form = useForm({ name: row?.name ?? '', code: row?.code ?? '' });

    return (
        <MasterForm
            title={row ? 'Edit departemen' : 'Tambah departemen'}
            back={route('master.departments.index')}
            processing={form.processing}
            errors={form.errors}
            onSubmit={() => (row ? form.put(route('master.departments.update', row.id)) : form.post(route('master.departments.store')))}
        >
            <Field label="Nama" error={form.errors.name}>
                {(c) => <Input {...c} name="name" required autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />}
            </Field>
            <Field label="Kode" error={form.errors.code}>
                {(c) => (
                    <Input {...c} name="code" autoComplete="off" spellCheck={false} value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} />
                )}
            </Field>
        </MasterForm>
    );
}
