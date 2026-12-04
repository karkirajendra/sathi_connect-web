<script setup lang="ts">
import DatePicker from '../../../components/ui/DatePicker.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, reactive, ref, watch } from 'vue';
import { RiArrowGoBackLine, RiStarFill, RiCarLine, RiChat3Line, RiFlagLine, RiFlashlightLine, RiGroupLine, RiInformationLine } from '@remixicon/vue';
import RideOptionBadges from '../../../components/ride/RideOptionBadges.vue';
import RouteTimeline from '../../../components/ride/RouteTimeline.vue';
import TripStatus from '../../../components/ride/TripStatus.vue';
import ShareTrip from '../../../components/ride/ShareTrip.vue';
import type { MapPoint } from '../../../components/map/MapView.vue';
import ReportDialog from '../../../components/safety/ReportDialog.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import Avatar from '../../../components/ui/Avatar.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import FormField from '../../../components/ui/FormField.vue';
import Modal from '../../../components/ui/Modal.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import StatusBadge from '../../../components/ui/StatusBadge.vue';
import PlanEndedNotice from '../../../components/activity/PlanEndedNotice.vue';
import { PHASE_LABEL, planPhase } from '../../../utils/planPhase';
import { useSubmit } from '../../../composables/useForm';
import { useResource } from '../../../composables/useResource';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import PlanTools from '../../../components/activity/PlanTools.vue';
import type { CalendarEvent } from '../../../utils/calendar';
import RequestTracker from '../../../components/activity/RequestTracker.vue';
import WaitlistPanel from '../../../components/activity/WaitlistPanel.vue';
import { api, errorMessage, getData, USER } from '../../../services/api';
import type { Activity, Member } from '../../../types/domain';
import { formatDateTime, isoToLocalInput, labelize, localInputToIso } from '../../../utils/format';
import { queryParam } from '../../../utils/navigation';

// Leaflet is loaded on demand so it is not part of this page's first download.
const MapView = defineAsyncComponent(() => import('../../../components/map/MapView.vue'));

defineOptions({ layout: UserLayout });

const props = defineProps<{ id: number }>();
const toast = useToast();
const members = ref<Member[]>([]);

const { data: ride, loading, error, notFound, reload } = useResource(async () => {
    const loaded = await getData<Activity>(`${USER}/rides/${props.id}`);
    members.value = loaded.viewer?.membership === 'active'
        ? await getData<Member[]>(`${USER}/activities/${loaded.id}/members`).catch(() => [])
        : [];

    return loaded;
});

const stops = computed(() => ride.value?.ride?.stops ?? []);
const viewer = computed(() => ride.value?.viewer ?? null);
const isHost = computed(() => viewer.value?.role === 'host');
const isMember = computed(() => viewer.value?.membership === 'active');
const phase = computed(() => ride.value ? planPhase(ride.value) : 'upcoming');
const pendingRequest = computed(() => viewer.value?.request?.status === 'pending' ? viewer.value.request : null);
const started = computed(() => ride.value ? new Date(ride.value.starts_at) <= new Date() : false);
const canRequest = computed(() => ride.value?.status === 'published' && !isHost.value && !isMember.value && !pendingRequest.value
    && viewer.value?.membership !== 'removed' && !started.value);
const memberSince = computed(() => {
    const d = ride.value?.host_stats?.member_since;
    return d ? new Date(`${d}T00:00:00`).toLocaleDateString(undefined, { month: 'short', year: 'numeric' }) : '—';
});
// Return trip: the driver offers the reverse route; a passenger searches for a ride back.
const rideBackHref = computed(() => {
    const list = stops.value;
    if (list.length < 2) return '/app/rides';
    const from = list.find((s) => s.id === highlight.value.dropoff)?.location.id ?? list[list.length - 1].location.id;
    const to = list.find((s) => s.id === highlight.value.pickup)?.location.id ?? list[0].location.id;
    return `/app/rides?pickup=${from}&dropoff=${to}`;
});
const car = computed(() => {
    const r = ride.value?.ride;
    if (!r) return null;
    const name = [r.vehicle_colour, r.vehicle_model].filter(Boolean).join(' ');
    return name || null;
});
const passengers = computed(() => members.value.filter((m) => m.status === 'active' && m.role === 'participant'));

