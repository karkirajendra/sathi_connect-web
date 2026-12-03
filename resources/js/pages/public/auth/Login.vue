<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import AuthCard from '../../../components/ui/AuthCard.vue';
import FormField from '../../../components/ui/FormField.vue';
import PasswordInput from '../../../components/ui/PasswordInput.vue';
import { useSubmit } from '../../../composables/useForm';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { postData, USER } from '../../../services/api';
import type { AuthState } from '../../../types/domain';
import { hardVisit, queryParam, safeRedirect } from '../../../utils/navigation';

defineOptions({ layout: PublicLayout });

const form = reactive({ email: '', password: '' });
const submit = useSubmit();
const expired = queryParam('expired') === '1';
const resetDone = queryParam('reset') === '1';

async function login(): Promise<void> {
    const state = await submit.run(() => postData<AuthState>(`${USER}/auth/login`, form));
    if (!state) {
        form.password = '';
        return;
    }

    const redirect = safeRedirect();
    switch (state.next_action) {
        case 'mfa_challenge':
            hardVisit(`/mfa/challenge?redirect=${encodeURIComponent(redirect)}`);
            break;
        case 'verify_email':
            hardVisit('/email/verify');
            break;
        default:
            hardVisit(state.identity && !state.identity.adult_confirmed ? '/app/onboarding' : redirect);
    }
}
</script>

<template>
    <AuthCard title="Welcome back" subtitle="Log in to find your next plan.">
        <AlertBox v-if="expired" tone="info" class="mb-5">Your session ended. Please log in again.</AlertBox>
        <AlertBox v-if="resetDone" tone="success" class="mb-5">Password updated. Log in with your new password.</AlertBox>

        <form class="space-y-4" novalidate @submit.prevent="login">
            <FormField label="Email" for="email" :error="submit.fieldErrors.email">
                <input id="email" v-model.trim="form.email" type="email" class="input" :class="{ 'input-error': submit.fieldErrors.email }" autocomplete="email" required />
            </FormField>
            <FormField label="Password" for="password" :error="submit.fieldErrors.password">
                <PasswordInput id="password" v-model="form.password" :invalid="!!submit.fieldErrors.password" />
            </FormField>
            <div class="flex justify-end">
                <Link href="/forgot-password" class="link text-sm">Forgot password?</Link>
            </div>
            <AlertBox v-if="submit.error.value && !submit.fieldErrors.email" tone="error">{{ submit.error.value }}</AlertBox>
            <button type="submit" class="btn btn-primary w-full py-3" :disabled="submit.busy.value || !form.email || !form.password">
                {{ submit.busy.value ? 'Logging in…' : 'Log in' }}
            </button>
        </form>

        <template #footer>
            New to SathiConnect? <Link href="/register" class="link">Create an account</Link>
        </template>
    </AuthCard>
</template>
