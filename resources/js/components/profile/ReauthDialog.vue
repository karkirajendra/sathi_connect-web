<script setup lang="ts">
import { ref, watch } from 'vue';
import AlertBox from '../ui/AlertBox.vue';
import FormField from '../ui/FormField.vue';
import Modal from '../ui/Modal.vue';
import PasswordInput from '../ui/PasswordInput.vue';
import { useSubmit } from '../../composables/useForm';
import { api, USER } from '../../services/api';

/**
 * Step-up confirmation before sensitive changes: the account password and,
 * if two-step verification is on, a current code. The server remembers the
 * confirmation for a short window (15 minutes).
 */
const props = withDefaults(defineProps<{ open: boolean; mfaEnabled: boolean; action?: string }>(), { action: 'continue' });
const emit = defineEmits<{ close: []; confirmed: [] }>();

const password = ref('');
const code = ref('');
const submit = useSubmit();

watch(() => props.open, (open) => {
    if (open) {
        password.value = '';
        code.value = '';
        submit.clear();
    }
});

async function confirm(): Promise<void> {
    await submit.run(async () => {
        await api.post(`${USER}/auth/confirm-password`, { password: password.value });
        if (props.mfaEnabled) await api.post(`${USER}/auth/confirm-mfa`, { code: code.value.replace(/\D/g, '') });
    });
    if (!submit.error.value) emit('confirmed');
}
</script>

<template>
    <Modal :open="open" title="Confirm it's you" @close="emit('close')">
        <form id="reauth-form" class="space-y-4" @submit.prevent="confirm">
            <p class="text-sm text-stone-600">For your security, confirm your identity to {{ action }}.</p>
            <FormField label="Password" for="reauth-password" :error="submit.fieldErrors.password">
                <PasswordInput id="reauth-password" v-model="password" />
            </FormField>
            <FormField v-if="mfaEnabled" label="Authentication code" for="reauth-code" :error="submit.fieldErrors.code">
                <input id="reauth-code" v-model="code" class="input tracking-widest" inputmode="numeric" autocomplete="one-time-code" maxlength="6" />
            </FormField>
            <AlertBox v-if="submit.error.value" tone="error">{{ submit.error.value }}</AlertBox>
        </form>
        <template #footer>
            <button type="button" class="btn btn-secondary" @click="emit('close')">Cancel</button>
            <button type="submit" form="reauth-form" class="btn btn-primary" :disabled="submit.busy.value || !password || (mfaEnabled && code.length < 6)">
                {{ submit.busy.value ? 'Checking…' : 'Confirm' }}
            </button>
        </template>
    </Modal>
</template>
