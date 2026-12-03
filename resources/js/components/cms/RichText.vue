<script setup lang="ts">
/**
 * Renders CMS HTML. Safe to v-html: every rich-text field is sanitised with an
 * allow-list (HTMLPurifier) on the server before it is stored.
 */
defineProps<{ html: string | null | undefined }>();
</script>

<template>
    <!-- eslint-disable-next-line vue/no-v-html -->
    <div class="prose-page" v-html="html ?? ''" />
</template>
