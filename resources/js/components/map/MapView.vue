<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { RiCloseLine, RiMapPin2Line, RiSearchLine } from '@remixicon/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { api, USER } from '../../services/api';
import type { SharedProps } from '../../types/domain';

export interface MapPoint {
    id: number | string;
    lat: number;
    lng: number;
    label: string;
    tone?: 'primary' | 'accent' | 'muted' | 'you';
    selected?: boolean;
}

export interface MapPlace { name: string; detail: string; lat: number; lng: number; kind: string }

/**
 * OpenStreetMap (Leaflet) view using the tile URL/attribution from site
 * settings. Circle markers only (no external marker images). Optional route
 * polyline connects points in order (rides, itineraries).
 *
 * `searchable` adds a search box: meeting points on the map match instantly
 * on the device; towns and landmarks come from the server's place search
 * (GET /user/geo/places — the browser never talks to the geocoder). A found
 * place only moves the map and is announced with `place`; it is never saved.
 */
const props = withDefaults(defineProps<{
    points: MapPoint[];
    route?: boolean;
    height?: string;
    interactive?: boolean;
    ariaLabel?: string;
    searchable?: boolean;
    searchPlaceholder?: string;
}>(), { route: false, height: '18rem', interactive: true, ariaLabel: 'Map', searchable: false, searchPlaceholder: 'Search a place or meeting point' });

const emit = defineEmits<{ select: [id: number | string]; place: [place: MapPlace | null] }>();

const page = usePage<SharedProps>();
const el = ref<HTMLElement | null>(null);
let map: L.Map | null = null;
let layer: L.LayerGroup | null = null;
let placeMarker: L.CircleMarker | null = null;

const colors = {
    primary: { color: '#065f46', fill: '#10b981' },
    accent: { color: '#b45309', fill: '#fbbf24' },
    muted: { color: '#57534e', fill: '#d6d3d1' },
    you: { color: '#1d4ed8', fill: '#60a5fa' },
} as const;

function draw(fit = true): void {
    if (!map || !layer) return;
    layer.clearLayers();
    const latLngs: L.LatLngExpression[] = [];
    for (const p of props.points) {
        const tone = colors[p.tone ?? 'primary'];
        const marker = L.circleMarker([p.lat, p.lng], {
            radius: p.selected ? 10 : 7,
            color: tone.color,
            weight: p.selected ? 4 : 2,
            fillColor: tone.fill,
            fillOpacity: 0.85,
        }).bindTooltip(p.label, { direction: 'top', offset: [0, -6] });
        marker.on('click', () => emit('select', p.id));
        marker.addTo(layer);
        if (p.tone !== 'you') latLngs.push([p.lat, p.lng]);
    }
    if (props.route && latLngs.length > 1) {
        L.polyline(latLngs, { color: '#047857', weight: 4, opacity: 0.7, dashArray: '8 6' }).addTo(layer);
    }
    if (!fit || placeMarker) return;
    const all = props.points.map((p) => [p.lat, p.lng] as L.LatLngTuple);
    if (all.length === 1) map.setView(all[0], 14);
    else if (all.length > 1) map.fitBounds(L.latLngBounds(all), { padding: [28, 28], maxZoom: 15 });
}

onMounted(() => {
    if (!el.value) return;
    const settings = page.props.site?.map;
    map = L.map(el.value, {
        scrollWheelZoom: false,
        dragging: props.interactive,
        zoomControl: props.interactive,
        attributionControl: true,
        preferCanvas: true,
    }).setView(settings?.center ?? [27.7, 85.32], settings?.zoom ?? 12);
    L.tileLayer(settings?.tile_url ?? 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: settings?.attribution ?? '&copy; OpenStreetMap contributors',
        maxZoom: 19,
    }).addTo(map);
    // Scroll-zoom only after the member interacts with the map, so page scrolling is not hijacked.
    if (props.interactive) map.once('focus click', () => map?.scrollWheelZoom.enable());
    layer = L.layerGroup().addTo(map);
    draw();
});

