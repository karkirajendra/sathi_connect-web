export interface Conversation {
    id: number;
    kind: 'direct' | 'activity';
    title: string;
    /** The other person in a direct chat; null for activity groups. */
    peer: { id: number; username: string; display_name: string; avatar_url: string | null } | null;
    activity_id: number | null;
    connection_id: number | null;
    writable: boolean;
    unread_count: number;
    joined_at: string;
    last_read_message_id: number | null;
    last_message: {
        id: number;
        preview: string;
        is_own: boolean;
        created_at: string;
    } | null;
}

export interface ChatMessage {
    id: number;
    conversation_id: number;
    sender: {
        id: number;
        username?: string;
        display_name?: string;
        avatar_url?: string | null;
    };
    is_own: boolean;
    body: string | null;
    deleted: boolean;
    client_message_id: string | null;
    created_at: string;
}

export interface ApiEnvelope<T> {
    data: T;
}

export interface MessagePage {
    data: ChatMessage[];
    meta: {
        next_before_id: number | null;
        has_more_after: boolean;
    };
}

export interface ChatSignal {
    type: 'message.created' | 'message.deleted' | 'notification.created';
    conversation_id?: number;
    message_id?: number;
}
