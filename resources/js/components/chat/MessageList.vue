<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { RiDeleteBinLine, RiGroupLine } from '@remixicon/vue';
import Avatar from '../ui/Avatar.vue';
import type { ChatMessage } from '../../types/chat';

const props = defineProps<{
    messages: ChatMessage[];
    loading: boolean;
    writable: boolean;
}>();

const emit = defineEmits<{ delete: [messageId: number] }>();
const scrollContainer = ref<HTMLElement | null>(null);

watch(() => props.messages.length, async () => {
    await nextTick();
    if (scrollContainer.value) scrollContainer.value.scrollTop = scrollContainer.value.scrollHeight;
}, { flush: 'post' });

function timeLabel(value: string) {
    return new Intl.DateTimeFormat(undefined, { hour: 'numeric', minute: '2-digit' }).format(new Date(value));
}

function confirmDelete(id: number) {
    if (window.confirm('Delete this message?')) emit('delete', id);
}
</script>

<template>
    <div ref="scrollContainer" class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto px-4 py-6 sm:px-8 lg:px-12" aria-live="polite" aria-relevant="additions text">
        <div v-if="loading" class="m-auto flex items-center gap-2 text-sm text-stone-500" role="status">
            <span class="size-4 animate-spin rounded-full border-2 border-stone-300 border-t-emerald-700" aria-hidden="true" />
            Loading messages…
        </div>
        <div v-else-if="!messages.length" class="m-auto max-w-xs text-center">
            <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-emerald-50 text-emerald-800">
                <RiGroupLine class="size-6" aria-hidden="true" />
            </span>
            <p class="mt-4 text-sm font-medium text-stone-700">A good plan starts with a hello.</p>
            <p class="mt-1 text-xs leading-5 text-stone-500">Send a message to start coordinating together.</p>
        </div>
        <div v-for="message in messages" :key="message.id" class="flex items-end gap-2" :class="message.is_own ? 'justify-end' : 'justify-start'">
        <Avatar v-if="!message.is_own" :name="message.sender.display_name || 'Member'" :src="message.sender.avatar_url ?? null" size="sm" class="mb-1" />
        <article
            class="group relative max-w-[84%] rounded-2xl px-4 py-3 shadow-sm sm:max-w-[72%]"
            :class="[
                message.is_own ? 'rounded-br-md bg-emerald-800 text-white' : 'rounded-bl-md border border-stone-100 bg-white text-stone-800',
                message.deleted ? 'opacity-70' : '',
            ]"
        >
            <p v-if="!message.is_own" class="mb-1 text-[11px] font-semibold text-emerald-800">{{ message.sender.display_name || 'Member' }}</p>
            <p class="whitespace-pre-wrap break-words text-sm leading-6">{{ message.deleted ? 'Message removed' : message.body }}</p>
            <div class="mt-2 flex items-center justify-end gap-2">
                <button
                    v-if="message.is_own && !message.deleted && writable"
                    type="button"
                    class="rounded px-1 text-[10px] text-emerald-100 opacity-70 transition hover:bg-emerald-700 hover:opacity-100 focus:opacity-100"
                    :aria-label="`Delete message sent at ${timeLabel(message.created_at)}`"
                    @click="confirmDelete(message.id)"
                >
                    <RiDeleteBinLine class="size-3.5" aria-hidden="true" />
                </button>
                <time class="text-[10px]" :class="message.is_own ? 'text-emerald-100/75' : 'text-stone-500'" :datetime="message.created_at">
                    {{ timeLabel(message.created_at) }}
                </time>
            </div>
        </article>
        </div>
    </div>
</template>
