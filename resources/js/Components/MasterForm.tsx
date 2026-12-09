import { Head } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import type { FormEvent, ReactNode } from 'react';
import Button from '@/Components/Button';
import Card from '@/Components/Card';

export type MasterFormProps = {
    title: string;
    /** URL tombol Batal (index master). */
    back: string;
    processing: boolean;
    /** `form.errors`; saat berubah, field error pertama difokuskan. */
    errors: Record<string, string | undefined>;
    onSubmit: () => void;
    submitLabel?: string;
    children: ReactNode;
};

/** Bingkai form create/edit master data: judul, field, lalu Batal & Simpan. */
export default function MasterForm({ title, back, processing, errors, onSubmit, submitLabel = 'Simpan', children }: MasterFormProps) {
    const ref = useRef<HTMLFormElement>(null);
    const errorKeys = Object.keys(errors).join();
    // Dipicu oleh daftar field yang error (bukan objeknya) agar fokus tidak melompat saat mengetik.
    useEffect(() => ref.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus(), [errorKeys]);

    const submit = (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        onSubmit();
    };

    return (
        <>
            <Head title={title} />
            <Card title={title} className="max-w-3xl">
                <form ref={ref} onSubmit={submit} className="flex flex-col gap-6">
                    <div className="grid grid-cols-1 gap-5 md:grid-cols-2">{children}</div>
                    <div className="flex flex-wrap justify-end gap-2 border-t border-line pt-5">
                        <Button href={back} variant="secondary">
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan…' : submitLabel}
                        </Button>
                    </div>
                </form>
            </Card>
        </>
    );
}
