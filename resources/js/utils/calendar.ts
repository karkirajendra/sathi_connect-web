/*
 * "Add to calendar" and "Get directions" for a plan. Everything is built in
 * the browser: the .ics file is generated locally and the Google links only
 * open when the member clicks them (nothing is sent anywhere in advance).
 */
export interface CalendarEvent {
    uid: string;
    title: string;
    startsAt: string; // ISO 8601
    endsAt: string;
    location: string;
    details: string;
    url: string;
}

/** 20261203T101500Z */
const stamp = (iso: string): string => new Date(iso).toISOString().replace(/[-:]/g, '').replace(/\.\d{3}/, '');

/** RFC 5545 text escaping + 75-octet line folding. */
const esc = (value: string): string => value.replace(/\\/g, '\\\\').replace(/\n/g, '\\n').replace(/([,;])/g, '\\$1');
function fold(line: string): string {
    const parts: string[] = [];
    for (let i = 0; i < line.length; i += 73) parts.push((i ? ' ' : '') + line.slice(i, i + 73));
    return parts.join('\r\n');
}

export function googleCalendarUrl(event: CalendarEvent): string {
    const params = new URLSearchParams({
        action: 'TEMPLATE',
        text: event.title,
        dates: `${stamp(event.startsAt)}/${stamp(event.endsAt)}`,
        details: `${event.details}\n\n${event.url}`,
        location: event.location,
    });
    return `https://calendar.google.com/calendar/render?${params.toString()}`;
}

export function downloadIcs(event: CalendarEvent): void {
    const lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//SathiConnect//Plans//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        `UID:${event.uid}`,
        `DTSTAMP:${stamp(new Date().toISOString())}`,
        `DTSTART:${stamp(event.startsAt)}`,
        `DTEND:${stamp(event.endsAt)}`,
        `SUMMARY:${esc(event.title)}`,
        `LOCATION:${esc(event.location)}`,
        `DESCRIPTION:${esc(`${event.details}\n\n${event.url}`)}`,
        `URL:${event.url}`,
        'BEGIN:VALARM',
        'TRIGGER:-PT1H',
        'ACTION:DISPLAY',
        `DESCRIPTION:${esc(event.title)}`,
        'END:VALARM',
        'END:VEVENT',
        'END:VCALENDAR',
    ].map(fold);
    const blob = new Blob([lines.join('\r\n') + '\r\n'], { type: 'text/calendar;charset=utf-8' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `${event.title.replace(/[^\w\- ]+/g, '').trim().replace(/\s+/g, '-').toLowerCase() || 'plan'}.ics`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}

/** Opens turn-by-turn directions in Google Maps (app on phones, web elsewhere). */
export function directionsUrl(latitude: number, longitude: number): string {
    return `https://www.google.com/maps/dir/?api=1&destination=${latitude},${longitude}`;
}
