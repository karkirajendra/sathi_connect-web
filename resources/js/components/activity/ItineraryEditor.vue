<script setup lang="ts">
import DatePicker from '../ui/DatePicker.vue';
import { ref } from 'vue';
import { RiAddLine, RiArrowDownLine, RiArrowUpLine, RiDeleteBinLine } from '@remixicon/vue';
import AlertBox from '../ui/AlertBox.vue';
import LocationSelect from '../ui/LocationSelect.vue';
import { useSubmit } from '../../composables/useForm';
import { useToast } from '../../composables/useToast';
import { putData, USER } from '../../services/api';
import type { Activity } from '../../types/domain';
import { isoToLocalInput, localInputToIso } from '../../utils/format';

/** Ordered stops (≤ 10) within the activity window; replaced as a whole. */
const props = defineProps<{ activity: Activity }>();
const emit = defineEmits<{ saved: [activity: Activity] }>();

interface Row { location_id: number | null; planned: string; notes: string }
const rows = ref<Row[]>((props.activity.itinerary ?? []).map((stop) => ({
    location_id: stop.location.id,
    planned: isoToLocalInput(stop.planned_at),
    notes: stop.notes ?? '',
})));
const submit = useSubmit();
const toast = useToast();

function move(index: number, by: number): void {
    const target = index + by;
    if (target < 0 || target >= rows.value.length) return;
    const copy = [...rows.value];
    [copy[index], copy[target]] = [copy[target], copy[index]];
    rows.value = copy;
}

async function save(): Promise<void> {
    const stops = rows.value.map((row) => ({
        location_id: row.location_id,
        planned_at: row.planned ? localInputToIso(row.planned) : null,
        notes: row.notes.trim() || null,
    }));
    const saved = await submit.run(() => putData<Activity>(`${USER}/activities/${props.activity.id}/itinerary`, { stops }));
    if (saved) {
        toast.success('Itinerary saved.');
        emit('saved', saved);
    }
}
</script>

<template>
    <form class="space-y-4" @submit.prevent="save">
        <p class="muted">Optional stops in order, within the activity's start and end time.</p>
        <ol v-if="rows.length" class="space-y-3">
            <li v-for="(row, index) in rows" :key="index" class="rounded-xl border border-stone-200 p-3">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold text-stone-500">Stop {{ index + 1 }}</span>
                    <div class="flex gap-1">
                        <button type="button" class="btn btn-ghost btn-sm px-1.5" aria-label="Move up" :disabled="index === 0" @click="move(index, -1)"><RiArrowUpLine class="size-4" aria-hidden="true" /></button>
                        <button type="button" class="btn btn-ghost btn-sm px-1.5" aria-label="Move down" :disabled="index === rows.length - 1" @click="move(index, 1)"><RiArrowDownLine class="size-4" aria-hidden="true" /></button>
                        <button type="button" class="btn btn-ghost btn-sm px-1.5 text-rose-700" aria-label="Remove stop" @click="rows.splice(index, 1)"><RiDeleteBinLine class="size-4" aria-hidden="true" /></button>
                    </div>
                </div>
                <div class="mt-2 grid gap-3 sm:grid-cols-2">
                    <LocationSelect v-model="row.location_id" :aria-label="`Stop ${index + 1} place`" />
                    <DatePicker v-model="row.planned" mode="datetime" :aria-label="`Stop ${index + 1} time`" />
                    <input v-model="row.notes" class="input sm:col-span-2" maxlength="500" placeholder="Notes (optional)" :aria-label="`Stop ${index + 1} notes`" />
                </div>
                <p v-if="submit.under(`stops.${index}`)" class="field-error">{{ submit.under(`stops.${index}`) }}</p>
            </li>
        </ol>
        <button type="button" class="btn btn-secondary btn-sm" :disabled="rows.length >= 10" @click="rows.push({ location_id: null, planned: '', notes: '' })">
            <RiAddLine class="size-4" aria-hidden="true" /> Add stop
        </button>
        <AlertBox v-if="submit.error.value" tone="error">{{ submit.error.value }}</AlertBox>
        <div class="flex justify-end">
            <button type="submit" class="btn btn-primary" :disabled="submit.busy.value">{{ submit.busy.value ? 'Saving…' : 'Save itinerary' }}</button>
        </div>
    </form>
</template>
