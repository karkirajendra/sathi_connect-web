<script setup lang="ts">
import { computed } from 'vue';
import { labelize } from '../../utils/format';

const props = defineProps<{ status: string | null | undefined; label?: string }>();

const tone = computed(() => {
    switch (props.status) {
        case 'published':
        case 'upcoming':
        case 'live':
        case 'accepted':
        case 'confirmed':
        case 'active':
        case 'resolved':
        case 'verified':
            return 'bg-emerald-50 text-emerald-800 ring-emerald-200';
        case 'pending':
        case 'proposed':
        case 'open':
        case 'investigating':
        case 'draft':
        case 'ended':
            return 'bg-amber-50 text-amber-800 ring-amber-200';
        case 'cancelled':
        case 'rejected':
        case 'removed':
        case 'disconnected':
        case 'voided':
            return 'bg-rose-50 text-rose-700 ring-rose-200';
        case 'completed':
        case 'host':
            return 'bg-sky-50 text-sky-800 ring-sky-200';
        default:
            return 'bg-stone-100 text-stone-700 ring-stone-200';
    }
});
</script>

<template>
    <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset" :class="tone">
        <span v-if="status === 'live'" class="relative flex size-1.5" aria-hidden="true">
            <span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-500 opacity-75 motion-reduce:hidden" />
            <span class="relative inline-flex size-1.5 rounded-full bg-emerald-600" />
        </span>
        {{ label ?? labelize(status) }}
    </span>
</template>
