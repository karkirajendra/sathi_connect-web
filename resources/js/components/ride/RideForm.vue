<script setup lang="ts">
import DatePicker from '../ui/DatePicker.vue';
import type { MapPoint } from '../map/MapView.vue';
import { computed, defineAsyncComponent, onMounted, reactive, ref, watch } from 'vue';
import { RiAddLine, RiDeleteBinLine, RiFlashlightLine, RiRepeatLine } from '@remixicon/vue';
import AlertBox from '../ui/AlertBox.vue';
import FormField from '../ui/FormField.vue';
import LocationSelect from '../ui/LocationSelect.vue';
import { useCatalog } from '../../composables/useCatalog';
import { useSubmit } from '../../composables/useForm';
import { patchData, postData, USER } from '../../services/api';
import type { Activity, Luggage } from '../../types/domain';
import { isoToLocalInput, localInputToIso } from '../../utils/format';

// Leaflet is loaded on demand so it is not part of this page's first download.
const MapView = defineAsyncComponent(() => import('../map/MapView.vue'));

/**
 * Free carpool along an ordered route (2–10 distinct stops, strictly
 * increasing times). Editing sends changed fields only; the route can be
 * replaced only while nobody has requested a seat (409 ROUTE_LOCKED).
 */
const props = withDefaults(defineProps<{ ride?: Activity | null; routeLocked?: boolean; minSeats?: number; template?: Activity | null }>(), {
    ride: null,
    template: null,
    routeLocked: false,
    minSeats: 1,
});
const emit = defineEmits<{ saved: [ride: Activity]; series: [result: { id: number; published: number }] }>();

const { categories, load } = useCatalog();
onMounted(() => { void load('categories').catch(() => undefined); });
const rideCategories = computed(() => categories.value.filter((c) => c.kind === 'ride'));

// Editing uses `ride`; a return trip starts from `template` with the route reversed and no times.
const r = props.ride ?? props.template;
const isReturn = !props.ride && props.template !== null;
interface Stop { location_id: number | null; at: string }
const initialStops: Stop[] = (isReturn
    ? [...(r?.ride?.stops ?? [])].reverse().map((s) => ({ location_id: s.location?.id ?? null, at: '' }))
    : r?.ride?.stops.map((s) => ({ location_id: s.location?.id ?? null, at: isoToLocalInput(s.estimated_at) })))
    ?? [{ location_id: null, at: '' }, { location_id: null, at: '' }];
const reversedTitle = () => {
    const list = r?.ride?.stops ?? [];
    return list.length >= 2 ? `${list[list.length - 1].location?.name} to ${list[0].location?.name}` : '';
};
const initial = {
    title: isReturn ? reversedTitle() : r?.title ?? '',
    description: r?.description ?? '',
    vehicle_type: r?.ride?.vehicle_type ?? 'car',
    passenger_seats: r?.ride?.passenger_seats ?? 3,
    notes: r?.ride?.notes ?? '',
    category_id: r?.category?.id ?? null,
    instant_booking: r?.ride?.instant_booking ?? false,
    vehicle_model: r?.ride?.vehicle_model ?? '',
    vehicle_colour: r?.ride?.vehicle_colour ?? '',
    plate_suffix: r?.ride?.plate_suffix ?? '',
    smoking_allowed: r?.ride?.smoking_allowed ?? false,
    pets_allowed: r?.ride?.pets_allowed ?? false,
    luggage: (r?.ride?.luggage ?? 'small') as Luggage,
    quiet_ride: r?.ride?.quiet_ride ?? false,
};
const luggageOptions: { value: Luggage; label: string }[] = [
    { value: 'none', label: 'No luggage' },
    { value: 'small', label: 'Small bags' },
    { value: 'medium', label: 'Medium bags' },
    { value: 'large', label: 'Suitcases' },
];
// Free-text option fields: blank means "not given".
const nullable = ['notes', 'vehicle_model', 'vehicle_colour', 'plate_suffix'] as const;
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

