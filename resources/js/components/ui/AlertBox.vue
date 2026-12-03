<script setup lang="ts">
import { computed } from 'vue';
import { RiCheckboxCircleLine, RiErrorWarningLine, RiInformationLine } from '@remixicon/vue';

const props = withDefaults(defineProps<{ tone?: 'error' | 'success' | 'info' | 'warning' }>(), { tone: 'info' });

const classes = computed(() => ({
    error: 'border-rose-200 bg-rose-50 text-rose-800',
    success: 'border-emerald-200 bg-emerald-50 text-emerald-900',
    info: 'border-sky-200 bg-sky-50 text-sky-900',
    warning: 'border-amber-200 bg-amber-50 text-amber-900',
})[props.tone]);
const icon = computed(() => (props.tone === 'error' || props.tone === 'warning' ? RiErrorWarningLine : props.tone === 'success' ? RiCheckboxCircleLine : RiInformationLine));
</script>

<template>
    <div class="flex gap-2.5 rounded-xl border px-4 py-3 text-sm" :class="classes" :role="tone === 'error' ? 'alert' : 'status'">
        <component :is="icon" class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
        <div class="min-w-0"><slot /></div>
    </div>
</template>
