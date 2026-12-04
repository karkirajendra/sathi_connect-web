<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import MemberRoster from '../../../components/activity/MemberRoster.vue';
import RequestQueue from '../../../components/activity/RequestQueue.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import StatusBadge from '../../../components/ui/StatusBadge.vue';
import { useResource } from '../../../composables/useResource';
import UserLayout from '../../../layouts/UserLayout.vue';
import { getData, USER } from '../../../services/api';
import type { Activity } from '../../../types/domain';
import { formatDateTime } from '../../../utils/format';

defineOptions({ layout: UserLayout });

const props = defineProps<{ id: number }>();
const roster = ref<InstanceType<typeof MemberRoster> | null>(null);

const { data: activity, loading, error, notFound, reload } = useResource(async () => {
    const loaded = await getData<Activity>(`${USER}/activities/${props.id}`);
    if (loaded.ride) router.visit(`/app/rides/${loaded.ride.id}/manage`, { replace: true });

    return loaded;
});

const isHost = computed(() => activity.value?.viewer?.role === 'host');
const beforeStart = computed(() => activity.value ? new Date(activity.value.starts_at) > new Date() : false);
const open = computed(() => activity.value?.status === 'published');

async function changed(): Promise<void> {
    await Promise.all([reload(), roster.value?.reload()]);
}
</script>

<template>
    <Head :title="activity ? `Manage · ${activity.title}` : 'Manage activity'" />
    <main class="page">
        <StateBlock skeleton="detail" :loading="loading && !activity" :error="notFound ? 'This activity does not exist or is not visible to you.' : error" @retry="reload">
            <template v-if="activity">
                <AlertBox v-if="!isHost" tone="error">Only the host can manage this activity.</AlertBox>
                <template v-else>
                    <PageHeader :title="activity.title" :back="`/app/activities/${activity.id}`" back-label="View activity">
                        <template #meta>
                            <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-stone-500">
                                <StatusBadge :status="activity.status" />
                                <span>{{ formatDateTime(activity.starts_at) }}</span>
                                <span>· {{ activity.available_spots }} of {{ activity.capacity - 1 }} spots open</span>
                            </div>
                        </template>
                        <template #actions>
                            <Link :href="`/app/activities/${activity.id}/edit`" class="btn btn-secondary">Edit or publish</Link>
                        </template>
                    </PageHeader>

                    <AlertBox v-if="activity.status === 'draft'" tone="info" class="mb-6">This is a draft. <Link :href="`/app/activities/${activity.id}/edit`" class="link">Publish it</Link> to start receiving requests.</AlertBox>
                    <AlertBox v-else-if="activity.is_full && open" tone="warning" class="mb-6">The activity is full. Raise the capacity in Edit to accept more people.</AlertBox>

                    <div class="grid gap-6 lg:grid-cols-[1fr_22rem]">
                        <section class="card card-body">
                            <h2 class="section-title mb-4">Join requests</h2>
                            <RequestQueue :activity-id="activity.id" :can-decide="open" @changed="changed" />
                        </section>
                        <section class="card card-body">
                            <h2 class="section-title mb-2">Members</h2>
                            <MemberRoster ref="roster" :activity-id="activity.id" :can-remove="open && beforeStart" @changed="reload" />
                        </section>
                    </div>
                </template>
            </template>
        </StateBlock>
    </main>
</template>
