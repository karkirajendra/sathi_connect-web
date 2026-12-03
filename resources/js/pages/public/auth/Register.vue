<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import AuthCard from '../../../components/ui/AuthCard.vue';
import FormField from '../../../components/ui/FormField.vue';
import PasswordInput from '../../../components/ui/PasswordInput.vue';
import { useSubmit } from '../../../composables/useForm';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { postData, USER } from '../../../services/api';
import type { AuthState, SharedProps } from '../../../types/domain';
import { hardVisit } from '../../../utils/navigation';

defineOptions({ layout: PublicLayout });

const form = reactive({
    first_name: '',
    middle_name: '',
    last_name: '',
    username: '',
    email: '',
    mobile: '',
    password: '',
    password_confirmation: '',
    adult_confirmation: false,
    accept_terms: false,
});
const submit = useSubmit();
const registrationClosed = usePage<SharedProps>().props.site?.registration_open === false;

function normaliseUsername(): void {
    form.username = form.username.toLowerCase().replace(/[^a-z0-9_.]/g, '');
}

async function register(): Promise<void> {
    const { accept_terms: _terms, ...payload } = form;
    const state = await submit.run(() => postData<AuthState>(`${USER}/auth/register`, {
        ...payload,
        middle_name: payload.middle_name.trim() || null,
    }));
    if (state) hardVisit('/email/verify?registered=1');
}
</script>

<template>
    <AuthCard title="Create your account" subtitle="Free, adults only, and private by default.">
        <AlertBox v-if="registrationClosed" tone="info">New sign-ups are paused right now. Please check back later.</AlertBox>
        <form v-else class="space-y-4" novalidate @submit.prevent="register">
            <div class="grid gap-4 sm:grid-cols-2">
                <FormField label="First name" for="first_name" :error="submit.fieldErrors.first_name">
                    <input id="first_name" v-model.trim="form.first_name" class="input" autocomplete="given-name" maxlength="80" required />
                </FormField>
                <FormField label="Last name" for="last_name" :error="submit.fieldErrors.last_name">
                    <input id="last_name" v-model.trim="form.last_name" class="input" autocomplete="family-name" maxlength="80" required />
                </FormField>
            </div>
            <FormField label="Middle name" for="middle_name" optional :error="submit.fieldErrors.middle_name">
                <input id="middle_name" v-model="form.middle_name" class="input" autocomplete="additional-name" maxlength="80" />
            </FormField>
            <FormField label="Username" for="username" :error="submit.fieldErrors.username" hint="3–50 characters: lowercase letters, numbers, dots and underscores.">
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-sm text-stone-400">@</span>
                    <input id="username" v-model="form.username" class="input pl-8" autocomplete="username" maxlength="50" required @input="normaliseUsername" />
                </div>
            </FormField>
            <FormField label="Email" for="reg-email" :error="submit.fieldErrors.email" hint="We'll send a verification link.">
                <input id="reg-email" v-model.trim="form.email" type="email" class="input" autocomplete="email" maxlength="254" required />
            </FormField>
            <FormField label="Mobile number" for="reg-mobile" :error="submit.fieldErrors.mobile" hint="Nepali mobile, e.g. 98XXXXXXXX. Only staff see it.">
                <input id="reg-mobile" v-model.trim="form.mobile" type="tel" class="input" autocomplete="tel" inputmode="tel" maxlength="20" required />
            </FormField>
            <FormField label="Password" for="reg-password" :error="submit.fieldErrors.password" hint="At least 12 characters. A passphrase works well.">
                <PasswordInput id="reg-password" v-model="form.password" autocomplete="new-password" :invalid="!!submit.fieldErrors.password" />
            </FormField>
            <FormField label="Confirm password" for="reg-password-confirm">
                <PasswordInput id="reg-password-confirm" v-model="form.password_confirmation" autocomplete="new-password" />
            </FormField>

            <div class="space-y-3 rounded-xl bg-stone-50 p-4">
                <label class="flex items-start gap-3 text-sm text-stone-700">
                    <input v-model="form.adult_confirmation" type="checkbox" class="checkbox mt-0.5" />
                    <span>I confirm that I am <strong>18 years or older</strong>.</span>
                </label>
                <p v-if="submit.fieldErrors.adult_confirmation" class="field-error">{{ submit.fieldErrors.adult_confirmation }}</p>
                <label class="flex items-start gap-3 text-sm text-stone-700">
                    <input v-model="form.accept_terms" type="checkbox" class="checkbox mt-0.5" />
                    <span>I agree to the <Link href="/terms" class="link">terms</Link> and have read the <Link href="/privacy" class="link">privacy notice</Link> and <Link href="/safety" class="link">safety guide</Link>.</span>
                </label>
            </div>

            <AlertBox v-if="submit.error.value" tone="error">{{ submit.error.value }}</AlertBox>
            <button type="submit" class="btn btn-primary w-full py-3" :disabled="submit.busy.value || !form.adult_confirmation || !form.accept_terms">
                {{ submit.busy.value ? 'Creating account…' : 'Create account' }}
            </button>
        </form>

        <template #footer>
            Already have an account? <Link href="/login" class="link">Log in</Link>
        </template>
    </AuthCard>
</template>
