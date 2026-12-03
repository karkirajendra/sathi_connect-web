<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import AlertBox from '../ui/AlertBox.vue';
import FormField from '../ui/FormField.vue';
import LocationSelect from '../ui/LocationSelect.vue';
import OptionSelect from '../ui/OptionSelect.vue';
import { useSubmit } from '../../composables/useForm';
import { patchData, USER } from '../../services/api';
import type { ExperienceLevel, OwnProfile } from '../../types/domain';
import { toMajor, toMinor } from '../../utils/format';

/**
 * Profile basics. `withIdentity` adds name/username (settings); onboarding
 * also sends the 18+ declaration when it has not been given yet.
 */
const props = withDefaults(defineProps<{ profile: OwnProfile; withIdentity?: boolean; submitLabel?: string }>(), {
    withIdentity: false,
    submitLabel: 'Save profile',
});
const emit = defineEmits<{ saved: [profile: OwnProfile] }>();

const timezones = ['Asia/Kathmandu', 'Asia/Kolkata', 'Asia/Dubai', 'Asia/Tokyo', 'Europe/London', 'America/New_York', 'UTC'];
const experienceOptions = [
    { value: '', label: 'Prefer not to say' },
    { value: 'beginner', label: 'Beginner' },
    { value: 'intermediate', label: 'Intermediate' },
    { value: 'advanced', label: 'Advanced' },
];
const timezoneOptions = computed(() => [
    ...(!timezones.includes(form.timezone) ? [{ value: form.timezone, label: form.timezone }] : []),
    ...timezones.map((timezone) => ({ value: timezone, label: timezone })),
]);

const form = reactive({
    first_name: '',
    middle_name: '',
    last_name: '',
    username: '',
    mobile: '',
    bio: '',
    location_id: null as number | null,
    timezone: 'Asia/Kathmandu',
    experience_level: '' as ExperienceLevel | '',
    preferred_radius_km: 10 as number,
    budget: '',
    adult_confirmation: false,
});

watch(() => props.profile, (profile) => {
    Object.assign(form, {
        first_name: profile.first_name,
        middle_name: profile.middle_name ?? '',
        last_name: profile.last_name,
        username: profile.username,
        mobile: (profile.mobile ?? '').replace(/^\+977/, ''),
        bio: profile.bio ?? '',
        location_id: profile.location?.id ?? null,
        timezone: profile.timezone ?? Intl.DateTimeFormat().resolvedOptions().timeZone ?? 'Asia/Kathmandu',
        experience_level: profile.experience_level ?? '',
        preferred_radius_km: profile.preferred_radius_km ?? 10,
        budget: toMajor(profile.budget_max_minor),
        adult_confirmation: profile.adult_confirmed,
    });
}, { immediate: true });

const submit = useSubmit();

async function save(): Promise<void> {
    const payload: Record<string, unknown> = {
        bio: form.bio.trim() || null,
        location_id: form.location_id,
        timezone: form.timezone,
        experience_level: form.experience_level || null,
        preferred_radius_km: Number(form.preferred_radius_km),
        budget_max_minor: toMinor(form.budget),
    };
    if (props.withIdentity) {
        Object.assign(payload, { username: form.username });
        if (form.mobile) payload.mobile = form.mobile;
        // Verified legal names are locked server-side; only send them while editable.
        if (!props.profile.identity_verified) {
            Object.assign(payload, {
                first_name: form.first_name,
                middle_name: form.middle_name.trim() || null,
                last_name: form.last_name,
            });
        }
    }
    if (!props.profile.adult_confirmed) payload.adult_confirmation = form.adult_confirmation;

    const saved = await submit.run(() => patchData<OwnProfile>(`${USER}/profile`, payload));
    if (saved) emit('saved', saved);
}
</script>

