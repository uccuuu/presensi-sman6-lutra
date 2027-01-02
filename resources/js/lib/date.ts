const WITA_TIME_ZONE = 'Asia/Makassar';

const witaDateFormatter = new Intl.DateTimeFormat('en-CA', {
    timeZone: WITA_TIME_ZONE,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
});

/** Tanggal (YYYY-MM-DD) menurut zona waktu WITA (Asia/Makassar). */
export function todayWita(now: Date = new Date()): string {
    const parts = witaDateFormatter.formatToParts(now);
    const year = parts.find((part) => part.type === 'year')?.value ?? '';
    const month = parts.find((part) => part.type === 'month')?.value ?? '';
    const day = parts.find((part) => part.type === 'day')?.value ?? '';

    return `${year.padStart(4, '0')}-${month.padStart(2, '0')}-${day.padStart(2, '0')}`;
}

/** Bulan berjalan (YYYY-MM) menurut zona waktu WITA (Asia/Makassar). */
export function currentMonthWita(now: Date = new Date()): string {
    return todayWita(now).slice(0, 7);
}
