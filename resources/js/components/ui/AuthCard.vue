<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{ title: string; subtitle?: string }>();
</script>

<template>
    <Head :title="title" />
    <div class="flex min-h-[calc(100dvh-4rem)] items-start justify-center px-4 py-10 sm:items-center sm:py-16">
        <div class="w-full max-w-md">
            <div class="card p-6 sm:p-8">
                <h1 class="text-2xl font-semibold tracking-tight text-stone-900">{{ title }}</h1>
                <p v-if="subtitle" class="mt-1.5 text-sm text-stone-500">{{ subtitle }}</p>
                <div class="mt-6">
                    <slot />
                </div>
            </div>
            <div v-if="$slots.footer" class="mt-5 text-center text-sm text-stone-600">
                <slot name="footer" />
            </div>
        </div>
    </div>
</template>
