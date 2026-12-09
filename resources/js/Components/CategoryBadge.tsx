import { FileText, Globe, KeyRound, Repeat, Server, ShieldCheck, Tag, Wrench } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import Badge from '@/Components/Badge';
import type { Category } from '@/types/models';

// Nama ikon dari config/itrem.php `category_styles`; ikon baru di sana harus ditambah di sini juga.
const ICONS: Record<string, LucideIcon> = {
    'key-round': KeyRound,
    globe: Globe,
    'shield-check': ShieldCheck,
    repeat: Repeat,
    'file-text': FileText,
    server: Server,
    wrench: Wrench,
    tag: Tag,
};

export default function CategoryBadge({ category }: { category: Pick<Category, 'name' | 'style'> }) {
    return (
        <Badge color={category.style.color} icon={ICONS[category.style.icon] ?? Tag}>
            {category.name}
        </Badge>
    );
}
