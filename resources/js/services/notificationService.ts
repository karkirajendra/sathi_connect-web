import type { NotificationResponse, UserNotification } from '../types/notification';

const endpoint = '/api/v1/user/notifications';

async function request<T>(path: string, init: RequestInit = {}): Promise<T> {
    const headers = new Headers(init.headers);
    headers.set('Accept', 'application/json');
    if (init.body) headers.set('Content-Type', 'application/json');
    if (init.method && init.method !== 'GET') {
        const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
        if (token) headers.set('X-CSRF-TOKEN', token);
    }

    let response: Response;
    try {
        response = await fetch(path, { ...init, headers, credentials: 'same-origin' });
    } catch {
        throw new Error('Notifications are temporarily unavailable.');
    }

    if (response.status === 204) return undefined as T;
    const payload = await response.json().catch(() => null) as { message?: string } | null;
    if (!response.ok) throw new Error(payload?.message ?? 'Notifications are temporarily unavailable.');

    return payload as T;
}

export const notificationService = {
    list(perPage = 8): Promise<NotificationResponse> {
        return request(`${endpoint}?per_page=${perPage}`);
    },

    markRead(id: string): Promise<{ data: UserNotification }> {
        return request(`${endpoint}/${id}/read`, { method: 'POST', body: '{}' });
    },

    markAllRead(): Promise<{ data: { marked: number } }> {
        return request(`${endpoint}/read-all`, { method: 'POST', body: '{}' });
    },
};
