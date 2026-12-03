import { reactive } from 'vue';

export interface Toast { id: number; message: string; tone: 'success' | 'error' | 'info' }

const toasts = reactive<Toast[]>([]);
let nextId = 1;

function push(message: string, tone: Toast['tone'] = 'info', timeout = 4500): void {
    const id = nextId++;
    toasts.push({ id, message, tone });
    window.setTimeout(() => dismiss(id), timeout);
}

function dismiss(id: number): void {
    const index = toasts.findIndex((toast) => toast.id === id);
    if (index !== -1) toasts.splice(index, 1);
}

export function useToast() {
    return {
        toasts,
        dismiss,
        success: (message: string) => push(message, 'success'),
        error: (message: string) => push(message, 'error', 7000),
        info: (message: string) => push(message, 'info'),
    };
}
