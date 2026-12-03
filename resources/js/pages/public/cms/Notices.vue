<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { onMounted, ref, watch } from 'vue';
import { RiArrowRightLine, RiPushpinLine } from '@remixicon/vue';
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
    <section class="border-b border-emerald-100 bg-gradient-to-br from-emerald-50 via-white to-white">
        <div class="mx-auto max-w-4xl px-4 py-14 sm:px-6 lg:px-8">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-800">Community board</p>
            <h1 class="mt-3 text-3xl font-bold tracking-tight text-stone-950 sm:text-4xl">Notices</h1>
            <p class="mt-3 text-lg text-stone-600">Important announcements and operational updates for the community.</p>
        </div>
    </section>
    <main class="mx-auto max-w-4xl px-4 py-10 sm:px-6 lg:px-8">
        <StateBlock :loading="loading" :error="error" :empty="!result?.data.length" empty-title="No notices right now" @retry="load">
            <ul class="space-y-4">
                <li v-for="notice in result?.data" :key="notice.id">
                    <Link :href="`/notices/${notice.slug}`" class="card card-body group block transition duration-200 hover:-translate-y-0.5 hover:border-emerald-300 hover:shadow-md">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2 text-xs text-stone-500">
                                <span v-if="notice.is_pinned" class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 font-semibold text-amber-900">
                                    <RiPushpinLine class="size-3" aria-hidden="true" /> Pinned
                                </span>
                                <span>{{ formatDate(notice.published_at) }}</span>
                            </div>
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-800 opacity-80 transition group-hover:translate-x-0.5 group-hover:opacity-100">
                                Read notice <RiArrowRightLine class="size-3.5" aria-hidden="true" />
                            </span>
                        </div>
                        <h2 class="mt-2 text-lg font-bold text-stone-900 group-hover:text-emerald-900">{{ notice.title }}</h2>
                        <p v-if="notice.summary" class="mt-1.5 line-clamp-2 text-sm leading-6 text-stone-600">{{ notice.summary }}</p>
                    </Link>
                </li>
            </ul>
            <Pagination :page="page" :last-page="result?.meta?.last_page ?? 1" @change="page = $event" />
        </StateBlock>
    </main>
</template>
