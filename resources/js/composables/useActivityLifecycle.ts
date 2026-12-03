import { ref } from 'vue';
import { errorMessage, postData, USER } from '../services/api';
import type { Activity } from '../types/domain';
import { useToast } from './useToast';

/** Host lifecycle actions shared by activity and ride management pages. */
export function useActivityLifecycle(onChange: (activity: Activity) => void) {
    const busy = ref(false);
    const error = ref<string | null>(null);
    const toast = useToast();

    async function act(path: string, body: Record<string, unknown> | undefined, success: string): Promise<boolean> {
        busy.value = true;
        error.value = null;
        try {
            onChange(await postData<Activity>(path, body));
            toast.success(success);

            return true;
        } catch (caught) {
            error.value = errorMessage(caught);

            return false;
        } finally {
            busy.value = false;
        }
    }

    return {
        busy,
        error,
        publish: (id: number) => act(`${USER}/activities/${id}/publish`, undefined, 'Published. People can now find and request to join.'),
        cancel: (id: number, reason: string) => act(`${USER}/activities/${id}/cancel`, { reason }, 'Cancelled. Members and pending requesters were notified.'),
        complete: (id: number) => act(`${USER}/activities/${id}/complete`, undefined, 'Marked as completed. Members can now leave reviews.'),
    };
}
