<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import AuthCard from '../../../components/ui/AuthCard.vue';
import FormField from '../../../components/ui/FormField.vue';
import { useSubmit } from '../../../composables/useForm';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { api, USER } from '../../../services/api';

defineOptions({ layout: PublicLayout });

const email = ref('');
const sent = ref(false);
const submit = useSubmit();

async function send(): Promise<void> {
    await submit.run(() => api.post(`${USER}/auth/forgot-password`, { email: email.value }));
    // The API answers the same way whether or not the address exists.
    sent.value = !submit.error.value;
}
</script>

<template>
    <AuthCard title="Reset your password" subtitle="Enter your account email and we'll send a reset link.">
        <AlertBox v-if="sent" tone="success">
            If an account exists for <strong>{{ email }}</strong>, a reset link is on its way. The link expires in 60 minutes.
        </AlertBox>
        <form v-else class="space-y-4" novalidate @submit.prevent="send">
            <FormField label="Email" for="forgot-email" :error="submit.fieldErrors.email">
                <input id="forgot-email" v-model.trim="email" type="email" class="input" autocomplete="email" required />
            </FormField>
            <AlertBox v-if="submit.error.value && !submit.fieldErrors.email" tone="error">{{ submit.error.value }}</AlertBox>
            <button type="submit" class="btn btn-primary w-full py-3" :disabled="submit.busy.value || !email">
                {{ submit.busy.value ? 'Sending…' : 'Send reset link' }}
            </button>
        </form>
        <template #footer>
            <Link href="/login" class="link">Back to log in</Link>
        </template>
    </AuthCard>
</template>
