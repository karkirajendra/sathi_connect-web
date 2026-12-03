<script setup lang="ts">
import { computed } from 'vue';
import { initials } from '../../utils/format';

const props = withDefaults(defineProps<{ name: string | null | undefined; src?: string | null; size?: 'sm' | 'md' | 'lg' | 'xl' }>(), {
    src: null,
    size: 'md',
});

const sizeClass = computed(() => ({
    sm: 'size-8 text-xs',
    md: 'size-10 text-sm',
    lg: 'size-14 text-base',
    xl: 'size-20 text-xl',
})[props.size]);
</script>

<template>
    <img v-if="src" :src="src" :alt="`${name ?? 'Member'} avatar`" class="shrink-0 rounded-full bg-stone-100 object-cover" :class="sizeClass" />
    <span
        v-else
        class="grid shrink-0 place-items-center rounded-full bg-emerald-100 font-semibold text-emerald-900"
        :class="sizeClass"
        aria-hidden="true"
    >{{ initials(name) }}</span>
</template>
