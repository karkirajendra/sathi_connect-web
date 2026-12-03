<script setup lang="ts">
import { ref, watch } from 'vue';
import { api, USER } from '../../services/api';
import { useSubmit } from '../../composables/useForm';
import { useToast } from '../../composables/useToast';
import type { ReportReason } from '../../types/domain';
import AlertBox from '../ui/AlertBox.vue';
import FormField from '../ui/FormField.vue';
import Modal from '../ui/Modal.vue';

/** Report exactly one target (person, activity or received message). */
const props = defineProps<{
    open: boolean;
    target: { type: 'user' | 'activity' | 'message'; id: number; label: string } | null;
}>();
const emit = defineEmits<{ close: []; reported: [] }>();

const reasons: { value: ReportReason; label: string }[] = [
    { value: 'harassment', label: 'Harassment or bullying' },
    { value: 'safety_concern', label: 'Safety concern' },
    { value: 'misleading_activity', label: 'Misleading activity or ride' },
    { value: 'inappropriate_content', label: 'Inappropriate content' },
    { value: 'impersonation', label: 'Impersonation' },
    { value: 'spam', label: 'Spam or scam' },
    { value: 'other', label: 'Something else' },
];

const reason = ref<ReportReason | ''>('');
const details = ref('');
const form = useSubmit();
const toast = useToast();

watch(() => props.open, (open) => {
    if (open) {
        reason.value = '';
        details.value = '';
        form.clear();
    }
});

async function submit(): Promise<void> {
    if (!props.target || !reason.value) return;
    const key = { user: 'reported_user_id', activity: 'activity_id', message: 'message_id' }[props.target.type];
    const done = await form.run(() => api.post(`${USER}/reports`, {
        [key]: props.target!.id,
        reason_code: reason.value,
        details: details.value.trim() || null,
    }));
    if (done !== undefined) {
        toast.success('Report sent. Our moderators will review it.');
        emit('reported');
        emit('close');
    }
}
</script>

<template>
    <Modal :open="open" :title="`Report ${target?.label ?? ''}`" @close="emit('close')">
        <form id="report-form" class="space-y-4" @submit.prevent="submit">
            <p class="text-sm text-stone-600">Reports are private. The person you report is not told who reported them.</p>
            <FormField label="Reason" for="report-reason" :error="form.fieldErrors.reason_code">
                <select id="report-reason" v-model="reason" class="input" required>
                    <option value="" disabled>Choose a reason</option>
                    <option v-for="item in reasons" :key="item.value" :value="item.value">{{ item.label }}</option>
                </select>
            </FormField>
            <FormField label="Details" for="report-details" optional :error="form.fieldErrors.details" hint="What happened? Up to 1000 characters.">
                <textarea id="report-details" v-model="details" class="input min-h-28" maxlength="1000" />
            </FormField>
            <AlertBox v-if="form.error.value" tone="error">{{ form.error.value }}</AlertBox>
            <AlertBox tone="warning">If someone is in immediate danger, contact Nepal Police on 100 first.</AlertBox>
        </form>
        <template #footer>
            <button type="button" class="btn btn-secondary" @click="emit('close')">Cancel</button>
            <button type="submit" form="report-form" class="btn btn-danger" :disabled="!reason || form.busy.value">
                {{ form.busy.value ? 'Sending…' : 'Send report' }}
            </button>
        </template>
    </Modal>
</template>
