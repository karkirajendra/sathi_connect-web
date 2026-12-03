<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { RiSearchLine, RiSparkling2Line } from '@remixicon/vue';
import ActivityCard from '../../../components/activity/ActivityCard.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import LocationSelect from '../../../components/ui/LocationSelect.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useCatalog } from '../../../composables/useCatalog';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, ApiError, errorMessage, USER, type Paginated } from '../../../services/api';
import type { Activity } from '../../../types/domain';
import { localInputToIso, toMinor } from '../../../utils/format';
import { queryParam } from '../../../utils/navigation';

defineOptions({ layout: UserLayout });

const { categories, load } = useCatalog();
onMounted(() => { void load('categories').catch(() => undefined); });

const ranked = ref(queryParam('ranked') === '1');
const filters = reactive({
    kind: '' as '' | 'local' | 'trip',
    category_id: '' as string,
    location_id: null as number | null,
    from: '',
    to: '',
    budget: '',
    q: '',
});
const page = ref(1);
const result = ref<Paginated<Activity> | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const notice = ref<string | null>(null);
const disclaimer = ref<string | null>(null);

const categoryOptions = computed(() => categories.value.filter((c) => c.kind !== 'ride' && (!filters.kind || c.kind === filters.kind)));

let controller: AbortController | null = null;

async function search(): Promise<void> {
    controller?.abort();
    controller = new AbortController();
    loading.value = true;
    error.value = null;
    notice.value = null;
    try {
        if (ranked.value) {
            const response = await api.get<Paginated<Activity> & { meta: { disclaimer?: string } }>(`${USER}/recommendations/activities`, {
                kind: filters.kind || undefined,
                category_id: filters.category_id || undefined,
                page: page.value,
                per_page: 12,
            }, controller.signal);
            result.value = response;
            disclaimer.value = (response.meta?.disclaimer as string | undefined) ?? null;
        } else {
            result.value = await api.get<Paginated<Activity>>(`${USER}/activities`, {
                kind: filters.kind || undefined,
                category_id: filters.category_id || undefined,
                location_id: filters.location_id ?? undefined,
                from: filters.from ? localInputToIso(`${filters.from}T00:00`) : undefined,
                to: filters.to ? localInputToIso(`${filters.to}T23:59`) : undefined,
                budget_max_minor: toMinor(filters.budget) ?? undefined,
                q: filters.q.trim().length >= 2 ? filters.q.trim() : undefined,
                page: page.value,
                per_page: 12,
            }, controller.signal);
            disclaimer.value = null;
        }
    } catch (caught) {
        if (caught instanceof DOMException && caught.name === 'AbortError') return;
        if (caught instanceof ApiError && caught.code === 'MATCHING_NOT_CONFIGURED') {
            notice.value = 'Ranked suggestions are not available right now, so all activities are shown.';
            ranked.value = false;
            return search();
        }
        error.value = errorMessage(caught);
    } finally {
        loading.value = false;
    }
}

function apply(): void {
    page.value = 1;
    void search();
}

watch(() => [filters.kind, filters.category_id, filters.location_id, ranked.value], apply);
watch(page, () => { void search(); window.scrollTo({ top: 0 }); });
onMounted(search);
</script>

<template>
    <Head title="Explore activities" />
    <main class="page">
        <PageHeader title="Explore activities" subtitle="Walks, sports, cycling, hikes and trips you can join.">
            <template #actions>
                <Link href="/app/activities/create" class="btn btn-primary">Host an activity</Link>
            </template>
        </PageHeader>

        <section class="card card-body mb-6">
            <form class="grid gap-3 md:grid-cols-2 lg:grid-cols-4" @submit.prevent="apply">
                <div class="relative lg:col-span-2">
                    <label for="ex-q" class="sr-only">Search</label>
                    <RiSearchLine class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-stone-400" aria-hidden="true" />
                    <input id="ex-q" v-model="filters.q" class="input pl-10" placeholder="Search titles and descriptions" :disabled="ranked" />
                </div>
                <select v-model="filters.kind" class="input" aria-label="Type">
                    <option value="">Local and trips</option>
                    <option value="local">Local activities</option>
                    <option value="trip">Trips</option>
                </select>
                <select v-model="filters.category_id" class="input" aria-label="Category">
                    <option value="">All categories</option>
                    <option v-for="category in categoryOptions" :key="category.id" :value="String(category.id)">{{ category.name }}</option>
                </select>
                <template v-if="!ranked">
                    <LocationSelect v-model="filters.location_id" placeholder="Any meeting point" aria-label="Meeting point" />
                    <input v-model="filters.from" type="date" class="input" aria-label="From date" />
                    <input v-model="filters.to" type="date" class="input" aria-label="To date" :min="filters.from || undefined" />
                    <input v-model="filters.budget" type="number" min="0" step="100" class="input" placeholder="Max cost (NPR)" aria-label="Maximum cost in NPR" />
                </template>
                <div class="flex flex-wrap items-center justify-between gap-3 md:col-span-2 lg:col-span-4">
                    <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-stone-700">
                        <input v-model="ranked" type="checkbox" class="checkbox" />
                        <RiSparkling2Line class="size-4 text-emerald-700" aria-hidden="true" />
                        Rank for me (interests, distance, time, budget)
                    </label>
                    <button v-if="!ranked" type="submit" class="btn btn-primary btn-sm">Apply filters</button>
                </div>
            </form>
        </section>

        <AlertBox v-if="notice" tone="info" class="mb-4">{{ notice }}</AlertBox>
        <p v-if="disclaimer" class="mb-4 text-xs text-stone-500">{{ disclaimer }}</p>

        <StateBlock
            :loading="loading"
            :error="error"
            :empty="!result?.data.length"
            empty-title="No activities found"
            empty-text="Try widening the dates or clearing filters — or host the plan you were looking for."
            @retry="search"
        >
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <ActivityCard v-for="activity in result?.data" :key="activity.id" :activity="activity" />
            </div>
            <Pagination :page="page" :last-page="result?.meta?.last_page ?? 1" :total="result?.meta?.total" @change="page = $event" />
        </StateBlock>
    </main>
</template>
