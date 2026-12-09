import type { Option } from '@/types/models';

/** Opsi master → `SelectOption`; master yang terhapus tetap tampil dengan penanda. */
export const toOptions = (list: Option[]) => list.map((o) => ({ value: o.id, label: o.deleted ? `${o.name} (dihapus)` : o.name }));
