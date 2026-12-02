export interface UserNotification {
    id: string;
    type: string;
    data: Record<string, unknown>;
    read_at: string | null;
    created_at: string;
}

export interface NotificationResponse {
    data: UserNotification[];
    meta: {
        unread_count: number;
        current_page?: number;
        last_page?: number;
    };
}
