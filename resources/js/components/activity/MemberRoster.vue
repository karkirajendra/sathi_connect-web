<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Avatar from '../ui/Avatar.vue';
import ConfirmDialog from '../ui/ConfirmDialog.vue';
import StateBlock from '../ui/StateBlock.vue';
import StatusBadge from '../ui/StatusBadge.vue';
import { useToast } from '../../composables/useToast';
import { api, errorMessage, getData, USER } from '../../services/api';
import type { Member } from '../../types/domain';
import { formatDate } from '../../utils/format';

/** Host roster. Removal is allowed before the start; removed people cannot re-request. */
const props = withDefaults(defineProps<{ activityId: number; canRemove?: boolean }>(), { canRemove: false });
const emit = defineEmits<{ changed: [] }>();

const members = ref<Member[]>([]);
const loading = ref(false);
const error = ref<string | null>(null);
const toast = useToast();

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        members.value = await getData<Member[]>(`${USER}/activities/${props.activityId}/members`);
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        loading.value = false;
    }
}
void load();
defineExpose({ reload: load });

const active = computed(() => members.value.filter((m) => m.status === 'active'));
const former = computed(() => members.value.filter((m) => m.status !== 'active'));

const removing = ref<Member | null>(null);
const busy = ref(false);
const removeError = ref<string | null>(null);

async function remove(reason: string): Promise<void> {
    if (!removing.value) return;
    busy.value = true;
    removeError.value = null;
    try {
        await api.post(`${USER}/activities/${props.activityId}/members/${removing.value.user.id}/remove`, { reason });
        toast.info(`${removing.value.user.display_name} was removed.`);
        removing.value = null;
        emit('changed');
        await load();
    } catch (caught) {
        removeError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <StateBlock :loading="loading" :error="error" @retry="load">
        <ul class="divide-y divide-stone-100">
            <li v-for="member in active" :key="member.user.id" class="flex items-center gap-3 py-3">
                <Avatar :name="member.user.display_name" :src="member.user.avatar_url" />
                <div class="min-w-0 flex-1">
                    <Link :href="`/app/people/${member.user.id}`" class="font-medium text-stone-900 hover:text-emerald-800">{{ member.user.display_name }}</Link>
                    <p class="text-xs text-stone-500">Joined {{ formatDate(member.joined_at) }}</p>
                </div>
                <StatusBadge :status="member.role" :label="member.role === 'host' ? 'Host' : 'Participant'" />
                <button
                    v-if="canRemove && member.role !== 'host'"
                    type="button"
                    class="btn btn-ghost btn-sm text-rose-700"
                    @click="removeError = null; removing = member"
                >Remove</button>
            </li>
        </ul>
        <details v-if="former.length" class="mt-4 text-sm">
            <summary class="cursor-pointer text-stone-500">Former members ({{ former.length }})</summary>
            <ul class="mt-2 space-y-1.5">
                <li v-for="member in former" :key="member.user.id" class="flex items-center justify-between gap-2 text-stone-600">
                    <span>{{ member.user.display_name }}</span>
                    <StatusBadge :status="member.status" />
                </li>
            </ul>
        </details>
    </StateBlock>

    <ConfirmDialog
        :open="removing !== null"
        :title="`Remove ${removing?.user.display_name ?? ''}?`"
        message="They lose their spot and access to the group chat, and cannot request to join this activity again."
        confirm-label="Remove"
        tone="danger"
        reason-label="Reason (shared with them)"
        :busy="busy"
        :error="removeError"
        @close="removing = null"
        @confirm="remove"
    />
</template>
