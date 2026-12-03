<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { RiCarLine, RiPulseLine, RiShieldCheckLine, RiTimeLine } from '@remixicon/vue';
import AlertBox from '../../components/ui/AlertBox.vue';
import PublicLayout from '../../layouts/PublicLayout.vue';
import { getData, PUBLIC } from '../../services/api';
import { formatDateTime, formatTime, relativeTime } from '../../utils/format';

defineOptions({ layout: PublicLayout });

/**
 * A trip someone shared with you: driver, car, route with times and the latest
 * updates. No account needed. Refreshes every minute while the link is valid.
 */
interface Trip {
    title: string;
    status: string;
    sharer: { name: string; role: 'driver' | 'passenger' };
    driver: { name: string };
    car: { type?: string; model?: string; colour?: string; plate_suffix?: string };
    stops: { name: string; district: string; estimated_at: string; is_pickup: boolean; is_dropoff: boolean }[];
    delay_minutes: number;
    finished: boolean;
    updates: { text: string; created_at: string }[];
    expires_at: string;
}

const token = window.location.pathname.split('/').pop() ?? '';
const trip = ref<Trip | null>(null);
const missing = ref(false);
let timer: ReturnType<typeof setInterval> | undefined;

async function load(): Promise<void> {
    try {
        trip.value = await getData<Trip>(`${PUBLIC}/trips/${token}`);
    } catch {
        missing.value = true;
        trip.value = null;
        clearInterval(timer);
    }
}

const shifted = (iso: string) => new Date(new Date(iso).getTime() + (trip.value?.delay_minutes ?? 0) * 60_000).toISOString();
const car = computed(() => [trip.value?.car.colour, trip.value?.car.model].filter(Boolean).join(' ') || (trip.value?.car.type === 'van' ? 'Van' : 'Car'));

onMounted(async () => {
    await load();
    timer = setInterval(() => { if (document.visibilityState === 'visible') void load(); }, 60_000);
});
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <Head title="Shared trip">
        <meta name="robots" content="noindex, nofollow" />
    </Head>
    <div class="mx-auto w-full max-w-2xl px-4 py-10 sm:py-14">
        <div v-if="!trip && !missing" class="space-y-3" aria-hidden="true">
            <div class="skeleton h-8 w-2/3" /><div class="skeleton h-40 w-full rounded-2xl" /><div class="skeleton h-56 w-full rounded-2xl" />
        </div>

        <div v-else-if="missing" class="rounded-2xl border border-dashed border-stone-300 bg-white/60 px-5 py-14 text-center">
            <p class="text-base font-semibold text-stone-900">This trip link isn't active</p>
            <p class="mx-auto mt-1.5 max-w-md text-sm text-stone-500">It may have expired after the trip, or the person who shared it turned sharing off.</p>
        </div>

        <template v-else-if="trip">
            <p class="flex items-center gap-1.5 text-sm text-stone-500"><RiShieldCheckLine class="size-4 text-emerald-700" aria-hidden="true" /> {{ trip.sharer.name }} shared this {{ trip.sharer.role === 'driver' ? 'ride they are driving' : 'ride with you' }}</p>
            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-stone-900 sm:text-3xl">{{ trip.title }}</h1>

            <AlertBox v-if="trip.status === 'cancelled'" tone="error" class="mt-4">This ride was cancelled.</AlertBox>
            <AlertBox v-else-if="trip.finished" tone="success" class="mt-4">The driver marked the trip as finished.</AlertBox>
            <AlertBox v-else-if="trip.delay_minutes" tone="warning" class="mt-4">The driver is running about {{ trip.delay_minutes }} minutes late. Updated times are shown below.</AlertBox>

            <section class="card card-body mt-5">
                <div class="flex items-center gap-3">
                    <span class="grid size-11 place-items-center rounded-2xl bg-emerald-50 text-emerald-800"><RiCarLine class="size-5" aria-hidden="true" /></span>
                    <div>
                        <p class="text-xs text-stone-500">Driver</p>
                        <p class="font-semibold text-stone-900">{{ trip.driver.name }}</p>
                    </div>
                    <div class="ml-auto text-right">
                        <p class="text-sm font-medium text-stone-900">{{ car }}</p>
                        <p v-if="trip.car.plate_suffix" class="text-xs text-stone-500">Plate ends in <span class="font-mono font-semibold tracking-wider text-stone-800">{{ trip.car.plate_suffix }}</span></p>
                    </div>
                </div>
            </section>

            <section class="card card-body mt-4">
                <h2 class="section-title mb-4">Route</h2>
                <ol class="space-y-3 border-l-2 border-emerald-200 pl-5">
                    <li v-for="(stop, i) in trip.stops" :key="i" class="relative">
                        <span class="absolute -left-[27px] top-1 size-3 rounded-full ring-4 ring-white" :class="stop.is_pickup || stop.is_dropoff ? 'bg-amber-500' : 'bg-emerald-600'" />
                        <div class="flex flex-wrap items-baseline gap-x-2">
                            <p class="font-medium text-stone-900">{{ stop.name }}</p>
                            <span class="text-xs text-stone-500">{{ stop.district }}</span>
                            <span v-if="stop.is_pickup" class="chip bg-amber-100 text-amber-900">{{ trip.sharer.name }} gets on</span>
                            <span v-if="stop.is_dropoff" class="chip bg-amber-100 text-amber-900">{{ trip.sharer.name }} gets off</span>
                        </div>
                        <p class="text-xs text-stone-500">
                            <span :class="trip.delay_minutes ? 'line-through' : ''">{{ i === 0 ? formatDateTime(stop.estimated_at) : `~${formatTime(stop.estimated_at)}` }}</span>
                            <span v-if="trip.delay_minutes" class="ml-1.5 font-semibold text-amber-700">now ~{{ formatTime(shifted(stop.estimated_at)) }}</span>
                        </p>
                    </li>
                </ol>
                <p class="mt-4 flex items-start gap-1.5 text-xs text-stone-500"><RiTimeLine class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" /> Times are the driver's estimates. There is no live location — only the updates below.</p>
            </section>

            <section v-if="trip.updates.length" class="card card-body mt-4">
                <h2 class="section-title flex items-center gap-2"><RiPulseLine class="size-4 text-emerald-700" aria-hidden="true" /> Latest updates</h2>
                <ul class="mt-3 space-y-2">
                    <li v-for="(u, i) in trip.updates" :key="i" class="flex justify-between gap-3 text-sm">
                        <span class="text-stone-800">{{ u.text }}</span>
                        <span class="shrink-0 text-xs text-stone-500">{{ relativeTime(u.created_at) }}</span>
                    </li>
                </ul>
            </section>

            <p class="mt-6 text-center text-xs text-stone-500">In an emergency in Nepal call Police 100 or Ambulance 102. This page updates every minute and stops working after the trip.</p>
        </template>
    </div>
</template>
