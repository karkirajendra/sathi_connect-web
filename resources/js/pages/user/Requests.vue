<script setup lang="ts">
import { RiInboxLine } from '@remixicon/vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import Avatar from '../../components/ui/Avatar.vue';
import PageHeader from '../../components/ui/PageHeader.vue';
import Pagination from '../../components/ui/Pagination.vue';
import StateBlock from '../../components/ui/StateBlock.vue';
import StatusBadge from '../../components/ui/StatusBadge.vue';
import { useResource } from '../../composables/useResource';
import { useToast } from '../../composables/useToast';
import UserLayout from '../../layouts/UserLayout.vue';
import { api, errorMessage, USER, type Paginated } from '../../services/api';
import type { JoinRequest, JoinRequestStatus } from '../../types/domain';
import { formatDateTime, formatTime, relativeTime } from '../../utils/format';

defineOptions({ layout: UserLayout });

// `?direction=outgoing` opens "Sent by me" (linked from the request tracker).
const direction = ref<'incoming' | 'outgoing'>(new URLSearchParams(window.location.search).get('direction') === 'outgoing' ? 'outgoing' : 'incoming');
const status = ref<JoinRequestStatus | ''>('pending');
const page = ref(1);
const working = ref<number | null>(null);
const toast = useToast();

const list = useResource(() => api.get<Paginated<JoinRequest>>(`${USER}/join-requests`, {
    direction: direction.value,
    status: status.value || undefined,
    page: page.value,
}));

watch([direction, status], () => { page.value = 1; void list.reload(); });
watch(page, () => { void list.reload(); });

async function act(request: JoinRequest, action: 'accept' | 'reject' | 'cancel'): Promise<void> {
    if (!request.activity) return;
    working.value = request.id;
    try {
        await api.post(`${USER}/activities/${request.activity.id}/requests/${request.id}/${action}`);
        toast.success({ accept: 'Request accepted.', reject: 'Request declined.', cancel: 'Request withdrawn.' }[action]);
        await list.reload();
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        working.value = null;
    }
}

function activityHref(request: JoinRequest): string {
    if (request.reservation?.ride) return `/app/rides/${request.reservation.ride.id}`;

    return `/app/activities/${request.activity?.id}`;
}
</script>

<template>
    <Head title="Requests" />
    <main class="page">
        <PageHeader title="Requests" subtitle="Requests to join your activities and rides, and the ones you've sent." />

        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div class="tabs">
                <button type="button" class="tab" :class="{ 'tab-active': direction === 'incoming' }" @click="direction = 'incoming'">To my plans</button>
                <button type="button" class="tab" :class="{ 'tab-active': direction === 'outgoing' }" @click="direction = 'outgoing'">Sent by me</button>
            </div>
            <select v-model="status" class="input w-auto" aria-label="Status">
                <option value="pending">Pending</option>
                <option value="accepted">Accepted</option>
                <option value="rejected">Declined</option>
                <option value="cancelled">Cancelled</option>
                <option value="">All</option>
            </select>
        </div>

        <StateBlock :empty-icon="RiInboxLine"
            :loading="list.loading.value"
            :error="list.error.value"
            :empty="!list.data.value?.data.length"
            empty-title="No requests"
            :empty-text="direction === 'incoming' ? 'When someone asks to join your plans, it shows up here.' : 'Requests you send to hosts show up here.'"
            @retry="list.reload"
        >
            <ul class="card divide-y divide-stone-100">
                <li v-for="request in list.data.value?.data" :key="request.id" class="flex flex-wrap items-start gap-4 p-4 sm:p-5">
                    <Avatar v-if="direction === 'incoming'" :name="request.requester?.display_name" :src="request.requester?.avatar_url" />
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <Link :href="activityHref(request)" class="font-medium text-stone-900 hover:text-emerald-800">{{ request.activity?.title }}</Link>
                            <span class="chip">{{ request.activity?.kind ?? 'activity' }}</span>
                            <StatusBadge :status="request.status" />
                        </div>
                        <p class="mt-0.5 text-xs text-stone-500">
                            <template v-if="direction === 'incoming'">From <Link :href="`/app/people/${request.requester?.id}`" class="link">{{ request.requester?.display_name }}</Link> · </template>
                            Starts {{ formatDateTime(request.activity?.starts_at) }} · sent {{ relativeTime(request.created_at) }}
                        </p>
                        <p v-if="request.reservation" class="mt-1 text-sm text-stone-600">
                            {{ request.reservation.pickup?.location?.name }} → {{ request.reservation.dropoff?.location?.name }},
                            pickup {{ formatTime(request.reservation.requested_pickup_from) }}–{{ formatTime(request.reservation.requested_pickup_to) }}
                        </p>
                        <p v-if="request.message" class="mt-1.5 rounded-lg bg-stone-50 px-3 py-2 text-sm text-stone-700">“{{ request.message }}”</p>
                    </div>
                    <div v-if="request.status === 'pending'" class="flex gap-2">
                        <template v-if="direction === 'incoming'">
                            <button type="button" class="btn btn-secondary btn-sm" :disabled="working === request.id" @click="act(request, 'reject')">Decline</button>
                            <button type="button" class="btn btn-primary btn-sm" :disabled="working === request.id" @click="act(request, 'accept')">Accept</button>
                        </template>
                        <button v-else type="button" class="btn btn-secondary btn-sm" :disabled="working === request.id" @click="act(request, 'cancel')">Withdraw</button>
                    </div>
                </li>
            </ul>
            <Pagination :page="page" :last-page="list.data.value?.meta?.last_page ?? 1" @change="page = $event" />
        </StateBlock>
    </main>
</template>
