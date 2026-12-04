import { describe, expect, it } from 'vitest';
import { planPhase } from '../../resources/js/utils/planPhase';

const now = new Date('2026-06-01T12:00:00Z');
const plan = (status: string, starts: string, ends: string) => ({ status, starts_at: starts, ends_at: ends });

describe('planPhase', () => {
    it('reads a published plan by its dates', () => {
        expect(planPhase(plan('published', '2026-06-02T08:00:00Z', '2026-06-02T12:00:00Z'), now)).toBe('upcoming');
        expect(planPhase(plan('published', '2026-06-01T10:00:00Z', '2026-06-01T14:00:00Z'), now)).toBe('live');
        expect(planPhase(plan('published', '2026-05-31T08:00:00Z', '2026-06-01T12:00:00Z'), now)).toBe('ended');
    });

    it('keeps final and draft statuses regardless of dates', () => {
        expect(planPhase(plan('completed', '2026-05-30T08:00:00Z', '2026-05-30T12:00:00Z'), now)).toBe('completed');
        expect(planPhase(plan('cancelled', '2026-06-02T08:00:00Z', '2026-06-02T12:00:00Z'), now)).toBe('cancelled');
        expect(planPhase(plan('draft', '2026-05-30T08:00:00Z', '2026-05-30T12:00:00Z'), now)).toBe('draft');
    });
});
