<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import { RiAddLine, RiArrowRightLine, RiCalendar2Line, RiChat3Line, RiCompass3Line, RiIdCardLine, RiInboxLine, RiPushpinLine, RiShieldCheckLine, RiTeamLine, RiUserHeartLine } from '@remixicon/vue';
import ActivityCard from '../../components/activity/ActivityCard.vue';
import GettingStarted from '../../components/dashboard/GettingStarted.vue';
import PeopleMet from '../../components/social/PeopleMet.vue';
import PersonCard from '../../components/social/PersonCard.vue';
import AlertBox from '../../components/ui/AlertBox.vue';
import StateBlock from '../../components/ui/StateBlock.vue';
import StatusBadge from '../../components/ui/StatusBadge.vue';
import { useIdentity } from '../../composables/useIdentity';
import { useResource } from '../../composables/useResource';
import UserLayout from '../../layouts/UserLayout.vue';
import { api, getData, USER, type Paginated } from '../../services/api';
import { cms } from '../../services/cms';
import type { Activity, CmsNotice, Dashboard, Match, PublicProfile, SharedProps } from '../../types/domain';
import { formatDateTime } from '../../utils/format';
import { queryParam } from '../../utils/navigation';

defineOptions({ layout: UserLayout });

const page = usePage<SharedProps>();
const { verified, pending } = useIdentity();
const welcome = queryParam('welcome') === '1';
const summary = useResource(() => getData<Dashboard>(`${USER}/dashboard`));
const activities = useResource(() => api.get<Paginated<Activity>>(`${USER}/recommendations/activities`, { per_page: 2 }));
// People suggestions are part of Find Sathi, which opens after identity approval.
const people = useResource(() => api.get<Paginated<PublicProfile & { match: Match }>>(`${USER}/recommendations/people`, { per_page: 2 }), { immediate: false });
onMounted(() => { if (verified.value) void people.reload(); });
watch(verified, (now) => { if (now && !people.data.value) void people.reload(); });
const recommendationTab = ref<'activities' | 'people'>('activities');

const greeting = computed(() => {
    const hour = new Date().getHours();
    return hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
});

const stats = computed(() => {
    const c = summary.data.value?.counts;
    return [
        { label: 'Upcoming plans', value: c ? c.hosting_upcoming + c.joined_upcoming : '—', hint: c ? `${c.hosting_upcoming} hosting · ${c.joined_upcoming} joined` : '', href: '/app/my-activities', icon: RiCalendar2Line },
        { label: 'Requests to review', value: c ? c.incoming_join_requests : '—', hint: c ? `${c.outgoing_join_requests} of yours pending` : '', href: '/app/requests', icon: RiInboxLine },
        { label: 'Connection requests', value: c ? c.incoming_connection_requests : '—', hint: 'Waiting for your answer', href: '/app/connections', icon: RiTeamLine },
        { label: 'Unread messages', value: c ? c.unread_messages : '—', hint: c ? `${c.unread_notifications} unread notifications` : '', href: '/app/messages', icon: RiChat3Line },
    ];
});

const matchingUnavailable = (code: string | null) => code === 'MATCHING_NOT_CONFIGURED';

// Community notices from the CMS (members + everyone audiences). Decorative: hidden on failure.
const notices = ref<CmsNotice[]>([]);
onMounted(() => {
    void api.get<Paginated<CmsNotice>>(`${cms.path}/notices`, { per_page: 3 }).then((r) => { notices.value = r.data; }).catch(() => undefined);
});
</script>

