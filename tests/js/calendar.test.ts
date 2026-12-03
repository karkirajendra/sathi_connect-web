import { describe, expect, it } from 'vitest';
import { directionsUrl, googleCalendarUrl } from '../../resources/js/utils/calendar';

describe('calendar links', () => {
    const event = { uid: 'a@x', title: 'Hike, & tea', startsAt: '2026-12-05T00:15:00Z', endsAt: '2026-12-05T06:15:00Z', location: 'Budhanilkantha', details: 'Meet at the gate', url: 'https://example.test/app/activities/1' };

    it('builds a Google Calendar link with UTC stamps and encoded text', () => {
        const url = new URL(googleCalendarUrl(event));
        expect(url.hostname).toBe('calendar.google.com');
        expect(url.searchParams.get('dates')).toBe('20261205T001500Z/20261205T061500Z');
        expect(url.searchParams.get('text')).toBe('Hike, & tea');
    });

    it('opens directions to the coordinates only', () => {
        expect(directionsUrl(27.77, 85.36)).toBe('https://www.google.com/maps/dir/?api=1&destination=27.77,85.36');
    });
});
