import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { ChatApiError, chatService } from '../services/chatService';
import { connectUserRealtime, type RealtimeStatus } from '../services/chatRealtime';
import type { ChatMessage, ChatSignal, Conversation } from '../types/chat';

export function useChat(userId: number, initialConversationId: number | null = null) {
    const conversations = ref<Conversation[]>([]);
    const activeConversationId = ref<number | null>(null);
    const messages = ref<ChatMessage[]>([]);
    const realtimeStatus = ref<RealtimeStatus>('polling');
    const notice = ref('');
    const loading = ref(false);
    /** False until the first conversation list arrives (shows a skeleton instead of "No conversations"). */
    const conversationsLoaded = ref(false);
    const sending = ref(false);
    const sessionExpired = ref(false);
    const activeConversation = computed(() => conversations.value.find((item) => item.id === activeConversationId.value) ?? null);
    let realtime: ReturnType<typeof connectUserRealtime> = null;
    let pollTimer: number | undefined;
    let catchupPending = false;
    let noticeTimer: number | undefined;

    function showError(error: unknown) {
        if (error instanceof ChatApiError && error.status === 401) {
            sessionExpired.value = true;
            realtimeStatus.value = 'denied';
            realtime?.disconnect();
        }
        notice.value = error instanceof Error ? error.message : 'Something went wrong. Please try again.';
        window.clearTimeout(noticeTimer);
        noticeTimer = window.setTimeout(() => { notice.value = ''; }, 4500);
    }

    async function refreshConversations() {
        if (sessionExpired.value) return;
        try {
            conversations.value = await chatService.conversations();
            if (activeConversationId.value !== null && !conversations.value.some((item) => item.id === activeConversationId.value)) {
                activeConversationId.value = null;
                messages.value = [];
            }
        } catch (error) {
            showError(error);
        } finally {
            conversationsLoaded.value = true;
        }
    }

    async function loadHistory(conversationId: number, afterId?: number) {
        const response = await chatService.history(conversationId, afterId ? { afterId } : undefined);
        if (activeConversationId.value !== conversationId) return;
        if (!afterId) messages.value = response.data;
        else if (response.data.length) {
            const known = new Set(messages.value.map((message) => message.id));
            messages.value = [...messages.value, ...response.data.filter((message) => !known.has(message.id))]
                .sort((left, right) => left.id - right.id);
        }

        const newestId = messages.value.at(-1)?.id;
        if (newestId) await chatService.markRead(conversationId, newestId);
    }

    async function selectConversation(id: number) {
        activeConversationId.value = id;
        messages.value = [];
        loading.value = true;
        try {
            await Promise.all([
                chatService.conversation(id).then(({ data }) => {
                    const index = conversations.value.findIndex((item) => item.id === id);
                    if (index !== -1) conversations.value[index] = { ...conversations.value[index], writable: data.writable };
                }),
                loadHistory(id),
            ]);
            await refreshConversations();
        } catch (error) {
            showError(error);
            if (error instanceof ChatApiError && error.status === 404) await refreshConversations();
        } finally {
            loading.value = false;
        }
    }

    function closeConversation() {
        activeConversationId.value = null;
        messages.value = [];
    }

    async function catchUp() {
        const conversationId = activeConversationId.value;
        if (!conversationId || catchupPending || sessionExpired.value) return;
        catchupPending = true;
        try {
            const newestId = messages.value.at(-1)?.id;
            await loadHistory(conversationId, newestId);
            await refreshConversations();
        } catch (error) {
            showError(error);
            if (error instanceof ChatApiError && error.status === 404) await refreshConversations();
        } finally {
            catchupPending = false;
        }
    }

    async function onSignal(signal: ChatSignal) {
        if (signal.conversation_id === activeConversationId.value) {
            if (signal.type === 'message.deleted') await loadHistory(signal.conversation_id);
            else await catchUp();
        } else {
            await refreshConversations();
        }
    }

    async function sendMessage(body: string): Promise<boolean> {
        const id = activeConversationId.value;
        if (!id || !activeConversation.value?.writable || !body.trim() || sending.value || sessionExpired.value) return false;
        sending.value = true;
        try {
            const message = await chatService.send(id, body.trim());
            if (activeConversationId.value === id && !messages.value.some((item) => item.id === message.id)) {
                messages.value = [...messages.value, message];
            }
            await refreshConversations();
            return true;
        } catch (error) {
            showError(error);
            if (error instanceof ChatApiError && error.status === 403) await refreshConversations();
            return false;
        } finally {
            sending.value = false;
        }
    }

    async function deleteMessage(messageId: number) {
        const id = activeConversationId.value;
        if (!id) return;
        try {
            await chatService.remove(id, messageId);
            await loadHistory(id);
        } catch (error) {
            showError(error);
        }
    }

    function handleVisibility() {
        if (!document.hidden) {
            void refreshConversations();
            void catchUp();
        }
    }

    onMounted(async () => {
        realtime = connectUserRealtime(userId, {
            onStatus(status) {
                realtimeStatus.value = status;
                if (status === 'live') {
                    void refreshConversations();
                    void catchUp();
                }
            },
            onMessage: (signal) => void onSignal(signal),
            onNotification() {
                window.dispatchEvent(new Event('sathi:notifications-updated'));
                void refreshConversations();
            },
        });

        await refreshConversations();
        if (conversations.value.length && activeConversationId.value === null) {
            const requested = initialConversationId
                ? conversations.value.find((item) => item.id === initialConversationId)
                : undefined;
            await selectConversation((requested ?? conversations.value[0]).id);
        }

        pollTimer = window.setInterval(() => {
            if (!document.hidden && realtimeStatus.value !== 'live' && !sessionExpired.value) {
                void refreshConversations();
                void catchUp();
            }
        }, 8000);
        document.addEventListener('visibilitychange', handleVisibility);
    });

    onBeforeUnmount(() => {
        if (pollTimer) window.clearInterval(pollTimer);
        if (noticeTimer) window.clearTimeout(noticeTimer);
        document.removeEventListener('visibilitychange', handleVisibility);
        realtime?.disconnect();
    });

    return {
        conversations,
        activeConversationId,
        activeConversation,
        messages,
        realtimeStatus,
        notice,
        loading,
        conversationsLoaded,
        sending,
        sessionExpired,
        refreshConversations,
        selectConversation,
        closeConversation,
        catchUp,
        sendMessage,
        deleteMessage,
    };
}