<template>
    <Head title="Dashboard" />
    <main class="page">
        <AlertBox v-if="welcome" tone="success" class="mb-6">{{ verified ? 'Your profile is ready. Explore activities or offer a ride to get started.' : 'Your profile is ready. Verify your identity next to unlock hosting, joining, rides and messages.' }}</AlertBox>

        <section class="relative isolate mb-5 overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-950 via-emerald-900 to-teal-800 px-5 py-5 text-white shadow-md shadow-emerald-950/10 sm:px-7 sm:py-6">
            <div class="pointer-events-none absolute -right-20 -top-28 -z-10 size-80 rounded-full border border-white/10 bg-white/[0.04]" />
            <div class="pointer-events-none absolute -right-8 -top-16 -z-10 size-56 rounded-full border border-white/10" />
            <div class="relative flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
                <div class="max-w-2xl">
                    <p class="inline-flex items-center gap-2 text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-200"><span class="size-1.5 rounded-full bg-amber-300" /> Your SathiConnect space</p>
                    <h1 class="mt-2 text-2xl font-bold tracking-tight sm:text-3xl">{{ greeting }}, {{ page.props.currentUser?.displayName }}.</h1>
                    <p class="mt-1.5 text-sm leading-5 text-emerald-50/80">Your plans, messages and new ideas — all together in one place.</p>
                </div>
                <div class="flex flex-wrap gap-2.5">
                    <Link href="/app/explore" class="btn rounded-xl border border-white/20 bg-white/[0.08] px-4 py-2.5 text-white backdrop-blur transition hover:bg-white/15"><RiCompass3Line class="size-4" aria-hidden="true" /> Explore plans</Link>
                    <Link v-if="!verified" href="/app/verification" class="btn rounded-xl bg-amber-400 px-4 py-2.5 text-stone-950 shadow-md shadow-black/10 hover:bg-amber-300"><RiIdCardLine class="size-4" aria-hidden="true" /> {{ pending ? 'Verification status' : 'Verify identity' }}</Link>
                    <Link v-else href="/app/activities/create" class="btn rounded-xl bg-amber-400 px-4 py-2.5 text-stone-950 shadow-md shadow-black/10 hover:bg-amber-300"><RiAddLine class="size-4" aria-hidden="true" /> Host a plan</Link>
                </div>
            </div>
        </section>

        <GettingStarted v-if="summary.data.value?.checklist" :checklist="summary.data.value.checklist" />

        <!-- Counts -->
        <section v-if="!verified" class="card card-body flex flex-col gap-4 sm:flex-row sm:items-center" aria-label="Verification">
            <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-amber-50 text-amber-700"><RiShieldCheckLine class="size-6" aria-hidden="true" /></span>
            <div class="min-w-0 flex-1">
                <h2 class="section-title">{{ pending ? 'Your documents are being reviewed' : 'One step left: verify your identity' }}</h2>
                <p class="mt-1 text-sm text-stone-600">
                    {{ pending
                        ? "We'll email and notify you when our team approves them. Meanwhile, browse plans and finish your profile."
                        : 'Hosting plans, joining groups, sharing rides, Find Sathi, connections and messages unlock once our team checks your documents.' }}
                </p>
            </div>
            <Link href="/app/verification" class="btn btn-primary shrink-0">{{ pending ? 'View status' : 'Verify now' }}</Link>
        </section>
        <div v-else class="card grid grid-cols-2 overflow-hidden sm:grid-cols-4" aria-label="Your activity summary">
            <Link v-for="(stat, index) in stats" :key="stat.label" :href="stat.href" class="group flex min-h-[5.25rem] items-center gap-3 px-3 py-3 transition hover:bg-emerald-50/60 sm:px-4" :class="[
                index % 2 === 0 ? 'border-r border-stone-100' : '',
                index < 2 ? 'border-b border-stone-100 sm:border-b-0' : '',
                index < 3 ? 'sm:border-r' : 'sm:border-r-0',
            ]">
                <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-emerald-50 text-emerald-800 transition group-hover:bg-emerald-100">
                    <component :is="stat.icon" class="size-5" aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-[11px] font-semibold leading-4 text-stone-500">{{ stat.label }}</p>
                    <p class="mt-0.5 text-2xl font-bold leading-7 tracking-tight text-stone-950">{{ stat.value }}</p>
                    <p class="truncate text-[10px] leading-4 text-stone-500">{{ stat.hint }}</p>
                </div>
            </Link>
        </div>
        <p v-if="verified && summary.error.value" class="mt-3 text-sm text-rose-700">{{ summary.error.value }} <button class="link" @click="summary.reload">Retry</button></p>

        <div class="mt-6 grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_21rem] 2xl:grid-cols-[minmax(0,1fr)_23rem]">
            <!-- Recommendations -->
            <section>
                <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                    <div v-if="verified" class="tabs w-fit" role="group" aria-label="Recommendations">
                        <button type="button" class="tab" :class="{ 'tab-active': recommendationTab === 'activities' }" :aria-pressed="recommendationTab === 'activities'" @click="recommendationTab = 'activities'">Plans</button>
                        <button type="button" class="tab" :class="{ 'tab-active': recommendationTab === 'people' }" :aria-pressed="recommendationTab === 'people'" @click="recommendationTab = 'people'">People</button>
                    </div>
                    <Link v-if="recommendationTab === 'activities'" href="/app/explore?ranked=1" class="link inline-flex items-center gap-1 text-sm">Explore all <RiArrowRightLine class="size-4" aria-hidden="true" /></Link>
                    <Link v-else-if="verified" href="/app/find-sathi" class="link inline-flex items-center gap-1 text-sm">Find Sathi <RiArrowRightLine class="size-4" aria-hidden="true" /></Link>
                </div>
                <p class="mb-3 text-xs text-stone-500">{{ recommendationTab === 'activities' ? 'A couple of ideas picked from your interests.' : 'Discovery suggestions from people who opted in.' }}</p>
                <AlertBox v-if="recommendationTab === 'activities' && matchingUnavailable(activities.errorCode.value)" tone="info">Suggestions are not available right now. You can still browse all activities.</AlertBox>
                <AlertBox v-else-if="recommendationTab === 'people' && matchingUnavailable(people.errorCode.value)" tone="info">People suggestions are not available right now.</AlertBox>
                <StateBlock skeleton="cards" :rows="2" :empty-icon="RiCompass3Line" action-label="Update interests" action-href="/app/settings/profile"
                    v-else-if="recommendationTab === 'activities'"
                    :loading="activities.loading.value"
                    :error="activities.error.value"
                    :empty="!activities.data.value?.data.length"
                    empty-title="No suggestions yet"
                    empty-text="Add interests and your general area in Settings to get better suggestions."
                    @retry="activities.reload"
                >
                    <div class="grid gap-3 md:grid-cols-2">
                        <ActivityCard v-for="activity in activities.data.value?.data" :key="activity.id" :activity="activity" compact />
                    </div>
                </StateBlock>
                <StateBlock skeleton="cards" :rows="2" :empty-icon="RiUserHeartLine" action-label="Privacy settings" action-href="/app/settings/privacy"
                    v-else
                    :loading="people.loading.value"
                    :error="people.error.value"
                    :empty="!people.data.value?.data.length"
                    empty-title="No people suggestions yet"
                    empty-text="Only members who turned on discovery appear here. Turn it on yourself in Settings → Privacy."
                    @retry="people.reload"
                >
                    <div class="grid gap-3 md:grid-cols-2">
                        <PersonCard v-for="person in people.data.value?.data" :key="person.id" :person="person" compact />
                    </div>
                </StateBlock>
                <PeopleMet v-if="verified" />
            </section>

            <!-- Upcoming -->
            <aside>
                <div v-if="notices.length" class="card">
                    <div class="flex items-center justify-between border-b border-stone-100 px-4 py-3.5">
                        <h2 class="section-title">Updates & plans</h2>
                        <Link href="/notices" class="text-xs font-semibold text-emerald-800 hover:underline">Notices</Link>
                    </div>
                    <ul class="divide-y divide-stone-100 px-4">
                        <li v-for="notice in notices" :key="notice.id">
                            <Link :href="`/notices/${notice.slug}`" class="block py-3 transition hover:text-emerald-900">
                                <p class="flex items-start gap-1.5 text-xs font-semibold leading-5 text-stone-800">
                                    <RiPushpinLine v-if="notice.is_pinned" class="size-3.5 text-amber-600" aria-label="Pinned" />{{ notice.title }}
                                </p>
                                <p class="mt-0.5 line-clamp-2 text-[11px] leading-4 text-stone-500">{{ notice.summary }}</p>
                            </Link>
                        </li>
                    </ul>
                    <div class="border-t border-stone-100 px-4 py-3.5">
                        <div class="mb-2 flex items-center justify-between">
                            <h3 class="text-xs font-bold text-stone-800">Coming up</h3>
                            <Link href="/app/notifications" class="text-xs font-semibold text-emerald-800 hover:underline">Notifications</Link>
                        </div>
                        <StateBlock :rows="2" :empty-icon="RiCalendar2Line" action-label="Explore plans" action-href="/app/explore" :loading="summary.loading.value" :empty="!summary.data.value?.upcoming.length" empty-title="Nothing planned" empty-text="Join or host an activity to see it here.">
                            <ul class="divide-y divide-stone-100">
                                <li v-for="item in summary.data.value?.upcoming" :key="item.id">
                                    <Link :href="`/app/activities/${item.id}`" class="block py-3 transition hover:text-emerald-900">
                                        <div class="flex items-start justify-between gap-2">
                                            <p class="text-xs font-semibold leading-5 text-stone-800">{{ item.title }}</p>
                                            <StatusBadge :status="item.role" />
                                        </div>
                                        <p class="mt-0.5 text-[11px] leading-4 text-stone-500">{{ formatDateTime(item.starts_at) }} · {{ item.meeting_location }}</p>
                                    </Link>
                                </li>
                            </ul>
                        </StateBlock>
                    </div>
                </div>
                <div v-else class="card px-4 py-3.5">
                    <div class="mb-2 flex items-center justify-between">
                        <h2 class="section-title">Coming up</h2>
                        <Link href="/app/notifications" class="text-xs font-semibold text-emerald-800 hover:underline">Notifications</Link>
                    </div>
                    <StateBlock :rows="2" :empty-icon="RiCalendar2Line" action-label="Explore plans" action-href="/app/explore" :loading="summary.loading.value" :empty="!summary.data.value?.upcoming.length" empty-title="Nothing planned" empty-text="Join or host an activity to see it here.">
                        <ul class="divide-y divide-stone-100">
                            <li v-for="item in summary.data.value?.upcoming" :key="item.id">
                                <Link :href="`/app/activities/${item.id}`" class="block py-3">
                                    <p class="text-xs font-semibold text-stone-800">{{ item.title }}</p>
                                    <p class="mt-0.5 text-[11px] text-stone-500">{{ formatDateTime(item.starts_at) }} · {{ item.meeting_location }}</p>
                                </Link>
                            </li>
                        </ul>
                    </StateBlock>
                </div>
            </aside>
        </div>
    </main>
</template>
