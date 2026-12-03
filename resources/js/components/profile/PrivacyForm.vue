<script setup lang="ts">
import { reactive, watch } from 'vue';
import AlertBox from '../ui/AlertBox.vue';
import { useSubmit } from '../../composables/useForm';
import { patchData, USER } from '../../services/api';
import type { OwnProfile } from '../../types/domain';

const props = withDefaults(defineProps<{ profile: OwnProfile; submitLabel?: string }>(), { submitLabel: 'Save privacy settings' });
const emit = defineEmits<{ saved: [profile: OwnProfile] }>();

const form = reactive({ discovery_enabled: false, show_area: false });
watch(() => props.profile, (profile) => Object.assign(form, profile.privacy), { immediate: true });

const submit = useSubmit();

async function save(): Promise<void> {
    const saved = await submit.run(() => patchData<OwnProfile>(`${USER}/profile/privacy`, form));
    if (saved) emit('saved', saved);
}
</script>

<template>
    <form class="space-y-4" @submit.prevent="save">
        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-stone-200 p-4 hover:bg-stone-50">
            <input v-model="form.discovery_enabled" type="checkbox" class="checkbox mt-1" />
            <span>
                <span class="block text-sm font-semibold text-stone-900">Let people find me in Find Sathi</span>
                <span class="mt-0.5 block text-sm text-stone-500">Others can see your public profile and send a connection request. You can still join activities with this off.</span>
            </span>
        </label>
        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-stone-200 p-4 hover:bg-stone-50">
            <input v-model="form.show_area" type="checkbox" class="checkbox mt-1" />
            <span>
                <span class="block text-sm font-semibold text-stone-900">Show my general area</span>
                <span class="mt-0.5 block text-sm text-stone-500">Shows the area name (for example "Thamel, Kathmandu") on your profile. Never an exact location.</span>
            </span>
        </label>
        <AlertBox v-if="submit.error.value" tone="error">{{ submit.error.value }}</AlertBox>
        <div class="flex justify-end">
            <button type="submit" class="btn btn-primary" :disabled="submit.busy.value">{{ submit.busy.value ? 'Saving…' : submitLabel }}</button>
        </div>
    </form>
</template>
