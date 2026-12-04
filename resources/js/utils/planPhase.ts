/**
 * Where a plan is in its life, combining the stored status with the clock.
 * The server keeps a finished plan "published" until the host marks it
 * completed, so the UI shows "Happening now" / "Ended" for clarity.
 */
export type PlanPhase = 'draft' | 'upcoming' | 'live' | 'ended' | 'completed' | 'cancelled';

export function planPhase(plan: { status: string; starts_at: string; ends_at: string }, now: Date = new Date()): PlanPhase {
    if (plan.status !== 'published') return plan.status as PlanPhase;
    if (new Date(plan.ends_at) <= now) return 'ended';
    if (new Date(plan.starts_at) <= now) return 'live';
    return 'upcoming';
}

export const PHASE_LABEL: Record<PlanPhase, string> = {
    draft: 'Draft',
    upcoming: 'Upcoming',
    live: 'Happening now',
    ended: 'Ended',
    completed: 'Completed',
    cancelled: 'Cancelled',
};

/** Hours after the end time before the server completes a plan by itself (deviation D8). */
export const AUTO_COMPLETE_AFTER_HOURS = 24;
