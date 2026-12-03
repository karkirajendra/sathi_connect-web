<script setup lang="ts">
import { RiCalendarCheckLine } from '@remixicon/vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import ActivityCard from '../../../components/activity/ActivityCard.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useResource } from '../../../composables/useResource';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, USER, type Paginated } from '../../../services/api';
import type { Activity, ActivityStatus } from '../../../types/domain';

defineOptions({ layout: UserLayout });

const role = ref<'host' | 'participant'>('host');
const status = ref<ActivityStatus | ''>('');
const page = ref(1);

const statuses: { value: ActivityStatus | ''; label: string }[] = [
    { value: '', label: 'All' },
    { value: 'draft', label: 'Drafts' },
    { value: 'published', label: 'Upcoming' },
    { value: 'completed', label: 'Completed' },
    { value: 'cancelled', label: 'Cancelled' },
];

const list = useResource(() => api.get<Paginated<Activity>>(`${USER}/activities/mine`, {
    role: role.value,
    status: status.value || undefined,
    page: page.value,
    per_page: 12,
}));

watch([role, status], () => {
    if (role.value === 'participant' && status.value === 'draft') status.value = '';
    page.value = 1;
    void list.reload();
});
watch(page, () => { void list.reload(); });
</script>

<template>
    <Head title="My activities" />
    <main class="page">
        <PageHeader title="My activities" subtitle="Plans you host and plans you've joined, including rides and history.">
            <template #actions>
                <Link href="/app/activities/create" class="btn btn-primary">Host an activity</Link>
            </template>
        </PageHeader>

        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div class="tabs">
                <button type="button" class="tab" :class="{ 'tab-active': role === 'host' }" @click="role = 'host'">Hosting</button>
                <button type="button" class="tab" :class="{ 'tab-active': role === 'participant' }" @click="role = 'participant'">Joined</button>
            </div>
            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="item in statuses.filter((s) => role === 'host' || s.value !== 'draft')"
                    :key="item.value"
                    type="button"
                    class="chip chip-selectable"
                    :class="{ 'chip-selected': status === item.value }"
                    @click="status = item.value"
                >{{ item.label }}</button>
            </div>
        </div>

        <StateBlock skeleton="cards" :rows="3" :empty-icon="RiCalendarCheckLine" :action-label="role === 'host' ? 'Host an activity' : 'Explore plans'" :action-href="role === 'host' ? '/app/activities/create' : '/app/explore'"
            :loading="list.loading.value"
            :error="list.error.value"
            :empty="!list.data.value?.data.length"
            :empty-title="role === 'host' ? 'You are not hosting anything yet' : 'You have not joined anything yet'"
            :empty-text="role === 'host' ? 'Create a walk, sport meetup or trip — it starts as a private draft.' : 'Explore activities and send a request to join.'"
            @retry="list.reload"
        >
            <template #empty>
                <Link :href="role === 'host' ? '/app/activities/create' : '/app/explore'" class="btn btn-primary">
                    {{ role === 'host' ? 'Host an activity' : 'Explore activities' }}
                </Link>
            </template>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <ActivityCard v-for="activity in list.data.value?.data" :key="activity.id" :activity="activity" show-status />
            </div>
            <Pagination :page="page" :last-page="list.data.value?.meta?.last_page ?? 1" @change="page = $event" />
        </StateBlock>
    </main>
</template>
