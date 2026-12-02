import type { ApiEnvelope, ChatMessage, Conversation, MessagePage } from '../types/chat';

export class ChatApiError extends Error {
    constructor(message: string, public readonly status: number) {
        super(message);
        this.name = 'ChatApiError';
    }
}

const base = '/api/v1/user';

async function request<T>(path: string, init: RequestInit = {}): Promise<T> {
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    const method = init.method?.toUpperCase() ?? 'GET';
    const headers = new Headers(init.headers);
    headers.set('Accept', 'application/json');

    if (init.body) headers.set('Content-Type', 'application/json');
    if (method !== 'GET' && csrf) headers.set('X-CSRF-TOKEN', csrf);

    let response: Response;
    try {
        response = await fetch(`${base}${path}`, {
            ...init,
            headers,
            credentials: 'same-origin',
        });
    } catch {
        throw new ChatApiError('Network unavailable. Your message has not been confirmed.', 0);
    }

    if (response.status === 204) return undefined as T;

    const payload = await response.json().catch(() => null) as { message?: string } | null;
    if (!response.ok) {
        throw new ChatApiError(payload?.message ?? 'That request could not be completed.', response.status);
    }

    return payload as T;
}

export const chatService = {
    async conversations(): Promise<Conversation[]> {
        const response = await request<ApiEnvelope<Conversation[]>>('/conversations');
        return response.data;
    },

    conversation(id: number): Promise<ApiEnvelope<{ id: number; kind: string; title: string; writable: boolean; unread_count: number }>> {
        return request(`/conversations/${id}`);
    },

    history(id: number, cursor?: { afterId?: number; beforeId?: number }): Promise<MessagePage> {
        const params = new URLSearchParams({ limit: '50' });
        if (cursor?.afterId) params.set('after_id', String(cursor.afterId));
        if (cursor?.beforeId) params.set('before_id', String(cursor.beforeId));

        return request(`/conversations/${id}/messages?${params.toString()}`);
    },

    async send(id: number, body: string): Promise<ChatMessage> {
        const clientMessageId = globalThis.crypto?.randomUUID?.() ?? fallbackUuid();
        const requestBody = JSON.stringify({ client_message_id: clientMessageId, body });
        let lastError: unknown;

        // Reuse the same client UUID after a network failure, so an ambiguous
        // first response cannot create duplicate messages on retry.
        for (let attempt = 0; attempt < 2; attempt += 1) {
            try {
                const response = await request<ApiEnvelope<ChatMessage>>(`/conversations/${id}/messages`, {
                    method: 'POST',
                    body: requestBody,
                });
                return response.data;
            } catch (error) {
                lastError = error;
                if (!(error instanceof ChatApiError) || error.status !== 0 || attempt === 1) throw error;
            }
        }

        throw lastError;
    },

    markRead(id: number, messageId: number): Promise<ApiEnvelope<{ last_read_message_id: number; unread_count: number }>> {
        return request(`/conversations/${id}/read`, {
            method: 'POST',
            body: JSON.stringify({ message_id: messageId }),
        });
    },

    remove(id: number, messageId: number): Promise<void> {
        return request(`/conversations/${id}/messages/${messageId}`, { method: 'DELETE' });
    },
};

function fallbackUuid(): string {
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
        const random = Math.floor(Math.random() * 16);
        return (char === 'x' ? random : (random & 0x3) | 0x8).toString(16);
    });
}
