<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { RiArrowLeftLine, RiChat3Line, RiExternalLinkLine, RiGroupLine, RiRefreshLine, RiUser3Line, RiWifiLine, RiWifiOffLine } from '@remixicon/vue';
import Avatar from '../../components/ui/Avatar.vue';
import ConversationList from '../../components/chat/ConversationList.vue';
import MessageComposer from '../../components/chat/MessageComposer.vue';
import MessageList from '../../components/chat/MessageList.vue';
import UserLayout from '../../layouts/UserLayout.vue';
import { useChat } from '../../composables/useChat';

defineOptions({ layout: UserLayout });

const props = defineProps<{
    currentUser: { id: number; displayName: string };
}>();

const requestedConversationValue = Number(new URLSearchParams(window.location.search).get('conversation'));
const requestedConversationId = Number.isSafeInteger(requestedConversationValue) && requestedConversationValue > 0
    ? requestedConversationValue
    : null;
const chat = useChat(props.currentUser.id, requestedConversationId);
const hasActiveConversation = computed(() => chat.activeConversationId.value !== null);
const peer = computed(() => chat.activeConversation.value?.peer ?? null);
const statusLabel = computed(() => {
    if (chat.sessionExpired.value) return 'Session expired';
    if (chat.realtimeStatus.value === 'live') return 'Live updates';
    if (chat.realtimeStatus.value === 'denied') return 'Live access ended';
    return 'Polling for updates';
});
</script>

