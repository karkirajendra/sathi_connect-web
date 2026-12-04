<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { Component } from 'vue';
import { RiErrorWarningLine, RiInboxLine, RiRefreshLine } from '@remixicon/vue';
import { t } from '../../i18n';

/**
 * Loading / error / empty states for a data section. Renders the default slot
 * only when there is data to show.
 *
 * - `skeleton` shapes the loading placeholder like the content that is coming
 *   (cards grid, list rows, a detail page, a form or an article) so the page
 *   does not jump.
 * - The empty state takes an `emptyIcon` and an optional call to action
 *   (`actionLabel` + `actionHref`, or the `empty` slot for anything custom).
 */
withDefaults(defineProps<{
    loading?: boolean;
    error?: string | null;
    empty?: boolean;
    emptyTitle?: string;
    emptyText?: string;
    emptyIcon?: Component;
    actionLabel?: string;
    actionHref?: string;
    skeleton?: 'list' | 'cards' | 'detail' | 'form' | 'article';
    rows?: number;
}>(), { skeleton: 'list', rows: 4 });

defineEmits<{ retry: [] }>();
</script>

<template>
    <div v-if="loading" role="status" aria-live="polite" aria-busy="true">
        <span class="sr-only">{{ t('Loading…') }}</span>

        <div v-if="skeleton === 'cards'" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-hidden="true">
            <div v-for="i in rows" :key="i" class="card card-body space-y-3">
                <div class="skeleton h-5 w-20 rounded-full" />
                <div class="skeleton h-5 w-4/5" />
                <div class="skeleton h-3.5 w-3/5" />
                <div class="skeleton h-3.5 w-2/5" />
                <div class="skeleton mt-2 h-3 w-1/3" />
            </div>
        </div>

        <div v-else-if="skeleton === 'detail'" class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]" aria-hidden="true">
            <div class="card card-body space-y-4">
                <div class="skeleton h-6 w-24 rounded-full" />
                <div class="skeleton h-8 w-3/4" />
                <div class="skeleton h-4 w-full" />
                <div class="skeleton h-4 w-11/12" />
                <div class="skeleton h-4 w-2/3" />
                <div class="skeleton mt-4 h-48 w-full rounded-2xl" />
            </div>
            <div class="card card-body space-y-3">
                <div class="flex items-center gap-3">
                    <div class="skeleton size-12 rounded-full" />
                    <div class="flex-1 space-y-2"><div class="skeleton h-3 w-1/3" /><div class="skeleton h-4 w-2/3" /></div>
                </div>
                <div class="skeleton mt-3 h-10 w-full rounded-xl" />
                <div class="skeleton h-10 w-full rounded-xl" />
            </div>
        </div>

        <div v-else-if="skeleton === 'article'" class="card card-body space-y-4" aria-hidden="true">
            <div class="skeleton h-8 w-3/4" />
            <div class="skeleton h-3.5 w-40" />
            <div class="skeleton mt-2 h-56 w-full rounded-2xl" />
            <div v-for="i in rows" :key="i" class="skeleton h-4" :style="{ width: `${100 - (i % 4) * 8}%` }" />
        </div>

        <div v-else-if="skeleton === 'form'" class="card card-body space-y-5" aria-hidden="true">
            <div v-for="i in rows" :key="i" class="space-y-2">
                <div class="skeleton h-3.5 w-28" />
                <div class="skeleton h-10 w-full rounded-xl" />
            </div>
            <div class="flex justify-end"><div class="skeleton h-10 w-32 rounded-xl" /></div>
        </div>

        <ul v-else class="card divide-y divide-stone-100" aria-hidden="true">
            <li v-for="i in rows" :key="i" class="flex items-center gap-3 px-4 py-4">
                <div class="skeleton size-10 shrink-0 rounded-full" />
                <div class="min-w-0 flex-1 space-y-2">
                    <div class="skeleton h-4" :style="{ width: `${70 - (i % 3) * 15}%` }" />
                    <div class="skeleton h-3" :style="{ width: `${45 - (i % 2) * 10}%` }" />
                </div>
            </li>
        </ul>
    </div>

    <div v-else-if="error" class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-6 text-center" role="alert">
        <RiErrorWarningLine class="mx-auto size-6 text-rose-600" aria-hidden="true" />
        <p class="mt-2 text-sm font-medium text-rose-800">{{ error }}</p>
        <button type="button" class="btn btn-secondary btn-sm mt-3" @click="$emit('retry')">
            <RiRefreshLine class="size-3.5" aria-hidden="true" /> {{ t('Try again') }}
        </button>
    </div>

    <div v-else-if="empty" class="rounded-2xl border border-dashed border-stone-300 bg-white/60 px-5 py-12 text-center">
        <div class="relative mx-auto grid size-16 place-items-center" aria-hidden="true">
            <span class="absolute inset-0 rounded-full bg-emerald-50" />
            <span class="absolute -inset-2 rounded-full border border-emerald-100" />
            <component :is="emptyIcon ?? RiInboxLine" class="relative size-7 text-emerald-700" />
        </div>
        <p class="mt-5 text-base font-semibold text-stone-900">{{ emptyTitle ?? t('Nothing here yet') }}</p>
        <p v-if="emptyText" class="mx-auto mt-1.5 max-w-md text-sm leading-6 text-stone-500">{{ emptyText }}</p>
        <div v-if="$slots.empty || (actionLabel && actionHref)" class="mt-5 flex flex-wrap justify-center gap-2">
            <slot name="empty" />
            <Link v-if="actionLabel && actionHref" :href="actionHref" class="btn btn-primary btn-sm">{{ actionLabel }}</Link>
        </div>
    </div>

    <slot v-else />
</template>
