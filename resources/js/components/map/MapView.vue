<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { SharedProps } from '../../types/domain';

export interface MapPoint {
    id: number | string;
    lat: number;
    lng: number;
    label: string;
    tone?: 'primary' | 'accent' | 'muted' | 'you';
    selected?: boolean;
}

/**
 * OpenStreetMap (Leaflet) view using the tile URL/attribution from site
 * settings. Circle markers only (no external marker images). Optional route
 * polyline connects points in order (rides, itineraries).
 */
const props = withDefaults(defineProps<{
    points: MapPoint[];
    route?: boolean;
    height?: string;
    interactive?: boolean;
    ariaLabel?: string;
}>(), { route: false, height: '18rem', interactive: true, ariaLabel: 'Map' });

const emit = defineEmits<{ select: [id: number | string] }>();

const page = usePage<SharedProps>();
const el = ref<HTMLElement | null>(null);
let map: L.Map | null = null;
let layer: L.LayerGroup | null = null;

const colors = {
    primary: { color: '#065f46', fill: '#10b981' },
    accent: { color: '#b45309', fill: '#fbbf24' },
    muted: { color: '#57534e', fill: '#d6d3d1' },
    you: { color: '#1d4ed8', fill: '#60a5fa' },
} as const;

function draw(): void {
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
    }).setView(settings?.center ?? [27.7, 85.32], settings?.zoom ?? 12);
    L.tileLayer(settings?.tile_url ?? 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: settings?.attribution ?? '&copy; OpenStreetMap contributors',
        maxZoom: 19,
    }).addTo(map);
    layer = L.layerGroup().addTo(map);
    draw();
});

watch(() => props.points, draw, { deep: true });

onBeforeUnmount(() => {
    map?.remove();
    map = null;
});
</script>

<template>
    <div ref="el" class="relative z-0 w-full overflow-hidden rounded-xl border border-stone-200" :style="{ height }" role="region" :aria-label="ariaLabel" />
</template>