<template>
    <Head title="Messages" />

    <main class="mx-auto max-w-7xl px-0 py-0 sm:px-6 sm:py-6 lg:px-8">
        <section class="grid h-[calc(100dvh-4rem)] min-h-[32rem] overflow-hidden bg-white sm:h-[min(48rem,calc(100dvh-7rem))] sm:rounded-2xl sm:border sm:border-stone-200 sm:shadow-sm md:grid-cols-[19rem_minmax(0,1fr)]">
            <aside
                class="min-h-0 flex-col border-r border-stone-100"
                :class="hasActiveConversation ? 'hidden md:flex' : 'flex'"
            >
                <ConversationList
                    :conversations="chat.conversations.value"
                    :loading="!chat.conversationsLoaded.value"
                    :active-id="chat.activeConversationId.value"
                    @select="chat.selectConversation"
                    @refresh="chat.refreshConversations"
                />
            </aside>

            <section class="flex min-h-0 min-w-0 flex-col bg-stone-50/60" :class="hasActiveConversation ? 'flex' : 'hidden md:flex'" aria-label="Chat messages">
                <template v-if="chat.activeConversation.value">
                    <header class="flex min-h-18 items-center gap-3 border-b border-stone-200 bg-white px-4 sm:px-6">
                        <button
                            type="button"
                            class="grid size-9 shrink-0 place-items-center rounded-full text-stone-500 hover:bg-stone-100 md:hidden"
                            aria-label="Back to conversations"
                            @click="chat.closeConversation"
                        >
                            <RiArrowLeftLine class="size-5" aria-hidden="true" />
                        </button>
                        <Link v-if="peer" :href="`/app/people/${peer.id}`" class="shrink-0 rounded-full focus-visible:ring-2 focus-visible:ring-emerald-600" :aria-label="`View ${peer.display_name}'s profile`">
                            <Avatar :name="peer.display_name" :src="peer.avatar_url" />
                        </Link>
                        <span v-else class="grid size-10 shrink-0 place-items-center rounded-full bg-emerald-100 text-emerald-900">
                            <RiGroupLine v-if="chat.activeConversation.value.kind === 'activity'" class="size-5" aria-hidden="true" />
                            <RiChat3Line v-else class="size-5" aria-hidden="true" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <h1 class="truncate text-sm font-semibold text-stone-900">
                                <Link v-if="peer" :href="`/app/people/${peer.id}`" class="hover:text-emerald-800 hover:underline">{{ chat.activeConversation.value.title }}</Link>
                                <Link v-else-if="chat.activeConversation.value.activity_id" :href="`/app/activities/${chat.activeConversation.value.activity_id}`" class="hover:text-emerald-800 hover:underline">{{ chat.activeConversation.value.title }}</Link>
                                <template v-else>{{ chat.activeConversation.value.title }}</template>
                            </h1>
                            <p class="mt-0.5 text-[11px] text-stone-500">
                                <template v-if="peer">@{{ peer.username }}</template>
                            <template v-else>{{ chat.activeConversation.value.kind === 'activity' ? 'Activity group' : 'Direct conversation' }}</template>
                                <span aria-hidden="true">·</span>
                                {{ chat.activeConversation.value.writable ? 'Current members only' : 'Read-only conversation' }}
                            </p>
                        </div>
                        <span
                            class="hidden items-center gap-1.5 rounded-full px-2.5 py-1 text-[10px] font-medium sm:inline-flex"
                            :class="chat.realtimeStatus.value === 'live' ? 'bg-emerald-50 text-emerald-800' : 'bg-stone-100 text-stone-500'"
                            role="status"
                        >
                            <RiWifiLine v-if="chat.realtimeStatus.value === 'live'" class="size-3.5" aria-hidden="true" />
                            <RiWifiOffLine v-else class="size-3.5" aria-hidden="true" />
                            {{ statusLabel }}
                        </span>
                        <Link v-if="peer" :href="`/app/people/${peer.id}`" class="btn btn-secondary btn-sm shrink-0">
                            <RiUser3Line class="size-4" aria-hidden="true" /><span class="hidden sm:inline">Profile</span>
                        </Link>
                        <Link v-else-if="chat.activeConversation.value.activity_id" :href="`/app/activities/${chat.activeConversation.value.activity_id}`" class="btn btn-secondary btn-sm shrink-0">
                            <RiExternalLinkLine class="size-4" aria-hidden="true" /><span class="hidden sm:inline">Open plan</span>
                        </Link>
                        <button
                            type="button"
                            class="grid size-9 place-items-center rounded-full text-stone-500 transition hover:bg-stone-100 hover:text-emerald-800"
                            aria-label="Refresh messages"
                            @click="chat.catchUp"
                        >
                            <RiRefreshLine class="size-4" aria-hidden="true" />
                        </button>
                    </header>

                    <MessageList
                        :messages="chat.messages.value"
                        :loading="chat.loading.value"
                        :writable="chat.activeConversation.value.writable"
                        @delete="chat.deleteMessage"
                    />

                    <MessageComposer
                        :disabled="!chat.activeConversation.value.writable || chat.sessionExpired.value"
                        :sending="chat.sending.value"
                        :send="chat.sendMessage"
                    />
                </template>

                <div v-else class="m-auto max-w-sm px-6 text-center">
                    <span class="mx-auto grid size-16 place-items-center rounded-3xl bg-emerald-100 text-emerald-800">
                        <RiChat3Line class="size-8" aria-hidden="true" />
                    </span>
                    <h1 class="mt-5 text-lg font-semibold tracking-tight text-stone-900">Your plans start with a conversation.</h1>
                    <p class="mt-2 text-sm leading-6 text-stone-500">Choose a connection or activity group to catch up and coordinate.</p>
                </div>
            </section>
        </section>

        <Transition
            enter-active-class="transition duration-200"
            enter-from-class="translate-y-2 opacity-0"
            enter-to-class="translate-y-0 opacity-100"
            leave-active-class="transition duration-150"
            leave-from-class="translate-y-0 opacity-100"
            leave-to-class="translate-y-2 opacity-0"
        >
            <div v-if="chat.notice.value" class="fixed bottom-5 right-5 z-50 max-w-sm rounded-xl bg-stone-900 px-4 py-3 text-sm text-white shadow-xl" role="alert">
                {{ chat.notice.value }}
            </div>
        </Transition>
    </main>
</template>
