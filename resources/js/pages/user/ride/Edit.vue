<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import RideForm from '../../../components/ride/RideForm.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import StatusBadge from '../../../components/ui/StatusBadge.vue';
import { useActivityLifecycle } from '../../../composables/useActivityLifecycle';
import { useResource } from '../../../composables/useResource';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, getData, USER, type Paginated } from '../../../services/api';
import type { Activity, Reservation } from '../../../types/domain';
import { formatDateTime } from '../../../utils/format';

defineOptions({ layout: UserLayout });

const props = defineProps<{ id: number }>();
const toast = useToast();
const reservations = ref<Reservation[]>([]);
const formKey = ref(0);

const { data: ride, loading, error, notFound, reload } = useResource(async () => {
    const loaded = await getData<Activity>(`${USER}/rides/${props.id}`);
    if (loaded.viewer?.role === 'host') {
        reservations.value = (await api.get<Paginated<Reservation>>(`${USER}/rides/${props.id}/reservations`, { per_page: 50 }).catch(() => ({ data: [] }))).data;
    }

    return loaded;
});

const isHost = computed(() => ride.value?.viewer?.role === 'host');
const editable = computed(() => ride.value && ['draft', 'published'].includes(ride.value.status) && new Date(ride.value.starts_at) > new Date());
const routeLocked = computed(() => reservations.value.length > 0);
const confirmed = computed(() => reservations.value.filter((r) => r.status === 'confirmed').length);
const canComplete = computed(() => ride.value?.status === 'published' && new Date(ride.value.ends_at) < new Date());

function updated(next: Activity): void {
    ride.value = next;
    formKey.value += 1;
}

const lifecycle = useActivityLifecycle(updated);
const cancelOpen = ref(false);
async function cancelRide(reason: string): Promise<void> {
    if (ride.value && await lifecycle.cancel(ride.value.id, reason)) cancelOpen.value = false;
}
</script>

<template>
    <Head :title="ride ? `Edit · ${ride.title}` : 'Edit ride'" />
    <main class="page-narrow">
        <StateBlock skeleton="form" :rows="5" :loading="loading" :error="notFound ? 'This ride does not exist or is not visible to you.' : error" @retry="reload">
            <template v-if="ride">
                <AlertBox v-if="!isHost" tone="error">Only the driver can edit this ride.</AlertBox>
                <template v-else>
                    <PageHeader :title="ride.title" :back="`/app/rides/${props.id}`" back-label="View ride">
                        <template #meta>
                            <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-stone-500">
                                <StatusBadge :status="ride.status" />
                                <span>Departs {{ formatDateTime(ride.starts_at) }}</span>
                            </div>
                        </template>
                        <template #actions>
                            <Link :href="`/app/rides/${props.id}/manage`" class="btn btn-secondary">Seat requests</Link>
                        </template>
                    </PageHeader>

                    <section class="card card-body mb-6">
                        <h2 class="section-title">Status</h2>
                        <p v-if="ride.status === 'draft'" class="muted mt-1">Drafts are visible only to you. Publishing re-checks the route and seats and opens the ride chat.</p>
                        <p v-else-if="ride.status === 'published'" class="muted mt-1">Published. Passengers on this route can find it and request seats.</p>
                        <p v-else class="muted mt-1">This ride is {{ ride.status }}.</p>
                        <AlertBox v-if="lifecycle.error.value" tone="error" class="mt-3">{{ lifecycle.error.value }}</AlertBox>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <button v-if="ride.status === 'draft'" type="button" class="btn btn-primary" :disabled="lifecycle.busy.value" @click="lifecycle.publish(ride.id)">Publish</button>
                            <button v-if="canComplete" type="button" class="btn btn-primary" :disabled="lifecycle.busy.value" @click="lifecycle.complete(ride.id)">Mark as completed</button>
                            <button v-if="['draft', 'published'].includes(ride.status)" type="button" class="btn btn-danger-outline" :disabled="lifecycle.busy.value" @click="cancelOpen = true">Cancel ride</button>
                        </div>
                    </section>

                    <section v-if="editable" class="card card-body">
                        <h2 class="section-title mb-4">Details</h2>
                        <RideForm :key="formKey" :ride="ride" :route-locked="routeLocked" :min-seats="Math.max(1, confirmed)" @saved="(r) => { updated(r); toast.success('Changes saved.'); }" />
                    </section>
                    <AlertBox v-else-if="['draft', 'published'].includes(ride.status)" tone="info">The ride has started, so details can no longer be edited.</AlertBox>
                </template>
            </template>
        </StateBlock>

        <ConfirmDialog
            :open="cancelOpen"
            title="Cancel this ride?"
            message="Every pending and confirmed seat is cancelled, passengers are notified and the ride chat becomes read-only."
            confirm-label="Cancel ride"
            tone="danger"
            reason-label="Reason (shared with passengers)"
            :busy="lifecycle.busy.value"
            :error="lifecycle.error.value"
            @close="cancelOpen = false"
            @confirm="cancelRide"
        />
    </main>
</template>
