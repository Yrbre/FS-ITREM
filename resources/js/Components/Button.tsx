import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { ButtonHTMLAttributes, ReactNode } from 'react';

export type ButtonVariant = 'primary' | 'secondary' | 'ghost' | 'danger' | 'icon' | 'compact';

const variants: Record<ButtonVariant, string> = {
    primary: 'h-11 px-5 text-body bg-primary text-primary-fg font-medium hover:bg-primary-hover',
    secondary: 'h-11 px-5 text-body bg-surface-2 border border-line text-ink hover:bg-shell',
    ghost: 'h-11 px-3 text-body text-ink-2 hover:text-ink hover:bg-surface-2',
    danger: 'h-11 px-5 text-body bg-danger-bg text-danger-fg font-medium hover:brightness-95',
    icon: 'size-12 text-body bg-surface text-ink-2 hover:bg-surface-2 hover:text-ink',
    // Aksi di sel tabel compact: tinggi 32px; tanpa teks = tombol ikon 32x32.
    compact: 'h-8 min-w-8 px-2 text-caption text-ink-2 hover:text-ink hover:bg-surface-2',
};

export const buttonClass = (variant: ButtonVariant = 'primary', className = '') =>
    `inline-flex shrink-0 items-center justify-center gap-2 rounded-ctrl transition duration-150 ease-out cursor-pointer active:scale-[0.98] disabled:pointer-events-none disabled:opacity-40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:ring-offset-shell ${variants[variant]} ${className}`;

type CommonProps = {
    variant?: ButtonVariant;
    icon?: LucideIcon;
    className?: string;
    children?: ReactNode;
};

type AsLink = CommonProps & { href: string } & Omit<InertiaLinkProps, 'href' | 'className' | 'children'>;
type AsButton = CommonProps & { href?: undefined } & Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'className' | 'children'>;

/** Dengan `href` dirender sebagai `<Link>` Inertia. Varian `icon` wajib diberi `aria-label`. */
export type ButtonProps = AsLink | AsButton;

export default function Button({ variant = 'primary', icon: Icon, className, children, ...rest }: ButtonProps) {
    const content = (
        <>
            {Icon && <Icon className={variant === 'icon' ? 'size-[22px]' : variant === 'compact' ? 'size-4' : 'size-5'} strokeWidth={1.75} aria-hidden />}
            {children}
        </>
    );
    const cls = buttonClass(variant, className);

    if (rest.href !== undefined) {
        return (
            <Link {...rest} className={cls}>
                {content}
            </Link>
        );
    }
    const { type = 'button', ...buttonProps } = rest;
    return (
        <button type={type} {...buttonProps} className={cls}>
            {content}
        </button>
    );
}
