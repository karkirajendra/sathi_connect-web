<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { reactive } from 'vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import AuthCard from '../../../components/ui/AuthCard.vue';
import FormField from '../../../components/ui/FormField.vue';
import PasswordInput from '../../../components/ui/PasswordInput.vue';
import { useSubmit } from '../../../composables/useForm';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { api, USER } from '../../../services/api';
import { hardVisit } from '../../../utils/navigation';

defineOptions({ layout: PublicLayout });

const props = defineProps<{ token: string; email: string }>();
const form = reactive({ email: props.email, password: '', password_confirmation: '' });
const submit = useSubmit();

async function reset(): Promise<void> {
    await submit.run(() => api.post(`${USER}/auth/reset-password`, { ...form, token: props.token }));
    if (!submit.error.value) hardVisit('/login?reset=1');
}
</script>

<template>
    <AuthCard title="Choose a new password" subtitle="Resetting signs you out of every other device.">
        <form class="space-y-4" novalidate @submit.prevent="reset">
            <FormField label="Email" for="reset-email" :error="submit.fieldErrors.email">
                <input id="reset-email" v-model.trim="form.email" type="email" class="input" autocomplete="email" required />
            </FormField>
            <FormField label="New password" for="reset-password" :error="submit.fieldErrors.password" hint="At least 12 characters.">
                <PasswordInput id="reset-password" v-model="form.password" autocomplete="new-password" />
            </FormField>
            <FormField label="Confirm new password" for="reset-password-confirm">
                <PasswordInput id="reset-password-confirm" v-model="form.password_confirmation" autocomplete="new-password" />
            </FormField>
            <AlertBox v-if="submit.error.value" tone="error">
                {{ submit.error.value }}
                <Link v-if="!submit.fieldErrors.password" href="/forgot-password" class="link ml-1">Request a new link</Link>
            </AlertBox>
            <button type="submit" class="btn btn-primary w-full py-3" :disabled="submit.busy.value">
                {{ submit.busy.value ? 'Saving…' : 'Set new password' }}
            </button>
        </form>
    </AuthCard>
</template>
