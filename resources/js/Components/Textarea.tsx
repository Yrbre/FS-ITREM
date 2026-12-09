import type { TextareaHTMLAttributes } from 'react';
import { controlClass } from '@/Components/Input';

export type TextareaProps = TextareaHTMLAttributes<HTMLTextAreaElement>;

export default function Textarea({ className = '', rows = 4, ...props }: TextareaProps) {
    return <textarea rows={rows} {...props} className={`py-3 ${controlClass} ${className}`} />;
}
