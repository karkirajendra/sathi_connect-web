<script setup lang="ts">
import DatePicker from '../../../components/ui/DatePicker.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { RiArrowLeftRightLine, RiRoadMapLine, RiSparkling2Line } from '@remixicon/vue';
import ActivityCard from '../../../components/activity/ActivityCard.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import FormField from '../../../components/ui/FormField.vue';
import LocationSelect from '../../../components/ui/LocationSelect.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, ApiError, errorMessage, USER, type Paginated } from '../../../services/api';
import type { Activity } from '../../../types/domain';
import { isoToLocalInput, localInputToIso } from '../../../utils/format';

defineOptions({ layout: UserLayout });

const now = new Date();
const inAWeek = new Date(now.getTime() + 7 * 86_400_000);
const form = reactive({
    pickup: null as number | null,
    dropoff: null as number | null,
    earliest: isoToLocalInput(now.toISOString()),
    latest: isoToLocalInput(inAWeek.toISOString()),
    seats: 1,
    ranked: false,
});
const page = ref(1);
const result = ref<Paginated<Activity> | null>(null);
const searched = ref(false);
const loading = ref(false);
const error = ref<string | null>(null);
const notice = ref<string | null>(null);
const fieldError = ref<string | null>(null);

const ready = computed(() => form.pickup !== null && form.dropoff !== null && form.pickup !== form.dropoff);

function swap(): void {
    [form.pickup, form.dropoff] = [form.dropoff, form.pickup];
}

async function search(resetPage = true): Promise<void> {
    if (!ready.value) return;
    if (resetPage) page.value = 1;
    loading.value = true;
    error.value = null;
    notice.value = null;
    fieldError.value = null;
    searched.value = true;
    const query = {
        pickup_location_id: form.pickup,
        dropoff_location_id: form.dropoff,
        earliest_pickup: localInputToIso(form.earliest) ?? undefined,
        latest_pickup: localInputToIso(form.latest) ?? undefined,
        seats: form.seats,
        page: page.value,
        per_page: 12,
    };
    try {
        result.value = await api.get<Paginated<Activity>>(`${USER}/${form.ranked ? 'recommendations/rides' : 'rides'}`, query);
    } catch (caught) {
        if (caught instanceof ApiError && caught.code === 'MATCHING_NOT_CONFIGURED') {
            form.ranked = false;
            notice.value = 'Ranking is not available right now, so rides are listed by pickup time.';
            return search(false);
        }
        if (caught instanceof ApiError && Object.keys(caught.errors).length) fieldError.value = Object.values(caught.errors)[0][0];
        else error.value = errorMessage(caught);
    } finally {
        loading.value = false;
    }
}

function changePage(next: number): void {
    page.value = next;
    void search(false);
}
</script>

<template>
    <Head title="Find a ride" />
    <main class="page">
        <PageHeader title="Find a ride" subtitle="Free carpools along routes that pass your pickup and drop-off points, in the right direction.">
            <template #actions>
                <Link href="/app/rides/create" class="btn btn-primary">Offer a ride</Link>
            </template>
        </PageHeader>

        <section class="card card-body mb-6">
            <form class="grid gap-4 lg:grid-cols-[1fr_auto_1fr]" @submit.prevent="search()">
                <FormField label="Pickup" for="rs-pickup">
                    <LocationSelect id="rs-pickup" v-model="form.pickup" placeholder="Where you'll get on" with-map />
                </FormField>
                <button type="button" class="btn btn-ghost self-end" aria-label="Swap pickup and drop-off" @click="swap">
                    <RiArrowLeftRightLine class="size-5" aria-hidden="true" />
                </button>
                <FormField label="Drop-off" for="rs-dropoff">
                    <LocationSelect id="rs-dropoff" v-model="form.dropoff" placeholder="Where you'll get off" :exclude="form.pickup ? [form.pickup] : []" with-map />
                </FormField>
                <div class="grid gap-4 sm:grid-cols-3 lg:col-span-3">
                    <FormField label="Earliest pickup" for="rs-earliest">
                        <DatePicker id="rs-earliest" v-model="form.earliest" mode="datetime" />
                    </FormField>
                    <FormField label="Latest pickup" for="rs-latest">
                        <DatePicker id="rs-latest" v-model="form.latest" mode="datetime" :min="form.earliest" />
                    </FormField>
                    <FormField label="Seats needed" for="rs-seats">
                        <input id="rs-seats" v-model.number="form.seats" type="number" min="1" max="6" class="input" />
                    </FormField>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 lg:col-span-3">
                    <label class="inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-stone-700">
                        <input v-model="form.ranked" type="checkbox" class="checkbox" />
                        <RiSparkling2Line class="size-4 text-emerald-700" aria-hidden="true" />
                        Rank by pickup time and distance
                    </label>
                    <button type="submit" class="btn btn-primary" :disabled="!ready || loading">Search rides</button>
                </div>
            </form>
            <p v-if="fieldError" class="field-error mt-3">{{ fieldError }}</p>
        </section>

        <AlertBox v-if="notice" tone="info" class="mb-4">{{ notice }}</AlertBox>

        <p v-if="!searched" class="rounded-2xl border border-dashed border-stone-300 bg-white/60 px-5 py-10 text-center text-sm text-stone-500">
            Choose a pickup and drop-off to see rides that pass both, in that order.
        </p>
        <StateBlock skeleton="cards" :rows="3" :empty-icon="RiRoadMapLine" action-label="Offer a ride" action-href="/app/rides/create"
            v-else
            :loading="loading"
            :error="error"
            :empty="!result?.data.length"
            empty-title="No rides on this route yet"
            empty-text="Try a wider time window or nearby stops — or offer the ride yourself."
            @retry="search(false)"
        >
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <ActivityCard v-for="ride in result?.data" :key="ride.id" :activity="ride" />
            </div>
            <Pagination :page="page" :last-page="result?.meta?.last_page ?? 1" @change="changePage" />
        </StateBlock>
    </main>
</template>
