import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { Location, SharedProps } from '../types/domain';

/**
 * One-time "near me" (owner decision 2026-12-03). The browser asks for
 * permission only when the member taps the button. The position stays in
 * this tab's memory: it is never stored, never sent to the server, and is
 * forgotten on reload. Only public meeting-point ids derived from it are
 * used as ordinary filters.
 */
const position = ref<{ lat: number; lng: number } | null>(null);
const status = ref<'idle' | 'locating' | 'ready' | 'denied' | 'unavailable'>('idle');

export function distanceKm(a: { lat: number; lng: number }, b: { lat: number; lng: number }): number {
    const rad = (d: number) => (d * Math.PI) / 180;
    const dLat = rad(b.lat - a.lat);
    const dLng = rad(b.lng - a.lng);
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(dLng / 2) ** 2;

    return 2 * 6371 * Math.asin(Math.sqrt(h));
}

export function useNearMe() {
    const page = usePage<SharedProps>();
    const enabled = computed(() => page.props.site?.map.near_me_enabled !== false && typeof navigator !== 'undefined' && 'geolocation' in navigator);
    const radiusKm = computed(() => page.props.site?.map.near_me_radius_km ?? 10);

    function locate(): Promise<{ lat: number; lng: number } | null> {
        if (position.value) return Promise.resolve(position.value);
        if (!enabled.value) {
            status.value = 'unavailable';
            return Promise.resolve(null);
        }
        status.value = 'locating';

        return new Promise((resolve) => {
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    // Rounded to ~100 m: enough to rank meeting points, less precise than the device fix.
                    position.value = { lat: Math.round(pos.coords.latitude * 1000) / 1000, lng: Math.round(pos.coords.longitude * 1000) / 1000 };
                    status.value = 'ready';
                    resolve(position.value);
                },
                (error) => {
                    status.value = error.code === error.PERMISSION_DENIED ? 'denied' : 'unavailable';
                    resolve(null);
                },
                { enableHighAccuracy: false, timeout: 10_000, maximumAge: 300_000 },
            );
        });
    }

    /** Locations sorted by distance from the device, each with `distanceKm`. */
    function rank(locations: Location[]): (Location & { distanceKm: number })[] {
        if (!position.value) return [];
        const here = position.value;

        return locations
            .map((l) => ({ ...l, distanceKm: distanceKm(here, { lat: l.latitude, lng: l.longitude }) }))
            .sort((a, b) => a.distanceKm - b.distanceKm);
    }

    function within(locations: Location[], km = radiusKm.value): (Location & { distanceKm: number })[] {
        return rank(locations).filter((l) => l.distanceKm <= km);
    }

    function forget(): void {
        position.value = null;
        status.value = 'idle';
    }

    const message = computed(() => ({
        idle: null,
        locating: 'Finding your approximate location…',
        ready: null,
        denied: 'Location permission was declined. You can still choose a place from the list.',
        unavailable: 'Your location is not available on this device.',
    })[status.value]);

    return { enabled, radiusKm, position, status, message, locate, rank, within, forget };
}