<template>
    <form class="space-y-5" novalidate @submit.prevent="save">
        <template v-if="withIdentity">
            <div class="grid gap-4 sm:grid-cols-3">
                <FormField label="First name" for="p-first" :error="submit.fieldErrors.first_name">
                    <input id="p-first" v-model.trim="form.first_name" class="input" maxlength="80" :disabled="profile.identity_verified" />
                </FormField>
                <FormField label="Middle name" for="p-middle" optional :error="submit.fieldErrors.middle_name">
                    <input id="p-middle" v-model="form.middle_name" class="input" maxlength="80" :disabled="profile.identity_verified" />
                </FormField>
                <FormField label="Last name" for="p-last" :error="submit.fieldErrors.last_name">
                    <input id="p-last" v-model.trim="form.last_name" class="input" maxlength="80" :disabled="profile.identity_verified" />
                </FormField>
            </div>
            <p v-if="profile.identity_verified" class="hint -mt-2">Your legal name is verified against your documents. Contact support to correct it.</p>
            <FormField label="Mobile number" for="p-mobile" :error="submit.fieldErrors.mobile" hint="Visible only to you and SathiConnect staff.">
                <input id="p-mobile" v-model.trim="form.mobile" type="tel" class="input" inputmode="tel" autocomplete="tel" maxlength="20" />
            </FormField>
            <FormField label="Username" for="p-username" :error="submit.fieldErrors.username">
                <input id="p-username" v-model.trim="form.username" class="input" maxlength="50" @input="form.username = form.username.toLowerCase().replace(/[^a-z0-9_.]/g, '')" />
            </FormField>
        </template>

        <FormField label="About you" for="p-bio" optional :error="submit.fieldErrors.bio" hint="What do you enjoy? Up to 500 characters. Visible to other members.">
            <textarea id="p-bio" v-model="form.bio" class="input min-h-24" maxlength="500" />
        </FormField>

        <div class="grid gap-4 sm:grid-cols-2">
            <FormField label="General area" for="p-location" :error="submit.fieldErrors.location_id" hint="Used for distance in suggestions. Shown to others only if you allow it.">
                <LocationSelect id="p-location" v-model="form.location_id" placeholder="Choose the area you're usually in" with-map />
            </FormField>
            <FormField label="Experience level" for="p-exp" optional :error="submit.fieldErrors.experience_level">
                <OptionSelect id="p-exp" v-model="form.experience_level" :options="experienceOptions" placeholder="Prefer not to say" aria-label="Experience level" />
            </FormField>
            <FormField label="How far will you travel?" for="p-radius" :error="submit.fieldErrors.preferred_radius_km" :hint="`${form.preferred_radius_km} km from your area`">
                <input id="p-radius" v-model.number="form.preferred_radius_km" type="range" min="1" max="50" step="1" class="w-full accent-emerald-700" />
            </FormField>
            <FormField label="Usual budget per activity (NPR)" for="p-budget" optional :error="submit.fieldErrors.budget_max_minor">
                <input id="p-budget" v-model="form.budget" type="number" min="0" step="50" inputmode="decimal" class="input" placeholder="e.g. 1500" />
            </FormField>
            <FormField label="Time zone" for="p-tz" :error="submit.fieldErrors.timezone">
                <OptionSelect id="p-tz" v-model="form.timezone" :options="timezoneOptions" aria-label="Time zone" />
            </FormField>
        </div>

        <label v-if="!profile.adult_confirmed" class="flex items-start gap-3 rounded-xl bg-amber-50 p-4 text-sm text-amber-950 ring-1 ring-amber-200">
            <input v-model="form.adult_confirmation" type="checkbox" class="checkbox mt-0.5" />
            <span>I confirm that I am <strong>18 years or older</strong>. Joining or hosting plans requires this.</span>
        </label>
        <p v-if="submit.fieldErrors.adult_confirmation" class="field-error">{{ submit.fieldErrors.adult_confirmation }}</p>

        <AlertBox v-if="submit.error.value" tone="error">{{ submit.error.value }}</AlertBox>
        <div class="flex justify-end">
            <button type="submit" class="btn btn-primary" :disabled="submit.busy.value || (!profile.adult_confirmed && !form.adult_confirmation)">
                {{ submit.busy.value ? 'Saving…' : submitLabel }}
            </button>
        </div>
    </form>
</template>
