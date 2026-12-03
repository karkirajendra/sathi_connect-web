<script setup lang="ts">
import DatePicker from '../../../components/ui/DatePicker.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import { RiCloseLine, RiNotification3Line, RiArrowLeftRightLine, RiFlashlightLine, RiHeadphoneLine, RiProhibitedLine, RiRoadMapLine, RiBearSmileLine, RiSuitcase2Line, RiWalkLine } from '@remixicon/vue';
import RideResultCard from '../../../components/ride/RideResultCard.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import FormField from '../../../components/ui/FormField.vue';
import LocationSelect from '../../../components/ui/LocationSelect.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import UserLayout from '../../../layouts/UserLayout.vue';
import { useToast } from '../../../composables/useToast';
import { api, ApiError, errorMessage, getData, USER, type Paginated } from '../../../services/api';
import type { Activity } from '../../../types/domain';
import { isoToLocalInput, localInputToIso } from '../../../utils/format';
import { queryParam } from '../../../utils/navigation';

defineOptions({ layout: UserLayout });

const now = new Date();
const inAWeek = new Date(now.getTime() + 7 * 86_400_000);
const form = reactive({
    pickup: null as number | null,
    dropoff: null as number | null,
    earliest: isoToLocalInput(now.toISOString()),
    latest: isoToLocalInput(inAWeek.toISOString()),
    seats: 1,
    radius: 1.5,
    sort: 'best' as Sort,
    instant: false,
    noSmoking: false,
    pets: false,
    quiet: false,
    bigLuggage: false,
});

type Sort = 'best' | 'earliest' | 'walking' | 'seats' | 'personal';
const sorts: { value: Sort; label: string }[] = [
    { value: 'best', label: 'Best match' },
    { value: 'earliest', label: 'Earliest pickup' },
    { value: 'walking', label: 'Least walking' },
    { value: 'seats', label: 'Most seats' },
    { value: 'personal', label: 'Recommended for you' },
];
// How far a passenger will walk to a stop on the driver's route.
const radii = [
    { km: 0.5, label: '5 min' },
    { km: 1.5, label: '15 min' },
    { km: 3, label: '30 min' },
];
const filters = [
    { key: 'instant', label: 'Instant booking', icon: RiFlashlightLine },
    { key: 'noSmoking', label: 'No smoking', icon: RiProhibitedLine },
    { key: 'pets', label: 'Pets allowed', icon: RiBearSmileLine },
    { key: 'quiet', label: 'Quiet ride', icon: RiHeadphoneLine },
    { key: 'bigLuggage', label: 'Room for a suitcase', icon: RiSuitcase2Line },
] as const;
const activeFilters = computed(() => filters.filter((f) => form[f.key]).length);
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
    syncUrl();
    const query = {
        pickup_location_id: form.pickup,
        dropoff_location_id: form.dropoff,
        earliest_pickup: localInputToIso(form.earliest) ?? undefined,
        latest_pickup: localInputToIso(form.latest) ?? undefined,
        seats: form.seats,
        radius_km: form.radius,
        sort: form.sort === 'personal' ? undefined : form.sort,
        // Booleans as 1 so Laravel's `boolean` rule accepts them.
        instant: form.instant ? 1 : undefined,
        no_smoking: form.noSmoking ? 1 : undefined,
        pets: form.pets ? 1 : undefined,
        quiet: form.quiet ? 1 : undefined,
        luggage: form.bigLuggage ? 'large' : undefined,
        page: page.value,
        per_page: 12,
    };
    try {
        result.value = await api.get<Paginated<Activity>>(`${USER}/${form.sort === 'personal' ? 'recommendations/rides' : 'rides'}`, query);
    } catch (caught) {
        if (caught instanceof ApiError && caught.code === 'MATCHING_NOT_CONFIGURED') {
            form.sort = 'best';
            notice.value = 'Personal recommendations are not available right now, so rides are sorted by best match.';
            return search(false);
        }
        if (caught instanceof ApiError && Object.keys(caught.errors).length) fieldError.value = Object.values(caught.errors)[0][0];
        else error.value = errorMessage(caught);
    } finally {
        loading.value = false;
    }
}

function toggle(key: (typeof filters)[number]['key']): void {
    form[key] = !form[key];
    if (searched.value) void search();
}

