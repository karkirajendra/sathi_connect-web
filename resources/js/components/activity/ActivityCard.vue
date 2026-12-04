<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { RiCalendar2Line, RiCarLine, RiGroupLine, RiMapPin2Line } from '@remixicon/vue';
import type { Activity } from '../../types/domain';
import { formatDateTime, formatMoney, formatTime } from '../../utils/format';
import MatchPanel from '../ui/MatchPanel.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { PHASE_LABEL, planPhase } from '../../utils/planPhase';

const props = withDefaults(defineProps<{ activity: Activity; showStatus?: boolean; compact?: boolean }>(), { showStatus: false, compact: false });
const phase = computed(() => planPhase(props.activity));

const isRide = computed(() => props.activity.ride !== null);
// Ride pages are keyed by the ride id (API `rides/{ride}`), not the activity id.
const href = computed(() => {
    if (!props.activity.ride) return `/app/activities/${props.activity.id}`;
    const match = props.activity.route_match;
    const query = match ? `?pickup=${match.pickup_ride_stop_id}&dropoff=${match.dropoff_ride_stop_id}` : '';

    return `/app/rides/${props.activity.ride.id}${query}`;
});
const route = computed(() => {
    const stops = props.activity.ride?.stops ?? [];
    if (stops.length < 2) return null;

    return `${stops[0].location?.name} → ${stops[stops.length - 1].location?.name}`;
});
const pickup = computed(() => {
    const match = props.activity.route_match;
    if (!match) return null;
    const stop = props.activity.ride?.stops.find((s) => s.id === match.pickup_ride_stop_id);

    return stop ? `Pickup at ${stop.location?.name} around ${formatTime(match.estimated_pickup_at)}` : null;
});
</script>

<template>
    <article class="card flex h-full flex-col transition hover:border-emerald-300 hover:shadow-md" :class="compact ? 'p-4' : 'p-5'">
        <div class="flex items-start justify-between gap-3">
            <span class="chip">
                <RiCarLine v-if="isRide" class="size-3.5" aria-hidden="true" />
                {{ activity.category?.name ?? (isRide ? 'Ride' : 'Activity') }}
            </span>
            <StatusBadge v-if="showStatus || phase !== 'upcoming'" :status="phase" :label="PHASE_LABEL[phase]" />
            <span v-else-if="activity.is_full" class="text-xs font-medium text-rose-700">Full</span>
        </div>

        <h3 class="font-semibold leading-snug text-stone-900" :class="compact ? 'mt-2 text-sm' : 'mt-3 text-base'">
            <Link :href="href" class="after:absolute after:inset-0 hover:text-emerald-800 focus:outline-none">{{ activity.title }}</Link>
        </h3>

        <dl class="space-y-1.5 text-stone-600" :class="compact ? 'mt-2 text-xs' : 'mt-3 text-sm'">
            <div class="flex items-center gap-2">
                <dt class="sr-only">When</dt>
                <RiCalendar2Line class="size-4 shrink-0 text-stone-500" aria-hidden="true" />
                <dd>{{ formatDateTime(activity.starts_at) }}</dd>
            </div>
            <div class="flex items-center gap-2">
                <dt class="sr-only">Where</dt>
                <RiMapPin2Line class="size-4 shrink-0 text-stone-500" aria-hidden="true" />
                <dd class="truncate">{{ route ?? activity.meeting_location?.name }}</dd>
            </div>
            <div class="flex items-center gap-2">
                <dt class="sr-only">Spots</dt>
                <RiGroupLine class="size-4 shrink-0 text-stone-500" aria-hidden="true" />
                <dd>
                    {{ activity.available_spots }} {{ isRide ? 'seat' : 'spot' }}{{ activity.available_spots === 1 ? '' : 's' }} left
                    <span v-if="!isRide && activity.estimated_cost_minor" class="text-stone-500">· ~{{ formatMoney(activity.estimated_cost_minor, activity.currency) }}</span>
                </dd>
            </div>
        </dl>

        <p v-if="pickup" class="text-xs font-medium text-emerald-800" :class="compact ? 'mt-2' : 'mt-3'">{{ pickup }}</p>
        <MatchPanel v-if="activity.match" :match="activity.match" compact :class="compact ? 'mt-3' : 'mt-4'" />

        <p v-if="!compact" class="mt-auto pt-4 text-xs text-stone-500">Hosted by {{ activity.host?.display_name }}</p>
    </article>
</template>

<style scoped>
article { position: relative; }
</style>
