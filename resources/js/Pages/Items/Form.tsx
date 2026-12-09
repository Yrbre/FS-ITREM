import { useForm } from '@inertiajs/react';
import Field from '@/Components/Field';
import Input from '@/Components/Input';
import MasterForm from '@/Components/MasterForm';
import ScheduleInput from '@/Components/ScheduleInput';
import Select from '@/Components/Select';
import Textarea from '@/Components/Textarea';
import { toOptions } from '@/lib/options';
import type { ItemDetail, ItemOptions, Option } from '@/types/models';

type Props = {
    item: (ItemDetail & { schedules: number[] }) | null;
    options: ItemOptions;
    overdue_interval: number;
};


export default function Form({ item, options, overdue_interval }: Props) {
    const form = useForm({
        name: item?.name ?? '',
        // '' dikirim sebagai null oleh middleware ConvertEmptyStringsToNull Laravel.
        category_id: item?.category_id.toString() ?? '',
        vendor_id: item?.vendor_id?.toString() ?? '',
        department_id: item?.department_id?.toString() ?? '',
        pic_id: item?.pic_id.toString() ?? '',
        start_date: item?.start_date ?? '',
        expiry_date: item?.expiry_date ?? '',
        notes: item?.notes ?? '',
        schedules: [...(item?.schedules ?? [])].sort((a, b) => b - a),
    });
    const { data, setData, errors } = form;

    const submit = () => (item ? form.put(route('items.update', item.id)) : form.post(route('items.store')));

    const select = (key: 'category_id' | 'vendor_id' | 'department_id' | 'pic_id', label: string, list: Option[], placeholder: string, required = false) => (
        <Field label={label} error={errors[key]}>
            {(c) => (
                <Select
                    {...c}
                    name={key}
                    required={required}
                    placeholder={placeholder}
                    options={toOptions(list)}
                    value={data[key]}
                    onChange={(e) => setData(key, e.target.value)}
                />
            )}
        </Field>
    );

    return (
        <MasterForm
            title={item ? 'Edit item' : 'Tambah item'}
            back={item ? route('items.show', item.id) : route('items.index')}
            processing={form.processing}
            errors={errors}
            onSubmit={submit}
        >
            <Field label="Nama item" error={errors.name} className="md:col-span-2">
                {(c) => (
                    <Input
                        {...c}
                        name="name"
                        required
                        maxLength={150}
                        autoFocus={!item}
                        autoComplete="off"
                        placeholder="mis. SSL Wildcard *.company.co.id…"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                )}
            </Field>
            {select('category_id', 'Kategori', options.categories, 'Pilih kategori', true)}
            {select('pic_id', 'PIC', options.pics, 'Pilih PIC', true)}
            {select('vendor_id', 'Vendor', options.vendors, 'Tanpa vendor')}
            {select('department_id', 'Departemen', options.departments, 'Tanpa departemen')}
            <Field label="Tanggal mulai" error={errors.start_date}>
                {(c) => (
                    <Input
                        {...c}
                        type="date"
                        name="start_date"
                        max={data.expiry_date || undefined}
                        value={data.start_date}
                        onChange={(e) => setData('start_date', e.target.value)}
                    />
                )}
            </Field>
            <Field label="Tanggal expired" error={errors.expiry_date}>
                {(c) => (
                    <Input
                        {...c}
                        type="date"
                        name="expiry_date"
                        required
                        min={data.start_date || undefined}
                        value={data.expiry_date}
                        onChange={(e) => setData('expiry_date', e.target.value)}
                    />
                )}
            </Field>
            <div className="md:col-span-2">
                <ScheduleInput
                    value={data.schedules}
                    onChange={(v) => setData('schedules', v)}
                    expiryDate={data.expiry_date}
                    overdueInterval={overdue_interval}
                    errors={errors}
                    clearErrors={(...fields) => form.clearErrors(...(fields as Parameters<typeof form.clearErrors>))}
                />
            </div>
            <Field label="Catatan" error={errors.notes} className="md:col-span-2">
                {(c) => <Textarea {...c} name="notes" rows={3} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />}
            </Field>
        </MasterForm>
    );
}
