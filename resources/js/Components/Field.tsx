import { useId } from 'react';
import type { ReactNode } from 'react';

/** Atribut yang disebar ke kontrol agar label, hint & error terhubung untuk pembaca layar. */
export type FieldControlProps = {
    id: string;
    'aria-invalid': boolean;
    'aria-describedby': string | undefined;
};

export type FieldProps = {
    label: string;
    error?: string;
    hint?: string;
    className?: string;
    children: (control: FieldControlProps) => ReactNode;
};

/** Pemakaian: `<Field label="Email" error={errors.email}>{(c) => <Input {...c} />}</Field>` */
export default function Field({ label, error, hint, className = '', children }: FieldProps) {
    const id = useId();
    const describedBy = [hint && `${id}-hint`, error && `${id}-error`].filter(Boolean).join(' ') || undefined;

    return (
        <div className={`flex flex-col gap-2 ${className}`}>
            <label htmlFor={id} className="text-caption text-ink-2">
                {label}
            </label>
            {children({ id, 'aria-invalid': Boolean(error), 'aria-describedby': describedBy })}
            {hint && (
                <p id={`${id}-hint`} className="text-caption text-muted">
                    {hint}
                </p>
            )}
            {error && (
                <p id={`${id}-error`} className="text-caption text-danger-fg">
                    {error}
                </p>
            )}
        </div>
    );
}
