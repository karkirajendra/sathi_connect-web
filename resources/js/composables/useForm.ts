import { reactive, ref } from 'vue';
import { ApiError, errorMessage } from '../services/api';

/**
 * Small submit helper for API-backed forms: busy flag, top-level error and
 * per-field validation errors (Laravel 422 `errors`).
 */
export function useSubmit() {
    const busy = ref(false);
    const error = ref<string | null>(null);
    const fieldErrors = reactive<Record<string, string>>({});

    const clear = () => {
        error.value = null;
        for (const key of Object.keys(fieldErrors)) delete fieldErrors[key];
    };

    async function run<T>(action: () => Promise<T>): Promise<T | undefined> {
        if (busy.value) return undefined;
        busy.value = true;
        clear();
        try {
            return await action();
        } catch (caught) {
            if (caught instanceof ApiError) {
                for (const [field, messages] of Object.entries(caught.errors)) fieldErrors[field] = messages[0];
                error.value = Object.keys(caught.errors).length ? (caught.code === 'VALIDATION_ERROR' ? 'Please fix the highlighted fields.' : caught.message) : caught.message;
            } else {
                error.value = errorMessage(caught);
            }

            return undefined;
        } finally {
            busy.value = false;
        }
    }

    /** Field errors for array inputs come back as `stops.0.location_id`; find the first under a prefix. */
    const under = (prefix: string): string | undefined => Object.entries(fieldErrors).find(([key]) => key === prefix || key.startsWith(`${prefix}.`))?.[1];

    return { busy, error, fieldErrors, run, clear, under };
}
