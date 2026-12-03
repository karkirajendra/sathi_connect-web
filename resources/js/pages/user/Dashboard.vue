<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import { RiArrowRightLine, RiCalendar2Line, RiChat3Line, RiInboxLine, RiNotification3Line, RiPushpinLine, RiTeamLine } from '@remixicon/vue';
import ActivityCard from '../../components/activity/ActivityCard.vue';
import PersonCard from '../../components/social/PersonCard.vue';
import AlertBox from '../../components/ui/AlertBox.vue';
import StateBlock from '../../components/ui/StateBlock.vue';
import StatusBadge from '../../components/ui/StatusBadge.vue';
import { useResource } from '../../composables/useResource';
import UserLayout from '../../layouts/UserLayout.vue';
import { api, getData, USER, type Paginated } from '../../services/api';
import { cms } from '../../services/cms';
import type { Activity, CmsNotice, Dashboard, Match, PublicProfile, SharedProps } from '../../types/domain';
import { formatDateTime, labelize } from '../../utils/format';
import { queryParam } from '../../utils/navigation';

defineOptions({ layout: UserLayout });

const page = usePage<SharedProps>();
const welcome = queryParam('welcome') === '1';
const summary = useResource(() => getData<Dashboard>(`${USER}/dashboard`));
const activities = useResource(() => api.get<Paginated<Activity>>(`${USER}/recommendations/activities`, { per_page: 3 }));
const people = useResource(() => api.get<Paginated<PublicProfile & { match: Match }>>(`${USER}/recommendations/people`, { per_page: 3 }));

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
        <AlertBox v-if="welcome" tone="success" class="mb-6">Your profile is ready. Explore activities or offer a ride to get started.</AlertBox>

        <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight text-stone-900">{{ greeting }}, {{ page.props.currentUser?.displayName }}</h1>
                <p class="mt-1 text-sm text-stone-500">Here's what's happening with your plans.</p>
            </div>
            <div class="flex gap-2">
                <Link href="/app/explore" class="btn btn-secondary">Explore</Link>
                <Link href="/app/activities/create" class="btn btn-primary">Host an activity</Link>
            </div>
        </div>

        <!-- Counts -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Link v-for="stat in stats" :key="stat.label" :href="stat.href" class="card card-body transition hover:border-emerald-300">
                <div class="flex items-center justify-between">
                    <p class="text-sm font-medium text-stone-500">{{ stat.label }}</p>
                    <component :is="stat.icon" class="size-5 text-emerald-700" aria-hidden="true" />
                </div>
                <p class="mt-2 text-3xl font-bold text-stone-900">{{ stat.value }}</p>
                <p class="mt-1 text-xs text-stone-500">{{ stat.hint }}</p>
            </Link>
        </div>
        <p v-if="summary.error.value" class="mt-3 text-sm text-rose-700">{{ summary.error.value }} <button class="link" @click="summary.reload">Retry</button></p>

        <div class="mt-8 grid gap-8 xl:grid-cols-[1fr_22rem]">
            <!-- Recommendations -->
            <section>
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="section-title">Suggested for you</h2>
                    <Link href="/app/explore?ranked=1" class="link inline-flex items-center gap-1 text-sm">See all <RiArrowRightLine class="size-4" aria-hidden="true" /></Link>
                </div>
                <AlertBox v-if="matchingUnavailable(activities.errorCode.value)" tone="info">Suggestions are not available right now. You can still browse all activities.</AlertBox>
                <StateBlock
                    v-else
                    :loading="activities.loading.value"
                    :error="activities.error.value"
                    :empty="!activities.data.value?.data.length"
                    empty-title="No suggestions yet"
                    empty-text="Add interests and your general area in Settings, or check back when more activities are published."
                    @retry="activities.reload"
                >
                    <div class="grid gap-4 md:grid-cols-3">
                        <ActivityCard v-for="activity in activities.data.value?.data" :key="activity.id" :activity="activity" />
                    </div>
                </StateBlock>

                <div class="mb-4 mt-10 flex items-center justify-between">
                    <h2 class="section-title">People you might like to meet</h2>
                    <Link href="/app/find-sathi" class="link inline-flex items-center gap-1 text-sm">Find Sathi <RiArrowRightLine class="size-4" aria-hidden="true" /></Link>
                </div>
                <AlertBox v-if="matchingUnavailable(people.errorCode.value)" tone="info">People suggestions are not available right now.</AlertBox>
                <StateBlock
                    v-else
                    :loading="people.loading.value"
                    :error="people.error.value"
                    :empty="!people.data.value?.data.length"
                    empty-title="No people suggestions yet"
                    empty-text="Only members who turned on discovery appear here. Turn it on yourself in Settings → Privacy."
                    @retry="people.reload"
                >
                    <div class="grid gap-4 md:grid-cols-3">
                        <PersonCard v-for="person in people.data.value?.data" :key="person.id" :person="person" />
                    </div>
                </StateBlock>
            </section>

            <!-- Upcoming -->
            <aside class="space-y-4">
                <div v-if="notices.length" class="card">
                    <div class="flex items-center justify-between border-b border-stone-100 px-5 py-4">
                        <h2 class="section-title">Notices</h2>
                        <Link href="/notices" class="text-sm font-medium text-emerald-800 hover:underline">All</Link>
                    </div>
                    <ul class="divide-y divide-stone-100">
                        <li v-for="notice in notices" :key="notice.id">
                            <Link :href="`/notices/${notice.slug}`" class="block px-5 py-3 hover:bg-stone-50">
                                <p class="flex items-center gap-1.5 text-sm font-medium text-stone-900">
                                    <RiPushpinLine v-if="notice.is_pinned" class="size-3.5 text-amber-600" aria-label="Pinned" />{{ notice.title }}
                                </p>
                                <p class="mt-0.5 line-clamp-2 text-xs text-stone-500">{{ notice.summary }}</p>
                            </Link>
                        </li>
                    </ul>
                </div>
                <div class="card">
                    <div class="flex items-center justify-between border-b border-stone-100 px-5 py-4">
                        <h2 class="section-title">Coming up</h2>
                        <Link href="/app/notifications" class="text-stone-400 hover:text-stone-700" aria-label="Notifications">
                            <RiNotification3Line class="size-5" aria-hidden="true" />
                        </Link>
                    </div>
                    <StateBlock :loading="summary.loading.value" :empty="!summary.data.value?.upcoming.length" empty-title="Nothing planned" empty-text="Join or host an activity to see it here.">
                        <ul class="divide-y divide-stone-100">
                            <li v-for="item in summary.data.value?.upcoming" :key="item.id">
                                <Link :href="`/app/activities/${item.id}`" class="block px-5 py-3.5 hover:bg-stone-50">
                                    <div class="flex items-start justify-between gap-2">
                                        <p class="font-medium text-stone-900">{{ item.title }}</p>
                                        <StatusBadge :status="item.role" />
                                    </div>
                                    <p class="mt-0.5 text-xs text-stone-500">{{ formatDateTime(item.starts_at) }} · {{ item.meeting_location }}</p>
                                    <p class="text-xs text-stone-400">{{ labelize(item.category) }}</p>
                                </Link>
                            </li>
                        </ul>
                    </StateBlock>
                </div>
            </aside>
        </div>
    </main>
</template>
