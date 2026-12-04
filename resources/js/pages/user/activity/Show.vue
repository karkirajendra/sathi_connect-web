<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, ref } from 'vue';
import {
    RiCalendar2Line,
    RiChat3Line,
    RiFlagLine,
    RiGroupLine,
    RiMapPin2Line,
    RiMoneyRupeeCircleLine,
    RiRepeatLine,
    RiRouteLine,
    RiStarLine,
    RiUserStarLine,
    RiWallet3Line,
} from '@remixicon/vue';
import ReportDialog from '../../../components/safety/ReportDialog.vue';
import ReviewDialog from '../../../components/safety/ReviewDialog.vue';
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
import type { MapPoint } from '../../../components/map/MapView.vue';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import PlanTools from '../../../components/activity/PlanTools.vue';
import type { CalendarEvent } from '../../../utils/calendar';
import RequestTracker from '../../../components/activity/RequestTracker.vue';
import WaitlistPanel from '../../../components/activity/WaitlistPanel.vue';
import PlanPolls from '../../../components/activity/PlanPolls.vue';
import PlanPhotos from '../../../components/activity/PlanPhotos.vue';
import { useIdentity } from '../../../composables/useIdentity';
import { api, errorMessage, getData, USER } from '../../../services/api';
import type { Activity, JoinRequest, Member, SharedProps } from '../../../types/domain';
import { formatDateTime, formatMoney, formatRange, labelize } from '../../../utils/format';

// Leaflet is loaded on demand so it is not part of this page's first download.
const MapView = defineAsyncComponent(() => import('../../../components/map/MapView.vue'));

defineOptions({ layout: UserLayout });

const props = defineProps<{ id: number }>();
const { verified } = useIdentity();
const page = usePage<SharedProps>();
const me = computed(() => page.props.currentUser?.id);
const toast = useToast();
const members = ref<Member[]>([]);

const { data: activity, loading, error, notFound, reload } = useResource(async () => {
    const loaded = await getData<Activity>(`${USER}/activities/${props.id}`);
    if (loaded.ride) router.visit(`/app/rides/${loaded.ride.id}`, { replace: true });
    const role = loaded.viewer?.role;
    members.value = role && loaded.viewer?.membership === 'active'
        ? await getData<Member[]>(`${USER}/activities/${props.id}/members`).catch(() => [])
        : [];

    return loaded;
});

const viewer = computed(() => activity.value?.viewer ?? null);
const isHost = computed(() => viewer.value?.role === 'host');
const isMember = computed(() => viewer.value?.membership === 'active');
const started = computed(() => activity.value ? new Date(activity.value.starts_at) <= new Date() : false);
const pendingRequest = computed(() => viewer.value?.request?.status === 'pending' ? viewer.value.request : null);
const canRequest = computed(() => activity.value?.status === 'published' && !isHost.value && !isMember.value && !pendingRequest.value
    && viewer.value?.membership !== 'removed' && !started.value);
const activeMembers = computed(() => members.value.filter((m) => m.status === 'active'));
const reviewable = computed(() => activeMembers.value.map((m) => m.user).filter((u) => u.id !== me.value));
// Calendar entry for members (built in the browser; see utils/calendar.ts).
const calendarEvent = computed<CalendarEvent | null>(() => {
    const a = activity.value;
    if (!a) return null;
    return {
        uid: `activity-${a.id}@sathiconnect`,
        title: a.title,
        startsAt: a.starts_at,
        endsAt: a.ends_at,
        location: `${a.meeting_location.name}, ${a.meeting_location.district}`,
        details: `Meet at ${a.meeting_location.name}. Hosted by ${a.host.display_name} on SathiConnect.`,
        url: `${window.location.origin}/app/activities/${a.id}`,
    };
});
const ended = computed(() => activity.value ? new Date(activity.value.ends_at) <= new Date() : false);
const phase = computed(() => activity.value ? planPhase(activity.value) : 'upcoming');
const inGroup = computed(() => isMember.value || isHost.value);
const durationMinutes = computed(() => activity.value ? Math.round((new Date(activity.value.ends_at).getTime() - new Date(activity.value.starts_at).getTime()) / 60_000) : 0);
const showExpenses = computed(() => activity.value?.category.kind === 'trip' && isMember.value && ['published', 'completed'].includes(activity.value.status));

