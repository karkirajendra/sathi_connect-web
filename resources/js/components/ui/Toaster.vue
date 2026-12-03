<script setup lang="ts">
import { RiCloseLine } from '@remixicon/vue';
import { useToast } from '../../composables/useToast';

const { toasts, dismiss } = useToast();
</script>

<template>
    <div class="pointer-events-none fixed inset-x-0 bottom-4 z-[60] flex flex-col items-center gap-2 px-4 sm:items-end sm:pr-6" aria-live="polite">
        <div
            v-for="toast in toasts"
            :key="toast.id"
            class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-xl px-4 py-3 text-sm shadow-lg ring-1"
            :class="{
                'bg-emerald-900 text-white ring-emerald-950': toast.tone === 'success',
                'bg-rose-700 text-white ring-rose-800': toast.tone === 'error',
                'bg-stone-900 text-white ring-stone-950': toast.tone === 'info',
            }"
            :role="toast.tone === 'error' ? 'alert' : 'status'"
        >
            <p class="min-w-0 flex-1">{{ toast.message }}</p>
            <button type="button" class="opacity-70 hover:opacity-100" aria-label="Dismiss" @click="dismiss(toast.id)">
                <RiCloseLine class="size-4" aria-hidden="true" />
            </button>
        </div>
    </div>
</template>
