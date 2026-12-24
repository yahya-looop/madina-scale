import { onBeforeUnmount, ref } from 'vue';

export type ProductToastKind = 'success' | 'error' | 'warning' | 'info';

export interface ProductToast {
    id: number;
    kind: ProductToastKind;
    title: string;
    message: string;
}

export function useProductToasts() {
    const toasts = ref<ProductToast[]>([]);
    let sequence = 0;
    const timers = new Map<number, ReturnType<typeof setTimeout>>();

    function dismissToast(id: number): void {
        const timer = timers.get(id);
        if (timer) clearTimeout(timer);
        timers.delete(id);
        toasts.value = toasts.value.filter((item) => item.id !== id);
    }

    function notify(kind: ProductToastKind, message: string, title?: string): void {
        const cleanMessage = String(message ?? '').trim();
        if (!cleanMessage) return;

        const id = ++sequence;
        const fallbackTitle: Record<ProductToastKind, string> = {
            success: 'Successful',
            error: 'Something went wrong',
            warning: 'Attention',
            info: 'Information',
        };

        toasts.value = [
            ...toasts.value,
            { id, kind, title: title || fallbackTitle[kind], message: cleanMessage },
        ];

        while (toasts.value.length > 4) {
            dismissToast(toasts.value[0].id);
        }

        timers.set(id, setTimeout(() => dismissToast(id), 5200));
    }

    onBeforeUnmount(() => {
        timers.forEach((timer) => clearTimeout(timer));
        timers.clear();
    });

    return { toasts, notify, dismissToast };
}
