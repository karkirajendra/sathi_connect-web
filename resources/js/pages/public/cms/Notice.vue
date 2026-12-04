<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { RiArrowLeftLine, RiPushpinLine } from '@remixicon/vue';
import RichText from '../../../components/cms/RichText.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useResource } from '../../../composables/useResource';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { cms, pathSlug } from '../../../services/cms';
import { formatDate } from '../../../utils/format';

defineOptions({ layout: PublicLayout });

const { data: notice, loading, error, notFound, reload } = useResource(() => cms.notice(pathSlug()));
</script>

<template>
    <div class="mx-auto max-w-4xl px-4 py-8 sm:px-6 lg:px-8 lg:py-12">
        <Link href="/notices" class="inline-flex items-center gap-2 rounded-full border border-stone-200 bg-white px-3.5 py-2 text-sm font-semibold text-stone-700 shadow-sm transition hover:border-emerald-200 hover:text-emerald-900">
            <RiArrowLeftLine class="size-4" aria-hidden="true" /> All notices
        </Link>
        <article v-if="notice" class="card mt-6 overflow-hidden">
            <Head :title="notice.title" />
            <header class="border-b border-stone-100 bg-gradient-to-br from-emerald-50/70 via-white to-white px-6 py-8 sm:px-10">
                <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-stone-500">
                    <span v-if="notice.is_pinned" class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-amber-900">
                        <RiPushpinLine class="size-3" aria-hidden="true" /> Pinned
                    </span>
                    <span>{{ formatDate(notice.published_at) }}</span>
                </div>
                <h1 class="mt-3 text-2xl font-bold tracking-tight text-stone-950 sm:text-3xl">{{ notice.title }}</h1>
            </header>
            <div class="px-6 py-8 sm:px-10">
                <RichText :html="notice.body" />
            </div>
        </article>
        <template v-else>
            <Head title="Notice" />
            <StateBlock skeleton="article" :rows="4" :loading="loading" :error="notFound ? null : error" :empty="notFound" empty-title="Notice not found" empty-text="It may have expired, or you may need to sign in to see it." @retry="reload" />
        </template>
    </div>
</template>
