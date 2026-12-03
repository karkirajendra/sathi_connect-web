<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { SharedProps } from '../../types/domain';

// Uploaded logo from site settings when present; otherwise the original SathiConnect mark.
const props = withDefaults(defineProps<{ size?: string; withText?: boolean; light?: boolean; footer?: boolean }>(), {
    size: 'size-9', withText: true, light: false, footer: false,
});
const page = usePage<SharedProps>();
const name = computed(() => page.props.site?.site_name || 'SathiConnect');
const logo = computed(() => (props.footer ? page.props.site?.footer_logo_url : null) || page.props.site?.logo_url || null);
</script>

<template>
    <span class="inline-flex items-center gap-2.5">
        <img v-if="logo" :src="logo" :alt="name" :class="withText ? size : 'h-9 w-auto max-w-40'" class="object-contain" />
        <svg v-else :class="size" viewBox="0 0 64 64" role="img" :aria-label="name">
            <circle cx="32" cy="32" r="30" fill="#065f46" />
            <circle cx="23" cy="24" r="6" fill="#ecfdf5" />
            <circle cx="41" cy="24" r="6" fill="#ecfdf5" />
            <path d="M12 46c2-8 6-12 11-12s9 4 11 12M30 46c2-8 6-12 11-12s9 4 11 12" fill="none" stroke="#ecfdf5" stroke-width="4" stroke-linecap="round" />
            <path d="M27 36h10" stroke="#fbbf24" stroke-width="4" stroke-linecap="round" />
        </svg>
        <span v-if="withText" class="text-lg font-semibold tracking-tight" :class="light ? 'text-white' : 'text-stone-900'">{{ name }}</span>
    </span>
</template>
