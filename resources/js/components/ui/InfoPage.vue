<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{ title: string; intro: string; updated?: string }>();
</script>

<template>
    <Head :title="title" />
    <section class="border-b border-emerald-100 bg-gradient-to-br from-emerald-50 via-white to-white">
        <div class="mx-auto max-w-5xl px-4 py-14 sm:px-6 sm:py-16">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-800">SathiConnect · Information</p>
            <h1 class="mt-3 text-3xl font-bold tracking-tight text-stone-950 sm:text-4xl">{{ title }}</h1>
            <p class="mt-4 max-w-3xl text-base leading-7 text-stone-600 sm:text-lg sm:leading-8">{{ intro }}</p>
            <p v-if="updated" class="mt-5 inline-flex rounded-full border border-stone-200 bg-white/80 px-3 py-1.5 text-xs font-medium text-stone-500">Updated {{ updated }}</p>
        </div>
    </section>
    <article class="prose-page card card-body mx-4 -mt-5 mb-12 sm:mx-auto sm:max-w-4xl sm:p-8 lg:p-10">
        <slot />
    </article>
</template>
