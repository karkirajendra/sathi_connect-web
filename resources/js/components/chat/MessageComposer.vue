<script setup lang="ts">
import { ref } from 'vue';
import { RiSendPlane2Fill } from '@remixicon/vue';

const props = defineProps<{
    disabled: boolean;
    sending: boolean;
    send: (body: string) => Promise<boolean>;
}>();

const body = ref('');

async function submit() {
    const value = body.value.trim();
    if (!value || props.disabled || props.sending) return;
    if (await props.send(value)) body.value = '';
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        void submit();
    }
}
</script>

<template>
    <form class="relative border-t border-stone-200 bg-white px-3 pb-8 pt-3 sm:px-5 sm:pt-4" @submit.prevent="submit">
        <label for="message-body" class="sr-only">Write a message</label>
        <div class="flex items-end gap-2 sm:gap-3">
            <textarea
                id="message-body"
                v-model="body"
                rows="1"
                maxlength="2000"
                :disabled="disabled || sending"
                placeholder="Write a message…"
                class="max-h-32 min-h-12 flex-1 resize-y rounded-xl border border-stone-200 bg-stone-50 px-4 py-3 text-sm text-stone-800 outline-none placeholder:text-stone-400 focus:border-emerald-500 focus:bg-white focus:ring-4 focus:ring-emerald-100 disabled:cursor-not-allowed disabled:opacity-60"
                @keydown="onKeydown"
            />
            <button
                type="submit"
                class="inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-xl bg-emerald-800 px-4 text-sm font-semibold text-white transition hover:bg-emerald-900 focus:outline-none focus:ring-4 focus:ring-emerald-200 disabled:cursor-not-allowed disabled:opacity-45"
                :disabled="disabled || sending || !body.trim()"
            >
                <span class="hidden sm:inline">{{ sending ? 'Sending' : 'Send' }}</span>
                <RiSendPlane2Fill class="size-4" aria-hidden="true" />
            </button>
        </div>
        <p class="absolute bottom-2 left-4 text-[10px] text-stone-500 sm:left-6">Enter to send · Shift + Enter for a new line · Plain text only</p>
    </form>
</template>
