<script setup lang="ts">
import { ref } from 'vue';
import { RiHourglassLine, RiNotification3Line } from '@remixicon/vue';
import { useToast } from '../../composables/useToast';
import { api, errorMessage, USER } from '../../services/api';
import type { Viewer } from '../../types/domain';

/**
 * Waitlist for a full plan or ride. Joining the line doesn't hold a spot:
 * when one opens, the next people in line get a notification and can request it.
 */
const props = defineProps<{ activityId: number; waitlist: Viewer['waitlist']; full: boolean; noun?: string }>();
const emit = defineEmits<{ changed: [] }>();
const toast = useToast();
const busy = ref(false);

async function join(): Promise<void> {
    busy.value = true;
    try {
        const res = await api.post<{ data: { position: number } }>(`${USER}/activities/${props.activityId}/waitlist`);
        toast.success(`You're #${res.data.position} in line. We'll notify you if a ${props.noun ?? 'spot'} opens.`);
        emit('changed');
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        busy.value = false;
    }
}

async function leave(): Promise<void> {
    busy.value = true;
    try {
        await api.delete(`${USER}/activities/${props.activityId}/waitlist`);
        toast.info('You left the waitlist.');
        emit('changed');
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div v-if="waitlist" class="rounded-2xl border border-stone-200 bg-stone-50 p-4" role="status">
        <p v-if="waitlist.notified && !full" class="flex items-start gap-2 text-sm font-semibold text-emerald-800">
            <RiNotification3Line class="mt-0.5 size-4 shrink-0" aria-hidden="true" /> A {{ noun ?? 'spot' }} opened — request it now before someone else does.
        </p>
        <p v-else class="flex items-start gap-2 text-sm text-stone-700">
            <RiHourglassLine class="mt-0.5 size-4 shrink-0 text-stone-400" aria-hidden="true" />
            <span><span class="font-semibold text-stone-900">You're #{{ waitlist.position }} on the waitlist.</span> We'll notify you as soon as a {{ noun ?? 'spot' }} opens.</span>
        </p>
        <button type="button" class="btn btn-ghost btn-sm mt-2 w-full" :disabled="busy" @click="leave">Leave the waitlist</button>
    </div>
    <div v-else-if="full" class="space-y-2">
        <button type="button" class="btn btn-secondary w-full" :disabled="busy" @click="join">
            <RiHourglassLine class="size-4" aria-hidden="true" /> {{ busy ? 'Joining…' : 'Join the waitlist' }}
        </button>
        <p class="text-center text-xs text-stone-500">It's full right now. Get in line and we'll tell you if someone drops out.</p>
    </div>
</template>
