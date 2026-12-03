<script setup lang="ts">
import DatePicker from '../ui/DatePicker.vue';
import type { MapPoint } from '../map/MapView.vue';
import { computed, defineAsyncComponent, onMounted, reactive, ref } from 'vue';
import { RiAddLine, RiDeleteBinLine } from '@remixicon/vue';
import AlertBox from '../ui/AlertBox.vue';
import FormField from '../ui/FormField.vue';
import LocationSelect from '../ui/LocationSelect.vue';
import { useCatalog } from '../../composables/useCatalog';
import { useSubmit } from '../../composables/useForm';
import { patchData, postData, USER } from '../../services/api';
import type { Activity } from '../../types/domain';
import { isoToLocalInput, localInputToIso } from '../../utils/format';

// Leaflet is loaded on demand so it is not part of this page's first download.
const MapView = defineAsyncComponent(() => import('../map/MapView.vue'));

/**
 * Free carpool along an ordered route (2–10 distinct stops, strictly
 * increasing times). Editing sends changed fields only; the route can be
 * replaced only while nobody has requested a seat (409 ROUTE_LOCKED).
 */
const props = withDefaults(defineProps<{ ride?: Activity | null; routeLocked?: boolean; minSeats?: number }>(), {
    ride: null,
    routeLocked: false,
    minSeats: 1,
});
const emit = defineEmits<{ saved: [ride: Activity] }>();

const { categories, load } = useCatalog();
onMounted(() => { void load('categories').catch(() => undefined); });
const rideCategories = computed(() => categories.value.filter((c) => c.kind === 'ride'));

const r = props.ride;
interface Stop { location_id: number | null; at: string }
const initialStops: Stop[] = r?.ride?.stops.map((s) => ({ location_id: s.location?.id ?? null, at: isoToLocalInput(s.estimated_at) }))
    ?? [{ location_id: null, at: '' }, { location_id: null, at: '' }];
const initial = {
    title: r?.title ?? '',
    description: r?.description ?? '',
    vehicle_type: r?.ride?.vehicle_type ?? 'car',
    passenger_seats: r?.ride?.passenger_seats ?? 3,
    notes: r?.ride?.notes ?? '',
    category_id: r?.category?.id ?? null,
};
const form = reactive({ ...initial });
const stops = ref<Stop[]>(initialStops.map((s) => ({ ...s })));
const minTime = isoToLocalInput(new Date(Date.now() + 5 * 60_000).toISOString());
const submit = useSubmit();

function addStop(): void {
    const last = stops.value[stops.value.length - 1];
    let at = '';
    if (last?.at) {
        const next = new Date(last.at);
        next.setMinutes(next.getMinutes() + 30);
        at = isoToLocalInput(next.toISOString());
    }
    stops.value.push({ location_id: null, at });
}

const usedLocations = computed(() => stops.value.map((s) => s.location_id).filter((id): id is number => id !== null));

// Route preview (stops in order) on the OpenStreetMap view.
const { locations: catalogLocations } = useCatalog();
const routePoints = computed<MapPoint[]>(() => stops.value
    .map((stop, index) => ({ stop, index, place: catalogLocations.value.find((l) => l.id === stop.location_id) }))
    .filter((row) => row.place)
    .map(({ index, place }) => ({ id: index, lat: place!.latitude, lng: place!.longitude, label: `${index + 1}. ${place!.name}`, tone: index === 0 ? 'accent' as const : 'primary' as const })));
const stopPayload = () => stops.value.map((s) => ({ location_id: s.location_id, estimated_at: localInputToIso(s.at) }));
const stopsChanged = () => JSON.stringify(stopPayload()) !== JSON.stringify(initialStops.map((s) => ({ location_id: s.location_id, estimated_at: localInputToIso(s.at) })));

async function save(): Promise<void> {
    if (!props.ride) {
        const saved = await submit.run(() => postData<Activity>(`${USER}/rides`, {
            ...form,
            title: form.title.trim(),
            description: form.description.trim(),
            notes: form.notes.trim() || null,
            category_id: form.category_id ?? undefined,
            contribution_minor: 0,
            stops: stopPayload(),
        }));
        if (saved) emit('saved', saved);
        return;
    }

    const diff: Record<string, unknown> = {};
    for (const key of ['title', 'description', 'vehicle_type', 'passenger_seats', 'notes'] as const) {
        const value = typeof form[key] === 'string' ? (form[key] as string).trim() : form[key];
        if (value !== initial[key]) diff[key] = key === 'notes' ? (value || null) : value;
    }
    if (!props.routeLocked && stopsChanged()) diff.stops = stopPayload();
    if (!Object.keys(diff).length) {
        submit.error.value = 'Nothing has changed.';
        return;
    }
    const saved = await submit.run(() => patchData<Activity>(`${USER}/rides/${props.ride!.ride!.id}`, diff));
    if (saved) emit('saved', saved);
}
</script>

