// Display helpers. The API stores and returns UTC (`…Z`); people read times in
// their browser's zone, which for this Nepal-focused app is normally Asia/Kathmandu.

const dateTime = new Intl.DateTimeFormat(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
const dateOnly = new Intl.DateTimeFormat(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
const timeOnly = new Intl.DateTimeFormat(undefined, { hour: 'numeric', minute: '2-digit' });

export function formatDateTime(iso: string | null | undefined): string {
    return iso ? dateTime.format(new Date(iso)) : '—';
}

export function formatDate(iso: string | null | undefined): string {
    return iso ? dateOnly.format(new Date(iso)) : '—';
}

export function formatTime(iso: string | null | undefined): string {
    return iso ? timeOnly.format(new Date(iso)) : '—';
}

export function formatRange(startIso: string, endIso: string): string {
    const start = new Date(startIso);
    const end = new Date(endIso);
    const sameDay = start.toDateString() === end.toDateString();

    return sameDay ? `${dateTime.format(start)} – ${timeOnly.format(end)}` : `${dateTime.format(start)} – ${dateTime.format(end)}`;
}

export function relativeTime(iso: string | null | undefined): string {
    if (!iso) return '';
    const seconds = Math.round((new Date(iso).getTime() - Date.now()) / 1000);
    const rtf = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });
    const units: [Intl.RelativeTimeFormatUnit, number][] = [['day', 86400], ['hour', 3600], ['minute', 60]];
    for (const [unit, size] of units) {
        if (Math.abs(seconds) >= size) return rtf.format(Math.round(seconds / size), unit);
    }

    return rtf.format(seconds, 'second');
}

/** Amounts are integer paisa (minor units). */
export function formatMoney(minor: number | null | undefined, currency = 'NPR'): string {
    if (minor === null || minor === undefined) return '—';

    return `${currency} ${(minor / 100).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;
}

export function toMinor(major: string | number | null | undefined): number | null {
    if (major === null || major === undefined || major === '') return null;
    const value = Math.round(Number(major) * 100);

    return Number.isFinite(value) ? value : null;
}

export function toMajor(minor: number | null | undefined): string {
    return minor === null || minor === undefined ? '' : String(minor / 100);
}

/** `<input type="datetime-local">` value (browser-local) → ISO 8601 UTC for the API. */
export function localInputToIso(value: string): string | null {
    if (!value) return null;
    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date.toISOString();
}

/** ISO instant → `<input type="datetime-local">` value in the browser's zone. */
export function isoToLocalInput(iso: string | null | undefined): string {
    if (!iso) return '';
    const date = new Date(iso);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

export function labelize(value: string | null | undefined): string {
    if (!value) return '';

    return value.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
}

export function initials(name: string | null | undefined): string {
    return (name ?? '?').split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]?.toUpperCase()).join('') || '?';
}
