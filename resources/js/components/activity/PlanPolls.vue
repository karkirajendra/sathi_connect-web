<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RiAddLine, RiBarChartHorizontalLine, RiCalendarCheckLine, RiCloseLine, RiLockLine } from '@remixicon/vue';
import AlertBox from '../ui/AlertBox.vue';
import FormField from '../ui/FormField.vue';
import Modal from '../ui/Modal.vue';
import { useToast } from '../../composables/useToast';
import { api, errorMessage, getData, USER } from '../../services/api';
import { formatDateTime, localInputToIso } from '../../utils/format';

/**
 * Group polls for a plan — "which date works?" or any quick question.
 * Only active members see and vote. One open poll at a time.
 */
interface PollOption { id: number; label: string; starts_at: string | null; votes: number; voters: string[]; mine: boolean }
interface Poll { id: number; question: string; multiple: boolean; closed: boolean; can_close: boolean; voters: number; created_at: string | null; options: PollOption[] }

const props = defineProps<{ activityId: number; canCreate: boolean; isHost: boolean; durationMinutes: number; canReschedule: boolean }>();
const emit = defineEmits<{ rescheduled: [] }>();
const toast = useToast();

const polls = ref<Poll[] | null>(null);
const loadError = ref<string | null>(null);
const busy = ref(false);
const base = computed(() => `${USER}/activities/${props.activityId}/polls`);
const hasOpen = computed(() => polls.value?.some((p) => !p.closed) ?? false);

async function load(): Promise<void> {
    try {
        polls.value = await getData<Poll[]>(base.value);
        loadError.value = null;
    } catch (caught) {
        loadError.value = errorMessage(caught);
    }
}
onMounted(load);

async function act(run: () => Promise<{ data: Poll[] }>, message?: string): Promise<void> {
    busy.value = true;
    try {
        polls.value = (await run()).data;
        if (message) toast.success(message);
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        busy.value = false;
    }
}

function toggle(poll: Poll, option: PollOption): void {
    if (poll.closed || busy.value) return;
    const mine = poll.options.filter((o) => o.mine).map((o) => o.id);
    const next = poll.multiple
        ? (option.mine ? mine.filter((id) => id !== option.id) : [...mine, option.id])
        : (option.mine ? [] : [option.id]);
    void act(() => api.post(`${base.value}/${poll.id}/vote`, { option_ids: next }));
}

const close = (poll: Poll) => act(() => api.post(`${base.value}/${poll.id}/close`), 'Poll closed.');
const leading = (poll: Poll) => Math.max(0, ...poll.options.map((o) => o.votes));
const share = (poll: Poll, o: PollOption) => (poll.voters ? Math.round((o.votes / poll.voters) * 100) : 0);

// Host: move the plan to the winning date, keeping its length.
async function useDate(option: PollOption): Promise<void> {
    if (!option.starts_at) return;
    busy.value = true;
    try {
        const start = new Date(option.starts_at);
        const end = new Date(start.getTime() + props.durationMinutes * 60_000);
        await api.patch(`${USER}/activities/${props.activityId}`, { starts_at: start.toISOString(), ends_at: end.toISOString() });
        toast.success(`Plan moved to ${formatDateTime(option.starts_at)}. Members are notified.`);
        emit('rescheduled');
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        busy.value = false;
    }
}

// New poll
const open = ref(false);
const kind = ref<'dates' | 'text'>('dates');
const question = ref('');
const multiple = ref(true);
const options = ref<{ label: string; at: string }[]>([]);
const formError = ref<string | null>(null);

function startPoll(): void {
    kind.value = 'dates';
    question.value = 'Which date works for you?';
    multiple.value = true;
    options.value = [{ label: '', at: '' }, { label: '', at: '' }];
    formError.value = null;
    open.value = true;
}

