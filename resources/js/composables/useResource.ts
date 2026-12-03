import { onMounted, ref, shallowRef, type Ref } from 'vue';
import { ApiError, errorMessage } from '../services/api';

/**
 * Loads data for a page section with loading / error / reload state.
 * `notFound` is set for 404s (the API also uses 404 to hide existence).
 */
export function useResource<T>(loader: () => Promise<T>, options: { immediate?: boolean } = {}): {
    data: Ref<T | null>;
    loading: Ref<boolean>;
    error: Ref<string | null>;
    notFound: Ref<boolean>;
    errorCode: Ref<string | null>;
    reload: () => Promise<void>;
} {
    const data = shallowRef<T | null>(null) as Ref<T | null>;
    const loading = ref(false);
    const error = ref<string | null>(null);
    const errorCode = ref<string | null>(null);
    const notFound = ref(false);

    const reload = async () => {
        loading.value = true;
        error.value = null;
        errorCode.value = null;
        notFound.value = false;
        try {
            data.value = await loader();
        } catch (caught) {
            error.value = errorMessage(caught);
            if (caught instanceof ApiError) {
                errorCode.value = caught.code;
                notFound.value = caught.status === 404;
            }
        } finally {
            loading.value = false;
        }
    };

    if (options.immediate !== false) onMounted(reload);

    return { data, loading, error, notFound, errorCode, reload };
}
