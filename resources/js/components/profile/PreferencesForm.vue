<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import AlertBox from '../ui/AlertBox.vue';
import ChipPicker from '../ui/ChipPicker.vue';
import { useCatalog } from '../../composables/useCatalog';
import { useSubmit } from '../../composables/useForm';
import { putData, USER } from '../../services/api';
import type { OwnProfile } from '../../types/domain';

/** Interests (≤ 20) and preferred activity types (≤ 10). Saves both sets. */
const props = withDefaults(defineProps<{ profile: OwnProfile; submitLabel?: string }>(), { submitLabel: 'Save preferences' });
const emit = defineEmits<{ saved: [profile: OwnProfile] }>();

const { interests, categories, load } = useCatalog();
const loadError = ref<string | null>(null);
onMounted(() => load('interests', 'categories').catch(() => { loadError.value = 'Could not load the catalog. Refresh to try again.'; }));

const interestIds = ref<number[]>([]);
const categoryIds = ref<number[]>([]);
watch(() => props.profile, (profile) => {
    interestIds.value = profile.interests.map((i) => i.id);
    categoryIds.value = profile.categories.map((c) => c.id);
}, { immediate: true });

const categoryOptions = computed(() => categories.value.map((c) => ({ id: c.id, name: c.name })));
const submit = useSubmit();

async function save(): Promise<void> {
    const saved = await submit.run(async () => {
        await putData<OwnProfile>(`${USER}/profile/interests`, { interest_ids: interestIds.value });

        return putData<OwnProfile>(`${USER}/profile/categories`, { category_ids: categoryIds.value });
    });
    if (saved) emit('saved', saved);
}
</script>

<template>
    <form class="space-y-6" @submit.prevent="save">
        <AlertBox v-if="loadError" tone="error">{{ loadError }}</AlertBox>
        <div>
            <h3 class="section-title">Interests</h3>
            <p class="muted mb-3">Shared interests are the strongest signal in your suggestions.</p>
            <ChipPicker v-model="interestIds" :options="interests" :max="20" label="Interests" />
            <p v-if="submit.under('interest_ids')" class="field-error">{{ submit.under('interest_ids') }}</p>
        </div>
        <div>
            <h3 class="section-title">Activity types you enjoy</h3>
            <p class="muted mb-3">Used to find people with similar plans.</p>
            <ChipPicker v-model="categoryIds" :options="categoryOptions" :max="10" label="Activity types" />
            <p v-if="submit.under('category_ids')" class="field-error">{{ submit.under('category_ids') }}</p>
        </div>
        <AlertBox v-if="submit.error.value" tone="error">{{ submit.error.value }}</AlertBox>
        <div class="flex justify-end">
            <button type="submit" class="btn btn-primary" :disabled="submit.busy.value">{{ submit.busy.value ? 'Saving…' : submitLabel }}</button>
        </div>
    </form>
</template>
