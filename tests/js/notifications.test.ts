import { describe, expect, it } from 'vitest';
import { describeNotification } from '../../resources/js/utils/notifications';
import type { UserNotification } from '../../resources/js/types/notification';

const n = (type: string, payload: Record<string, unknown> = {}): UserNotification => ({ id: 'x', type, payload, read_at: null, created_at: '2026-12-03T00:00:00Z' });

describe('describeNotification', () => {
    it('never shows message text, only where to read it', () => {
        const view = describeNotification(n('message.created', { conversation_id: 7, body: 'secret text' }));
        expect(view.title).toBe('New message');
        expect(JSON.stringify(view)).not.toContain('secret text');
        expect(view.href).toBe('/app/messages?conversation=7');
    });

    it('sends hosts to the request inbox and members to the plan', () => {
        expect(describeNotification(n('activity.join_requested', { activity_id: 4, activity_title: 'Hike' })).href).toBe('/app/requests');
        const accepted = describeNotification(n('activity.request_accepted', { activity_id: 4, activity_title: 'Hike' }));
        expect(accepted).toMatchObject({ title: 'Your request was accepted: Hike', href: '/app/activities/4' });
    });

    it('has text for the newer plan events', () => {
        for (const [event, text] of [['poll_created', 'New poll in'], ['photos_added', 'New photos from'], ['repeat_published', 'New date'], ['ride_status', 'Trip update:']]) {
            expect(describeNotification(n(`activity.${event}`, { activity_id: 1, activity_title: 'Ride' })).title).toContain(text);
        }
    });

    it('ignores ids that are not numbers', () => {
        expect(describeNotification(n('activity.cancelled', { activity_id: '../admin', activity_title: 'X' })).href).toBe('/app/my-activities');
    });

    it('reloads the page after an identity decision so shared flags refresh', () => {
        expect(describeNotification(n('identity.approved')).fullReload).toBe(true);
    });
});
