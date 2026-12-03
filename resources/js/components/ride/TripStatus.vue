<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { RiCheckboxCircleLine, RiMapPin2Line, RiPulseLine, RiSteering2Line, RiTimeLine, RiUserLocationLine } from '@remixicon/vue';
import { useToast } from '../../composables/useToast';
import { api, errorMessage, getData, USER } from '../../services/api';
import type { RideStop } from '../../types/domain';
import { relativeTime } from '../../utils/format';

/**
 * Trip status without live tracking: one-tap updates for the driver
 * ("leaving now", "running late", "at a stop", "trip finished") and for
 * passengers ("I'm here", "running late"). Everyone else on the ride is
 * notified. Refreshes every 30 s while the trip is on.
 */
interface Update { id: number; status: string; delay_minutes: number | null; stop: { id: number; name: string } | null; by_driver: boolean; user: { id: number; display_name: string }; text: string; created_at: string }
interface Timeline { updates: Update[]; delay_minutes: number; finished: boolean; window_open: boolean; role: 'driver' | 'passenger' }

const props = defineProps<{ rideId: number; stops: RideStop[] }>();
const emit = defineEmits<{ delay: [minutes: number] }>();
const toast = useToast();
const timeline = ref<Timeline | null>(null);
const busy = ref(false);
const lateOpen = ref(false);
const stopOpen = ref(false);
const delays = [5, 10, 15, 30, 45];
let timer: ReturnType<typeof setInterval> | undefined;

const isDriver = computed(() => timeline.value?.role === 'driver');
const newestFirst = computed(() => [...(timeline.value?.updates ?? [])].reverse());

async function load(): Promise<void> {
    try {
        timeline.value = await getData<Timeline>(`${USER}/rides/${props.rideId}/status`);
        emit('delay', timeline.value.finished ? 0 : timeline.value.delay_minutes);
    } catch {
        timeline.value = null; // not a member, or ride gone
    }
}

async function send(status: string, extra: Record<string, unknown> = {}): Promise<void> {
    busy.value = true;
    try {
        timeline.value = (await api.post<{ data: Timeline }>(`${USER}/rides/${props.rideId}/status`, { status, ...extra })).data;
        emit('delay', timeline.value.finished ? 0 : timeline.value.delay_minutes);
        lateOpen.value = stopOpen.value = false;
        toast.success('Update sent to everyone on this ride.');
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        busy.value = false;
    }
}

const icon = (u: Update) => ({ leaving: RiSteering2Line, late: RiTimeLine, at_stop: RiMapPin2Line, finished: RiCheckboxCircleLine, here: RiUserLocationLine })[u.status] ?? RiPulseLine;

onMounted(async () => {
    await load();
    timer = setInterval(() => { if (timeline.value?.window_open && document.visibilityState === 'visible') void load(); }, 30_000);
});
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <section v-if="timeline && (timeline.window_open || timeline.updates.length)" class="card card-body" aria-labelledby="trip-status-title">
        <div class="flex items-center justify-between gap-3">
            <h2 id="trip-status-title" class="section-title flex items-center gap-2"><RiPulseLine class="size-4 text-emerald-700" aria-hidden="true" /> Trip status</h2>
            <span v-if="timeline.finished" class="chip bg-emerald-50 text-emerald-800">Trip finished</span>
            <span v-else-if="timeline.delay_minutes" class="chip bg-amber-50 text-amber-800">~{{ timeline.delay_minutes }} min late</span>
        </div>

        <div v-if="timeline.window_open && !timeline.finished" class="mt-4 flex flex-wrap gap-2">
            <template v-if="isDriver">
                <button type="button" class="btn btn-primary btn-sm" :disabled="busy" @click="send('leaving')"><RiSteering2Line class="size-4" aria-hidden="true" /> Leaving now</button>
                <button type="button" class="btn btn-secondary btn-sm" :disabled="busy" :aria-expanded="stopOpen" @click="stopOpen = !stopOpen; lateOpen = false"><RiMapPin2Line class="size-4" aria-hidden="true" /> At a stop</button>
            </template>
            <button v-else type="button" class="btn btn-primary btn-sm" :disabled="busy" @click="send('here')"><RiUserLocationLine class="size-4" aria-hidden="true" /> I'm at my pickup</button>
            <button type="button" class="btn btn-secondary btn-sm" :disabled="busy" :aria-expanded="lateOpen" @click="lateOpen = !lateOpen; stopOpen = false"><RiTimeLine class="size-4" aria-hidden="true" /> Running late</button>
            <button v-if="isDriver" type="button" class="btn btn-ghost btn-sm" :disabled="busy" @click="send('finished')"><RiCheckboxCircleLine class="size-4" aria-hidden="true" /> Trip finished</button>
        </div>
        <div v-if="lateOpen" class="mt-3 flex flex-wrap items-center gap-2" role="group" aria-label="How late">
            <span class="text-xs text-stone-500">About</span>
            <button v-for="m in delays" :key="m" type="button" class="chip cursor-pointer" :disabled="busy" @click="send('late', { delay_minutes: m })">{{ m }} min</button>
        </div>
        <div v-if="stopOpen" class="mt-3 flex flex-wrap items-center gap-2" role="group" aria-label="Which stop">
            <button v-for="s in stops" :key="s.id" type="button" class="chip cursor-pointer" :disabled="busy" @click="send('at_stop', { ride_stop_id: s.id })">{{ s.location?.name }}</button>
        </div>
        <p v-if="timeline.window_open && !timeline.updates.length" class="mt-3 text-xs text-stone-500">Updates go to everyone on this ride. No location is shared — only what you tap.</p>

        <ol v-if="newestFirst.length" class="mt-4 space-y-3">
            <li v-for="u in newestFirst" :key="u.id" class="flex items-start gap-3">
                <span class="grid size-7 shrink-0 place-items-center rounded-full" :class="u.by_driver ? 'bg-emerald-50 text-emerald-700' : 'bg-stone-100 text-stone-600'">
                    <component :is="icon(u)" class="size-3.5" aria-hidden="true" />
                </span>
                <div class="min-w-0 text-sm">
                    <p class="text-stone-800">{{ u.text }}</p>
                    <p class="text-xs text-stone-500">{{ relativeTime(u.created_at) }}</p>
                </div>
            </li>
        </ol>
    </section>
</template>
