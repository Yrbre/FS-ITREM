const dmy = new Intl.DateTimeFormat('id-ID', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });

/** "2026-11-24" → "Sen, 24 Nov 2026". Dibaca sebagai UTC agar zona waktu browser tidak menggeser hari. */
export const formatDate = (ymd: string): string => dmy.format(new Date(`${ymd}T00:00:00Z`));

const ymdJakarta = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' });
const dmyTime = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' });

/** Hari ini di Asia/Jakarta (zona aplikasi), "Y-m-d". */
export const today = (): string => ymdJakarta.format(new Date());

/** "2026-12-01", -7 → "2026-11-24". */
export const addDays = (ymd: string, days: number): string => {
    const d = new Date(`${ymd}T00:00:00Z`);
    d.setUTCDate(d.getUTCDate() + days);
    return d.toISOString().slice(0, 10);
};

/** Selisih hari dari hari ini ke `ymd` (negatif = sudah lewat). */
export const daysFromToday = (ymd: string): number => (Date.parse(`${ymd}T00:00:00Z`) - Date.parse(`${today()}T00:00:00Z`)) / 86_400_000;

/** Timestamp ISO dari Laravel → "24 Nov 2026 09.00" (WIB). */
export const formatDateTime = (iso: string): string => dmyTime.format(new Date(iso));

const monthLong = new Intl.DateTimeFormat('id-ID', { month: 'long', timeZone: 'UTC' });
const monthShort = new Intl.DateTimeFormat('id-ID', { month: 'short', timeZone: 'UTC' });

/** Nama bulan Indonesia, indeks 0 = Januari. */
export const MONTHS = Array.from({ length: 12 }, (_, i) => monthLong.format(new Date(Date.UTC(2000, i, 1))));

/** (12, 2026) → "Desember 2026"; `short` → "Des 2026". */
export const formatPeriod = (month: number, year: number, short = false): string =>
    `${short ? monthShort.format(new Date(Date.UTC(2000, month - 1, 1))) : MONTHS[month - 1]} ${year}`;

const num1 = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });

/** 1_258_291 → "1,2 MB"; 348_160 → "340 KB". */
export const formatSize = (bytes: number): string =>
    bytes >= 1024 * 1024 ? `${num1.format(bytes / 1024 / 1024)} MB` : `${num1.format(Math.max(1, bytes / 1024))} KB`;
