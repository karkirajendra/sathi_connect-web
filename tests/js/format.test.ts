import { describe, expect, it } from 'vitest';
import { formatMoney, isoToLocalInput, labelize, localInputToIso, toMajor, toMinor } from '../../resources/js/utils/format';

describe('money in paisa', () => {
    it('converts rupees to paisa and back without float drift', () => {
        expect(toMinor('1250.5')).toBe(125050);
        expect(toMinor(0.1 + 0.2)).toBe(30);
        expect(toMinor('')).toBeNull();
        expect(toMinor('abc')).toBeNull();
        expect(toMajor(125050)).toBe('1250.5');
        expect(toMajor(null)).toBe('');
    });

    it('formats amounts with the currency', () => {
        expect(formatMoney(150000)).toMatch(/^NPR 1,?500$/);
        expect(formatMoney(null)).toBe('—');
    });
});

describe('datetime-local inputs (Asia/Kathmandu, UTC+5:45)', () => {
    it('turns the local wall time into a UTC instant for the API', () => {
        expect(localInputToIso('2026-12-05T06:00')).toBe('2026-12-05T00:15:00.000Z');
        expect(localInputToIso('')).toBeNull();
        expect(localInputToIso('not a date')).toBeNull();
    });

    it('round-trips an instant back to the same input value', () => {
        expect(isoToLocalInput('2026-12-05T00:15:00Z')).toBe('2026-12-05T06:00');
        expect(isoToLocalInput(localInputToIso('2026-01-31T23:45'))).toBe('2026-01-31T23:45');
        expect(isoToLocalInput(null)).toBe('');
    });
});

describe('labelize', () => {
    it('makes enum values readable', () => {
        expect(labelize('cancelled_by_moderator')).toBe('Cancelled by moderator');
        expect(labelize(null)).toBe('');
    });
});