async function create(): Promise<void> {
    formError.value = null;
    const payload = options.value
        .map((o) => kind.value === 'dates'
            ? (o.at ? { label: formatDateTime(localInputToIso(o.at)), starts_at: localInputToIso(o.at) } : null)
            : (o.label.trim() ? { label: o.label.trim(), starts_at: null } : null))
        .filter((o): o is { label: string; starts_at: string | null } => o !== null);
    if (payload.length < 2) { formError.value = 'Add at least two options.'; return; }
    busy.value = true;
    try {
        const res = await api.post<{ data: Poll[] }>(base.value, { question: question.value.trim(), multiple: multiple.value, options: payload });
        polls.value = res.data;
        open.value = false;
        toast.success('Poll posted. Members are notified.');
    } catch (caught) {
        formError.value = errorMessage(caught);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <section v-if="!polls || polls.length || canCreate || loadError" class="card card-body" aria-labelledby="polls-title">
        <div class="flex items-center justify-between gap-3">
            <h2 id="polls-title" class="section-title flex items-center gap-2"><RiBarChartHorizontalLine class="size-5 text-emerald-700" aria-hidden="true" /> Group polls</h2>
            <button v-if="canCreate && !hasOpen && polls" type="button" class="btn btn-secondary btn-sm" @click="startPoll">
                <RiAddLine class="size-4" aria-hidden="true" /> New poll
            </button>
        </div>

        <p v-if="loadError" class="mt-3 text-sm text-rose-700">{{ loadError }}</p>
        <div v-else-if="!polls" class="mt-3 skeleton h-24 w-full rounded-xl" aria-hidden="true" />
        <p v-else-if="!polls.length" class="muted mt-2">Not sure about the date? Ask the group — everyone going can vote.</p>

        <div v-for="poll in polls ?? []" :key="poll.id" class="mt-4 rounded-2xl border border-stone-200 p-4" :class="poll.closed ? 'bg-stone-50' : ''">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="font-medium text-stone-900">{{ poll.question }}</p>
                    <p class="text-xs text-stone-500">
                        {{ poll.voters }} {{ poll.voters === 1 ? 'person' : 'people' }} voted
                        · {{ poll.closed ? 'Closed' : poll.multiple ? 'Pick any that work' : 'Pick one' }}
                    </p>
                </div>
                <button v-if="poll.can_close && !poll.closed" type="button" class="btn btn-ghost btn-sm shrink-0" :disabled="busy" @click="close(poll)">
                    <RiLockLine class="size-4" aria-hidden="true" /> Close
                </button>
            </div>
            <ul class="mt-3 space-y-2">
                <li v-for="o in poll.options" :key="o.id">
                    <button type="button" class="relative w-full overflow-hidden rounded-xl border px-3 py-2.5 text-left text-sm transition"
                        :class="[o.mine ? 'border-emerald-500 ring-1 ring-emerald-500' : 'border-stone-200', poll.closed ? 'cursor-default' : 'hover:border-emerald-400']"
                        :role="poll.multiple ? 'checkbox' : 'radio'" :aria-checked="o.mine" :aria-disabled="poll.closed || busy"
                        @click="toggle(poll, o)">
                        <span class="absolute inset-y-0 left-0 bg-emerald-50" :style="{ width: `${share(poll, o)}%` }" aria-hidden="true" />
                        <span class="relative flex items-center justify-between gap-3">
                            <span class="font-medium text-stone-900">{{ o.label }}
                                <span v-if="poll.closed && o.votes && o.votes === leading(poll)" class="chip ml-1 bg-emerald-100 text-emerald-800">Top</span>
                            </span>
                            <span class="shrink-0 text-xs text-stone-600">{{ o.votes }} {{ o.votes === 1 ? 'vote' : 'votes' }}</span>
                        </span>
                        <span v-if="o.voters.length" class="relative mt-0.5 block truncate text-xs text-stone-500">{{ o.voters.join(', ') }}</span>
                    </button>
                    <button v-if="isHost && canReschedule && o.starts_at && o.votes && o.votes === leading(poll)" type="button"
                        class="mt-1 inline-flex items-center gap-1 text-xs font-medium text-emerald-800 hover:underline" :disabled="busy" @click="useDate(o)">
                        <RiCalendarCheckLine class="size-3.5" aria-hidden="true" /> Use this date for the plan
                    </button>
                </li>
            </ul>
        </div>

        <Modal :open="open" title="Ask the group" @close="open = false">
            <form id="poll-form" class="space-y-4" @submit.prevent="create">
                <div class="tabs w-fit" role="radiogroup" aria-label="Poll type">
                    <button type="button" role="radio" class="tab" :class="{ 'tab-active': kind === 'dates' }" :aria-checked="kind === 'dates'"
                        @click="kind = 'dates'; question = 'Which date works for you?'">Pick a date</button>
                    <button type="button" role="radio" class="tab" :class="{ 'tab-active': kind === 'text' }" :aria-checked="kind === 'text'"
                        @click="kind = 'text'; question = ''">Anything else</button>
                </div>
                <FormField label="Question" for="poll-question">
                    <input id="poll-question" v-model="question" class="input" maxlength="150" required minlength="3" />
                </FormField>
                <fieldset class="space-y-2">
                    <legend class="mb-1 text-sm font-medium text-stone-700">Options</legend>
                    <div v-for="(o, i) in options" :key="i" class="flex items-center gap-2">
                        <input v-if="kind === 'dates'" v-model="o.at" type="datetime-local" class="input flex-1" :aria-label="`Option ${i + 1} date and time`" />
                        <input v-else v-model="o.label" class="input flex-1" maxlength="80" :aria-label="`Option ${i + 1}`" />
                        <button v-if="options.length > 2" type="button" class="btn btn-ghost btn-sm" :aria-label="`Remove option ${i + 1}`" @click="options.splice(i, 1)">
                            <RiCloseLine class="size-4" aria-hidden="true" />
                        </button>
                    </div>
                    <button v-if="options.length < 6" type="button" class="btn btn-ghost btn-sm" @click="options.push({ label: '', at: '' })">
                        <RiAddLine class="size-4" aria-hidden="true" /> Add option
                    </button>
                </fieldset>
                <label class="inline-flex items-center gap-2 text-sm text-stone-700">
                    <input v-model="multiple" type="checkbox" class="checkbox" /> People can pick more than one
                </label>
                <AlertBox v-if="formError" tone="error">{{ formError }}</AlertBox>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="open = false">Cancel</button>
                <button type="submit" form="poll-form" class="btn btn-primary" :disabled="busy">{{ busy ? 'Posting…' : 'Post poll' }}</button>
            </template>
        </Modal>
    </section>
</template>
