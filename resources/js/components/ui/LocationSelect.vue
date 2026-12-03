<script setup lang="ts">
import { computed, defineAsyncComponent, onMounted, ref } from 'vue';
import { RiFocus3Line, RiMap2Line } from '@remixicon/vue';
import { useCatalog } from '../../composables/useCatalog';
import { distanceKm, useNearMe } from '../../composables/useNearMe';
import type { Location } from '../../types/domain';
import type { MapPlace, MapPoint } from '../map/MapView.vue';
import Modal from './Modal.vue';
import OptionSelect from './OptionSelect.vue';

// Leaflet loads only when a map is opened, keeping it out of every form's first load.
const MapView = defineAsyncComponent(() => import('../map/MapView.vue'));

/**
 * Public meeting points / places, grouped by district. v-model is a location id.
 * `with-map` adds "Pick on map" (OpenStreetMap) and "Nearest to me" (one-time
 * browser location, kept on the device — see useNearMe).
 */
const model = defineModel<number | null>({ default: null });
const props = withDefaults(defineProps<{ id?: string; placeholder?: string; invalid?: boolean; disabled?: boolean; exclude?: number[]; withMap?: boolean }>(), {
    placeholder: 'Choose a place',
    exclude: () => [],
    withMap: false,
});

const { locations, load } = useCatalog();
onMounted(() => { void load('locations'); });
const near = useNearMe();

const distances = computed(() => new Map(near.rank(locations.value).map((l) => [l.id, l.distanceKm])));
const options = computed(() => locations.value.map((location) => {
    const km = distances.value.get(location.id);
    const distance = km === undefined ? '' : ` · ${km < 1 ? '<1' : km.toFixed(1)} km`;

    return {
        value: String(location.id),
        label: location.name,
        detail: `${location.district}${distance}`,
        disabled: props.exclude.includes(location.id),
    };
}));

const value = computed({
    get: () => (model.value === null ? '' : String(model.value)),
    set: (raw: string) => { model.value = raw === '' ? null : Number(raw); },
});

const mapOpen = ref(false);
const points = computed<MapPoint[]>(() => [
    ...locations.value.map((l) => ({
        id: l.id,
        lat: l.latitude,
        lng: l.longitude,
        label: `${l.name}, ${l.district}${props.exclude.includes(l.id) ? ' (already used)' : ''}`,
        tone: props.exclude.includes(l.id) ? 'muted' as const : 'primary' as const,
        selected: l.id === model.value,
    })),
    ...(near.position.value ? [{ id: 'you', lat: near.position.value.lat, lng: near.position.value.lng, label: 'You (approximate)', tone: 'you' as const }] : []),
]);

function pickFromMap(id: number | string): void {
    if (typeof id !== 'number' || props.exclude.includes(id)) return;
    model.value = id;
    mapOpen.value = false;
    searched.value = null;
}

// A place found with the map search: list the closest public meeting points to it.
const searched = ref<MapPlace | null>(null);
const nearSearched = computed(() => {
    const place = searched.value;
    if (!place) return [];

    return locations.value
        .filter((l) => !props.exclude.includes(l.id))
        .map((l) => ({ ...l, km: distanceKm(place, { lat: l.latitude, lng: l.longitude }) }))
        .sort((a, b) => a.km - b.km)
        .slice(0, 5);
});

async function nearest(): Promise<void> {
    if (!(await near.locate())) return;
    const best = near.rank(locations.value).find((l) => !props.exclude.includes(l.id));
    if (best) model.value = best.id;
}

</script>

<template>
    <div>
        <OptionSelect
            :id="id"
            v-model="value"
            :options="options"
            :placeholder="locations.length ? placeholder : 'Loading places…'"
            :aria-label="placeholder"
            :invalid="invalid"
            :disabled="disabled"
        />
        <div v-if="withMap && !disabled" class="mt-1.5 flex flex-wrap gap-3 text-xs">
            <button type="button" class="inline-flex items-center gap-1 font-medium text-emerald-800 hover:underline" @click="mapOpen = true">
                <RiMap2Line class="size-3.5" aria-hidden="true" /> Pick on map
            </button>
            <button v-if="near.enabled.value" type="button" class="inline-flex items-center gap-1 font-medium text-emerald-800 hover:underline" :disabled="near.status.value === 'locating'" @click="nearest">
                <RiFocus3Line class="size-3.5" aria-hidden="true" /> {{ near.status.value === 'locating' ? 'Locating…' : 'Nearest to me' }}
            </button>
            <span v-if="near.message.value && near.status.value !== 'locating'" class="text-stone-500">{{ near.message.value }}</span>
        </div>

        <Modal :open="mapOpen" title="Choose a meeting point" size="lg" @close="mapOpen = false">
            <p class="mb-3 text-sm text-stone-600">Search a town or landmark, or tap a point to select it. These are public places only — never home addresses.</p>
            <MapView v-if="mapOpen" :points="points" height="24rem" searchable aria-label="Public meeting points" @select="pickFromMap" @place="searched = $event" />
            <div v-if="searched" class="mt-3">
                <p class="mb-2 text-sm font-medium text-stone-800">Meeting points nearest to {{ searched.name }}</p>
                <div class="flex flex-wrap gap-2">
                    <button v-for="l in nearSearched" :key="l.id" type="button" class="chip chip-selectable" :class="{ 'chip-selected': l.id === model }" @click="pickFromMap(l.id)">
                        {{ l.name }} <span class="text-stone-500">· {{ l.km < 1 ? '<1' : l.km.toFixed(1) }} km</span>
                    </button>
                </div>
            </div>
        </Modal>
    </div>
</template>
