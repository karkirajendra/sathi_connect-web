<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { RiArrowLeftLine } from '@remixicon/vue';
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
    <main class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
        <Link href="/notices" class="inline-flex items-center gap-1 text-sm font-medium text-emerald-800 hover:underline">
            <RiArrowLeftLine class="size-4" aria-hidden="true" /> All notices
        </Link>
        <article v-if="notice" class="mt-4">
            <Head :title="notice.title" />
            <p class="text-sm text-stone-500">{{ formatDate(notice.published_at) }}</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight text-stone-900">{{ notice.title }}</h1>
            <RichText :html="notice.body" class="mt-6" />
        </article>
        <template v-else>
            <Head title="Notice" />
            <StateBlock :loading="loading" :error="notFound ? null : error" :empty="notFound" empty-title="Notice not found" empty-text="It may have expired, or you may need to sign in to see it." @retry="reload" />
        </template>
    </main>
</template>
