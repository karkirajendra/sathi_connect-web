import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import type { ChatSignal } from '../types/chat';

declare global {
    interface Window {
        Pusher: typeof Pusher;
    }
}

window.Pusher = Pusher;

export type RealtimeStatus = 'live' | 'polling' | 'denied';

export interface RealtimeHandlers {
    onStatus(status: RealtimeStatus): void;
    onMessage(signal: ChatSignal): void;
    onNotification(): void;
}

export function connectUserRealtime(userId: number, handlers: RealtimeHandlers) {
    const key = import.meta.env.VITE_REVERB_APP_KEY;
    if (!key) {
        handlers.onStatus('polling');
        return null;
    }

    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    const echo = new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
        wsPort: Number(import.meta.env.VITE_REVERB_PORT || 80),
        wssPort: Number(import.meta.env.VITE_REVERB_PORT || 443),
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME || window.location.protocol.replace(':', '')) === 'https',
        enabledTransports: ['ws', 'wss'],
        authEndpoint: '/api/v1/user/broadcasting/auth',
        auth: {
            headers: csrf ? { 'X-CSRF-TOKEN': csrf } : {},
        },
    });

    const connection = echo.connector.pusher.connection;
    connection.bind('state_change', ({ current }: { current: string }) => {
        handlers.onStatus(current === 'connected' ? 'live' : 'polling');
    });
    connection.bind('error', () => handlers.onStatus('polling'));

    const channel = echo.private(`user.${userId}`);
    channel.error((error: { status?: number }) => {
        if (error.status === 401 || error.status === 403) {
            handlers.onStatus('denied');
            echo.disconnect();
        } else {
            handlers.onStatus('polling');
        }
    });
    channel.listen('.message.created', (signal: ChatSignal) => handlers.onMessage(signal));
    channel.listen('.message.deleted', (signal: ChatSignal) => handlers.onMessage(signal));
    channel.listen('.notification.created', () => handlers.onNotification());

    return {
        disconnect: () => echo.disconnect(),
    };
}
