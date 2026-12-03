<script setup lang="ts">
// Original SathiConnect mark (two companions + shared path), same as the admin portal.
withDefaults(defineProps<{ size?: string; withText?: boolean; light?: boolean }>(), { size: 'size-9', withText: true, light: false });
</script>

<template>
    <span class="inline-flex items-center gap-2.5">
        <svg :class="size" viewBox="0 0 64 64" role="img" aria-label="SathiConnect">
            <circle cx="32" cy="32" r="30" fill="#065f46" />
            <circle cx="23" cy="24" r="6" fill="#ecfdf5" />
            <circle cx="41" cy="24" r="6" fill="#ecfdf5" />
            <path d="M12 46c2-8 6-12 11-12s9 4 11 12M30 46c2-8 6-12 11-12s9 4 11 12" fill="none" stroke="#ecfdf5" stroke-width="4" stroke-linecap="round" />
            <path d="M27 36h10" stroke="#fbbf24" stroke-width="4" stroke-linecap="round" />
        </svg>
        <span v-if="withText" class="text-lg font-semibold tracking-tight" :class="light ? 'text-white' : 'text-stone-900'">SathiConnect</span>
    </span>
</template>
