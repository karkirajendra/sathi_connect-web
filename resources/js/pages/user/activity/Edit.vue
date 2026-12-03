<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ActivityForm from '../../../components/activity/ActivityForm.vue';
import ItineraryEditor from '../../../components/activity/ItineraryEditor.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import StatusBadge from '../../../components/ui/StatusBadge.vue';
import { useActivityLifecycle } from '../../../composables/useActivityLifecycle';
import { useResource } from '../../../composables/useResource';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import { getData, USER } from '../../../services/api';
import type { Activity, Member } from '../../../types/domain';
import { formatDateTime } from '../../../utils/format';

defineOptions({ layout: UserLayout });

const props = defineProps<{ id: number }>();
const toast = useToast();
const members = ref<Member[]>([]);
const formKey = ref(0);

const { data: activity, loading, error, notFound, reload } = useResource(async () => {
    const loaded = await getData<Activity>(`${USER}/activities/${props.id}`);
    if (loaded.ride) {
        router.visit(`/app/rides/${loaded.ride.id}/edit`, { replace: true });
    } else if (loaded.viewer?.role === 'host') {
        members.value = await getData<Member[]>(`${USER}/activities/${props.id}/members`).catch(() => []);
    }

    return loaded;
});

const isHost = computed(() => activity.value?.viewer?.role === 'host');
const editable = computed(() => activity.value && ['draft', 'published'].includes(activity.value.status));
const locked = computed(() => members.value.some((m) => m.role === 'participant'));
const canComplete = computed(() => activity.value?.status === 'published' && new Date(activity.value.ends_at) < new Date());

function updated(next: Activity): void {
    activity.value = next;
    formKey.value += 1; // re-seed the form from the saved state
}

const lifecycle = useActivityLifecycle(updated);
const cancelOpen = ref(false);

async function cancelActivity(reason: string): Promise<void> {
    if (await lifecycle.cancel(props.id, reason)) cancelOpen.value = false;
}

function saved(next: Activity): void {
    updated(next);
    toast.success('Changes saved.');
}

</script>

<template>
    <Head :title="activity ? `Edit · ${activity.title}` : 'Edit activity'" />
    <main class="page-narrow">
        <StateBlock skeleton="form" :rows="5" :loading="loading" :error="notFound ? 'This activity does not exist or is not visible to you.' : error" @retry="reload">
            <template v-if="activity">
                <AlertBox v-if="!isHost" tone="error">Only the host can edit this activity.</AlertBox>
                <template v-else>
                    <PageHeader :title="activity.title" :back="`/app/activities/${activity.id}`" back-label="View activity">
                        <template #meta>
                            <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-stone-500">
                                <StatusBadge :status="activity.status" />
                                <span>{{ formatDateTime(activity.starts_at) }}</span>
                            </div>
                        </template>
                        <template #actions>
                            <Link :href="`/app/activities/${activity.id}/manage`" class="btn btn-secondary">Requests &amp; members</Link>
                        </template>
                    </PageHeader>

                    <!-- Lifecycle -->
                    <section class="card card-body mb-6">
                        <h2 class="section-title">Status</h2>
                        <p v-if="activity.status === 'draft'" class="muted mt-1">Drafts are visible only to you. Publishing re-checks every detail and opens the group chat.</p>
                        <p v-else-if="activity.status === 'published'" class="muted mt-1">Published. People can find this activity and request to join.</p>
                        <p v-else class="muted mt-1">This activity is {{ activity.status }} and can no longer be changed.</p>
                        <AlertBox v-if="lifecycle.error.value" tone="error" class="mt-3">{{ lifecycle.error.value }}</AlertBox>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <button v-if="activity.status === 'draft'" type="button" class="btn btn-primary" :disabled="lifecycle.busy.value" @click="lifecycle.publish(activity.id)">Publish</button>
                            <button v-if="canComplete" type="button" class="btn btn-primary" :disabled="lifecycle.busy.value" @click="lifecycle.complete(activity.id)">Mark as completed</button>
                            <button v-if="editable" type="button" class="btn btn-danger-outline" :disabled="lifecycle.busy.value" @click="cancelOpen = true">Cancel activity</button>
                        </div>
                    </section>

                    <template v-if="editable">
                        <section class="card card-body mb-6">
                            <h2 class="section-title mb-4">Details</h2>
                            <ActivityForm :key="formKey" :activity="activity" :locked="locked" @saved="saved" />
                        </section>
                        <section class="card card-body">
                            <h2 class="section-title mb-1">Itinerary</h2>
                            <AlertBox v-if="locked" tone="info" class="mt-2">The itinerary is locked because someone has been accepted.</AlertBox>
                            <ItineraryEditor v-else :key="formKey" :activity="activity" @saved="updated" />
                        </section>
                    </template>
                </template>
            </template>
        </StateBlock>

        <ConfirmDialog
            :open="cancelOpen"
            title="Cancel this activity?"
            message="All pending requests are declined, members are notified and the group chat becomes read-only. This cannot be undone."
            confirm-label="Cancel activity"
            tone="danger"
            reason-label="Reason (shared with members)"
            :busy="lifecycle.busy.value"
            :error="lifecycle.error.value"
            @close="cancelOpen = false"
            @confirm="cancelActivity"
        />
    </main>
</template>
