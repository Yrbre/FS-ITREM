import type { SelectHTMLAttributes } from 'react';
import { controlClass } from '@/Components/Input';

export type SelectOption = { value: string | number; label: string };

export type SelectProps = SelectHTMLAttributes<HTMLSelectElement> & {
    options: SelectOption[];
    /** Opsi kosong di awal, mis. "Semua kategori". */
    placeholder?: string;
};

export default function Select({ options, placeholder, className = '', ...props }: SelectProps) {
    return (
        <select {...props} className={`h-12 cursor-pointer ${controlClass} ${className}`}>
            {placeholder !== undefined && <option value="">{placeholder}</option>}
            {options.map((o) => (
                <option key={o.value} value={o.value}>
                    {o.label}
                </option>
            ))}
        </select>
    );
}
