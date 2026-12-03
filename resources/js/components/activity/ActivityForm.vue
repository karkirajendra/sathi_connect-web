<script setup lang="ts">
import DatePicker from '../ui/DatePicker.vue';
import { computed, onMounted, reactive } from 'vue';
import AlertBox from '../ui/AlertBox.vue';
import ChipPicker from '../ui/ChipPicker.vue';
import FormField from '../ui/FormField.vue';
import LocationSelect from '../ui/LocationSelect.vue';
import { useCatalog } from '../../composables/useCatalog';
import { useSubmit } from '../../composables/useForm';
import { patchData, postData, USER } from '../../services/api';
import type { Activity, ExperienceLevel } from '../../types/domain';
import { isoToLocalInput, localInputToIso, toMajor, toMinor } from '../../utils/format';

/**
 * Create (POST, full payload) or edit (PATCH, changed fields only — the API
 * locks material fields after the first acceptance, and any `interest_ids`
 * key counts as a change).
 */
const props = withDefaults(defineProps<{ activity?: Activity | null; locked?: boolean }>(), { activity: null, locked: false });
const emit = defineEmits<{ saved: [activity: Activity] }>();

const { categories, interests, load } = useCatalog();
onMounted(() => { void load('categories', 'interests').catch(() => undefined); });

const a = props.activity;
const initial = {
    category_id: a?.category.id ?? null,
    title: a?.title ?? '',
    description: a?.description ?? '',
    meeting_location_id: a?.meeting_location.id ?? null,
    destination_location_id: a?.destination_location?.id ?? null,
    starts: isoToLocalInput(a?.starts_at),
    ends: isoToLocalInput(a?.ends_at),
    capacity: a?.capacity ?? 4,
    cost: toMajor(a?.estimated_cost_minor),
    experience_required: (a?.experience_required ?? '') as ExperienceLevel | '',
    interest_ids: a?.interests?.map((i) => i.id) ?? ([] as number[]),
};
const form = reactive({ ...initial, interest_ids: [...initial.interest_ids] });

const activityCategories = computed(() => categories.value.filter((c) => c.kind !== 'ride'));
const selectedKind = computed(() => categories.value.find((c) => c.id === form.category_id)?.kind ?? null);
const minStart = isoToLocalInput(new Date(Date.now() + 5 * 60_000).toISOString());
const submit = useSubmit();

function payload(): Record<string, unknown> {
    return {
        category_id: form.category_id,
        title: form.title.trim(),
        description: form.description.trim(),
        meeting_location_id: form.meeting_location_id,
        destination_location_id: selectedKind.value === 'trip' ? form.destination_location_id : null,
        starts_at: localInputToIso(form.starts),
        ends_at: localInputToIso(form.ends),
        capacity: Number(form.capacity),
        estimated_cost_minor: toMinor(form.cost),
        experience_required: form.experience_required || null,
        interest_ids: form.interest_ids,
    };
}

function changes(): Record<string, unknown> {
    const full = payload();
    const out: Record<string, unknown> = {};
    const before: Record<string, unknown> = {
        category_id: initial.category_id,
        title: initial.title,
        description: initial.description,
        meeting_location_id: initial.meeting_location_id,
        destination_location_id: selectedKind.value === 'trip' ? initial.destination_location_id : null,
        starts_at: localInputToIso(initial.starts),
        ends_at: localInputToIso(initial.ends),
        capacity: initial.capacity,
        estimated_cost_minor: toMinor(initial.cost),
        experience_required: initial.experience_required || null,
    };
    for (const [key, value] of Object.entries(before)) {
        if (full[key] !== value) out[key] = full[key];
    }
    const sorted = (ids: number[]) => [...ids].sort((x, y) => x - y).join(',');
    if (sorted(form.interest_ids) !== sorted(initial.interest_ids)) out.interest_ids = form.interest_ids;

    return out;
}

async function save(): Promise<void> {
    if (props.activity) {
        const diff = changes();
        if (!Object.keys(diff).length) {
            submit.error.value = 'Nothing has changed.';
            return;
        }
        const saved = await submit.run(() => patchData<Activity>(`${USER}/activities/${props.activity!.id}`, diff));
        if (saved) emit('saved', saved);
    } else {
        const saved = await submit.run(() => postData<Activity>(`${USER}/activities`, payload()));
        if (saved) emit('saved', saved);
    }
}
</script>

