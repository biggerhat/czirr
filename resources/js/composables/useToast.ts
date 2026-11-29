import { reactive } from 'vue';

export type Toast = {
    id: number;
    message: string;
    tone: 'success' | 'error' | 'info';
};

export const toasts = reactive<Toast[]>([]);
let nextId = 1;

function push(message: string, tone: Toast['tone'], ms: number) {
    const id = nextId++;
    toasts.push({ id, message, tone });
    // Keep the stack short: a burst of identical failures shouldn't bury the screen.
    while (toasts.length > 3) toasts.shift();
    setTimeout(() => dismissToast(id), ms);
}

export function dismissToast(id: number) {
    const i = toasts.findIndex((t) => t.id === id);
    if (i !== -1) toasts.splice(i, 1);
}

/** Small, non-blocking feedback: `toast.success('Saved')`, `toast.error('Could not save')`. */
export const toast = {
    success: (m: string) => push(m, 'success', 3500),
    info: (m: string) => push(m, 'info', 4000),
    error: (m: string) => push(m, 'error', 6000),
};

export function useToast() {
    return toast;
}
