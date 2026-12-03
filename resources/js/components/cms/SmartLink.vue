<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { isInternalHref } from '../../services/cms';

defineProps<{ href: string; newTab?: boolean }>();
</script>

<template>
    <Link v-if="isInternalHref(href) && !newTab" :href="href"><slot /></Link>
    <a v-else :href="href" :target="newTab ? '_blank' : undefined" :rel="newTab || !isInternalHref(href) ? 'noopener noreferrer' : undefined"><slot /></a>
</template>
