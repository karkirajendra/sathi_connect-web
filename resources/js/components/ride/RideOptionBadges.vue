<script setup lang="ts">
import { computed } from 'vue';
import { RiBearSmileLine, RiFireLine, RiFlashlightLine, RiHeadphoneLine, RiProhibitedLine, RiSuitcase2Line } from '@remixicon/vue';
import type { Activity } from '../../types/domain';

/** Compact "what to expect" badges for a ride: instant booking, smoking, pets, luggage, quiet ride. */
const props = withDefaults(defineProps<{ ride: NonNullable<Activity['ride']>; size?: 'sm' | 'md'; showInstant?: boolean }>(), { size: 'sm', showInstant: true });

const luggageLabel = { none: 'No luggage', small: 'Small bag', medium: 'Medium bag', large: 'Large luggage' } as const;

const badges = computed(() => [
    props.ride.instant_booking && props.showInstant ? { key: 'instant', icon: RiFlashlightLine, label: 'Instant booking', tone: 'bg-amber-50 text-amber-800' } : null,
    !props.ride.smoking_allowed ? { key: 'smoke', icon: RiProhibitedLine, label: 'No smoking', tone: '' } : { key: 'smoke', icon: RiFireLine, label: 'Smoking allowed', tone: '' },
    props.ride.pets_allowed ? { key: 'pets', icon: RiBearSmileLine, label: 'Pets OK', tone: '' } : null,
    { key: 'luggage', icon: RiSuitcase2Line, label: luggageLabel[props.ride.luggage] ?? 'Small bag', tone: '' },
    props.ride.quiet_ride ? { key: 'quiet', icon: RiHeadphoneLine, label: 'Quiet ride', tone: '' } : null,
].filter((b) => b !== null));
</script>

<template>
    <ul class="flex flex-wrap gap-1.5" aria-label="Ride details">
        <li v-for="badge in badges" :key="badge.key" class="chip" :class="[badge.tone, size === 'sm' ? 'text-[11px]' : '']">
            <component :is="badge.icon" class="size-3.5" aria-hidden="true" /> {{ badge.label }}
        </li>
    </ul>
</template>
