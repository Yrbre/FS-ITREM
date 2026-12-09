import { useForm } from '@inertiajs/react';
import Field from '@/Components/Field';
import Input from '@/Components/Input';
import MasterForm from '@/Components/MasterForm';
import Textarea from '@/Components/Textarea';
import type { Category } from '@/types/models';

export default function Form({ row }: { row: Category | null }) {
    const form = useForm({ name: row?.name ?? '', code: row?.code ?? '', description: row?.description ?? '' });

    return (
        <MasterForm
            title={row ? 'Edit kategori' : 'Tambah kategori'}
            back={route('master.categories.index')}
            processing={form.processing}
            errors={form.errors}
            onSubmit={() => (row ? form.put(route('master.categories.update', row.id)) : form.post(route('master.categories.store')))}
        >
            <Field label="Nama" error={form.errors.name}>
                {(c) => <Input {...c} name="name" required autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />}
            </Field>
            <Field label="Kode" error={form.errors.code}>
                {(c) => (
                    <Input
                        {...c}
                        name="code"
                        required
                        maxLength={30}
                        autoComplete="off"
                        spellCheck={false}
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value.toUpperCase())}
                    />
                )}
            </Field>
            <Field label="Deskripsi" error={form.errors.description} className="md:col-span-2">
                {(c) => <Textarea {...c} name="description" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />}
            </Field>
        </MasterForm>
    );
}