// Selection changes redraw markers without re-fitting (keeps the member's zoom and pan).
watch(() => props.points, (next, prev) => draw(!prev || next.length !== prev.length || next.some((p, i) => p.id !== prev[i]?.id)), { deep: true });

onBeforeUnmount(() => {
    controller?.abort();
    if (timer) clearTimeout(timer);
    map?.remove();
    map = null;
});

// ------------------------------------------------------------------ search

const query = ref('');
const open = ref(false);
const active = ref(-1);
const places = ref<MapPlace[]>([]);
const searching = ref(false);
const remoteNote = ref<string | null>(null);
const remoteEnabled = computed(() => page.props.site?.map.place_search_enabled !== false);
let controller: AbortController | null = null;
let timer: ReturnType<typeof setTimeout> | null = null;

const fold = (s: string) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const localMatches = computed(() => {
    const q = fold(query.value.trim());
    if (q.length < 1) return [];

    return props.points
        .filter((p) => p.tone !== 'you' && fold(p.label).includes(q))
        .sort((a, b) => Number(!fold(a.label).startsWith(q)) - Number(!fold(b.label).startsWith(q)))
        .slice(0, 5);
});

type Option = { type: 'point'; point: MapPoint } | { type: 'place'; place: MapPlace };
const options = computed<Option[]>(() => [
    ...localMatches.value.map((point) => ({ type: 'point' as const, point })),
    ...places.value.map((place) => ({ type: 'place' as const, place })),
]);

watch(query, (value) => {
    active.value = -1;
    remoteNote.value = null;
    controller?.abort();
    if (timer) clearTimeout(timer);
    places.value = [];
    const q = value.trim();
    if (!remoteEnabled.value || q.length < 3 || picking) { searching.value = false; picking = false; return; }
    open.value = true;
    searching.value = true;
    timer = setTimeout(() => void searchPlaces(q), 450);
});

async function searchPlaces(q: string): Promise<void> {
    controller = new AbortController();
    try {
        const response = await api.get<{ data: MapPlace[]; meta: { available: boolean } }>(`${USER}/geo/places`, { q }, controller.signal);
        if (query.value.trim() !== q) return;
        places.value = response.data;
        if (!response.meta.available) remoteNote.value = 'Place search is busy — try again in a moment.';
    } catch (caught) {
        if (caught instanceof DOMException && caught.name === 'AbortError') return;
        remoteNote.value = 'Place search is not available right now.';
    } finally {
        if (query.value.trim() === q) searching.value = false;
    }
}

// Set while the box is filled with the chosen result, so that does not start a new search.
let picking = false;

function choose(option: Option): void {
    if (!map) return;
    if (option.type === 'point') {
        clearPlace();
        map.flyTo([option.point.lat, option.point.lng], Math.max(map.getZoom(), 15), { duration: 0.6 });
        emit('select', option.point.id);
    } else {
        const { lat, lng } = option.place;
        placeMarker?.remove();
        placeMarker = L.circleMarker([lat, lng], { radius: 9, color: '#6d28d9', weight: 3, fillColor: '#a78bfa', fillOpacity: 0.5, dashArray: '3 3' })
            .bindTooltip(`${option.place.name} (searched place)`, { direction: 'top', offset: [0, -6] })
            .addTo(map);
        map.flyTo([lat, lng], 15, { duration: 0.6 });
        emit('place', option.place);
    }
    picking = true;
    query.value = option.type === 'point' ? option.point.label : option.place.name;
    open.value = false;
}

function clearPlace(): void {
    if (placeMarker) {
        placeMarker.remove();
        placeMarker = null;
        emit('place', null);
    }
}

function clear(): void {
    query.value = '';
    open.value = false;
    clearPlace();
}

function onInput(): void {
    open.value = query.value.trim().length > 0;
}