function setRadius(km: number): void {
    form.radius = km;
    if (searched.value) void search();
}

function setSort(): void {
    if (searched.value) void search();
}

// Saved routes: notified when a driver publishes a matching ride.
interface RideAlert { id: number; pickup: { id: number; name: string }; dropoff: { id: number; name: string }; radius_km: number; seats: number; expires_at: string; match_count: number }
const toast = useToast();
const alerts = ref<RideAlert[]>([]);
const savingAlert = ref(false);
const alertForRoute = computed(() => alerts.value.find((a) => a.pickup.id === form.pickup && a.dropoff.id === form.dropoff) ?? null);

async function loadAlerts(): Promise<void> {
    alerts.value = await getData<RideAlert[]>(`${USER}/rides/alerts`).catch(() => []);
}

async function saveAlert(): Promise<void> {
    if (!ready.value) return;
    savingAlert.value = true;
    try {
        await api.post(`${USER}/rides/alerts`, { pickup_location_id: form.pickup, dropoff_location_id: form.dropoff, radius_km: Math.min(form.radius, 3), seats: form.seats });
        toast.success("Route saved. We'll notify you when a matching ride is published.");
        await loadAlerts();
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        savingAlert.value = false;
    }
}

async function removeAlert(alert: RideAlert): Promise<void> {
    try {
        await api.delete(`${USER}/rides/alerts/${alert.id}`);
        alerts.value = alerts.value.filter((a) => a.id !== alert.id);
    } catch (caught) {
        toast.error(errorMessage(caught));
    }
}

function useAlert(alert: RideAlert): void {
    form.pickup = alert.pickup.id;
    form.dropoff = alert.dropoff.id;
    form.seats = alert.seats;
    const radius = radii.find((r) => r.km >= alert.radius_km) ?? radii[radii.length - 1];
    form.radius = radius.km;
    void search();
}

// The search lives in the URL so it can be shared, bookmarked and survives Back from a ride page.
function syncUrl(): void {
    const q = new URLSearchParams();
    q.set('pickup', String(form.pickup));
    q.set('dropoff', String(form.dropoff));
    if (form.earliest) q.set('from', form.earliest);
    if (form.latest) q.set('to', form.latest);
    if (form.seats !== 1) q.set('seats', String(form.seats));
    if (form.radius !== 1.5) q.set('walk', String(form.radius));
    if (form.sort !== 'best') q.set('sort', form.sort);
    for (const f of filters) if (form[f.key]) q.set(f.key, '1');
    window.history.replaceState(window.history.state, '', `${window.location.pathname}?${q.toString()}`);
}

