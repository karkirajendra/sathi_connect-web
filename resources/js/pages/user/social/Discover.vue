<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { RiSearchLine, RiUserHeartLine } from '@remixicon/vue';
import PersonCard from '../../../components/social/PersonCard.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import LocationSelect from '../../../components/ui/LocationSelect.vue';
import OptionSelect from '../../../components/ui/OptionSelect.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useCatalog } from '../../../composables/useCatalog';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, ApiError, errorMessage, USER, type Paginated } from '../../../services/api';
import type { Match, PublicProfile } from '../../../types/domain';

defineOptions({ layout: UserLayout });

type Person = PublicProfile & { match?: Match };

const { categories, interests, load } = useCatalog();
onMounted(() => { void load('categories', 'interests').catch(() => undefined); });
const interestOptions = computed(() => [
    { value: '', label: 'Any interest' },
    ...interests.value.map((interest) => ({ value: String(interest.id), label: interest.name })),
]);
const categoryOptions = computed(() => [
    { value: '', label: 'Any activity type' },
    ...categories.value.map((category) => ({ value: String(category.id), label: category.name })),
]);

const mode = ref<'suggested' | 'search'>('suggested');
const filters = reactive({ q: '', location_id: null as number | null, category_id: '', interest_id: '' });
const page = ref(1);
const result = ref<Paginated<Person> | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const unavailable = ref(false);

async function fetchPeople(): Promise<void> {
    loading.value = true;
    error.value = null;
    unavailable.value = false;
    try {
        result.value = mode.value === 'suggested'
            ? await api.get<Paginated<Person>>(`${USER}/recommendations/people`, { page: page.value, per_page: 12 })
            : await api.get<Paginated<Person>>(`${USER}/people`, {
                q: filters.q.trim().length >= 2 ? filters.q.trim() : undefined,
                location_id: filters.location_id ?? undefined,
                category_id: filters.category_id || undefined,
                interest_id: filters.interest_id || undefined,
                page: page.value,
                per_page: 12,
            });
    } catch (caught) {
        if (caught instanceof ApiError && caught.code === 'MATCHING_NOT_CONFIGURED') {
            unavailable.value = true;
            result.value = null;
        } else {
            error.value = errorMessage(caught);
        }
    } finally {
        loading.value = false;
    }
}

function apply(): void {
    page.value = 1;
    void fetchPeople();
}

watch(mode, apply);
watch(() => [filters.location_id, filters.category_id, filters.interest_id], () => { if (mode.value === 'search') apply(); });
watch(page, fetchPeople);
onMounted(fetchPeople);
</script>

<template>
    <Head title="Find Sathi" />
    <main class="page">
        <PageHeader title="Find Sathi" subtitle="People who opted in to be discovered. Connect first; chat opens once they accept." />

        <AlertBox tone="info" class="mb-5">
            You only appear here for others if discovery is on. <Link href="/app/settings/privacy" class="link">Privacy settings</Link>
        </AlertBox>

        <div class="tabs mb-5 w-fit">
            <button type="button" class="tab" :class="{ 'tab-active': mode === 'suggested' }" @click="mode = 'suggested'">Suggested for you</button>
            <button type="button" class="tab" :class="{ 'tab-active': mode === 'search' }" @click="mode = 'search'">Search</button>
        </div>

        <form v-if="mode === 'search'" class="card card-body mb-6 grid gap-3 md:grid-cols-2 lg:grid-cols-4" @submit.prevent="apply">
            <div class="relative">
                <RiSearchLine class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-stone-400" aria-hidden="true" />
                <input v-model="filters.q" class="input pl-10" placeholder="Name or username" aria-label="Name or username" />
            </div>
            <LocationSelect v-model="filters.location_id" placeholder="Any area" aria-label="Area" />
            <OptionSelect v-model="filters.interest_id" :options="interestOptions" placeholder="Any interest" aria-label="Interest" />
            <OptionSelect v-model="filters.category_id" :options="categoryOptions" placeholder="Any activity type" aria-label="Activity type" />
            <div class="flex justify-end md:col-span-2 lg:col-span-4">
                <button type="submit" class="btn btn-primary btn-sm">Search</button>
            </div>
        </form>

        <AlertBox v-if="unavailable" tone="info">Suggestions are not available right now. Use Search instead.</AlertBox>
        <StateBlock skeleton="cards" :rows="6" :empty-icon="RiUserHeartLine" action-label="Update interests" action-href="/app/settings/profile"
            v-else
            :loading="loading"
            :error="error"
            :empty="!result?.data.length"
            :empty-title="mode === 'suggested' ? 'No suggestions yet' : 'Nobody matches'"
            :empty-text="mode === 'suggested' ? 'Add interests and your area in Settings to improve suggestions.' : 'Try fewer filters.'"
            @retry="fetchPeople"
        >
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <PersonCard v-for="person in result?.data" :key="person.id" :person="person" />
            </div>
            <Pagination :page="page" :last-page="result?.meta?.last_page ?? 1" @change="page = $event" />
        </StateBlock>
    </main>
</template>
