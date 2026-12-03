<script setup lang="ts">
import { ref } from 'vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import AuthCard from '../../../components/ui/AuthCard.vue';
import FormField from '../../../components/ui/FormField.vue';
import { useSubmit } from '../../../composables/useForm';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { api, postData, USER } from '../../../services/api';
import type { AuthState } from '../../../types/domain';
import { hardVisit, safeRedirect } from '../../../utils/navigation';

defineOptions({ layout: PublicLayout });

const useRecovery = ref(false);
const code = ref('');
const submit = useSubmit();

async function verify(): Promise<void> {
    const body = useRecovery.value ? { recovery_code: code.value.trim() } : { code: code.value.replace(/\D/g, '') };
    const state = await submit.run(() => postData<AuthState>(`${USER}/auth/mfa/challenge`, body));
    if (!state) {
        code.value = '';
        // The pending sign-in expired or ran out of attempts: start again.
        if (submit.error.value && /expired|start again|sign in again/i.test(submit.error.value)) {
            window.setTimeout(() => hardVisit('/login'), 1500);
        }
        return;
    }
    if (state.next_action === 'verify_email') return hardVisit('/email/verify');
    hardVisit(state.identity && !state.identity.adult_confirmed ? '/app/onboarding' : safeRedirect());
}

async function cancel(): Promise<void> {
    await api.post(`${USER}/auth/mfa/cancel`).catch(() => undefined);
    hardVisit('/login');
}

function toggleMode(): void {
    useRecovery.value = !useRecovery.value;
    code.value = '';
    submit.clear();
}
</script>

<template>
    <AuthCard title="Two-step verification" :subtitle="useRecovery ? 'Enter one of your saved recovery codes.' : 'Enter the 6-digit code from your authenticator app.'">
        <form class="space-y-4" novalidate @submit.prevent="verify">
            <FormField v-if="!useRecovery" label="Authentication code" for="mfa-code" :error="submit.fieldErrors.code">
                <input
                    id="mfa-code"
                    v-model="code"
                    class="input text-center text-2xl tracking-[0.5em]"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="6"
                    pattern="[0-9]{6}"
                    required
                />
            </FormField>
            <FormField v-else label="Recovery code" for="mfa-recovery" :error="submit.fieldErrors.recovery_code" hint="Each recovery code works once.">
                <input id="mfa-recovery" v-model="code" class="input font-mono" autocomplete="off" required />
            </FormField>
            <AlertBox v-if="submit.error.value" tone="error">{{ submit.error.value }}</AlertBox>
            <button type="submit" class="btn btn-primary w-full py-3" :disabled="submit.busy.value || (!useRecovery && code.length !== 6) || !code">
                {{ submit.busy.value ? 'Verifying…' : 'Verify' }}
            </button>
        </form>
        <div class="mt-5 flex items-center justify-between text-sm">
            <button type="button" class="link" @click="toggleMode">{{ useRecovery ? 'Use authenticator code' : 'Use a recovery code' }}</button>
            <button type="button" class="text-stone-500 hover:text-stone-800" @click="cancel">Cancel sign-in</button>
        </div>
    </AuthCard>
</template>
