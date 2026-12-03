<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import Modal from './Modal.vue';
import AlertBox from './AlertBox.vue';

/**
 * Confirmation for consequential actions. With `reasonLabel`, a reason is
 * collected (minimum `reasonMin` characters) and passed to `confirm`.
 * The parent performs the action and closes the dialog (or sets `error`).
 */
const props = withDefaults(defineProps<{
    open: boolean;
    title: string;
    message?: string;
    confirmLabel?: string;
    tone?: 'primary' | 'danger';
    reasonLabel?: string;
    reasonMin?: number;
    reasonMax?: number;
    busy?: boolean;
    error?: string | null;
}>(), { confirmLabel: 'Confirm', tone: 'primary', reasonMin: 3, reasonMax: 500, busy: false, error: null });

const emit = defineEmits<{ close: []; confirm: [reason: string] }>();
const reason = ref('');

watch(() => props.open, (open) => { if (open) reason.value = ''; });

const canConfirm = computed(() => !props.busy && (!props.reasonLabel || reason.value.trim().length >= props.reasonMin));
</script>

<template>
    <Modal :open="open" :title="title" @close="emit('close')">
        <p v-if="message" class="text-sm leading-6 text-stone-600">{{ message }}</p>
        <slot />
        <div v-if="reasonLabel" class="mt-4">
            <label for="confirm-reason" class="label">{{ reasonLabel }}</label>
            <textarea id="confirm-reason" v-model="reason" class="input min-h-24" :maxlength="reasonMax" />
            <p class="hint">At least {{ reasonMin }} characters.</p>
        </div>
        <AlertBox v-if="error" tone="error" class="mt-4">{{ error }}</AlertBox>
        <template #footer>
            <button type="button" class="btn btn-secondary" :disabled="busy" @click="emit('close')">Cancel</button>
            <button
                type="button"
                class="btn"
                :class="tone === 'danger' ? 'btn-danger' : 'btn-primary'"
                :disabled="!canConfirm"
                @click="emit('confirm', reason.trim())"
            >{{ busy ? 'Working…' : confirmLabel }}</button>
        </template>
    </Modal>
</template>
