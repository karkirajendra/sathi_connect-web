<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RiFocus3Line, RiMap2Line } from '@remixicon/vue';
import { useCatalog } from '../../composables/useCatalog';
import { useNearMe } from '../../composables/useNearMe';
import type { Location } from '../../types/domain';
import MapView, { type MapPoint } from '../map/MapView.vue';
import Modal from './Modal.vue';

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

const groups = computed(() => {
    const map = new Map<string, Location[]>();
    for (const location of locations.value) {
        const list = map.get(location.district) ?? [];
        list.push(location);
        map.set(location.district, list);
    }

    return [...map.entries()].sort(([a], [b]) => a.localeCompare(b));
});

const distances = computed(() => new Map(near.rank(locations.value).map((l) => [l.id, l.distanceKm])));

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
}

async function nearest(): Promise<void> {
    if (!(await near.locate())) return;
    const best = near.rank(locations.value).find((l) => !props.exclude.includes(l.id));
    if (best) model.value = best.id;
}

const label = (l: Location) => {
    const km = distances.value.get(l.id);
    return km === undefined ? l.name : `${l.name} · ${km < 1 ? '<1' : km.toFixed(1)} km`;
};
</script>

<template>
    <div>
        <select :id="id" v-model="value" class="input" :class="{ 'input-error': invalid }" :disabled="disabled">
            <option value="">{{ locations.length ? placeholder : 'Loading places…' }}</option>
            <optgroup v-for="[district, items] in groups" :key="district" :label="district">
                <option v-for="location in items" :key="location.id" :value="String(location.id)" :disabled="exclude.includes(location.id)">
                    {{ label(location) }}
                </option>
            </optgroup>
        </select>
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
            <p class="mb-3 text-sm text-stone-600">Tap a point to select it. These are public places only — never home addresses.</p>
            <MapView v-if="mapOpen" :points="points" height="24rem" aria-label="Public meeting points" @select="pickFromMap" />
        </Modal>
    </div>
</template>