// Repeat (new rides only): the stops above are the first trip; it repeats on the chosen weekdays.
const weekdays = [
    { iso: 1, short: 'Mon' }, { iso: 2, short: 'Tue' }, { iso: 3, short: 'Wed' }, { iso: 4, short: 'Thu' },
    { iso: 5, short: 'Fri' }, { iso: 6, short: 'Sat' }, { iso: 7, short: 'Sun' },
];
const repeat = reactive({ on: false, days: [1, 2, 3, 4, 5] as number[], until: '' });
const firstDate = computed(() => (stops.value[0]?.at ? new Date(stops.value[0].at) : null));
const isoDay = (d: Date) => ((d.getDay() + 6) % 7) + 1;
const ymd = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const addDays = (d: Date, n: number) => { const c = new Date(d); c.setDate(c.getDate() + n); return c; };
const untilMin = computed(() => (firstDate.value ? ymd(firstDate.value) : undefined));
const untilMax = computed(() => (firstDate.value ? ymd(addDays(firstDate.value, 90)) : undefined));

watch([() => repeat.on, firstDate], ([on]) => {
    if (!on || !firstDate.value) return;
    if (!repeat.days.includes(isoDay(firstDate.value))) repeat.days = [...repeat.days, isoDay(firstDate.value)].sort();
    if (!repeat.until) repeat.until = ymd(addDays(firstDate.value, 28));
});

function toggleDay(iso: number): void {
    repeat.days = repeat.days.includes(iso) ? repeat.days.filter((d) => d !== iso) : [...repeat.days, iso].sort();
}

const repeatSummary = computed(() => {
    if (!repeat.on || !repeat.days.length) return '';
    const names = repeat.days.length === 7 ? 'every day' : repeat.days.join() === '1,2,3,4,5' ? 'every weekday' : weekdays.filter((d) => repeat.days.includes(d.iso)).map((d) => d.short).join(', ');
    return `Repeats ${names} until ${repeat.until || '…'} at the same times. We publish two weeks ahead and keep adding dates.`;
});

