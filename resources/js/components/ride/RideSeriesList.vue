<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RiRepeatLine } from '@remixicon/vue';
import { useToast } from '../../composables/useToast';
import { api, errorMessage, getData, USER } from '../../services/api';
import { formatDate, formatDateTime } from '../../utils/format';
import ConfirmDialog from '../ui/ConfirmDialog.vue';

/** The driver's repeating rides, with "Stop repeating". Hidden when there are none. */
interface Series { id: number; title: string; route: string[]; depart_time: string; weekdays: number[]; starts_on: string; ends_on: string; upcoming_count: number; next_starts_at: string | null }

const emit = defineEmits<{ changed: [] }>();
const toast = useToast();
const series = ref<Series[]>([]);
const stopping = ref<Series | null>(null);
const busy = ref(false);
const error = ref<string | null>(null);
const dayNames = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

const days = (list: number[]) => (list.length === 7 ? 'Every day' : list.join() === '1,2,3,4,5' ? 'Weekdays' : list.map((d) => dayNames[d - 1]).join(', '));

async function load(): Promise<void> {
    series.value = await getData<Series[]>(`${USER}/rides/series`).catch(() => []);
}
onMounted(load);

async function stop(): Promise<void> {
    if (!stopping.value) return;
    busy.value = true;
    error.value = null;
    try {
        const res = await api.post<{ data: { cancelled: number; kept: number } }>(`${USER}/rides/series/${stopping.value.id}/stop`);
        const kept = res.data.kept ? ` ${res.data.kept} with passengers ${res.data.kept === 1 ? 'is' : 'are'} kept — cancel ${res.data.kept === 1 ? 'it' : 'them'} yourself if you won't drive.` : '';
        toast.success(`Stopped. ${res.data.cancelled} upcoming ride${res.data.cancelled === 1 ? '' : 's'} cancelled.${kept}`);
        stopping.value = null;
        await load();
        emit('changed');
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <section v-if="series.length" class="card mb-6" aria-labelledby="series-title">
        <h2 id="series-title" class="section-title flex items-center gap-2 border-b border-stone-100 px-5 py-4">
            <RiRepeatLine class="size-4 text-emerald-700" aria-hidden="true" /> Repeating rides
        </h2>
        <ul class="divide-y divide-stone-100">
            <li v-for="s in series" :key="s.id" class="flex flex-wrap items-center gap-3 px-5 py-4">
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium text-stone-900">{{ s.route.join(' → ') }}</p>
                    <p class="text-sm text-stone-600">{{ days(s.weekdays) }} at {{ s.depart_time }} · until {{ formatDate(s.ends_on) }}</p>
                    <p class="text-xs text-stone-500">
                        {{ s.upcoming_count }} upcoming<template v-if="s.next_starts_at"> · next {{ formatDateTime(s.next_starts_at) }}</template>
                    </p>
                </div>
                <button type="button" class="btn btn-ghost btn-sm text-rose-700" @click="stopping = s">Stop repeating</button>
            </li>
        </ul>
        <ConfirmDialog
            :open="stopping !== null"
            title="Stop this repeating ride?"
            message="No new dates will be published. Upcoming rides nobody has requested are cancelled; rides with passengers or pending requests stay."
            confirm-label="Stop repeating"
            tone="danger"
            :busy="busy"
            :error="error"
            @close="stopping = null"
            @confirm="stop"
        />
    </section>
</template>