// Calendar entry for the driver and passengers (built in the browser; see utils/calendar.ts).
const calendarEvent = computed<CalendarEvent | null>(() => {
    const r = ride.value;
    const first = stops.value[0];
    const last = stops.value.at(-1);
    if (!r || !first || !last) return null;
    return {
        uid: `ride-${r.id}@sathiconnect`,
        title: `Ride: ${first.location.name} → ${last.location.name}`,
        startsAt: r.starts_at,
        endsAt: r.ends_at,
        location: `${first.location.name}, ${first.location.district}`,
        details: `Shared ride via ${stops.value.map((stop) => stop.location.name).join(' → ')}. Driver: ${r.host.display_name}.`,
        url: `${window.location.origin}/app/rides/${r.id}`,
    };
});

// Seat request
const seatOpen = ref(false);
const justSent = ref(false);
const seat = reactive({ pickup: null as number | null, dropoff: null as number | null, from: '', to: '', message: '' });
const request = useSubmit();

const pickupStop = computed(() => stops.value.find((s) => s.id === seat.pickup) ?? null);
const dropoffOptions = computed(() => {
    const index = stops.value.findIndex((s) => s.id === seat.pickup);
    return index === -1 ? [] : stops.value.slice(index + 1);
});

function windowAround(iso: string): { from: string; to: string } {
    const at = new Date(iso).getTime();
    return { from: isoToLocalInput(new Date(at - 15 * 60_000).toISOString()), to: isoToLocalInput(new Date(at + 30 * 60_000).toISOString()) };
}

watch(() => seat.pickup, () => {
    if (pickupStop.value) Object.assign(seat, windowAround(pickupStop.value.estimated_at));
    if (!dropoffOptions.value.some((s) => s.id === seat.dropoff)) seat.dropoff = dropoffOptions.value.at(-1)?.id ?? null;
});

function openSeatRequest(): void {
    const wantedPickup = Number(queryParam('pickup'));
    const wantedDropoff = Number(queryParam('dropoff'));
    seat.pickup = stops.value.some((s) => s.id === wantedPickup) ? wantedPickup : stops.value[0]?.id ?? null;
    if (pickupStop.value) Object.assign(seat, windowAround(pickupStop.value.estimated_at));
    seat.dropoff = dropoffOptions.value.some((s) => s.id === wantedDropoff) ? wantedDropoff : dropoffOptions.value.at(-1)?.id ?? null;
    seat.message = '';
    request.clear();
    seatOpen.value = true;
}

async function requestSeat(): Promise<void> {
    const created = await request.run(() => api.post<{ data: { status: string } }>(`${USER}/rides/${props.id}/requests`, {
        pickup_ride_stop_id: seat.pickup,
        dropoff_ride_stop_id: seat.dropoff,
        requested_pickup_from: localInputToIso(seat.from),
        requested_pickup_to: localInputToIso(seat.to),
        message: seat.message.trim() || null,
    }));
    if (created) {
        seatOpen.value = false;
        if (created.data?.status === 'confirmed') {
            toast.success("You're booked! The ride chat is now open.");
            await reload();
            return;
        }
        toast.success('Seat requested. The driver will be notified.');
        await reload();
        justSent.value = true;
    }
}

// Withdraw / leave
const busy = ref(false);
const actionError = ref<string | null>(null);
async function withdraw(): Promise<void> {
    if (!pendingRequest.value || !ride.value) return;
    busy.value = true;
    try {
        await api.post(`${USER}/activities/${ride.value.id}/requests/${pendingRequest.value.id}/cancel`);
        toast.info('Seat request withdrawn.');
        await reload();
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        busy.value = false;
    }
}

