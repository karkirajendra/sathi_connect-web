import type { UserNotification } from '../types/notification';
import { labelize } from './format';

export interface NotificationView {
    title: string;
    detail: string;
    href: string;
    /** Reload the whole page so shared props (identity flags, banners) refresh. */
    fullReload?: boolean;
}

const activityText: Record<string, string> = {
    join_requested: 'New request to join',
    seat_requested: 'New seat request for',
    seat_booked: 'Seat instantly booked on',
    ride_status: 'Trip update:',
    poll_created: 'New poll in',
    photos_added: 'New photos from',
    repeat_published: 'New date for a plan you joined:',
    ride_alert_matched: 'A ride matches your saved route:',
    waitlist_spot_open: 'A spot opened — request it now:',
    reminder_day: 'Coming up:',
    reminder_soon: 'Starting within the hour:',
    complete_nudge: 'Mark it complete so members can leave reviews:',
    auto_completed: 'Completed — you can now leave reviews for',
    member_left: 'A member left',
    request_accepted: 'Your request was accepted:',
    request_rejected: 'Your request was declined:',
    member_removed: 'You were removed from',
    cancelled: 'Cancelled:',
    cancelled_by_moderator: 'Cancelled by a moderator:',
};

const str = (value: unknown): string => (typeof value === 'string' ? value : '');
const num = (value: unknown): number | null => (typeof value === 'number' || (typeof value === 'string' && /^\d+$/.test(value)) ? Number(value) : null);

/** One place that turns a stored notification into a title, a line of detail and where clicking it goes. */
export function describeNotification(n: UserNotification): NotificationView {
    const d = n.payload ?? {};
    const type = n.type || str(d.type);
    const [group, event = ''] = type.split('.');

    if (type === 'message.created') {
        const id = num(d.conversation_id);
        return { title: 'New message', detail: 'Open the conversation to read it.', href: id ? `/app/messages?conversation=${id}` : '/app/messages' };
    }

    if (group === 'activity') {
        const id = num(d.activity_id);
        const title = `${activityText[event] ?? labelize(event)} ${str(d.activity_title)}`.trim();
        // Hosts answer requests from the request inbox; everyone else lands on the plan (rides redirect to their page).
        const href = event === 'join_requested' || event === 'seat_requested' ? '/app/requests' : id ? `/app/activities/${id}` : '/app/my-activities';
        return { title, detail: str(d.reason), href };
    }

    if (group === 'connection') {
        const actor = (d.actor ?? {}) as { id?: number; username?: string };
        const who = actor.username ? `@${actor.username}` : 'Someone';
        if (event === 'requested') return { title: `${who} wants to connect`, detail: 'Accept or decline in Connections.', href: '/app/connections' };
        if (event === 'accepted') return { title: `${who} accepted your request`, detail: 'You can now message each other.', href: actor.id ? `/app/people/${actor.id}` : '/app/connections' };
        return { title: `Connection ${labelize(event).toLowerCase()}`, detail: '', href: '/app/connections' };
    }

    if (type === 'identity.approved') return { title: 'Your identity is verified', detail: 'You can now host, join plans, share rides and message people.', href: '/app/verification', fullReload: true };
    if (type === 'identity.rejected') return { title: "Your verification wasn't approved", detail: str(d.reason) || 'Open to see why and submit again.', href: '/app/verification', fullReload: true };

    if (group === 'report') return { title: `Your report is ${labelize(event).toLowerCase()}`, detail: 'Thank you for helping keep SathiConnect safe.', href: '/app/reports' };

    return { title: labelize(type || 'notification'), detail: '', href: '/app/notifications' };
}
