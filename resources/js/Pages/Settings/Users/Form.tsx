import { useForm, usePage } from '@inertiajs/react';
import Field from '@/Components/Field';
import Input from '@/Components/Input';
import MasterForm from '@/Components/MasterForm';
import Select from '@/Components/Select';
import type { UserRow } from '@/types/models';

type Props = { row: UserRow; departments: { id: number; name: string; deleted: boolean }[] };

// Nama, email & role dikelola Bausec, jadi hanya ditampilkan.
function ReadOnly({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex flex-col gap-2">
            <span className="text-caption text-ink-2">{label}</span>
            <span className="break-words py-3 text-body text-ink">{value}</span>
        </div>
    );
}

export default function Form({ row, departments }: Props) {
    const { enums } = usePage().props;
    const form = useForm({
        // '' dikirim sebagai null oleh middleware ConvertEmptyStringsToNull Laravel.
        department_id: row.department_id?.toString() ?? '',
        phone: row.phone ?? '',
    });

    return (
        <MasterForm title="Edit user" back={route('settings.users.index')} processing={form.processing}
            errors={form.errors} onSubmit={() => form.put(route('settings.users.update', row.id))}>
            <ReadOnly label="Nama" value={row.name} />
            <ReadOnly label="Email" value={row.email} />
            <ReadOnly label="Role" value={enums.user_role.find((r) => r.value === row.role)?.label ?? row.role} />
            <div className="max-md:hidden" aria-hidden />
            <Field label="Departemen" error={form.errors.department_id}>
                {(c) => (
                    <Select
                        {...c}
                        name="department_id"
                        placeholder="Tanpa departemen"
                        options={departments.map((d) => ({ value: d.id, label: d.deleted ? `${d.name} (dihapus)` : d.name }))}
                        value={form.data.department_id}
                        onChange={(e) => form.setData('department_id', e.target.value)}
                    />
                )}
            </Field>
            <Field label="Telepon" error={form.errors.phone}>
                {(c) => <Input {...c} type="tel" name="phone" autoComplete="off" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} />}
            </Field>
        </MasterForm>
    );
}
