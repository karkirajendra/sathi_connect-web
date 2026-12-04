<script setup lang="ts">
import { RiChat3Line, RiGroupLine, RiRefreshLine, RiUserLine } from '@remixicon/vue';
import Avatar from '../ui/Avatar.vue';
import type { Conversation } from '../../types/chat';

defineProps<{
    conversations: Conversation[];
    activeId: number | null;
    refreshing?: boolean;
    loading?: boolean;
}>();

const emit = defineEmits<{
    select: [id: number];
    refresh: [];
}>();

function initials(title: string) {
    return title.trim().split(/\s+/).slice(0, 2).map((part) => part[0] ?? '').join('').toUpperCase();
}
</script>

<template>
    <section class="flex min-h-0 flex-1 flex-col" aria-label="Conversations">
        <header class="flex items-center justify-between border-b border-stone-100 px-5 py-5">
            <div>
                <p class="text-[10px] font-bold tracking-[0.18em] text-emerald-700">YOUR COMMUNITY</p>
                <h1 class="mt-1 text-xl font-semibold tracking-tight text-stone-900">Messages</h1>
            </div>
            <button
                type="button"
                class="grid size-9 place-items-center rounded-full border border-stone-200 text-stone-500 transition hover:border-emerald-300 hover:text-emerald-800 disabled:opacity-50"
                aria-label="Refresh conversations"
                :disabled="refreshing"
                @click="emit('refresh')"
            >
                <RiRefreshLine class="size-4" :class="refreshing ? 'animate-spin' : ''" aria-hidden="true" />
            </button>
        </header>

        <ul v-if="loading" class="min-h-0 flex-1 space-y-1 p-2" role="status" aria-busy="true">
            <li class="sr-only">Loading conversations…</li>
            <li v-for="i in 6" :key="i" class="flex items-center gap-3 rounded-2xl px-3 py-3" aria-hidden="true">
                <div class="skeleton size-10 shrink-0 rounded-full" />
                <div class="min-w-0 flex-1 space-y-2">
                    <div class="skeleton h-3.5" :style="{ width: `${75 - (i % 3) * 15}%` }" />
                    <div class="skeleton h-3" :style="{ width: `${50 - (i % 2) * 15}%` }" />
                </div>
            </li>
        </ul>

        <div v-else-if="!conversations.length" class="flex flex-1 flex-col items-center justify-center px-6 py-10 text-center">
            <span class="grid size-12 place-items-center rounded-2xl bg-emerald-50 text-emerald-800">
                <RiChat3Line class="size-6" aria-hidden="true" />
            </span>
            <p class="mt-4 max-w-56 text-sm font-medium text-stone-700">No conversations yet</p>
            <p class="mt-1 max-w-56 text-xs leading-5 text-stone-500">Accepted connections and activity groups will appear here.</p>
        </div>

        <ul v-else class="min-h-0 flex-1 space-y-1 overflow-y-auto p-2">
            <li v-for="conversation in conversations" :key="conversation.id">
                <button
                    type="button"
                    class="flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left transition"
                    :class="activeId === conversation.id ? 'bg-emerald-50' : 'hover:bg-stone-50'"
                    :aria-current="activeId === conversation.id ? 'true' : undefined"
                    @click="emit('select', conversation.id)"
                >
                    <Avatar v-if="conversation.peer" :name="conversation.peer.display_name" :src="conversation.peer.avatar_url" />
                    <span v-else class="grid size-10 shrink-0 place-items-center rounded-full bg-emerald-100 text-sm font-semibold text-emerald-900">
                        <RiGroupLine v-if="conversation.kind === 'activity'" class="size-5" aria-hidden="true" />
                        <span v-else>{{ initials(conversation.title) }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold text-stone-800">{{ conversation.title }}</span>
                        <span class="mt-1 block truncate text-xs text-stone-500">
                            {{ conversation.last_message?.preview || (conversation.kind === 'activity' ? 'Activity group' : 'Start a conversation') }}
                        </span>
                    </span>
                    <span
                        v-if="conversation.unread_count > 0"
                        class="grid min-h-5 min-w-5 shrink-0 place-items-center rounded-full bg-emerald-800 px-1.5 text-[10px] font-bold text-white"
                        :aria-label="`${conversation.unread_count} unread messages`"
                    >{{ conversation.unread_count > 99 ? '99+' : conversation.unread_count }}</span>
                </button>
            </li>
        </ul>
    </section>
</template>
