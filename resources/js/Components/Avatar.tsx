export type AvatarProps = {
    name: string;
    /** Ukuran; default 44px. */
    className?: string;
};

const initials = (name: string) =>
    name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase() ?? '')
        .join('');

export default function Avatar({ name, className = 'size-11' }: AvatarProps) {
    return (
        <span
            className={`grid shrink-0 place-items-center rounded-full bg-neutral-bg text-caption font-medium text-ink ${className}`}
            title={name}
            aria-hidden
        >
            {initials(name)}
        </span>
    );
}