<template>
    <form class="space-y-6" novalidate @submit.prevent="save">
        <AlertBox tone="info">
            Rides are <strong>free carpools</strong> for people going your way. Asking for fares or running a taxi service is not allowed.
        </AlertBox>

        <section class="space-y-4">
            <h2 class="section-title">The ride</h2>
            <FormField label="Title" for="rf-title" :error="submit.fieldErrors.title">
                <input id="rf-title" v-model="form.title" class="input" maxlength="150" placeholder="e.g. Kathmandu to Pokhara, Saturday morning" required />
            </FormField>
            <FormField label="Description" for="rf-desc" :error="submit.fieldErrors.description" hint="Luggage space, stops for food, music, smoking… At least 10 characters.">
                <textarea id="rf-desc" v-model="form.description" class="input min-h-28" maxlength="5000" required />
            </FormField>
            <div class="grid gap-4 sm:grid-cols-3">
                <FormField label="Vehicle" for="rf-vehicle" :error="submit.fieldErrors.vehicle_type">
                    <select id="rf-vehicle" v-model="form.vehicle_type" class="input">
                        <option value="car">Car</option>
                        <option value="van">Van</option>
                    </select>
                </FormField>
                <FormField label="Passenger seats" for="rf-seats" :error="submit.fieldErrors.passenger_seats" :hint="minSeats > 1 ? `At least ${minSeats} (already confirmed)` : '1–6'">
                    <input id="rf-seats" v-model.number="form.passenger_seats" type="number" :min="minSeats" max="6" class="input" required />
                </FormField>
                <FormField v-if="rideCategories.length > 1 && !ride" label="Ride type" for="rf-cat" optional :error="submit.fieldErrors.category_id">
                    <select id="rf-cat" v-model="form.category_id" class="input">
                        <option :value="null">Default</option>
                        <option v-for="c in rideCategories" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </FormField>
            </div>
            <FormField label="Notes for passengers" for="rf-notes" optional :error="submit.fieldErrors.notes">
                <input id="rf-notes" v-model="form.notes" class="input" maxlength="300" placeholder="e.g. Small backpacks only" />
            </FormField>
        </section>

        <section class="space-y-3">
            <h2 class="section-title">Route</h2>
            <AlertBox v-if="routeLocked" tone="warning">The route is locked because someone has already requested a seat.</AlertBox>
            <p v-else class="muted">Add stops in driving order with estimated times. Passengers choose where to get on and off.</p>
            <ol class="space-y-3">
                <li v-for="(stop, index) in stops" :key="index" class="rounded-xl border border-stone-200 p-3">
                    <div class="mb-2 flex items-center justify-between">
                        <span class="text-xs font-semibold text-stone-500">
                            {{ index === 0 ? 'Start' : index === stops.length - 1 ? 'Final stop' : `Stop ${index + 1}` }}
                        </span>
                        <button
                            v-if="stops.length > 2 && !routeLocked"
                            type="button"
                            class="btn btn-ghost btn-sm px-1.5 text-rose-700"
                            aria-label="Remove stop"
                            @click="stops.splice(index, 1)"
                        ><RiDeleteBinLine class="size-4" aria-hidden="true" /></button>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <LocationSelect
                            v-model="stop.location_id"
                            :disabled="routeLocked"
                            :exclude="usedLocations.filter((id) => id !== stop.location_id)"
                            :aria-label="`Stop ${index + 1} place`"
                            with-map
                        />
                        <DatePicker v-model="stop.at" mode="datetime" :min="minTime" :disabled="routeLocked" :aria-label="`Stop ${index + 1} estimated time`" :clearable="false" />
                    </div>
                    <p v-if="submit.under(`stops.${index}`)" class="field-error">{{ submit.under(`stops.${index}`) }}</p>
                </li>
            </ol>
            <p v-if="submit.fieldErrors.stops" class="field-error">{{ submit.fieldErrors.stops }}</p>
            <MapView v-if="routePoints.length >= 2" :points="routePoints" route height="14rem" aria-label="Route preview" />
            <button v-if="!routeLocked" type="button" class="btn btn-secondary btn-sm" :disabled="stops.length >= 10" @click="addStop">
                <RiAddLine class="size-4" aria-hidden="true" /> Add stop
            </button>
        </section>

        <AlertBox v-if="submit.error.value" tone="error">{{ submit.error.value }}</AlertBox>
        <div class="flex justify-end">
            <button type="submit" class="btn btn-primary" :disabled="submit.busy.value">
                {{ submit.busy.value ? 'Saving…' : ride ? 'Save changes' : 'Save as draft' }}
            </button>
        </div>
    </form>
</template>