async function save(): Promise<void> {
    if (!props.ride && repeat.on) {
        if (!repeat.days.length || !repeat.until) {
            submit.error.value = 'Choose the days and the last date for this repeating ride.';
            return;
        }
        const result = await submit.run(() => postData<{ id: number; published: number }>(`${USER}/rides/series`, {
            ...form,
            title: form.title.trim(),
            description: form.description.trim(),
            notes: form.notes.trim() || null,
            vehicle_model: form.vehicle_model.trim() || null,
            vehicle_colour: form.vehicle_colour.trim() || null,
            plate_suffix: form.plate_suffix.trim() || null,
            category_id: form.category_id ?? undefined,
            contribution_minor: 0,
            stops: stopPayload(),
            repeat: { weekdays: repeat.days, until: repeat.until },
        }));
        if (result) emit('series', result);
        return;
    }
    if (!props.ride) {
        const saved = await submit.run(() => postData<Activity>(`${USER}/rides`, {
            ...form,
            title: form.title.trim(),
            description: form.description.trim(),
            notes: form.notes.trim() || null,
            vehicle_model: form.vehicle_model.trim() || null,
            vehicle_colour: form.vehicle_colour.trim() || null,
            plate_suffix: form.plate_suffix.trim() || null,
            category_id: form.category_id ?? undefined,
            contribution_minor: 0,
            stops: stopPayload(),
        }));
        if (saved) emit('saved', saved);
        return;
    }

    const diff: Record<string, unknown> = {};
    for (const key of ['title', 'description', 'vehicle_type', 'passenger_seats', 'notes', 'instant_booking', 'vehicle_model', 'vehicle_colour', 'plate_suffix', 'smoking_allowed', 'pets_allowed', 'luggage', 'quiet_ride'] as const) {
        const value = typeof form[key] === 'string' ? (form[key] as string).trim() : form[key];
        if (value !== initial[key]) diff[key] = (nullable as readonly string[]).includes(key) ? (value || null) : value;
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
            <FormField label="Description" for="rf-desc" :error="submit.fieldErrors.description" hint="Where you're going, stops for food, anything passengers should know. At least 10 characters.">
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

        <section class="space-y-4">
            <div>
                <h2 class="section-title">Car &amp; preferences</h2>
                <p class="muted mt-1">Helps passengers find your car at the pickup and know what to expect.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <FormField label="Make &amp; model" for="rf-model" optional :error="submit.fieldErrors.vehicle_model">
                    <input id="rf-model" v-model="form.vehicle_model" class="input" maxlength="60" placeholder="e.g. Hyundai i20" />
                </FormField>
                <FormField label="Colour" for="rf-colour" optional :error="submit.fieldErrors.vehicle_colour">
                    <input id="rf-colour" v-model="form.vehicle_colour" class="input" maxlength="30" placeholder="e.g. White" />
                </FormField>
                <FormField label="Plate ending" for="rf-plate" optional :error="submit.fieldErrors.plate_suffix" hint="Last 2–4 digits. Only confirmed passengers see it.">
                    <input id="rf-plate" v-model="form.plate_suffix" class="input" inputmode="numeric" maxlength="4" pattern="[0-9]*" placeholder="e.g. 4821" />
                </FormField>
            </div>
            <FormField label="Luggage space" for="rf-luggage" :error="submit.fieldErrors.luggage">
                <div id="rf-luggage" class="flex flex-wrap gap-2" role="radiogroup" aria-label="Luggage space">
                    <button v-for="o in luggageOptions" :key="o.value" type="button" role="radio" :aria-checked="form.luggage === o.value"
                        class="chip cursor-pointer" :class="form.luggage === o.value ? 'chip-selected' : ''" @click="form.luggage = o.value">{{ o.label }}</button>
                </div>
            </FormField>
            <div class="grid gap-3 sm:grid-cols-3">
                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-stone-200 px-3 py-2.5 text-sm text-stone-700">
                    <input v-model="form.smoking_allowed" type="checkbox" class="checkbox" /> Smoking allowed
                </label>
                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-stone-200 px-3 py-2.5 text-sm text-stone-700">
                    <input v-model="form.pets_allowed" type="checkbox" class="checkbox" /> Pets allowed
                </label>
                <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-stone-200 px-3 py-2.5 text-sm text-stone-700">
                    <input v-model="form.quiet_ride" type="checkbox" class="checkbox" /> Quiet ride
                </label>
            </div>
            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-amber-200 bg-amber-50/60 p-3.5">
                <input v-model="form.instant_booking" type="checkbox" class="checkbox mt-0.5" />
                <span class="text-sm">
                    <span class="flex items-center gap-1.5 font-semibold text-stone-900"><RiFlashlightLine class="size-4 text-amber-700" aria-hidden="true" /> Instant booking</span>
                    <span class="block text-stone-600">Verified members who fit your route and seats are confirmed straight away — no need to accept each request. You can still remove someone later.</span>
                </span>
            </label>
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

        <section v-if="!ride" class="space-y-3">
            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-stone-200 p-3.5">
                <input v-model="repeat.on" type="checkbox" class="checkbox mt-0.5" />
                <span class="text-sm">
                    <span class="flex items-center gap-1.5 font-semibold text-stone-900"><RiRepeatLine class="size-4 text-emerald-700" aria-hidden="true" /> Repeat this ride</span>
                    <span class="block text-stone-600">For a regular commute: set it up once and it is published for every chosen day.</span>
                </span>
            </label>
            <div v-if="repeat.on" class="space-y-4 rounded-xl border border-emerald-200 bg-emerald-50/40 p-4">
                <div>
                    <p class="mb-2 text-sm font-medium text-stone-700">On these days</p>
                    <div class="flex flex-wrap gap-2" role="group" aria-label="Repeat on">
                        <button v-for="d in weekdays" :key="d.iso" type="button" class="chip cursor-pointer" :class="repeat.days.includes(d.iso) ? 'chip-selected' : ''"
                            :aria-pressed="repeat.days.includes(d.iso)" @click="toggleDay(d.iso)">{{ d.short }}</button>
                    </div>
                    <p v-if="submit.under('repeat.weekdays')" class="field-error">{{ submit.under('repeat.weekdays') }}</p>
                </div>
                <FormField label="Last date" for="rf-until" :error="submit.under('repeat.until')" hint="Up to 90 days. You can stop it any time from My rides.">
                    <input id="rf-until" v-model="repeat.until" type="date" class="input w-48" :min="untilMin" :max="untilMax" />
                </FormField>
                <p v-if="repeatSummary" class="text-xs text-emerald-900">{{ repeatSummary }}</p>
                <p v-if="!stops[0]?.at" class="text-xs text-amber-800">Set the start time of the first trip above — every repeat uses the same times.</p>
            </div>
        </section>

        <AlertBox v-if="submit.error.value" tone="error">{{ submit.error.value }}</AlertBox>
        <div class="flex justify-end">
            <button type="submit" class="btn btn-primary" :disabled="submit.busy.value">
                {{ submit.busy.value ? 'Saving…' : ride ? 'Save changes' : repeat.on ? 'Publish repeating ride' : 'Save as draft' }}
            </button>
        </div>
    </form>
</template>
