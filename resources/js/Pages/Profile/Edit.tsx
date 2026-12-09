import { Head, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { FormEvent } from 'react';
import Button from '@/Components/Button';
import Card from '@/Components/Card';
import Field from '@/Components/Field';
import Input from '@/Components/Input';
import Select from '@/Components/Select';
import type { Option, ProfileUser } from '@/types/models';

type Props = { user: ProfileUser; departments: Required<Option>[] };

export default function Edit({ user, departments }: Props) {
    const { enums } = usePage().props;
    const profile = useForm({
        name: user.name,
        email: user.email,
        phone: user.phone ?? '',
        // '' dikirim sebagai null oleh middleware ConvertEmptyStringsToNull Laravel.
        department_id: user.department_id?.toString() ?? '',
    });

    const profileRef = useRef<HTMLFormElement>(null);
    // Dipicu daftar field yang error (bukan objeknya) agar fokus tidak melompat saat mengetik.
    const profileErrors = Object.keys(profile.errors).join();
    useEffect(() => profileRef.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus(), [profileErrors]);

    const saveProfile = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        profile.put(route('profile.update'), { preserveScroll: true });
    };

    return (
        <>
            <Head title="Profil saya" />
            <h1 className="mb-5 text-display text-ink">Profil saya</h1>

            <div className="grid grid-cols-1 items-start gap-6 xl:grid-cols-[3fr_2fr]">
                <Card title="Data profil">
                    <form ref={profileRef} onSubmit={saveProfile} className="flex flex-col gap-6">
                        <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                            <Field label="Nama" error={profile.errors.name}>
                                {(c) => (
                                    <Input {...c} name="name" required maxLength={100} autoComplete="name" value={profile.data.name}
                                        onChange={(e) => profile.setData('name', e.target.value)} />
                                )}
                            </Field>
                            <Field label="Email" error={profile.errors.email}>
                                {(c) => (
                                    <Input {...c} type="email" name="email" required autoComplete="email" spellCheck={false} value={profile.data.email}
                                        onChange={(e) => profile.setData('email', e.target.value)} />
                                )}
                            </Field>
                            <Field label="Telepon" error={profile.errors.phone}>
                                {(c) => (
                                    <Input {...c} type="tel" name="phone" autoComplete="tel" value={profile.data.phone}
                                        onChange={(e) => profile.setData('phone', e.target.value)} />
                                )}
                            </Field>
                            <Field label="Departemen" error={profile.errors.department_id}>
                                {(c) => (
                                    <Select
                                        {...c}
                                        name="department_id"
                                        placeholder="Tanpa departemen"
                                        options={departments.map((d) => ({ value: d.id, label: d.deleted ? `${d.name} (dihapus)` : d.name }))}
                                        value={profile.data.department_id}
                                        onChange={(e) => profile.setData('department_id', e.target.value)}
                                    />
                                )}
                            </Field>
                            <Field label="Role">
                                {(c) => <Input {...c} name="role" readOnly value={enums.user_role.find((r) => r.value === user.role)?.label ?? user.role} className="text-muted" />}
                            </Field>
                        </div>
                        <div className="flex justify-end border-t border-line pt-5">
                            <Button type="submit" disabled={profile.processing}>
                                {profile.processing ? 'Menyimpan…' : 'Simpan'}
                            </Button>
                        </div>
                    </form>
                </Card>

                <Card title="Password">
                    <p className="text-body text-ink-2">Password dikelola di Bausec.</p>
                </Card>
            </div>
        </>
    );
}
