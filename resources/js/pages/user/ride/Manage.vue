<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import MemberRoster from '../../../components/activity/MemberRoster.vue';
import RequestQueue from '../../../components/activity/RequestQueue.vue';
import RouteTimeline from '../../../components/ride/RouteTimeline.vue';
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

/** Seat decisions go through the linked activity's join requests (each carries its reservation). */
const props = defineProps<{ id: number }>();
const roster = ref<InstanceType<typeof MemberRoster> | null>(null);
const { data: ride, loading, error, notFound, reload } = useResource(() => getData<Activity>(`${USER}/rides/${props.id}`));

const isHost = computed(() => ride.value?.viewer?.role === 'host');
const open = computed(() => ride.value?.status === 'published');
const beforeStart = computed(() => ride.value ? new Date(ride.value.starts_at) > new Date() : false);

async function changed(): Promise<void> {
    await Promise.all([reload(), roster.value?.reload()]);
}
</script>

<template>
    <Head :title="ride ? `Seats · ${ride.title}` : 'Manage ride'" />
    <main class="page">
        <StateBlock skeleton="detail" :loading="loading && !ride" :error="notFound ? 'This ride does not exist or is not visible to you.' : error" @retry="reload">
            <template v-if="ride && ride.ride">
                <AlertBox v-if="!isHost" tone="error">Only the driver can manage this ride.</AlertBox>
                <template v-else>
                    <PageHeader :title="ride.title" :back="`/app/rides/${props.id}`" back-label="View ride">
                        <template #meta>
                            <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-stone-500">
                                <StatusBadge :status="ride.status" />
                                <span>Departs {{ formatDateTime(ride.starts_at) }}</span>
                                <span>· {{ ride.ride.passenger_seats - ride.ride.seats_available }} of {{ ride.ride.passenger_seats }} seats confirmed</span>
                            </div>
                        </template>
                        <template #actions>
                            <Link :href="`/app/rides/${props.id}/edit`" class="btn btn-secondary">Edit or publish</Link>
                        </template>
                    </PageHeader>

                    <AlertBox v-if="ride.status === 'draft'" tone="info" class="mb-6">This ride is a draft. <Link :href="`/app/rides/${props.id}/edit`" class="link">Publish it</Link> so passengers can find it.</AlertBox>

                    <div class="grid gap-6 lg:grid-cols-[1fr_22rem]">
                        <section class="card card-body">
                            <h2 class="section-title mb-1">Seat requests</h2>
                            <p class="muted mb-4">Accepting re-checks free seats, direction and the pickup window.</p>
                            <RequestQueue :activity-id="ride.id" :can-decide="open" @changed="changed" />
                        </section>
                        <div class="space-y-6">
                            <section class="card card-body">
                                <h2 class="section-title mb-2">Passengers</h2>
                                <MemberRoster ref="roster" :activity-id="ride.id" :can-remove="open && beforeStart" @changed="reload" />
                            </section>
                            <section class="card card-body">
                                <h2 class="section-title mb-4">Route</h2>
                                <RouteTimeline :stops="ride.ride.stops" />
                            </section>
                        </div>
                    </div>
                </template>
            </template>
        </StateBlock>
    </main>
</template>