onMounted(() => {
    void loadAlerts();
    const id = (name: string) => (Number(queryParam(name)) > 0 ? Number(queryParam(name)) : null);
    form.pickup = id('pickup');
    form.dropoff = id('dropoff');
    if (queryParam('from')) form.earliest = queryParam('from')!;
    if (queryParam('to')) form.latest = queryParam('to')!;
    const seats = Number(queryParam('seats'));
    if (seats >= 1 && seats <= 6) form.seats = seats;
    const walk = Number(queryParam('walk'));
    if (radii.some((r) => r.km === walk)) form.radius = walk;
    const sort = queryParam('sort');
    if (sorts.some((o) => o.value === sort)) form.sort = sort as Sort;
    for (const f of filters) form[f.key] = queryParam(f.key) === '1';
    if (ready.value) void search();
});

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
                    <div class="flex flex-wrap items-center gap-2" role="radiogroup" aria-label="How far you'll walk to the car">
                        <span class="flex items-center gap-1 text-sm font-medium text-stone-700"><RiWalkLine class="size-4 text-emerald-700" aria-hidden="true" /> Walk up to</span>
                        <button v-for="r in radii" :key="r.km" type="button" role="radio" :aria-checked="form.radius === r.km"
                            class="chip cursor-pointer" :class="form.radius === r.km ? 'chip-selected' : ''" @click="setRadius(r.km)">{{ r.label }}</button>
                    </div>
                    <button type="submit" class="btn btn-primary" :disabled="!ready || loading">Search rides</button>
                </div>
            </form>
            <p v-if="fieldError" class="field-error mt-3">{{ fieldError }}</p>
        </section>

        <section v-if="alerts.length" class="mb-6" aria-label="Your saved routes">
            <h2 class="mb-2 flex items-center gap-1.5 text-sm font-semibold text-stone-700"><RiNotification3Line class="size-4 text-emerald-700" aria-hidden="true" /> Your saved routes</h2>
            <ul class="flex flex-wrap gap-2">
                <li v-for="a in alerts" :key="a.id" class="chip gap-0 p-0">
                    <button type="button" class="cursor-pointer py-1 pr-1 pl-3 hover:text-emerald-800" :title="`Search ${a.pickup.name} to ${a.dropoff.name}`" @click="useAlert(a)">
                        {{ a.pickup.name }} → {{ a.dropoff.name }}<span v-if="a.match_count" class="ml-1 text-emerald-700">· {{ a.match_count }} found</span>
                    </button>
                    <button type="button" class="cursor-pointer rounded-full p-1.5 text-stone-500 hover:text-rose-700" :aria-label="`Stop alerts for ${a.pickup.name} to ${a.dropoff.name}`" @click="removeAlert(a)">
                        <RiCloseLine class="size-3.5" aria-hidden="true" />
                    </button>
                </li>
            </ul>
        </section>

        <div v-if="searched" class="mb-4 flex flex-wrap items-center gap-2">
            <button v-for="f in filters" :key="f.key" type="button" class="chip cursor-pointer" :class="form[f.key] ? 'chip-selected' : ''"
                :aria-pressed="form[f.key]" @click="toggle(f.key)">
                <component :is="f.icon" class="size-3.5" aria-hidden="true" /> {{ f.label }}
            </button>
            <label class="ml-auto flex items-center gap-2 text-sm text-stone-600">
                <span>Sort</span>
                <select v-model="form.sort" class="input h-9 w-auto py-1 text-sm" @change="setSort">
                    <option v-for="o in sorts" :key="o.value" :value="o.value">{{ o.label }}</option>
                </select>
            </label>
        </div>
        <p v-if="searched && !loading && result?.meta?.total" class="mb-3 text-sm text-stone-500">
            {{ result.meta.total }} ride{{ result.meta.total === 1 ? '' : 's' }} pass{{ result.meta.total === 1 ? 'es' : '' }} near your points in the right direction<template v-if="activeFilters"> · {{ activeFilters }} filter{{ activeFilters === 1 ? '' : 's' }} on</template>
        </p>

        <div v-if="searched && !loading && ready" class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/60 px-4 py-3">
            <p class="flex items-center gap-2 text-sm text-stone-700">
                <RiNotification3Line class="size-4 shrink-0 text-emerald-700" aria-hidden="true" />
                <template v-if="alertForRoute">You'll be notified about new rides on this route.</template>
                <template v-else>Get notified when a driver publishes a ride on this route.</template>
            </p>
            <button v-if="!alertForRoute" type="button" class="btn btn-secondary btn-sm" :disabled="savingAlert" @click="saveAlert">{{ savingAlert ? 'Saving…' : 'Alert me' }}</button>
        </div>

        <AlertBox v-if="notice" tone="info" class="mb-4">{{ notice }}</AlertBox>

        <p v-if="!searched" class="rounded-2xl border border-dashed border-stone-300 bg-white/60 px-5 py-10 text-center text-sm text-stone-500">
            Choose where you'll get on and off. We'll find drivers whose route passes near both, in that order — even if their stop is a short walk from yours.
        </p>
        <StateBlock skeleton="cards" :rows="3" :empty-icon="RiRoadMapLine" action-label="Offer a ride" action-href="/app/rides/create"
            v-else
            :loading="loading"
            :error="error"
            :empty="!result?.data.length"
            empty-title="No rides on this route yet"
            :empty-text="activeFilters ? 'No ride fits all your filters. Turn some off, walk a little further or widen the time window.' : 'Try walking a little further, a wider time window or nearby stops — or offer the ride yourself.'"
            @retry="search(false)"
        >
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <RideResultCard v-for="ride in result?.data" :key="ride.id" :activity="ride" />
            </div>
            <Pagination :page="page" :last-page="result?.meta?.last_page ?? 1" @change="changePage" />
        </StateBlock>
    </main>
</template>