// Join request
const joinOpen = ref(false);
const justSent = ref(false);
const joinMessage = ref('');
const join = useSubmit();
async function requestToJoin(): Promise<void> {
    const created = await join.run(() => api.post<{ data: JoinRequest }>(`${USER}/activities/${props.id}/requests`, { message: joinMessage.value.trim() || null }));
    if (created) {
        joinOpen.value = false;
        toast.success('Request sent. The host will be notified.');
        await reload();
        justSent.value = true;
    }
}

// Cancel request / leave
const busy = ref(false);
const actionError = ref<string | null>(null);
async function cancelRequest(): Promise<void> {
    if (!pendingRequest.value) return;
    busy.value = true;
    try {
        await api.post(`${USER}/activities/${props.id}/requests/${pendingRequest.value.id}/cancel`);
        toast.info('Request withdrawn.');
        await reload();
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        busy.value = false;
    }
}

const leaveOpen = ref(false);
async function leave(): Promise<void> {
    busy.value = true;
    actionError.value = null;
    try {
        await api.post(`${USER}/activities/${props.id}/leave`);
        leaveOpen.value = false;
        toast.info('You left this activity.');
        await reload();
    } catch (caught) {
        actionError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}

// Repeat this plan (host): copies it every 1, 2 or 4 weeks.
const repeatOpen = ref(false);
const repeatEvery = ref(1);
const repeatCount = ref(4);
const repeating = useSubmit();
const repeatDates = computed(() => {
    const a = activity.value;
    if (!a) return [];
    return Array.from({ length: repeatCount.value }, (_, i) => new Date(new Date(a.starts_at).getTime() + (i + 1) * repeatEvery.value * 7 * 86_400_000).toISOString());
});
async function repeatPlan(): Promise<void> {
    const res = await repeating.run(() => api.post<{ data: { created: number[] } }>(`${USER}/activities/${props.id}/repeat`, { interval_weeks: repeatEvery.value, count: repeatCount.value }));
    if (res) {
        repeatOpen.value = false;
        const n = res.data.created.length;
        toast.success(`${n} new ${n === 1 ? 'date' : 'dates'} published. People who went are notified.`);
    }
}

const reportOpen = ref(false);
const reviewOpen = ref(false);

// Meeting point, itinerary stops and destination on the map (public places only).
const mapPoints = computed<MapPoint[]>(() => {
    const a = activity.value;
    if (!a) return [];
    const pts: MapPoint[] = [{ id: 'meet', lat: a.meeting_location.latitude, lng: a.meeting_location.longitude, label: `Meet: ${a.meeting_location.name}`, tone: 'accent' }];
    for (const stop of a.itinerary ?? []) {
        pts.push({ id: `s${stop.position}`, lat: stop.location.latitude, lng: stop.location.longitude, label: `${stop.position}. ${stop.location.name}` });
    }
    if (a.destination_location) {
        pts.push({ id: 'dest', lat: a.destination_location.latitude, lng: a.destination_location.longitude, label: `Destination: ${a.destination_location.name}` });
    }
    return pts;
});
</script>

<template>
    <Head :title="activity?.title ?? 'Activity'" />
    <main class="page">
        <StateBlock skeleton="detail" :loading="loading" :error="notFound ? 'This activity does not exist, is a draft, or is not visible to you.' : error" @retry="reload">
            <template v-if="activity">
                <Link href="/app/explore" class="mb-4 inline-block text-sm font-medium text-stone-500 hover:text-stone-800">← Explore</Link>

                <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
                    <article class="space-y-6">
                        <header class="card card-body">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="chip">{{ activity.category.name }}</span>
                                <StatusBadge :status="phase" :label="PHASE_LABEL[phase]" />
                                <StatusBadge v-if="isHost" status="host" label="You're hosting" />
                                <StatusBadge v-else-if="isMember" status="accepted" label="You're going" />
                            </div>
                            <h1 class="mt-3 text-2xl font-semibold tracking-tight text-stone-900 sm:text-3xl">{{ activity.title }}</h1>
                            <dl class="mt-4 grid gap-3 text-sm text-stone-700 sm:grid-cols-2">
                                <div class="flex gap-2"><RiCalendar2Line class="mt-0.5 size-4 text-stone-500" aria-hidden="true" /><div><dt class="sr-only">When</dt><dd>{{ formatRange(activity.starts_at, activity.ends_at) }}</dd></div></div>
                                <div class="flex gap-2"><RiMapPin2Line class="mt-0.5 size-4 text-stone-500" aria-hidden="true" /><div><dt class="sr-only">Meeting point</dt><dd>Meet at <strong>{{ activity.meeting_location.name }}</strong>, {{ activity.meeting_location.district }}</dd></div></div>
                                <div v-if="activity.destination_location" class="flex gap-2"><RiRouteLine class="mt-0.5 size-4 text-stone-500" aria-hidden="true" /><div><dt class="sr-only">Destination</dt><dd>To {{ activity.destination_location.name }}</dd></div></div>
                                <div class="flex gap-2"><RiGroupLine class="mt-0.5 size-4 text-stone-500" aria-hidden="true" /><div><dt class="sr-only">Spots</dt><dd>{{ activity.available_spots }} of {{ activity.capacity - 1 }} spots open</dd></div></div>
                                <div v-if="activity.estimated_cost_minor" class="flex gap-2"><RiMoneyRupeeCircleLine class="mt-0.5 size-4 text-stone-500" aria-hidden="true" /><div><dt class="sr-only">Cost</dt><dd>About {{ formatMoney(activity.estimated_cost_minor, activity.currency) }} per person</dd></div></div>
                                <div v-if="activity.experience_required" class="flex gap-2"><RiUserStarLine class="mt-0.5 size-4 text-stone-500" aria-hidden="true" /><div><dt class="sr-only">Experience</dt><dd>{{ labelize(activity.experience_required) }} experience or more</dd></div></div>
                            </dl>
                            <div v-if="activity.interests?.length" class="mt-4 flex flex-wrap gap-1.5">
                                <span v-for="interest in activity.interests" :key="interest.id" class="chip">{{ interest.name }}</span>
                            </div>
                        </header>

                        <AlertBox v-if="activity.status === 'cancelled'" tone="error">This activity was cancelled{{ activity.cancelled_at ? ` on ${formatDateTime(activity.cancelled_at)}` : '' }}.</AlertBox>
                        <PlanEndedNotice :plan="activity" :is-host="isHost" :is-member="isMember" :host-name="activity.host.display_name" @completed="reload" />

                        <section class="card card-body">
                            <h2 class="section-title mb-3">Where</h2>
                            <MapView :points="mapPoints" :route="mapPoints.length > 1" height="16rem" aria-label="Meeting point and route" />
                        </section>

                        <section class="card card-body">
                            <h2 class="section-title">About this plan</h2>
                            <p class="mt-2 whitespace-pre-line text-sm leading-7 text-stone-700">{{ activity.description }}</p>
                        </section>

                        <section v-if="activity.itinerary?.length" class="card card-body">
                            <h2 class="section-title">Itinerary</h2>
                            <ol class="mt-3 space-y-3 border-l-2 border-emerald-200 pl-5">
                                <li v-for="stop in activity.itinerary" :key="stop.position" class="relative">
                                    <span class="absolute -left-[27px] top-1 size-3 rounded-full bg-emerald-600 ring-4 ring-white" />
                                    <p class="font-medium text-stone-900">{{ stop.location.name }}</p>
                                    <p class="text-xs text-stone-500">{{ stop.planned_at ? formatDateTime(stop.planned_at) : 'Time flexible' }}</p>
                                    <p v-if="stop.notes" class="mt-0.5 text-sm text-stone-600">{{ stop.notes }}</p>
                                </li>
                            </ol>
                        </section>

                        <PlanPolls
                            v-if="inGroup && ['published', 'completed'].includes(activity.status)"
                            :activity-id="activity.id"
                            :can-create="activity.status === 'published' && !started"
                            :is-host="isHost"
                            :duration-minutes="durationMinutes"
                            :can-reschedule="activity.status === 'published' && !started"
                            @rescheduled="reload"
                        />
                        <PlanPhotos v-if="inGroup && ended && activity.status !== 'cancelled'" :activity-id="activity.id" :can-upload="true" />

                        <section v-if="activeMembers.length" class="card card-body">
                            <h2 class="section-title">Who's going ({{ activeMembers.length }})</h2>
                            <ul class="mt-3 grid gap-3 sm:grid-cols-2">
                                <li v-for="member in activeMembers" :key="member.user.id" class="flex items-center gap-3">
                                    <Avatar :name="member.user.display_name" :src="member.user.avatar_url" />
                                    <div class="min-w-0">
                                        <component :is="verified ? Link : 'span'" :href="verified ? `/app/people/${member.user.id}` : undefined" class="block truncate text-sm font-medium text-stone-900 hover:text-emerald-800">{{ member.user.display_name }}</component>
                                        <p class="text-xs text-stone-500">{{ member.role === 'host' ? 'Host' : 'Participant' }}</p>
                                    </div>
                                </li>
                            </ul>
                        </section>
                    </article>

                    <!-- Action panel -->
                    <aside class="space-y-4">
                        <div class="card card-body">
                            <div class="flex items-center gap-3">
                                <Avatar :name="activity.host.display_name" :src="activity.host.avatar_url" size="lg" />
                                <div class="min-w-0">
                                    <p class="text-xs text-stone-500">Hosted by</p>
                                    <component :is="verified ? Link : 'span'" :href="verified ? `/app/people/${activity.host.id}` : undefined" class="block truncate font-semibold text-stone-900 hover:text-emerald-800">{{ activity.host.display_name }}</component>
                                    <p v-if="activity.host.experience_level" class="text-xs text-stone-500">{{ labelize(activity.host.experience_level) }}</p>
                                </div>
                            </div>

                            <div class="mt-5 space-y-2">
                                <template v-if="isHost">
                                    <Link :href="`/app/activities/${activity.id}/manage`" class="btn btn-primary w-full">Requests &amp; members</Link>
                                    <Link :href="`/app/activities/${activity.id}/edit`" class="btn btn-secondary w-full">Edit or publish</Link>
                                    <button v-if="['published', 'completed'].includes(activity.status)" type="button" class="btn btn-secondary w-full" @click="repeatOpen = true">
                                        <RiRepeatLine class="size-4" aria-hidden="true" /> Repeat this plan
                                    </button>
                                </template>
                                <template v-else>
                                    <div v-if="canRequest && !verified" class="space-y-2">
                                        <AlertBox tone="info">Verify your identity to request a spot. It keeps every group safe.</AlertBox>
                                        <Link href="/app/verification" class="btn btn-primary w-full">Verify to join</Link>
                                    </div>
                                    <template v-else-if="canRequest">
                                        <button v-if="!activity.is_full" type="button" class="btn btn-primary w-full" @click="joinOpen = true">Request to join</button>
                                        <WaitlistPanel :activity-id="activity.id" :waitlist="viewer?.waitlist ?? null" :full="activity.is_full" @changed="reload" />
                                    </template>
                                    <RequestTracker v-else-if="pendingRequest" decider="host" :just-sent="justSent" :busy="busy" @withdraw="cancelRequest" />
                                    <AlertBox v-else-if="viewer?.membership === 'removed'" tone="warning">The host removed you from this activity.</AlertBox>
                                    <AlertBox v-else-if="viewer?.request?.status === 'rejected'" tone="info">The host declined your request.</AlertBox>
                                    <button v-if="isMember && !started && activity.status === 'published'" type="button" class="btn btn-danger-outline w-full" @click="leaveOpen = true">Leave activity</button>
                                </template>

                                <PlanTools
                                    v-if="calendarEvent && ['published', 'completed'].includes(activity.status)"
                                    :event="calendarEvent"
                                    :place="activity.meeting_location"
                                    :show-calendar="(isMember || isHost) && !started"
                                />
                                <Link v-if="isMember && activity.status !== 'draft'" href="/app/messages" class="btn btn-secondary w-full">
                                    <RiChat3Line class="size-4" aria-hidden="true" /> Group chat
                                </Link>
                                <Link v-if="showExpenses" :href="`/app/activities/${activity.id}/expenses`" class="btn btn-secondary w-full">
                                    <RiWallet3Line class="size-4" aria-hidden="true" /> Shared expenses
                                </Link>
                                <button v-if="activity.status === 'completed' && isMember && reviewable.length" type="button" class="btn btn-secondary w-full" @click="reviewOpen = true">
                                    <RiStarLine class="size-4" aria-hidden="true" /> Review members
                                </button>
                            </div>
                        </div>

                        <div class="card card-body text-sm text-stone-600">
                            <p class="font-medium text-stone-900">Stay safe</p>
                            <p class="mt-1">Meet at the public meeting point and tell someone your plans. <Link href="/safety" class="link">Safety guide</Link></p>
                            <button v-if="!isHost" type="button" class="mt-3 inline-flex items-center gap-1.5 text-rose-700 hover:underline" @click="reportOpen = true">
                                <RiFlagLine class="size-4" aria-hidden="true" /> Report this activity
                            </button>
                        </div>
                    </aside>
                </div>

                <Modal :open="joinOpen" title="Request to join" @close="joinOpen = false">
                    <form id="join-form" class="space-y-4" @submit.prevent="requestToJoin">
                        <p class="text-sm text-stone-600">Introduce yourself to {{ activity.host.display_name }}. They'll see your public profile.</p>
                        <FormField label="Message" for="join-message" optional hint="Up to 300 characters." :error="join.fieldErrors.message">
                            <textarea id="join-message" v-model="joinMessage" class="input min-h-24" maxlength="300" />
                        </FormField>
                        <AlertBox v-if="join.error.value" tone="error">{{ join.error.value }}</AlertBox>
                    </form>
                    <template #footer>
                        <button type="button" class="btn btn-secondary" @click="joinOpen = false">Cancel</button>
                        <button type="submit" form="join-form" class="btn btn-primary" :disabled="join.busy.value">{{ join.busy.value ? 'Sending…' : 'Send request' }}</button>
                    </template>
                </Modal>

                <Modal :open="repeatOpen" title="Repeat this plan" @close="repeatOpen = false">
                    <form id="repeat-form" class="space-y-4" @submit.prevent="repeatPlan">
                        <p class="text-sm text-stone-600">Publishes copies of this plan at the same time of day. Everyone starts fresh — people request to join each date. Those who joined this one get one notice.</p>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <FormField label="Every" for="repeat-every">
                                <select id="repeat-every" v-model.number="repeatEvery" class="input">
                                    <option :value="1">Week</option>
                                    <option :value="2">2 weeks</option>
                                    <option :value="4">4 weeks</option>
                                </select>
                            </FormField>
                            <FormField label="How many times" for="repeat-count">
                                <select id="repeat-count" v-model.number="repeatCount" class="input">
                                    <option v-for="n in 8" :key="n" :value="n">{{ n }}</option>
                                </select>
                            </FormField>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-stone-700">New dates</p>
                            <ul class="mt-1 flex flex-wrap gap-1.5">
                                <li v-for="d in repeatDates" :key="d" class="chip">{{ formatDateTime(d) }}</li>
                            </ul>
                        </div>
                        <AlertBox v-if="repeating.error.value" tone="error">{{ repeating.error.value }}</AlertBox>
                    </form>
                    <template #footer>
                        <button type="button" class="btn btn-secondary" @click="repeatOpen = false">Cancel</button>
                        <button type="submit" form="repeat-form" class="btn btn-primary" :disabled="repeating.busy.value">{{ repeating.busy.value ? 'Publishing…' : 'Publish dates' }}</button>
                    </template>
                </Modal>

                <ConfirmDialog
                    :open="leaveOpen"
                    title="Leave this activity?"
                    message="Your spot is released and you lose access to the group chat. You can request to join again later if there's space."
                    confirm-label="Leave"
                    tone="danger"
                    :busy="busy"
                    :error="actionError"
                    @close="leaveOpen = false"
                    @confirm="leave"
                />
                <ReportDialog :open="reportOpen" :target="{ type: 'activity', id: activity.id, label: 'activity' }" @close="reportOpen = false" />
                <ReviewDialog :open="reviewOpen" :activity-id="activity.id" :people="reviewable" @close="reviewOpen = false" />
            </template>
        </StateBlock>
    </main>
</template>
