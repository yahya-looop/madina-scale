import { ref } from 'vue';

export type InventoryToastKind = 'success' | 'error' | 'warning' | 'info';
export interface InventoryToast {
    id: number;
    kind: InventoryToastKind;
    title: string;
    message: string;
}

export const inventoryToasts = ref<InventoryToast[]>([]);
let sequence = 0;
const timers = new Map<number, ReturnType<typeof setTimeout>>();

export function notifyInventory(
    kind: InventoryToastKind,
    message: unknown,
    actionTitle?: string,
): void {
    const cleanMessage = String(message ?? '').trim();
    if (!cleanMessage) return;

    const id = ++sequence;
    const fallbackTitle =
        kind === 'success' ? 'Action completed'
            : kind === 'error' ? 'Action failed'
                : kind === 'warning' ? 'Attention required'
                    : 'Inventory update';
    const toast: InventoryToast = {
        id,
        kind,
        title: actionTitle?.trim() || fallbackTitle,
        message: cleanMessage,
    };

    // Keep the stack concise and prevent stale timers for evicted notifications.
    const evicted = inventoryToasts.value.slice(0, Math.max(0, inventoryToasts.value.length - 2));
    evicted.forEach((item) => {
        const timer = timers.get(item.id);
        if (timer) clearTimeout(timer);
        timers.delete(item.id);
    });
    inventoryToasts.value = [...inventoryToasts.value.slice(-2), toast];

    const timer = setTimeout(() => dismissInventoryToast(id), 5200);
    timers.set(id, timer);
}

export function dismissInventoryToast(id: number): void {
    const timer = timers.get(id);
    if (timer) clearTimeout(timer);
    timers.delete(id);
    inventoryToasts.value = inventoryToasts.value.filter((toast) => toast.id !== id);
}
