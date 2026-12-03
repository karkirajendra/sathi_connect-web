<script setup lang="ts">
import type { RideStop } from '../../types/domain';
import { formatDateTime, formatTime } from '../../utils/format';

/** Ordered ride stops with estimated times; optional highlighted pickup/drop-off. */
const props = withDefaults(defineProps<{ stops: RideStop[]; pickupId?: number | null; dropoffId?: number | null; delayMinutes?: number }>(), { pickupId: null, dropoffId: null, delayMinutes: 0 });
// With a "running late" update, show the shifted time next to the planned one.
const shifted = (iso: string) => new Date(new Date(iso).getTime() + props.delayMinutes * 60_000).toISOString();
</script>

<template>
    <ol class="space-y-3 border-l-2 border-emerald-200 pl-5">
        <li v-for="(stop, index) in stops" :key="stop.id" class="relative">
            <span
                class="absolute -left-[27px] top-1 size-3 rounded-full ring-4 ring-white"
                :class="stop.id === pickupId || stop.id === dropoffId ? 'bg-amber-500' : 'bg-emerald-600'"
            />
            <div class="flex flex-wrap items-baseline gap-x-2">
                <p class="font-medium text-stone-900">{{ stop.location?.name }}</p>
                <span class="text-xs text-stone-500">{{ stop.location?.district }}</span>
                <span v-if="stop.id === pickupId" class="chip bg-amber-100 text-amber-900">Your pickup</span>
                <span v-if="stop.id === dropoffId" class="chip bg-amber-100 text-amber-900">Your drop-off</span>
            </div>
            <p class="text-xs text-stone-500">
                <span :class="delayMinutes ? 'line-through' : ''">{{ index === 0 ? formatDateTime(stop.estimated_at) : `~${formatTime(stop.estimated_at)}` }}</span>
                <span v-if="delayMinutes" class="ml-1.5 font-semibold text-amber-700">now ~{{ formatTime(shifted(stop.estimated_at)) }}</span>
            </p>
        </li>
    </ol>
</template>
