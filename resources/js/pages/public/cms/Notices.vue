<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';
import { RiPushpinLine } from '@remixicon/vue';
import Pagination from '../../../components/ui/Pagination.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { api, errorMessage, type Paginated } from '../../../services/api';
import { cms } from '../../../services/cms';
import type { CmsNotice } from '../../../types/domain';
import { formatDate } from '../../../utils/format';

defineOptions({ layout: PublicLayout });

const page = ref(1);
const result = ref<Paginated<CmsNotice> | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        result.value = await api.get<Paginated<CmsNotice>>(`${cms.path}/notices`, { page: page.value });
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        loading.value = false;
    }
}
watch(page, load);
onMounted(load);
</script>

<template>
    <Head title="Notices" />
    <section class="border-b border-stone-200 bg-white">
        <div class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
            <h1 class="text-3xl font-bold tracking-tight text-stone-900">Notices</h1>
            <p class="mt-3 text-lg text-stone-600">Important announcements for the community.</p>
        </div>
    </section>
    <main class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
        <StateBlock :loading="loading" :error="error" :empty="!result?.data.length" empty-title="No notices right now" @retry="load">
            <ul class="space-y-3">
                <li v-for="notice in result?.data" :key="notice.id">
                    <Link :href="`/notices/${notice.slug}`" class="card card-body block transition hover:border-emerald-500">
                        <p class="flex items-center gap-2 text-xs text-stone-500">
                            <RiPushpinLine v-if="notice.is_pinned" class="size-3.5 text-amber-600" aria-label="Pinned" />
                            {{ formatDate(notice.published_at) }}
                        </p>
                        <h2 class="mt-1 font-semibold text-stone-900">{{ notice.title }}</h2>
                        <p class="mt-1 line-clamp-2 text-sm text-stone-600">{{ notice.summary }}</p>
                    </Link>
                </li>
            </ul>
            <Pagination :page="page" :last-page="result?.meta?.last_page ?? 1" @change="page = $event" />
        </StateBlock>
    </main>
</template>
