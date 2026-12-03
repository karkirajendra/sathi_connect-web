<script setup lang="ts">
import { RiErrorWarningLine, RiInboxLine, RiLoader4Line, RiRefreshLine } from '@remixicon/vue';

/**
 * Loading / error / empty states for a data section. Renders the default slot
 * only when there is data to show.
 */
defineProps<{
    loading?: boolean;
    error?: string | null;
    empty?: boolean;
    emptyTitle?: string;
    emptyText?: string;
}>();

defineEmits<{ retry: [] }>();
</script>

<template>
    <div v-if="loading" class="flex items-center justify-center gap-2 py-12 text-sm text-stone-500" role="status">
        <RiLoader4Line class="size-5 animate-spin" aria-hidden="true" />
        Loading…
    </div>
    <div v-else-if="error" class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-6 text-center" role="alert">
        <RiErrorWarningLine class="mx-auto size-6 text-rose-600" aria-hidden="true" />
        <p class="mt-2 text-sm font-medium text-rose-800">{{ error }}</p>
        <button type="button" class="btn btn-secondary btn-sm mt-3" @click="$emit('retry')">
            <RiRefreshLine class="size-3.5" aria-hidden="true" /> Try again
        </button>
    </div>
    <div v-else-if="empty" class="rounded-2xl border border-dashed border-stone-300 bg-white/60 px-5 py-10 text-center">
        <RiInboxLine class="mx-auto size-7 text-stone-400" aria-hidden="true" />
        <p class="mt-2 text-sm font-semibold text-stone-800">{{ emptyTitle ?? 'Nothing here yet' }}</p>
        <p v-if="emptyText" class="mx-auto mt-1 max-w-md text-sm text-stone-500">{{ emptyText }}</p>
        <div v-if="$slots.empty" class="mt-4"><slot name="empty" /></div>
    </div>
    <slot v-else />
</template>
