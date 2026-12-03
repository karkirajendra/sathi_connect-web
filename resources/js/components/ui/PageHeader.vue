<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { RiArrowLeftLine } from '@remixicon/vue';

defineProps<{ title: string; subtitle?: string; back?: string; backLabel?: string }>();
</script>

<template>
    <header class="mb-6">
        <Link v-if="back" :href="back" class="mb-3 inline-flex items-center gap-1.5 text-sm font-medium text-stone-500 hover:text-stone-800">
            <RiArrowLeftLine class="size-4" aria-hidden="true" />
            {{ backLabel ?? 'Back' }}
        </Link>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold tracking-tight text-stone-900">{{ title }}</h1>
                <p v-if="subtitle" class="mt-1 text-sm text-stone-500">{{ subtitle }}</p>
                <slot name="meta" />
            </div>
            <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
                <slot name="actions" />
            </div>
        </div>
    </header>
</template>
