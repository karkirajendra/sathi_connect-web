<script setup lang="ts">
import DatePicker from '../ui/DatePicker.vue';
import { onMounted, ref } from 'vue';
import { RiAddLine, RiDeleteBinLine } from '@remixicon/vue';
import AlertBox from '../ui/AlertBox.vue';
import StateBlock from '../ui/StateBlock.vue';
import { useSubmit } from '../../composables/useForm';
import { useToast } from '../../composables/useToast';
import { getData, putData, USER } from '../../services/api';
import type { AvailabilityWindow } from '../../types/domain';
import { isoToLocalInput, localInputToIso } from '../../utils/format';

/**
 * Free-time windows (stored in UTC). Rules enforced by the API: future only,
 * ≤ 60 days ahead, 15 min – 12 h each, no overlaps, at most 30. Saving
 * replaces the whole set atomically.
 */
withDefaults(defineProps<{ submitLabel?: string }>(), { submitLabel: 'Save availability' });
const emit = defineEmits<{ saved: [] }>();

interface Row { starts: string; ends: string }
const rows = ref<Row[]>([]);
const loading = ref(true);
const loadError = ref<string | null>(null);
const submit = useSubmit();
const toast = useToast();

async function load(): Promise<void> {
    loading.value = true;
    loadError.value = null;
    try {
        const windows = await getData<AvailabilityWindow[]>(`${USER}/profile/availability`);
        rows.value = windows.map((w) => ({ starts: isoToLocalInput(w.starts_at), ends: isoToLocalInput(w.ends_at) }));
    } catch {
        loadError.value = 'Could not load your availability.';
    } finally {
        loading.value = false;
    }
}

onMounted(load);

function addRow(): void {
    // Default: next Saturday 07:00–11:00 local time.
    const start = new Date();
    start.setDate(start.getDate() + ((6 - start.getDay() + 7) % 7 || 7));
    start.setHours(7, 0, 0, 0);
    const end = new Date(start);
    end.setHours(11);
    rows.value.push({ starts: isoToLocalInput(start.toISOString()), ends: isoToLocalInput(end.toISOString()) });
}

async function save(): Promise<void> {
    const intervals = rows.value
        .filter((row) => row.starts && row.ends)
        .map((row) => ({ starts_at: localInputToIso(row.starts), ends_at: localInputToIso(row.ends) }));
    const saved = await submit.run(() => putData<AvailabilityWindow[]>(`${USER}/profile/availability`, { intervals }));
    if (saved) {
        rows.value = saved.map((w) => ({ starts: isoToLocalInput(w.starts_at), ends: isoToLocalInput(w.ends_at) }));
        toast.success('Availability saved.');
        emit('saved');
    }
}

function rowError(index: number): string | undefined {
    return submit.under(`intervals.${index}`);
}
</script>

<template>
    <StateBlock skeleton="form" :rows="3" :loading="loading" :error="loadError" @retry="load">
        <form class="space-y-4" @submit.prevent="save">
            <p class="muted">Add times you're usually free in the next 60 days. Only you can see these; they help rank suggestions.</p>
            <ul v-if="rows.length" class="space-y-3">
                <li v-for="(row, index) in rows" :key="index" class="rounded-xl border border-stone-200 p-3">
                    <div class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                        <label class="text-xs font-medium text-stone-600">From
                            <DatePicker v-model="row.starts" mode="datetime" class="mt-1" :clearable="false" />
                        </label>
                        <label class="text-xs font-medium text-stone-600">Until
                            <DatePicker v-model="row.ends" mode="datetime" class="mt-1" :clearable="false" />
                        </label>
                        <button type="button" class="btn btn-ghost text-rose-700" aria-label="Remove window" @click="rows.splice(index, 1)">
                            <RiDeleteBinLine class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                    <p v-if="rowError(index)" class="field-error">{{ rowError(index) }}</p>
                </li>
            </ul>
            <p v-else class="rounded-xl border border-dashed border-stone-300 px-4 py-6 text-center text-sm text-stone-500">No availability added.</p>
            <button type="button" class="btn btn-secondary btn-sm" :disabled="rows.length >= 30" @click="addRow">
                <RiAddLine class="size-4" aria-hidden="true" /> Add a time window
            </button>
            <AlertBox v-if="submit.error.value" tone="error">{{ submit.error.value }}</AlertBox>
            <div class="flex justify-end">
                <button type="submit" class="btn btn-primary" :disabled="submit.busy.value">{{ submit.busy.value ? 'Saving…' : submitLabel }}</button>
            </div>
        </form>
    </StateBlock>
</template>
