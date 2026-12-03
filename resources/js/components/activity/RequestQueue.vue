<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import Avatar from '../ui/Avatar.vue';
import Pagination from '../ui/Pagination.vue';
import StateBlock from '../ui/StateBlock.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { useToast } from '../../composables/useToast';
import { api, errorMessage, USER, type Paginated } from '../../services/api';
import type { JoinRequest } from '../../types/domain';
import { formatDateTime, formatTime, relativeTime } from '../../utils/format';

/**
 * Host view of join requests for one activity (rides show the requested
 * pickup/drop-off). Accepting re-checks capacity, blocks and eligibility
 * server-side; conflicts come back as readable errors.
 */
const props = withDefaults(defineProps<{ activityId: number; canDecide?: boolean }>(), { canDecide: true });
const emit = defineEmits<{ changed: [] }>();

const status = ref<'pending' | ''>('pending');
const page = ref(1);
const result = ref<Paginated<JoinRequest> | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const working = ref<number | null>(null);
const toast = useToast();

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        result.value = await api.get<Paginated<JoinRequest>>(`${USER}/activities/${props.activityId}/requests`, {
            status: status.value || undefined,
            page: page.value,
            per_page: 20,
        });
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        loading.value = false;
    }
}

async function decide(request: JoinRequest, decision: 'accept' | 'reject'): Promise<void> {
    working.value = request.id;
    try {
        await api.post(`${USER}/activities/${props.activityId}/requests/${request.id}/${decision}`);
        toast.success(decision === 'accept' ? `${request.requester?.display_name ?? 'Member'} is in.` : 'Request declined.');
        emit('changed');
        await load();
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        working.value = null;
    }
}

watch(status, () => { page.value = 1; void load(); });
watch(page, load);
void load();

defineExpose({ reload: load });
</script>

<template>
    <div>
        <div class="tabs mb-4 w-fit">
            <button type="button" class="tab" :class="{ 'tab-active': status === 'pending' }" @click="status = 'pending'">Pending</button>
            <button type="button" class="tab" :class="{ 'tab-active': status === '' }" @click="status = ''">All</button>
        </div>
        <StateBlock
            :loading="loading"
            :error="error"
            :empty="!result?.data.length"
            :empty-title="status === 'pending' ? 'No pending requests' : 'No requests yet'"
            empty-text="New requests appear here and in your notifications."
            @retry="load"
        >
            <ul class="divide-y divide-stone-100">
                <li v-for="request in result?.data" :key="request.id" class="flex flex-wrap items-start gap-4 py-4">
                    <Avatar :name="request.requester?.display_name" :src="request.requester?.avatar_url" />
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <Link :href="`/app/people/${request.requester?.id}`" class="font-medium text-stone-900 hover:text-emerald-800">{{ request.requester?.display_name }}</Link>
                            <span class="text-xs text-stone-500">@{{ request.requester?.username }}</span>
                            <StatusBadge :status="request.status" />
                        </div>
                        <p class="text-xs text-stone-500">Requested {{ relativeTime(request.created_at) }}<template v-if="request.requester?.experience_level"> · {{ request.requester.experience_level }}</template></p>
                        <p v-if="request.message" class="mt-1.5 rounded-lg bg-stone-50 px-3 py-2 text-sm text-stone-700">“{{ request.message }}”</p>
                        <p v-if="request.reservation" class="mt-1.5 text-sm text-stone-600">
                            Pickup <strong>{{ request.reservation.pickup?.location?.name }}</strong>
                            between {{ formatTime(request.reservation.requested_pickup_from) }}–{{ formatTime(request.reservation.requested_pickup_to) }},
                            drop-off <strong>{{ request.reservation.dropoff?.location?.name }}</strong>
                            <span class="text-stone-500">({{ formatDateTime(request.reservation.requested_pickup_from) }})</span>
                        </p>
                    </div>
                    <div v-if="canDecide && request.status === 'pending'" class="flex gap-2">
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="working === request.id" @click="decide(request, 'reject')">Decline</button>
                        <button type="button" class="btn btn-primary btn-sm" :disabled="working === request.id" @click="decide(request, 'accept')">Accept</button>
                    </div>
                </li>
            </ul>
            <Pagination :page="page" :last-page="result?.meta?.last_page ?? 1" @change="page = $event" />
        </StateBlock>
    </div>
</template>