function onKeydown(event: KeyboardEvent): void {
    if (!open.value && event.key === 'ArrowDown') { open.value = options.value.length > 0; return; }
    if (event.key === 'ArrowDown') { active.value = Math.min(active.value + 1, options.value.length - 1); event.preventDefault(); }
    else if (event.key === 'ArrowUp') { active.value = Math.max(active.value - 1, 0); event.preventDefault(); }
    else if (event.key === 'Enter') {
        event.preventDefault();
        const pick = options.value[active.value >= 0 ? active.value : 0];
        if (pick) choose(pick);
    } else if (event.key === 'Escape') { open.value = false; }
}

const listId = `map-search-${Math.random().toString(36).slice(2, 8)}`;
</script>

<template>
    <div class="relative z-0 w-full">
        <div ref="el" class="w-full overflow-hidden rounded-xl border border-stone-200" :style="{ height }" role="region" :aria-label="ariaLabel" />

        <div v-if="searchable && interactive" class="absolute inset-x-3 top-3 z-[1000] sm:left-14 sm:right-auto sm:w-80">
            <div class="relative">
                <RiSearchLine class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-stone-400" aria-hidden="true" />
                <input
                    v-model="query"
                    type="search"
                    class="input h-10 pl-9 pr-9 shadow-md"
                    :placeholder="searchPlaceholder"
                    role="combobox"
                    autocomplete="off"
                    :aria-expanded="open && options.length > 0"
                    :aria-controls="listId"
                    :aria-activedescendant="active >= 0 ? `${listId}-${active}` : undefined"
                    aria-autocomplete="list"
                    :aria-label="searchPlaceholder"
                    @input="onInput"
                    @keydown="onKeydown"
                    @focus="open = query.trim().length > 0 && options.length > 0"
                    @blur="open = false"
                />
                <button v-if="query" type="button" class="absolute right-2 top-1/2 -translate-y-1/2 rounded-md p-1 text-stone-500 hover:bg-stone-100" aria-label="Clear search" @mousedown.prevent @click="clear">
                    <RiCloseLine class="size-4" aria-hidden="true" />
                </button>
            </div>
            <div v-if="open" class="mt-1 max-h-72 overflow-y-auto rounded-xl border border-stone-200 bg-white py-1 shadow-lg">
                <ul :id="listId" role="listbox" :aria-label="`Results for ${query}`">
                    <li
                        v-for="(option, index) in options"
                        :id="`${listId}-${index}`"
                        :key="option.type === 'point' ? `p${option.point.id}` : `g${index}`"
                        role="option"
                        :aria-selected="index === active"
                        class="flex cursor-pointer items-start gap-2 px-3 py-2 text-sm"
                        :class="index === active ? 'bg-emerald-50' : 'hover:bg-stone-50'"
                        @mousedown.prevent
                        @click="choose(option)"
                        @mouseenter="active = index"
                    >
                        <template v-if="option.type === 'point'">
                            <span class="mt-1 size-2.5 shrink-0 rounded-full bg-emerald-500 ring-2 ring-emerald-800/40" aria-hidden="true" />
                            <span class="min-w-0"><span class="block truncate font-medium text-stone-900">{{ option.point.label }}</span><span class="text-xs text-stone-500">Meeting point</span></span>
                        </template>
                        <template v-else>
                            <RiMapPin2Line class="mt-0.5 size-4 shrink-0 text-violet-600" aria-hidden="true" />
                            <span class="min-w-0"><span class="block truncate font-medium text-stone-900">{{ option.place.name }}</span><span class="block truncate text-xs text-stone-500">{{ option.place.detail || option.place.kind }}</span></span>
                        </template>
                    </li>
                </ul>
                <p v-if="searching" class="px-3 py-2 text-xs text-stone-500">Searching places…</p>
                <p v-else-if="remoteNote" class="px-3 py-2 text-xs text-amber-700">{{ remoteNote }}</p>
                <p v-else-if="!options.length" class="px-3 py-2 text-xs text-stone-500">{{ query.trim().length < 3 && remoteEnabled ? 'Keep typing to search places…' : 'No matches.' }}</p>
                <p v-if="places.length" class="border-t border-stone-100 px-3 pt-1.5 text-[11px] text-stone-400">Places © OpenStreetMap contributors</p>
            </div>
        </div>
    </div>
</template>
