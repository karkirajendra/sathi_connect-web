<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{ title: string; intro: string; updated?: string }>();
</script>

<template>
    <Head :title="title" />
    <section class="border-b border-stone-200 bg-white">
        <div class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
            <h1 class="text-3xl font-bold tracking-tight text-stone-900">{{ title }}</h1>
            <p class="mt-3 text-lg leading-8 text-stone-600">{{ intro }}</p>
            <p v-if="updated" class="mt-3 text-xs text-stone-400">Last updated {{ updated }}</p>
        </div>
    </section>
    <article class="prose-page mx-auto max-w-3xl px-4 py-10 sm:px-6">
        <slot />
    </article>
</template>
