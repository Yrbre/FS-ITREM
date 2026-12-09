import type { InputHTMLAttributes } from 'react';

export const controlClass =
    'w-full rounded-ctrl border border-line bg-surface-2 px-4 text-body text-ink placeholder:text-muted outline-none transition duration-150 ease-out focus:border-accent focus:ring-2 focus:ring-accent/25 disabled:opacity-50 aria-[invalid=true]:border-danger-fg';

export type InputProps = InputHTMLAttributes<HTMLInputElement>;

export default function Input({ className = '', ...props }: InputProps) {
    return <input {...props} className={`h-12 ${controlClass} ${className}`} />;
}