const leaveOpen = ref(false);
async function leave(): Promise<void> {
    if (!ride.value) return;
    busy.value = true;
    actionError.value = null;
    try {
        await api.post(`${USER}/activities/${ride.value.id}/leave`);
        leaveOpen.value = false;
        toast.info('You gave up your seat.');
        await reload();
    } catch (caught) {
        actionError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

const reportOpen = ref(false);
const delayMinutes = ref(0);
const highlight = computed(() => ({ pickup: Number(queryParam('pickup')) || null, dropoff: Number(queryParam('dropoff')) || null }));

const routePoints = computed<MapPoint[]>(() => stops.value.map((stop, index) => ({
    id: stop.id,
    lat: stop.location.latitude,
    lng: stop.location.longitude,
    label: `${index + 1}. ${stop.location.name}`,
    tone: stop.id === highlight.value.pickup || stop.id === highlight.value.dropoff ? 'accent' as const : 'primary' as const,
    selected: stop.id === highlight.value.pickup || stop.id === highlight.value.dropoff,
})));
</script>

<template>
    <Head :title="ride?.title ?? 'Ride'" />
    <main class="page">
        <StateBlock skeleton="detail" :loading="loading" :error="notFound ? 'This ride does not exist, is a draft, or is not visible to you.' : error" @retry="reload">
            <template v-if="ride && ride.ride">
                <Link href="/app/rides" class="mb-4 inline-block text-sm font-medium text-stone-500 hover:text-stone-800">← Find a ride</Link>

                <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
                    <article class="space-y-6">
                        <header class="card card-body">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="chip"><RiCarLine class="size-3.5" aria-hidden="true" /> {{ labelize(ride.ride.vehicle_type) }} · free carpool</span>
                                <StatusBadge :status="phase" :label="PHASE_LABEL[phase]" />
                                <StatusBadge v-if="isHost" status="host" label="You're driving" />
                                <StatusBadge v-else-if="isMember" status="confirmed" label="Seat confirmed" />
                            </div>
                            <h1 class="mt-3 text-2xl font-semibold tracking-tight text-stone-900 sm:text-3xl">{{ ride.title }}</h1>
                            <p class="mt-2 text-sm text-stone-600">Departs {{ formatDateTime(ride.starts_at) }}</p>
                            <p class="mt-1 flex items-center gap-1.5 text-sm text-stone-600">
                                <RiGroupLine class="size-4 text-stone-500" aria-hidden="true" />
                                {{ ride.ride.seats_available }} of {{ ride.ride.passenger_seats }} seats available
                            </p>
                            <RideOptionBadges :ride="ride.ride" size="md" class="mt-4" />
                        </header>

                        <AlertBox v-if="ride.status === 'cancelled'" tone="error">This ride was cancelled.</AlertBox>
                        <PlanEndedNotice :plan="ride" :is-host="isHost" :is-member="isMember" :host-name="ride.host.display_name" noun="ride" @completed="reload" />

                        <TripStatus v-if="(isHost || isMember) && ride.status === 'published'" :ride-id="ride.ride.id" :stops="stops" @delay="delayMinutes = $event" />

                        <section class="card card-body">
                            <h2 class="section-title mb-4">Route</h2>
                            <MapView :points="routePoints" route height="15rem" class="mb-4" aria-label="Ride route" />
                            <RouteTimeline :stops="stops" :pickup-id="highlight.pickup" :dropoff-id="highlight.dropoff" :delay-minutes="delayMinutes" />
                            <p class="mt-4 flex items-start gap-1.5 text-xs text-stone-500">
                                <RiInformationLine class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
                                Times are the driver's estimates. There is no live tracking — agree on details in the ride chat.
                            </p>
                        </section>

                        <section class="card card-body">
                            <h2 class="section-title">About this ride</h2>
                            <p class="mt-2 whitespace-pre-line text-sm leading-7 text-stone-700">{{ ride.description }}</p>
                            <p v-if="ride.ride.notes" class="mt-3 rounded-lg bg-stone-50 px-3 py-2 text-sm text-stone-700"><strong>Notes:</strong> {{ ride.ride.notes }}</p>
                        </section>

                        <section v-if="passengers.length" class="card card-body">
                            <h2 class="section-title">Passengers ({{ passengers.length }})</h2>
                            <ul class="mt-3 grid gap-3 sm:grid-cols-2">
                                <li v-for="member in passengers" :key="member.user.id" class="flex items-center gap-3">
                                    <Avatar :name="member.user.display_name" :src="member.user.avatar_url" />
                                    <Link :href="`/app/people/${member.user.id}`" class="text-sm font-medium hover:text-emerald-800">{{ member.user.display_name }}</Link>
                                </li>
                            </ul>
                        </section>
                    </article>

                    <aside class="space-y-4">
                        <div class="card card-body">
                            <div class="flex items-center gap-3">
                                <Avatar :name="ride.host.display_name" :src="ride.host.avatar_url" size="lg" />
                                <div class="min-w-0">
                                    <p class="text-xs text-stone-500">Driver</p>
                                    <Link :href="`/app/people/${ride.host.id}`" class="block truncate font-semibold text-stone-900 hover:text-emerald-800">{{ ride.host.display_name }}</Link>
                                </div>
                            </div>
                            <dl v-if="ride.host_stats" class="mt-4 grid grid-cols-3 gap-2 text-center">
                                <div class="rounded-xl bg-stone-50 px-2 py-2">
                                    <dt class="text-[11px] text-stone-500">Rating</dt>
                                    <dd class="flex items-center justify-center gap-1 text-sm font-semibold text-stone-900">
                                        <template v-if="ride.host_stats.rating"><RiStarFill class="size-3.5 text-amber-500" aria-hidden="true" />{{ ride.host_stats.rating }}<span class="text-[11px] font-normal text-stone-500">({{ ride.host_stats.reviews }})</span></template>
                                        <template v-else>—</template>
                                    </dd>
                                </div>
                                <div class="rounded-xl bg-stone-50 px-2 py-2">
                                    <dt class="text-[11px] text-stone-500">Completed</dt>
                                    <dd class="text-sm font-semibold text-stone-900">{{ ride.host_stats.completed || 'New' }}</dd>
                                </div>
                                <div class="rounded-xl bg-stone-50 px-2 py-2">
                                    <dt class="text-[11px] text-stone-500">Member since</dt>
                                    <dd class="text-sm font-semibold text-stone-900">{{ memberSince }}</dd>
                                </div>
                            </dl>
                            <div v-if="car || ride.ride.plate_suffix" class="mt-4 flex items-center gap-3 rounded-xl bg-stone-50 px-3 py-2.5">
                                <RiCarLine class="size-5 shrink-0 text-stone-500" aria-hidden="true" />
                                <div class="min-w-0 flex-1 text-sm">
                                    <p class="truncate font-medium text-stone-900">{{ car ?? labelize(ride.ride.vehicle_type) }}</p>
                                    <p v-if="ride.ride.plate_suffix" class="text-xs text-stone-500">Plate ends in <span class="font-mono font-semibold tracking-wider text-stone-800">{{ ride.ride.plate_suffix }}</span></p>
                                    <p v-else-if="!isHost && !isMember" class="text-xs text-stone-500">Plate shown once your seat is confirmed</p>
                                </div>
                            </div>
                            <div class="mt-5 space-y-2">
                                <template v-if="isHost">
                                    <Link :href="`/app/rides/${props.id}/manage`" class="btn btn-primary w-full">Seat requests</Link>
                                    <Link :href="`/app/rides/${props.id}/edit`" class="btn btn-secondary w-full">Edit or publish</Link>
                                </template>
                                <template v-else>
                                    <template v-if="canRequest">
                                        <template v-if="!ride.is_full">
                                            <button type="button" class="btn btn-primary w-full" @click="openSeatRequest">
                                                <RiFlashlightLine v-if="ride.ride.instant_booking" class="size-4" aria-hidden="true" />
                                                {{ ride.ride.instant_booking ? 'Book a seat' : 'Request a seat' }}
                                            </button>
                                            <p class="text-center text-xs text-stone-500">
                                                {{ ride.ride.instant_booking ? 'Instant booking — confirmed straight away if the route and time fit.' : 'The driver reviews each request.' }}
                                            </p>
                                        </template>
                                        <WaitlistPanel :activity-id="ride.id" :waitlist="viewer?.waitlist ?? null" :full="ride.is_full" noun="seat" @changed="reload" />
                                    </template>
                                    <RequestTracker v-else-if="pendingRequest" decider="driver" :just-sent="justSent" :busy="busy" @withdraw="withdraw" />
                                    <AlertBox v-else-if="viewer?.membership === 'removed'" tone="warning">The driver removed you from this ride.</AlertBox>
                                    <AlertBox v-else-if="viewer?.request?.status === 'rejected'" tone="info">The driver declined your request.</AlertBox>
                                    <button v-if="isMember && !started && ride.status === 'published'" type="button" class="btn btn-danger-outline w-full" @click="leaveOpen = true">Give up my seat</button>
                                </template>
                                <PlanTools
                                    v-if="calendarEvent && stops[0] && ['published', 'completed'].includes(ride.status)"
                                    :event="calendarEvent"
                                    :place="stops[0].location"
                                    :show-calendar="(isMember || isHost) && !started"
                                />
                                <Link v-if="isMember" href="/app/messages" class="btn btn-secondary w-full"><RiChat3Line class="size-4" aria-hidden="true" /> Ride chat</Link>
                                <ShareTrip v-if="(isMember || isHost) && ride.status === 'published'" :ride-id="ride.ride.id" :title="ride.title" />
                                <Link v-if="isHost" :href="`/app/rides/create?return=${ride.ride.id}`" class="btn btn-ghost w-full"><RiArrowGoBackLine class="size-4" aria-hidden="true" /> Offer the return trip</Link>
                                <Link v-else-if="isMember" :href="rideBackHref" class="btn btn-ghost w-full"><RiArrowGoBackLine class="size-4" aria-hidden="true" /> Find a ride back</Link>
                            </div>
                        </div>
                        <div class="card card-body text-sm text-stone-600">
                            <p class="font-medium text-stone-900">Before you get in</p>
                            <p class="mt-1">Check the driver and vehicle match the ride. Nobody may charge you a fare. <Link href="/safety" class="link">Safety guide</Link></p>
                            <button v-if="!isHost" type="button" class="mt-3 inline-flex items-center gap-1.5 text-rose-700 hover:underline" @click="reportOpen = true">
                                <RiFlagLine class="size-4" aria-hidden="true" /> Report this ride
                            </button>
                        </div>
                    </aside>
                </div>

                <Modal :open="seatOpen" :title="ride.ride.instant_booking ? 'Book a seat' : 'Request a seat'" @close="seatOpen = false">
                    <form id="seat-form" class="space-y-4" @submit.prevent="requestSeat">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <FormField label="Get on at" for="seat-pickup" :error="request.fieldErrors.pickup_ride_stop_id">
                                <select id="seat-pickup" v-model.number="seat.pickup" class="input">
                                    <option v-for="stop in stops.slice(0, -1)" :key="stop.id" :value="stop.id">{{ stop.location?.name }}</option>
                                </select>
                            </FormField>
                            <FormField label="Get off at" for="seat-dropoff" :error="request.fieldErrors.dropoff_ride_stop_id">
                                <select id="seat-dropoff" v-model.number="seat.dropoff" class="input">
                                    <option v-for="stop in dropoffOptions" :key="stop.id" :value="stop.id">{{ stop.location?.name }}</option>
                                </select>
                            </FormField>
                            <FormField label="Ready for pickup from" for="seat-from" :error="request.fieldErrors.requested_pickup_from">
                                <DatePicker id="seat-from" v-model="seat.from" mode="datetime" />
                            </FormField>
                            <FormField label="Until" for="seat-to" :error="request.fieldErrors.requested_pickup_to" hint="Window of at most 6 hours">
                                <DatePicker id="seat-to" v-model="seat.to" mode="datetime" :min="seat.from" />
                            </FormField>
                        </div>
                        <p v-if="pickupStop" class="text-xs text-stone-500">The driver expects to reach {{ pickupStop.location?.name }} around {{ formatDateTime(pickupStop.estimated_at) }}.</p>
                        <FormField label="Message to the driver" for="seat-msg" optional :error="request.fieldErrors.message">
                            <textarea id="seat-msg" v-model="seat.message" class="input min-h-20" maxlength="300" />
                        </FormField>
                        <AlertBox v-if="request.error.value" tone="error">{{ request.error.value }}</AlertBox>
                    </form>
                    <template #footer>
                        <button type="button" class="btn btn-secondary" @click="seatOpen = false">Cancel</button>
                        <button type="submit" form="seat-form" class="btn btn-primary" :disabled="request.busy.value || !seat.pickup || !seat.dropoff">
                            {{ request.busy.value ? 'Sending…' : ride.ride.instant_booking ? 'Book now' : 'Request seat' }}
                        </button>
                    </template>
                </Modal>

                <ConfirmDialog
                    :open="leaveOpen"
                    title="Give up your seat?"
                    message="Your seat is released for someone else and you lose access to the ride chat."
                    confirm-label="Give up seat"
                    tone="danger"
                    :busy="busy"
                    :error="actionError"
                    @close="leaveOpen = false"
                    @confirm="leave"
                />
                <ReportDialog :open="reportOpen" :target="{ type: 'activity', id: ride.id, label: 'ride' }" @close="reportOpen = false" />
            </template>
        </StateBlock>
    </main>
</template>
