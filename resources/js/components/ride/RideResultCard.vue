<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { RiFlashlightLine, RiStarFill, RiWalkLine } from '@remixicon/vue';
import type { Activity } from '../../types/domain';
import { formatDate, formatTime } from '../../utils/format';
import Avatar from '../ui/Avatar.vue';
import RideOptionBadges from './RideOptionBadges.vue';

/**
 * One ride in search results, laid out the way carpool apps do it: your
 * pickup → drop-off times on a timeline, how far you walk at each end, seats
 * left, the driver, and what to expect in the car.
 */
const props = defineProps<{ activity: Activity }>();

const ride = computed(() => props.activity.ride!);
const match = computed(() => props.activity.route_match ?? null);
const stops = computed(() => ride.value.stops);

const pickup = computed(() => (match.value ? stops.value.find((s) => s.id === match.value!.pickup_ride_stop_id) : stops.value[0]) ?? null);
const dropoff = computed(() => (match.value ? stops.value.find((s) => s.id === match.value!.dropoff_ride_stop_id) : stops.value[stops.value.length - 1]) ?? null);

const href = computed(() => `/app/rides/${ride.value.id}${match.value ? `?pickup=${match.value.pickup_ride_stop_id}&dropoff=${match.value.dropoff_ride_stop_id}` : ''}`);

const duration = computed(() => {
    if (!pickup.value || !dropoff.value) return null;
    const min = Math.round((Date.parse(dropoff.value.estimated_at) - Date.parse(pickup.value.estimated_at)) / 60_000);
    return min >= 60 ? `${Math.floor(min / 60)} h ${min % 60 ? `${min % 60} min` : ''}`.trim() : `${min} min`;
});

const walk = (metres?: number, minutes?: number) => (!metres ? null : `${minutes ?? Math.ceil(metres / 80)} min walk · ${metres >= 1000 ? `${(metres / 1000).toFixed(1)} km` : `${Math.round(metres / 10) * 10} m`}`);
const pickupWalk = computed(() => walk(match.value?.pickup_walk_m, match.value?.pickup_walk_min));
const dropoffWalk = computed(() => walk(match.value?.dropoff_walk_m, match.value?.dropoff_walk_min));

const score = computed(() => match.value?.match_percent ?? null);
const scoreTone = computed(() => (score.value === null ? '' : score.value >= 80 ? 'bg-emerald-50 text-emerald-800' : score.value >= 55 ? 'bg-amber-50 text-amber-800' : 'bg-stone-100 text-stone-700'));
const seats = computed(() => props.activity.available_spots);
const car = computed(() => [ride.value.vehicle_colour, ride.value.vehicle_model].filter(Boolean).join(' ') || (ride.value.vehicle_type === 'van' ? 'Van' : 'Car'));
</script>

<template>
    <article class="card relative p-4 transition hover:border-emerald-300 hover:shadow-md sm:p-5">
        <div class="flex items-center justify-between gap-3 text-xs text-stone-500">
            <span>{{ formatDate(pickup?.estimated_at) }}</span>
            <div class="flex items-center gap-1.5">
                <span v-if="ride.instant_booking" class="chip bg-amber-50 text-[11px] text-amber-800"><RiFlashlightLine class="size-3.5" aria-hidden="true" /> Instant</span>
                <span v-if="score !== null" class="chip text-[11px] font-semibold" :class="scoreTone" :title="`How well this ride fits your points and time`">{{ score }}% match</span>
            </div>
        </div>

        <ol class="mt-3 grid grid-cols-[auto_1rem_minmax(0,1fr)] gap-x-2">
            <li class="contents">
                <span class="whitespace-nowrap text-base font-semibold tabular-nums text-stone-900">{{ formatTime(pickup?.estimated_at) }}</span>
                <span class="relative flex justify-center pt-1.5" aria-hidden="true">
                    <span class="z-10 size-2.5 rounded-full border-2 border-emerald-700 bg-white" />
                    <span class="absolute top-4 -bottom-1 w-0.5 bg-emerald-200" />
                </span>
                <span class="min-w-0 pb-1">
                    <span class="block truncate font-medium text-stone-900">{{ pickup?.location?.name }}</span>
                    <span v-if="pickupWalk" class="flex items-center gap-1 text-xs text-stone-500"><RiWalkLine class="size-3.5" aria-hidden="true" /> {{ pickupWalk }} from your pickup</span>
                </span>
            </li>
            <li class="contents">
                <span class="whitespace-nowrap py-1 text-[11px] text-stone-500">{{ duration }}</span>
                <span class="relative flex justify-center" aria-hidden="true"><span class="absolute inset-y-0 w-0.5 bg-emerald-200" /></span>
                <span />
            </li>
            <li class="contents">
                <span class="whitespace-nowrap text-base font-semibold tabular-nums text-stone-900">{{ formatTime(dropoff?.estimated_at) }}</span>
                <span class="relative flex justify-center pt-1.5" aria-hidden="true">
                    <span class="absolute -top-1 h-2.5 w-0.5 bg-emerald-200" />
                    <span class="z-10 size-2.5 rounded-full bg-emerald-700" />
                </span>
                <span class="min-w-0">
                    <span class="block truncate font-medium text-stone-900">{{ dropoff?.location?.name }}</span>
                    <span v-if="dropoffWalk" class="flex items-center gap-1 text-xs text-stone-500"><RiWalkLine class="size-3.5" aria-hidden="true" /> {{ dropoffWalk }} to your drop-off</span>
                </span>
            </li>
        </ol>

        <RideOptionBadges :ride="ride" :show-instant="false" class="mt-3" />

        <div class="mt-4 flex items-center gap-3 border-t border-stone-100 pt-3">
            <Avatar :name="activity.host?.display_name" :src="activity.host?.avatar_url" size="sm" />
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-stone-900">
                    <Link :href="href" class="after:absolute after:inset-0 focus:outline-none">{{ activity.host?.display_name }}</Link>
                </p>
                <p class="flex items-center gap-1 truncate text-xs text-stone-500">
                    <template v-if="activity.host_stats?.rating"><RiStarFill class="size-3 text-amber-500" aria-hidden="true" /><span class="font-medium text-stone-700">{{ activity.host_stats.rating }}</span> ·</template>
                    <template v-if="activity.host_stats?.completed">{{ activity.host_stats.completed }} trip{{ activity.host_stats.completed === 1 ? '' : 's' }} ·</template>
                    <template v-else-if="activity.host_stats">New driver ·</template>
                    {{ car }}
                </p>
            </div>
            <p class="text-right text-sm">
                <span class="font-semibold" :class="seats > 0 ? 'text-stone-900' : 'text-rose-700'">{{ seats > 0 ? seats : 'Full' }}</span>
                <span v-if="seats > 0" class="block text-[11px] text-stone-500">seat{{ seats === 1 ? '' : 's' }} left</span>
            </p>
        </div>
        <p class="sr-only">{{ activity.title }}, free ride</p>
    </article>
</template>
