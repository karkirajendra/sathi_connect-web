<script setup lang="ts">
import { ref, watch } from 'vue';
import { RiStarFill, RiStarLine } from '@remixicon/vue';
import AlertBox from '../ui/AlertBox.vue';
import FormField from '../ui/FormField.vue';
import Modal from '../ui/Modal.vue';
import { useSubmit } from '../../composables/useForm';
import { useToast } from '../../composables/useToast';
import { api, USER } from '../../services/api';
import type { UserSummary } from '../../types/domain';

/** Review another active participant of a completed activity. */
const props = defineProps<{ open: boolean; activityId: number; people: UserSummary[] }>();
const emit = defineEmits<{ close: []; reviewed: [userId: number] }>();

const revieweeId = ref<number | null>(null);
const rating = ref(0);
const comment = ref('');
const submit = useSubmit();
const toast = useToast();

watch(() => props.open, (open) => {
    if (open) {
        revieweeId.value = props.people[0]?.id ?? null;
        rating.value = 0;
        comment.value = '';
        submit.clear();
    }
});

async function send(): Promise<void> {
    if (!revieweeId.value || !rating.value) return;
    const reviewee = revieweeId.value;
    await submit.run(() => api.post(`${USER}/activities/${props.activityId}/reviews`, {
        reviewee_user_id: reviewee,
        rating: rating.value,
        comment: comment.value.trim() || null,
    }));
    if (!submit.error.value) {
        toast.success('Thanks — your review was posted.');
        emit('reviewed', reviewee);
        emit('close');
    }
}
</script>

<template>
    <Modal :open="open" title="Leave a review" @close="emit('close')">
        <form id="review-form" class="space-y-4" @submit.prevent="send">
            <FormField label="Who are you reviewing?" for="rv-person">
                <select id="rv-person" v-model.number="revieweeId" class="input">
                    <option v-for="person in people" :key="person.id" :value="person.id">{{ person.display_name }} (@{{ person.username }})</option>
                </select>
            </FormField>
            <fieldset>
                <legend class="label">Rating</legend>
                <div class="flex gap-1">
                    <button
                        v-for="n in 5"
                        :key="n"
                        type="button"
                        class="text-amber-500 hover:scale-110"
                        :aria-label="`${n} star${n > 1 ? 's' : ''}`"
                        :aria-pressed="rating === n"
                        @click="rating = n"
                    >
                        <RiStarFill v-if="n <= rating" class="size-7" aria-hidden="true" />
                        <RiStarLine v-else class="size-7" aria-hidden="true" />
                    </button>
                </div>
            </fieldset>
            <FormField label="Comment" for="rv-comment" optional hint="Be specific and fair. Up to 500 characters." :error="submit.fieldErrors.comment">
                <textarea id="rv-comment" v-model="comment" class="input min-h-24" maxlength="500" />
            </FormField>
            <AlertBox v-if="submit.error.value" tone="error">{{ submit.error.value }}</AlertBox>
        </form>
        <template #footer>
            <button type="button" class="btn btn-secondary" @click="emit('close')">Cancel</button>
            <button type="submit" form="review-form" class="btn btn-primary" :disabled="!revieweeId || !rating || submit.busy.value">
                {{ submit.busy.value ? 'Posting…' : 'Post review' }}
            </button>
        </template>
    </Modal>
</template>