<template>
    <form class="space-y-6" novalidate @submit.prevent="save">
        <AlertBox v-if="locked" tone="warning">
            Someone has already been accepted, so the type, dates, places, cost, experience and tags are locked.
            You can still edit the title and description, or raise the capacity.
        </AlertBox>

        <section class="space-y-4">
            <h2 class="section-title">The basics</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Type of activity" for="af-category" :error="submit.fieldErrors.category_id">
                    <select id="af-category" v-model.number="form.category_id" class="input" :disabled="locked" required>
                        <option :value="null" disabled>Choose a type</option>
                        <optgroup label="Local">
                            <option v-for="c in activityCategories.filter((x) => x.kind === 'local')" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </optgroup>
                        <optgroup label="Trips">
                            <option v-for="c in activityCategories.filter((x) => x.kind === 'trip')" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </optgroup>
                    </select>
                </FormField>
                <FormField label="Group size (including you)" for="af-capacity" :error="submit.fieldErrors.capacity" hint="2–30 people">
                    <input id="af-capacity" v-model.number="form.capacity" type="number" :min="locked ? activity?.capacity : 2" max="30" class="input" required />
                </FormField>
            </div>
            <FormField label="Title" for="af-title" :error="submit.fieldErrors.title">
                <input id="af-title" v-model="form.title" class="input" maxlength="150" placeholder="e.g. Sunrise hike to Champadevi" required />
            </FormField>
            <FormField label="Description" for="af-description" :error="submit.fieldErrors.description" hint="Pace, what to bring, who it suits. At least 10 characters.">
                <textarea id="af-description" v-model="form.description" class="input min-h-32" maxlength="5000" required />
            </FormField>
        </section>

        <section class="space-y-4">
            <h2 class="section-title">When and where</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Starts" for="af-start" :error="submit.fieldErrors.starts_at">
                    <DatePicker id="af-start" v-model="form.starts" mode="datetime" :min="minStart" :disabled="locked" :clearable="false" />
                </FormField>
                <FormField label="Ends" for="af-end" :error="submit.fieldErrors.ends_at">
                    <DatePicker id="af-end" v-model="form.ends" mode="datetime" :min="form.starts || minStart" :disabled="locked" :clearable="false" />
                </FormField>
                <FormField label="Meeting point" for="af-meeting" :error="submit.fieldErrors.meeting_location_id" hint="Pick a public, easy-to-find place.">
                    <LocationSelect id="af-meeting" v-model="form.meeting_location_id" :disabled="locked" with-map />
                </FormField>
                <FormField v-if="selectedKind === 'trip'" label="Destination" for="af-destination" optional :error="submit.fieldErrors.destination_location_id">
                    <LocationSelect id="af-destination" v-model="form.destination_location_id" :disabled="locked" placeholder="Where the trip goes" with-map />
                </FormField>
            </div>
        </section>

        <section class="space-y-4">
            <h2 class="section-title">Who it suits</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="Estimated cost per person (NPR)" for="af-cost" optional :error="submit.fieldErrors.estimated_cost_minor" hint="Shared costs like tickets or food. No payments happen here.">
                    <input id="af-cost" v-model="form.cost" type="number" min="0" step="50" class="input" :disabled="locked" />
                </FormField>
                <FormField label="Minimum experience" for="af-exp" optional :error="submit.fieldErrors.experience_required">
                    <select id="af-exp" v-model="form.experience_required" class="input" :disabled="locked">
                        <option value="">Anyone can join</option>
                        <option value="beginner">Beginner</option>
                        <option value="intermediate">Intermediate</option>
                        <option value="advanced">Advanced</option>
                    </select>
                </FormField>
            </div>
            <div>
                <p class="label">Tags</p>
                <ChipPicker v-if="!locked" v-model="form.interest_ids" :options="interests" :max="10" label="Tags" />
                <div v-else class="flex flex-wrap gap-1.5">
                    <span v-for="interest in activity?.interests" :key="interest.id" class="chip">{{ interest.name }}</span>
                </div>
                <p v-if="submit.under('interest_ids')" class="field-error">{{ submit.under('interest_ids') }}</p>
            </div>
        </section>

        <AlertBox v-if="submit.error.value" tone="error">{{ submit.error.value }}</AlertBox>
        <div class="flex justify-end gap-2">
            <slot name="secondary" />
            <button type="submit" class="btn btn-primary" :disabled="submit.busy.value">
                {{ submit.busy.value ? 'Saving…' : activity ? 'Save changes' : 'Save as draft' }}
            </button>
        </div>
    </form>
</template>
