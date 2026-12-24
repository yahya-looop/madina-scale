<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import { useAuthorization } from '@/composables/useAuthorization';

interface Props {
    userName?: string;
    userEmail?: string;
}
interface OrderItem {
    id: number;
    product_name: string;
    variant_name?: string;
    sku?: string;
    quantity: string;
    unit_price: string;
    line_total?: string;
    returnable_quantity: number;
}
type ReturnDisposition = 'restock' | 'damaged' | 'quarantine' | 'rejected';
interface Order {
    id: number;
    order_number: string;
    customer_name: string;
    customer_id?: number | null;
    location_id: number;
    subtotal?: string;
    discount_total?: string;
    tax_total?: string;
    grand_total?: string;
    items: OrderItem[];
}
interface CashAccount {
    id: number;
    code: string;
    name: string;
}
interface ReturnRecord {
    id: number;
    return_number: string;
    return_date: string;
    refund_amount: string;
    refund_method: string;
    status: string;
    items?: { disposition: ReturnDisposition; quantity: string }[];
    order?: { order_number: string; customer_name: string };
    journal_entry?: { entry_number: string; status: string };
}
interface SalesReturnToast {
    id: number;
    kind: 'success' | 'error' | 'warning' | 'info';
    title: string;
    message: string;
}
interface RefundPreviewLine {
    id: number;
    name: string;
    quantity: number;
    unitPrice: number;
    baseAmount: number;
    discount: number;
    tax: number;
    refund: number;
}

const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
});
const { can } = useAuthorization();
const orders = ref<Order[]>([]);
const cashAccounts = ref<CashAccount[]>([]);
const records = ref<ReturnRecord[]>([]);
const recordsTotal = ref(0);
const recordsPage = ref(1);
const loading = ref(false);
const loadingMore = ref(false);
const saving = ref(false);
const error = ref('');
const success = ref('');
const returnModalOpen = ref(false);
const confirmReturnOpen = ref(false);
const returnModalDialog = ref<HTMLElement | null>(null);
const confirmationDialog = ref<HTMLElement | null>(null);
const returnTrigger = ref<HTMLButtonElement | null>(null);
let previousBodyOverflow = '';
let bodyScrollLocked = false;
const loadFailed = ref(false);
const searchQuery = ref('');
const statusFilter = ref('all');
const methodFilter = ref('all');
const currentPage = ref(1);
const pageSize = ref(10);
const idempotencyKey = ref('');

const returnToasts = ref<SalesReturnToast[]>([]);
let returnToastSequence = 0;
const returnToastTimers = new Map<number, ReturnType<typeof setTimeout>>();

function localDateString(): string {
    const now = new Date();
    return new Date(now.getTime() - now.getTimezoneOffset() * 60_000).toISOString().slice(0, 10);
}
const todayDate = localDateString();
const form = reactive({
    sales_order_id: '',
    return_date: localDateString(),
    refund_method: 'cash',
    cash_account_id: '',
    reason: '',
    quantities: {} as Record<number, string>,
    dispositions: {} as Record<number, ReturnDisposition>,
    dispositionNotes: {} as Record<number, string>,
});

const eligibleOrders = computed(() =>
    orders.value.filter((order) => order.items?.some((item) => Number(item.returnable_quantity) > 0)),
);
const selectedOrder = computed(() =>
    eligibleOrders.value.find((order) => String(order.id) === form.sales_order_id),
);
const selectedItems = computed(() => selectedOrder.value?.items ?? []);
const selectedQuantity = computed(() =>
    selectedItems.value.reduce((sum, item) => sum + Number(form.quantities[item.id] || 0), 0),
);
const selectedLineCount = computed(() =>
    selectedItems.value.filter((item) => Number(form.quantities[item.id] || 0) > 0).length,
);
const selectedOrderHasCustomer = computed(() => Boolean(selectedOrder.value?.customer_id));
const selectedCashAccount = computed(() =>
    cashAccounts.value.find((account) => String(account.id) === form.cash_account_id),
);

/**
 * BCMath-compatible decimal helpers. Laravel's return service truncates
 * intermediate values to the requested scale, so the preview follows the
 * same order of operations instead of using rounded floating-point math.
 */
function decimalParts(value: string | number): { integer: bigint; scale: number } {
    const text = String(value ?? '0').trim();
    const negative = text.startsWith('-');
    const unsigned = text.replace(/^[+-]/, '');
    const [whole = '0', fraction = ''] = unsigned.split('.');
    const digits = `${whole || '0'}${fraction}`.replace(/^0+(?=\d)/, '') || '0';
    return {
        integer: BigInt(`${negative ? '-' : ''}${digits}`),
        scale: fraction.length,
    };
}
function power10(scale: number): bigint {
    return 10n ** BigInt(Math.max(0, scale));
}
function divideToScale(a: string | number, b: string | number, scale: number): string {
    const left = decimalParts(a);
    const right = decimalParts(b);
    if (right.integer === 0n) return '0';
    const numerator = left.integer * power10(right.scale + scale);
    const denominator = right.integer * power10(left.scale);
    return formatScaled(numerator / denominator, scale);
}
function multiplyToScale(a: string | number, b: string | number, scale: number): string {
    const left = decimalParts(a);
    const right = decimalParts(b);
    const numerator = left.integer * right.integer;
    const denominator = power10(left.scale + right.scale - scale);
    return formatScaled(denominator > 0n ? numerator / denominator : numerator * power10(scale - left.scale - right.scale), scale);
}
function formatScaled(value: bigint, scale: number): string {
    const negative = value < 0n;
    const digits = (negative ? -value : value).toString().padStart(scale + 1, '0');
    if (scale === 0) return `${negative ? '-' : ''}${digits}`;
    return `${negative ? '-' : ''}${digits.slice(0, -scale)}.${digits.slice(-scale)}`;
}
function addMoney(a: string, b: string): string {
    const left = decimalParts(a);
    const right = decimalParts(b);
    const scale = Math.max(left.scale, right.scale, 2);
    const leftScaled = left.integer * power10(scale - left.scale);
    const rightScaled = right.integer * power10(scale - right.scale);
    return formatScaled(leftScaled + rightScaled, scale);
}
function subtractMoney(a: string, b: string): string {
    const left = decimalParts(a);
    const right = decimalParts(b);
    const scale = Math.max(left.scale, right.scale, 2);
    return formatScaled(
        left.integer * power10(scale - left.scale) - right.integer * power10(scale - right.scale),
        scale,
    );
}
function moneyNumber(value: string | number): number {
    return Number(value || 0);
}
const refundPreviewLines = computed<RefundPreviewLine[]>(() => {
    const order = selectedOrder.value;
    if (!order) return [];
    const subtotal = String(order.subtotal ?? order.items.reduce((sum, item) => sum + moneyNumber(item.line_total ?? (moneyNumber(item.unit_price) * moneyNumber(item.quantity))), 0));
    const discountTotal = String(order.discount_total ?? '0');
    const taxTotal = String(order.tax_total ?? '0');
    return order.items
        .filter((item) => Number(form.quantities[item.id] || 0) > 0)
        .map((item) => {
            const quantity = String(form.quantities[item.id] || '0');
            const lineTotal = String(item.line_total ?? (moneyNumber(item.unit_price) * moneyNumber(item.quantity)).toFixed(2));
            const perUnitLine = divideToScale(lineTotal, item.quantity, 8);
            const baseAmount = multiplyToScale(perUnitLine, quantity, 2);
            const ratio = moneyNumber(subtotal) > 0 ? divideToScale(baseAmount, subtotal, 8) : '0';
            const discount = multiplyToScale(discountTotal, ratio, 2);
            const tax = multiplyToScale(taxTotal, ratio, 2);
            const net = subtractMoney(baseAmount, discount);
            const refund = addMoney(net, tax);
            return {
                id: item.id,
                name: `${item.product_name}${item.variant_name ? ` · ${item.variant_name}` : ''}`,
                quantity: Number(quantity),
                unitPrice: moneyNumber(item.unit_price),
                baseAmount: moneyNumber(baseAmount),
                discount: moneyNumber(discount),
                tax: moneyNumber(tax),
                refund: Math.max(0, moneyNumber(refund)),
            };
        });
});
const total = computed(() => refundPreviewLines.value.reduce((sum, line) => sum + line.refund, 0));
const invalidQuantityItems = computed(() =>
    selectedItems.value.filter((item) => {
        const raw = form.quantities[item.id];
        if (raw === undefined || raw === '') return false;
        const value = Number(raw);
        return !Number.isFinite(value) || value < 0 || value > item.returnable_quantity || !/^\d+(\.\d{1,4})?$/.test(String(raw));
    }),
);
const dispositionNotesMissing = computed(() =>
    refundPreviewLines.value.filter((line) => {
        const disposition = form.dispositions[line.id] || 'restock';
        return disposition !== 'restock' && !(form.dispositionNotes[line.id] || '').trim();
    }),
);
const canSubmitReturn = computed(() => {
    if (!selectedOrder.value || !selectedLineCount.value || total.value <= 0 || invalidQuantityItems.value.length) return false;
    if (!form.return_date) return false;
    if (form.refund_method !== 'store_credit' && !selectedCashAccount.value) return false;
    if (form.refund_method === 'store_credit' && !selectedOrderHasCustomer.value) return false;
    if (dispositionNotesMissing.value.length) return false;
    return true;
});

const filteredRecords = computed(() => {
    const query = searchQuery.value.trim().toLowerCase();
    return records.value.filter((record) => {
        const matchesQuery = !query || [
            record.return_number,
            record.order?.order_number,
            record.order?.customer_name,
            record.journal_entry?.entry_number,
        ].some((value) => String(value ?? '').toLowerCase().includes(query));
        const matchesStatus = statusFilter.value === 'all' || String(record.status).toLowerCase() === statusFilter.value;
        const matchesMethod = methodFilter.value === 'all' || record.refund_method === methodFilter.value;
        return matchesQuery && matchesStatus && matchesMethod;
    });
});
const totalPages = computed(() => Math.max(1, Math.ceil(filteredRecords.value.length / pageSize.value)));
const paginatedRecords = computed(() => {
    const start = (currentPage.value - 1) * pageSize.value;
    return filteredRecords.value.slice(start, start + pageSize.value);
});
const refundTotal = computed(() =>
    records.value.reduce((sum, record) => sum + moneyNumber(record.refund_amount), 0),
);
const statusOptions = computed(() =>
    [...new Set(records.value.map((record) => String(record.status).toLowerCase()).filter(Boolean))].sort(),
);
const methodOptions = [
    { value: 'cash', label: 'Cash' },
    { value: 'bank', label: 'Bank' },
    { value: 'store_credit', label: 'Store credit' },
];

function formatMoney(value: number | string): string {
    return moneyNumber(value).toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function formatDate(value: string): string {
    if (!value) return '—';
    const date = new Date(`${value.slice(0, 10)}T00:00:00`);
    return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }).format(date);
}
function labelize(value: string): string {
    return String(value || 'unknown').replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}
function createIdempotencyKey(): string {
    return typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : `sr-${Date.now()}-${Math.random().toString(36).slice(2)}`;
}
function dismissReturnToast(id: number): void {
    const timer = returnToastTimers.get(id);
    if (timer) clearTimeout(timer);
    returnToastTimers.delete(id);
    returnToasts.value = returnToasts.value.filter((toast) => toast.id !== id);
}
function pushReturnToast(kind: SalesReturnToast['kind'], message: string): void {
    const id = ++returnToastSequence;
    const title = kind === 'success' ? 'Success' : kind === 'error' ? 'Unable to complete' : kind === 'warning' ? 'Attention required' : 'Information';
    returnToasts.value = [...returnToasts.value, { id, kind, title, message }];
    while (returnToasts.value.length > 5) {
        dismissReturnToast(returnToasts.value[0].id);
    }
    const timer = setTimeout(() => dismissReturnToast(id), 6500);
    returnToastTimers.set(id, timer);
}
watch(error, (message) => {
    if (!message) return;
    pushReturnToast('error', message);
    error.value = '';
}, { flush: 'sync' });
watch(success, (message) => {
    if (!message) return;
    pushReturnToast('success', message);
    success.value = '';
}, { flush: 'sync' });
watch(
    () => form.sales_order_id,
    () => {
        form.quantities = {};
        form.dispositions = {};
        form.dispositionNotes = {};
        idempotencyKey.value = '';
    },
);
watch(
    () => [form.return_date, form.refund_method, form.cash_account_id, form.reason, form.quantities, form.dispositions, form.dispositionNotes],
    () => { idempotencyKey.value = ''; },
    { deep: true },
);
watch([searchQuery, statusFilter, methodFilter, pageSize], () => { currentPage.value = 1; });
watch(totalPages, (pages) => {
    if (currentPage.value > pages) currentPage.value = pages;
});
function trapDialogFocus(event: KeyboardEvent, container: HTMLElement | null): void {
    if (event.key !== 'Tab' || !container) return;
    const focusable = [...container.querySelectorAll<HTMLElement>(
        'button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), a[href], [tabindex]:not([tabindex="-1"])',
    )].filter((element) => element.getAttribute('aria-hidden') !== 'true');
    if (!focusable.length) {
        event.preventDefault();
        container.focus();
        return;
    }
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}
watch(returnModalOpen, async (opened) => {
    if (opened) {
        previousBodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        bodyScrollLocked = true;
        await nextTick();
        returnModalDialog.value?.querySelector<HTMLElement>('select, input, button')?.focus();
    } else {
        if (bodyScrollLocked) {
            document.body.style.overflow = previousBodyOverflow;
            bodyScrollLocked = false;
        }
        confirmReturnOpen.value = false;
        await nextTick();
        returnTrigger.value?.focus();
    }
});
watch(confirmReturnOpen, async (opened) => {
    if (opened) {
        await nextTick();
        confirmationDialog.value?.querySelector<HTMLElement>('button')?.focus();
    } else if (returnModalOpen.value) {
        await nextTick();
        returnModalDialog.value?.querySelector<HTMLElement>('button[type="submit"]')?.focus();
    }
});

const csrf = () =>
    decodeURIComponent(
        document.cookie.split('; ').find((value) => value.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '',
    );
async function api<T>(url: string, options: RequestInit = {}): Promise<T> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.body ? { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': csrf() } : {}),
            ...options.headers,
        },
    });
    const payload = await response.json().catch(() => ({} as Record<string, unknown>));
    if (!response.ok) {
        const errors = (payload as { errors?: Record<string, string[]> }).errors;
        const validationMessage = errors ? Object.values(errors).flat().filter(Boolean).join(' ') : '';
        const message = (payload as { message?: string }).message || validationMessage ||
            (response.status === 419 ? 'Your session expired. Refresh the page and try again.' : `Request failed (${response.status}).`);
        throw new Error(message);
    }
    return payload as T;
}

async function load(): Promise<void> {
    if (loading.value) return;
    loading.value = true;
    loadFailed.value = false;
    error.value = '';
    try {
        const [optionsResponse, recordsResponse] = await Promise.all([
            api<{ data: Order[]; cash_accounts: CashAccount[] }>('/api/v1/backend/sales-returns/options'),
            api<{ data: ReturnRecord[]; meta?: { current_page: number; last_page: number; total: number } }>('/api/v1/backend/sales-returns?per_page=100&page=1'),
        ]);
        orders.value = optionsResponse.data ?? [];
        cashAccounts.value = optionsResponse.cash_accounts ?? [];
        records.value = recordsResponse.data ?? [];
        recordsTotal.value = recordsResponse.meta?.total ?? records.value.length;
        recordsPage.value = recordsResponse.meta?.current_page ?? 1;
        if (form.sales_order_id && !orders.value.some((order) => String(order.id) === form.sales_order_id && order.items?.some((item) => Number(item.returnable_quantity) > 0))) {
            form.sales_order_id = '';
        }
        if (!form.cash_account_id && cashAccounts.value.length) {
            form.cash_account_id = String(cashAccounts.value[0].id);
        }
    } catch (caught) {
        loadFailed.value = true;
        error.value = caught instanceof Error ? caught.message : 'Unable to load sales returns.';
    } finally {
        loading.value = false;
    }
}

async function loadMoreRecords(): Promise<void> {
    if (loadingMore.value || records.value.length >= recordsTotal.value) return;
    loadingMore.value = true;
    try {
        const nextPage = recordsPage.value + 1;
        const response = await api<{ data: ReturnRecord[]; meta?: { current_page: number; total: number } }>(
            `/api/v1/backend/sales-returns?per_page=100&page=${nextPage}`,
        );
        const existingIds = new Set(records.value.map((record) => record.id));
        records.value = [
            ...records.value,
            ...(response.data ?? []).filter((record) => !existingIds.has(record.id)),
        ];
        recordsPage.value = response.meta?.current_page ?? nextPage;
        recordsTotal.value = response.meta?.total ?? recordsTotal.value;
    } catch (caught) {
        error.value = caught instanceof Error ? caught.message : 'Unable to load more return records.';
    } finally {
        loadingMore.value = false;
    }
}


function resetReturnForm(): void {
    form.sales_order_id = '';
    form.return_date = localDateString();
    form.refund_method = 'cash';
    form.cash_account_id = cashAccounts.value[0] ? String(cashAccounts.value[0].id) : '';
    form.reason = '';
    form.quantities = {};
    form.dispositions = {};
    form.dispositionNotes = {};
    idempotencyKey.value = '';
}
function closeReturnModal(): void {
    if (saving.value) return;
    confirmReturnOpen.value = false;
    returnModalOpen.value = false;
}
function openReturnModal(): void {
    if (!can('system.sales_returns.create')) return;
    error.value = '';
    success.value = '';
    resetReturnForm();
    returnModalOpen.value = true;
}
function submit(): void {
    if (saving.value) return;
    if (!selectedOrder.value) {
        error.value = 'Choose a fulfilled sales order first.';
        return;
    }
    if (!selectedLineCount.value) {
        error.value = 'Select at least one return quantity.';
        return;
    }
    if (invalidQuantityItems.value.length) {
        error.value = 'Check the return quantities. Each quantity must be positive, use up to four decimal places and not exceed the remaining returnable quantity.';
        return;
    }
    if (form.refund_method !== 'store_credit' && !form.cash_account_id) {
        error.value = 'Choose an active cash, bank or mobile banking account for the refund.';
        return;
    }
    if (form.refund_method === 'store_credit' && !selectedOrderHasCustomer.value) {
        error.value = 'Store credit is available only when this sales order is linked to a customer.';
        return;
    }
    if (!form.return_date || form.return_date > todayDate) {
        error.value = 'Choose a valid return date that is not in the future.';
        return;
    }
    if (dispositionNotesMissing.value.length) {
        error.value = 'Add an inspection note for each item marked damaged, quarantine or rejected.';
        return;
    }
    if (total.value <= 0) {
        error.value = 'The estimated refund total must be greater than zero.';
        return;
    }
    idempotencyKey.value ||= createIdempotencyKey();
    confirmReturnOpen.value = true;
}
async function performSubmit(): Promise<boolean> {
    if (!selectedOrder.value || saving.value || !canSubmitReturn.value) return false;
    const items = refundPreviewLines.value.map((line) => ({
        sales_order_item_id: line.id,
        quantity: String(form.quantities[line.id]),
        disposition: form.dispositions[line.id] || 'restock',
        disposition_note: (form.dispositionNotes[line.id] || '').trim() || null,
    }));
    saving.value = true;
    error.value = '';
    try {
        await api('/api/v1/backend/sales-returns', {
            method: 'POST',
            body: JSON.stringify({
                sales_order_id: Number(form.sales_order_id),
                idempotency_key: idempotencyKey.value || createIdempotencyKey(),
                return_date: form.return_date,
                refund_method: form.refund_method,
                cash_account_id: form.refund_method === 'store_credit' ? null : Number(form.cash_account_id),
                reason: form.reason.trim() || null,
                items,
            }),
        });
        confirmReturnOpen.value = false;
        returnModalOpen.value = false;
        resetReturnForm();
        success.value = 'Return recorded and refund posted. Only items marked Restock were added to sellable inventory.';
        await load();
        return true;
    } catch (caught) {
        error.value = caught instanceof Error ? caught.message : 'Unable to complete return.';
        return false;
    } finally {
        saving.value = false;
    }
}
async function confirmReturn(): Promise<void> {
    if (saving.value) return;
    await performSubmit();
}
function setPage(page: number): void {
    currentPage.value = Math.min(Math.max(page, 1), totalPages.value);
}
onMounted(load);
onBeforeUnmount(() => {
    if (bodyScrollLocked) document.body.style.overflow = previousBodyOverflow;
    returnToastTimers.forEach((timer) => clearTimeout(timer));
    returnToastTimers.clear();
});
</script>

<template>
    <Head title="Sales Returns & Refunds" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <section class="sr-page order-master-page">
            <header class="sr-header">
                <div>
                    <nav class="sr-crumb" aria-label="Breadcrumb">
                        <a href="/backend/dashboard">Workspace</a
                        ><Icon name="chevron-right" :size="12" /><a
                            href="/backend/orders"
                            >Sales</a
                        ><Icon name="chevron-right" :size="12" /><strong
                            >Sales Returns</strong
                        >
                    </nav>
                    <div class="sr-title">
                        <span class="sr-title-icon"
                            ><Icon name="undo-2" :size="20"
                        /></span>
                        <div>
                            <h1>Sales Returns &amp; Refunds</h1>
                            <p>
                                Process fulfilled-item returns, restore
                                inventory and record customer refunds.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="sr-header-actions">
                    <button
                        v-if="can('system.sales_returns.create')"
                        class="sr-btn sr-primary"
                        type="button"
                        ref="returnTrigger"
                        @click="openReturnModal"
                    >
                        <Icon name="plus" :size="15" /> Process return
                    </button>
                    <button
                        class="sr-btn sr-secondary"
                        type="button"
                        :disabled="loading || loadingMore"
                        @click="load"
                    >
                    <Icon name="refresh-cw" :size="14" />{{
                            loading ? 'Refreshing…' : 'Refresh records'
                        }}
                    </button>
                </div>
            </header>
            <section class="sr-kpis" aria-label="Sales return overview">
                <article>
                    <span class="sr-kpi-icon"
                        ><Icon name="receipt" :size="17"
                    /></span>
                    <div>
                        <small>Recorded returns</small
                        ><strong>{{
                            recordsTotal.toLocaleString('en-BD')
                        }}</strong>
                    </div>
                </article>
                <article>
                    <span class="sr-kpi-icon sr-kpi-green"
                        ><Icon name="wallet" :size="17"
                    /></span>
                    <div>
                        <small>Refunds in loaded records</small
                        ><strong
                            >BDT
{{ formatMoney(refundTotal) }}</strong
                        >
                    </div>
                </article>
                <article>
                    <span class="sr-kpi-icon sr-kpi-blue"
                        ><Icon name="package-check" :size="17"
                    /></span>
                    <div>
                        <small>Eligible orders</small
                        ><strong>{{
                            eligibleOrders.length.toLocaleString('en-BD')
                        }}</strong>
                    </div>
                </article>
            </section>
            <Teleport to="body">
                <div
                    v-if="returnModalOpen"
                    class="sr-modal-overlay"
                    role="presentation"
                    @click.self="closeReturnModal"
                    @keydown.esc.stop.prevent="closeReturnModal"
                >
                    <section
                        class="sr-card sr-process-modal"
                        ref="returnModalDialog"
                        tabindex="-1"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="sr-process-title"
                        aria-describedby="sr-process-description"
                        :aria-busy="saving"
                        @keydown.tab="trapDialogFocus($event, returnModalDialog)"
                    >
                <header class="sr-card-head">
                    <div class="sr-section-icon">
                        <Icon name="corner-up-left" :size="17" />
                    </div>
                    <div class="sr-head-copy">
                        <span class="sr-workspace-eyebrow">SALES RETURN WORKSPACE</span>
                        <h2 id="sr-process-title">Process a sales return</h2>
                        <p id="sr-process-description">
                            Select a fulfilled order, enter return quantities,
                            inspect each item and review the calculated refund.
                        </p>
                    </div>
                    <span class="sr-chip">Return workflow</span>
                    <button
                        class="sr-modal-close"
                        type="button"
                        aria-label="Close return form"
                        :disabled="saving"
                        @click="closeReturnModal"
                    >
                        <Icon name="x" :size="18" />
                    </button>
                </header>
                <form class="sr-return-form" @submit.prevent="submit">
                <div class="sr-card-body">
                    <div class="sr-form-grid">
                        <div class="sr-field">
                            <label class="sr-field-label" for="sr-sales-order">Sales order <i>*</i></label>
                            <select id="sr-sales-order" v-model="form.sales_order_id" required :disabled="loading || saving">
                                <option value="">Choose fulfilled order</option>
                                <option v-for="o in eligibleOrders" :key="o.id" :value="String(o.id)">
                                    {{ o.order_number }} — {{ o.customer_name }}
                                </option>
                            </select>
                            <p class="sr-field-help">Only fulfilled orders with remaining returnable quantities are available.</p>
                        </div>

                        <div class="sr-field">
                            <label class="sr-field-label" for="sr-return-date">Return date <i>*</i></label>
                            <input id="sr-return-date" v-model="form.return_date" type="date" required :max="todayDate" :disabled="saving" />
                            <p class="sr-field-help">Select the date this return is being recorded.</p>
                        </div>

                        <div class="sr-field">
                            <label class="sr-field-label" for="sr-refund-method">Refund method <i>*</i></label>
                            <select id="sr-refund-method" v-model="form.refund_method" :disabled="saving">
                                <option value="cash">Cash refund</option>
                                <option value="bank">Bank refund</option>
                                <option value="store_credit" :disabled="Boolean(selectedOrder) && !selectedOrderHasCustomer">
                                    Customer store credit
                                </option>
                            </select>
                            <p class="sr-field-help">Choose how the customer will receive the refund.</p>
                        </div>

                        <div v-if="form.refund_method !== 'store_credit'" class="sr-field sr-account-field">
                            <div class="sr-account-copy">
                                <label class="sr-field-label" for="sr-cash-account">Refund account <i>*</i></label>
                                <p class="sr-field-help">Select the cash or bank account that will fund this refund.</p>
                            </div>
                            <div class="sr-account-control">
                                <select id="sr-cash-account" v-model="form.cash_account_id" required :disabled="saving || !cashAccounts.length">
                                    <option value="">Choose refund account</option>
                                    <option v-for="a in cashAccounts" :key="a.id" :value="String(a.id)">
                                        {{ a.code }} — {{ a.name }}
                                    </option>
                                </select>
                                <p v-if="!cashAccounts.length" class="sr-field-help sr-field-error" role="alert">
                                    No active cash or bank accounts are available. Configure an account before posting a cash or bank refund.
                                </p>
                            </div>
                        </div>

                        <p v-if="form.refund_method === 'store_credit' && selectedOrder && !selectedOrderHasCustomer" class="sr-field-hint sr-field-error" role="alert">
                            This order is not linked to a customer, so store credit cannot be used.
                        </p>
                    </div>
                    <div v-if="selectedOrder" class="sr-items">
                        <div class="sr-subhead">
                            <div>
                                <h3>Items eligible for return</h3>
                                <p>
                                    {{ selectedOrder.order_number }} ·
                                    {{ selectedOrder.customer_name }}
                                </p>
                            </div>
                            <span class="sr-chip"
                                >{{ selectedOrder.items.filter((item) => item.returnable_quantity > 0).length }} returnable lines</span
                            >
                        </div>
                        <div class="sr-table-wrap">
                            <table class="sr-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Product</th>
                                        <th scope="col">Sold qty</th>
                                        <th scope="col">Returnable</th>
                                        <th scope="col">Return qty</th>
                                        <th scope="col">Disposition</th>
                                        <th scope="col" class="sr-right">
                                            Unit price
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="i in selectedOrder.items"
                                        :key="i.id"
                                    >
                                        <td>
                                            <strong
                                                >{{ i.product_name }}
                                                {{
                                                    i.variant_name || ''
                                                }}</strong
                                            ><small>{{
                                                i.sku || 'SKU not set'
                                            }}</small>
                                        </td>
                                        <td>{{ i.quantity }}</td>
                                        <td>
                                            <span class="sr-qty">{{
                                                i.returnable_quantity.toFixed(4)
                                            }}</span>
                                        </td>
                                        <td>
                                            <input
                                                v-model="form.quantities[i.id]"
                                                class="sr-qty-input"
                                                type="number"
                                                min="0"
                                                :max="i.returnable_quantity"
                                                step="0.0001"
                                                inputmode="decimal"
                                                :class="{ 'is-invalid': invalidQuantityItems.some((item) => item.id === i.id) }"
                                                :aria-invalid="invalidQuantityItems.some((item) => item.id === i.id)"
                                                :disabled="i.returnable_quantity <= 0 || saving"
                                                :aria-label="`Return quantity for ${i.product_name}`"
                                            />
                                        </td>
                                        <td>
                                            <div class="sr-disposition-cell">
                                                <select
                                                    v-model="
                                                        form.dispositions[i.id]
                                                    "
                                                    class="sr-disposition-select"
                                                    :disabled="i.returnable_quantity <= 0 || saving"
                                                    :aria-label="`Disposition for ${i.product_name}`"
                                                >
                                                    <option value="restock">
                                                        Restock
                                                    </option>
                                                    <option value="damaged">
                                                        Damaged
                                                    </option>
                                                    <option value="quarantine">
                                                        Quarantine / inspect
                                                    </option>
                                                    <option value="rejected">
                                                        Rejected from stock
                                                    </option></select
                                                ><input
                                                    v-model="
                                                        form.dispositionNotes[
                                                            i.id
                                                        ]
                                                    "
                                                    class="sr-disposition-note"
                                                    maxlength="500"
                                                    :required="Number(form.quantities[i.id] || 0) > 0 && (form.dispositions[i.id] || 'restock') !== 'restock'"
                                                    :placeholder="(form.dispositions[i.id] || 'restock') === 'restock' ? 'Optional inspection note' : 'Required inspection note'"
                                                    :disabled="i.returnable_quantity <= 0 || saving"
                                                    :aria-label="`Disposition note for ${i.product_name}`"
                                                />
                                            </div>
                                        </td>
                                        <td class="sr-right sr-money">
                                            BDT
                                            {{
                                                Number(i.unit_price).toFixed(2)
                                            }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div v-if="selectedOrder.items.every((item) => item.returnable_quantity <= 0)" class="sr-inline-empty" role="status">
                            <Icon name="check-circle-2" :size="17" />
                            <span>All fulfilled quantities for this order have already been returned.</span>
                        </div>
                        <section v-if="refundPreviewLines.length" class="sr-refund-preview" aria-labelledby="sr-refund-preview-title">
                            <div class="sr-preview-heading">
                                <div>
                                    <h3 id="sr-refund-preview-title">Refund calculation preview</h3>
                                    <p>Estimated using the original order line values, allocated discount and tax.</p>
                                </div>
                                <span>{{ selectedLineCount }} selected line(s)</span>
                            </div>
                            <div class="sr-preview-lines">
                                <div v-for="line in refundPreviewLines" :key="line.id" class="sr-preview-line">
                                    <div class="sr-preview-product">
                                        <strong>{{ line.name }}</strong>
                                        <small>{{ line.quantity.toFixed(4) }} × BDT {{ formatMoney(line.unitPrice) }}</small>
                                    </div>
                                    <div class="sr-preview-breakdown">
                                        <span>Base <strong>BDT {{ formatMoney(line.baseAmount) }}</strong></span>
                                        <span>Discount <strong>− BDT {{ formatMoney(line.discount) }}</strong></span>
                                        <span>Tax <strong>+ BDT {{ formatMoney(line.tax) }}</strong></span>
                                        <span class="sr-preview-line-total">Refund <strong>BDT {{ formatMoney(line.refund) }}</strong></span>
                                    </div>
                                </div>
                            </div>
                        </section>
                        <p v-if="!selectedLineCount && selectedOrder.items.some((item) => item.returnable_quantity > 0)" class="sr-field-hint">
                            Enter a return quantity for at least one product to calculate the refund.
                        </p>
                        <p v-if="selectedLineCount && form.refund_method !== 'store_credit' && !selectedCashAccount && cashAccounts.length" class="sr-field-hint sr-field-error" role="alert">
                            Select the account that will fund this refund.
                        </p>
                        <p v-if="selectedLineCount && total <= 0" class="sr-field-hint sr-field-error" role="alert">
                            The calculated refund must be greater than zero.
                        </p>
                        <p v-if="invalidQuantityItems.length" class="sr-field-hint sr-field-error" role="alert">
                            One or more quantities are invalid or exceed the remaining returnable quantity.
                        </p>
                        <p v-if="dispositionNotesMissing.length" class="sr-field-hint sr-field-error" role="alert">
                            Add an inspection note for every selected item marked damaged, quarantine or rejected.
                        </p>
                    </div>
                    <div v-else class="sr-placeholder">
                        <Icon name="package-search" :size="21" />
                        <div>
                            <strong>{{ loading ? 'Loading eligible orders…' : eligibleOrders.length ? 'Select an order to continue' : 'No eligible orders available' }}</strong>
                            <p>
                                {{ eligibleOrders.length ? 'Fulfilled items and remaining returnable quantities will appear here.' : 'Only orders with completed fulfillment and remaining returnable quantities are available.' }}
                            </p>
                        </div>
                    </div>
                    <label class="sr-reason"
                        ><span>Return reason <small>(optional)</small></span
                        ><input
                            v-model="form.reason"
                            maxlength="500"
                            placeholder="Add a short reason for this return"
                    /></label>
                </div>
                <footer class="sr-footer">
                    <div>
                        <small>Estimated refund total</small
                        ><strong
                            >BDT
                            {{ formatMoney(total) }}</strong
                        >
                    </div>
                    <div class="sr-footer-actions">
                    <button
                        class="sr-btn sr-secondary"
                        type="button"
                        :disabled="saving"
                        @click="closeReturnModal"
                    >Close</button>
                    <button
                        class="sr-btn sr-primary"
                        type="submit"
                        :disabled="saving || !canSubmitReturn"
                    >
                        <Icon
                            :name="saving ? 'loader-circle' : 'check-circle-2'"
                            :size="15"
                        />{{
                            saving
                                ? 'Processing return…'
                                : 'Review return'
                        }}
                    </button>
                    </div>
                </footer>
                <div class="sr-note">
                    <Icon name="shield-check" :size="14" />Only items marked
                    Restock increase sellable inventory. Damaged, quarantine and
                    rejected items remain excluded; the refund is recorded in
                    the finance ledger.
                </div>
                </form>
                    </section>
                </div>
            </Teleport>
            <section class="sr-card sr-records">
                <header class="sr-card-head">
                    <div class="sr-section-icon sr-muted-icon">
                        <Icon name="clipboard-list" :size="17" />
                    </div>
                    <div class="sr-head-copy">
                        <h2>Recent return records</h2>
                        <p>Completed return and refund transactions.</p>
                    </div>
                    <span class="sr-chip">{{ filteredRecords.length }} matches · {{ records.length }} / {{ recordsTotal }} loaded</span>
                </header>
                <div class="sr-record-toolbar" role="search" aria-label="Filter sales return records">
                    <label class="sr-search-field">
                        <Icon name="search" :size="16" />
                        <input v-model="searchQuery" type="search" placeholder="Search return, order, customer or journal…" aria-label="Search return records" />
                    </label>
                    <label class="sr-filter-field">
                        <span>Status</span>
                        <select v-model="statusFilter" aria-label="Filter by return status">
                            <option value="all">All statuses</option>
                            <option v-for="status in statusOptions" :key="status" :value="status">{{ labelize(status) }}</option>
                        </select>
                    </label>
                    <label class="sr-filter-field">
                        <span>Refund</span>
                        <select v-model="methodFilter" aria-label="Filter by refund method">
                            <option value="all">All methods</option>
                            <option v-for="method in methodOptions" :key="method.value" :value="method.value">{{ method.label }}</option>
                        </select>
                    </label>
                    <label class="sr-filter-field sr-page-size">
                        <span>Rows</span>
                        <select v-model.number="pageSize" aria-label="Rows per page">
                            <option :value="10">10</option>
                            <option :value="25">25</option>
                            <option :value="50">50</option>
                        </select>
                    </label>
                </div>
                <div v-if="loading && !records.length" class="sr-state">
                    <span class="sr-loader"></span
                    ><strong>Loading return records…</strong>
                </div>
                <div v-else-if="loadFailed && !records.length" class="sr-state">
                    <span class="sr-empty-icon"><Icon name="wifi-off" :size="22" /></span>
                    <strong>Unable to load return records</strong>
                    <p>Check your connection and try loading the records again.</p>
                    <button class="sr-btn sr-secondary" type="button" @click="load">Try again</button>
                </div>
                <div v-else-if="!records.length" class="sr-state">
                    <span class="sr-empty-icon"
                        ><Icon name="receipt-text" :size="22" /></span
                    ><strong>No sales returns recorded yet</strong>
                    <p>
                        Completed returns will appear here with their refund and
                        journal details.
                    </p>
                </div>
                <div v-else-if="!filteredRecords.length" class="sr-state">
                    <span class="sr-empty-icon"><Icon name="search-x" :size="22" /></span>
                    <strong>No matching return records</strong>
                    <p>Try changing the search term or clearing the selected filters.</p>
                    <button class="sr-btn sr-secondary" type="button" @click="searchQuery = ''; statusFilter = 'all'; methodFilter = 'all'">Clear filters</button>
                </div>
                <div v-else class="sr-table-wrap">
                    <table class="sr-table sr-record-table">
                        <thead>
                            <tr>
                                <th scope="col">Return reference</th>
                                <th scope="col">Sales order / customer</th>
                                <th scope="col">Return date</th>
                                <th scope="col">Refund method</th>
                                <th scope="col">Stock disposition</th>
                                <th scope="col" class="sr-right">
                                    Refund amount
                                </th>
                                <th scope="col">Journal entry</th>
                                <th scope="col">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="r in paginatedRecords" :key="r.id">
                                <td>
                                    <strong class="sr-ref">{{
                                        r.return_number
                                    }}</strong
                                    ><small>Return #{{ r.id }}</small>
                                </td>
                                <td>
                                    <strong>{{
                                        r.order?.order_number || '—'
                                    }}</strong
                                    ><small>{{
                                        r.order?.customer_name ||
                                        'Customer unavailable'
                                    }}</small>
                                </td>
                                <td class="sr-nowrap">{{ formatDate(r.return_date) }}</td>
                                <td class="sr-capitalize">
                                    {{ labelize(r.refund_method) }}
                                </td>
                                <td>
                                    <span class="sr-disposition-summary">{{
                                        [
                                            ...new Set(
                                                (r.items || []).map(
                                                    (i) => i.disposition,
                                                ),
                                            ),
                                        ]
                                            .map((v) => v.replace('_', ' '))
                                            .join(', ') || '—'
                                    }}</span>
                                </td>
                                <td class="sr-right sr-money">
                                    BDT
                                    {{
                                        formatMoney(r.refund_amount)
                                    }}
                                </td>
                                <td>
                                    <strong>{{
                                        r.journal_entry?.entry_number || '—'
                                    }}</strong
                                    ><small>{{
                                        r.journal_entry?.status ||
                                        'Not available'
                                    }}</small>
                                </td>
                                <td>
                                    <span
                                        class="sr-status"
                                        :class="`status-${(r.status || 'unknown').toLowerCase().replace(/[^a-z0-9_-]/g, '-')}`"
                                        >{{ labelize(r.status) }}</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <footer v-if="filteredRecords.length" class="sr-pagination" aria-label="Return records pagination">
                    <span>Showing {{ (currentPage - 1) * pageSize + 1 }}–{{ Math.min(currentPage * pageSize, filteredRecords.length) }} of {{ filteredRecords.length }}</span>
                    <div>
                        <button type="button" class="sr-btn sr-secondary" :disabled="currentPage <= 1" @click="setPage(currentPage - 1)" aria-label="Previous page"><Icon name="chevron-left" :size="15" /> Previous</button>
                        <span class="sr-page-indicator">Page {{ currentPage }} of {{ totalPages }}</span>
                        <button type="button" class="sr-btn sr-secondary" :disabled="currentPage >= totalPages" @click="setPage(currentPage + 1)" aria-label="Next page">Next <Icon name="chevron-right" :size="15" /></button>
                    </div>
                </footer>
                <div v-if="records.length < recordsTotal" class="sr-load-more">
                    <span>Showing {{ records.length }} of {{ recordsTotal }} recorded returns.</span>
                    <button class="sr-btn sr-secondary" type="button" :disabled="loadingMore" @click="loadMoreRecords">
                        <Icon :name="loadingMore ? 'loader-circle' : 'chevrons-down'" :size="14" />
                        {{ loadingMore ? 'Loading more…' : 'Load more records' }}
                    </button>
                </div>
            </section>
            <Teleport to="body">
                <div
                    v-if="confirmReturnOpen"
                    class="sr-confirm-overlay"
                    role="presentation"
                    @click.self="confirmReturnOpen = false"
                    @keydown.esc.stop.prevent="confirmReturnOpen = false"
                >
                    <section
                        ref="confirmationDialog"
                        class="sr-confirm-dialog"
                        tabindex="-1"
                        role="alertdialog"
                        aria-modal="true"
                        aria-labelledby="sr-confirm-title"
                        aria-describedby="sr-confirm-description"
                        @keydown.tab="trapDialogFocus($event, confirmationDialog)"
                    >
                        <div class="sr-confirm-icon">
                            <Icon name="receipt-text" :size="23" />
                        </div>
                        <h2 id="sr-confirm-title">Complete this return?</h2>
                        <p id="sr-confirm-description">
                            You are about to record {{ selectedLineCount }} selected product line(s)
                            ({{ selectedQuantity.toFixed(4) }} unit(s)) and post an estimated refund of
                            <strong>BDT {{ formatMoney(total) }}</strong>.
                            The server will revalidate quantities and calculate the final amount before updating inventory and finance records.
                        </p>
                        <div class="sr-confirm-summary">
                            <span>Order <strong>{{ selectedOrder?.order_number || '—' }}</strong></span>
                            <span>Refund method <strong>{{ labelize(form.refund_method) }}</strong></span>
                            <span>Restock lines <strong>{{ refundPreviewLines.filter((line) => (form.dispositions[line.id] || 'restock') === 'restock').length }}</strong></span>
                        </div>
                        <footer>
                            <button class="sr-btn sr-secondary" type="button" :disabled="saving" @click="confirmReturnOpen = false">
                                Go back and edit
                            </button>
                            <button class="sr-btn sr-primary" type="button" :disabled="saving || !canSubmitReturn" @click="confirmReturn">
                                <Icon :name="saving ? 'loader-circle' : 'check'" :size="15" /> {{ saving ? 'Posting refund…' : 'Confirm & post refund' }}
                            </button>
                        </footer>
                    </section>
                </div>
            </Teleport>
            <Teleport to="body">
                <section class="sr-global-toast-stack" aria-label="Sales return notifications" aria-live="polite" aria-relevant="additions">
                    <TransitionGroup name="sr-toast">
                        <article
                            v-for="toast in returnToasts"
                            :key="toast.id"
                            class="sr-global-toast"
                            :class="`is-${toast.kind}`"
                            :role="toast.kind === 'error' ? 'alert' : 'status'"
                        >
                            <span class="sr-toast-icon">
                                <Icon :name="toast.kind === 'success' ? 'check-circle-2' : toast.kind === 'error' ? 'alert-circle' : toast.kind === 'warning' ? 'alert-triangle' : 'info'" :size="19" />
                            </span>
                            <div class="sr-toast-copy">
                                <strong>{{ toast.title }}</strong>
                                <p>{{ toast.message }}</p>
                            </div>
                            <button type="button" aria-label="Dismiss notification" @click="dismissReturnToast(toast.id)">
                                <Icon name="x" :size="16" />
                            </button>
                        </article>
                    </TransitionGroup>
                </section>
            </Teleport>
        </section>
    </ErpLayout>
</template>
<style scoped>
.sr-page {
    display: grid;
    gap: 16px;
    min-width: 0;
    padding: 0;
    color: var(--ms-text-heading);
}
.sr-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 14px;
    flex-wrap: wrap;
}
.sr-crumb {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 9px;
    color: var(--ms-text-muted);
    font-size: 11px;
    font-weight: 600;
}
.sr-crumb a {
    color: inherit;
    text-decoration: none;
}
.sr-crumb a:hover {
    color: var(--ms-primary);
}
.sr-crumb strong {
    color: var(--ms-text-body);
}
.sr-title {
    display: flex;
    align-items: center;
    gap: 11px;
}
.sr-title-icon {
    display: grid;
    place-items: center;
    flex: 0 0 42px;
    height: 42px;
    border: 1px solid var(--ms-border);
    border-radius: 12px;
    background: var(--ms-primary-soft);
    color: var(--ms-primary);
}
.sr-title h1 {
    margin: 0;
    font-size: 24px;
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -0.035em;
}
.sr-title p {
    margin: 5px 0 0;
    color: var(--ms-text-body);
    font-size: 12px;
    line-height: 1.5;
}
.sr-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 38px;
    padding: 0 13px;
    border: 1px solid transparent;
    border-radius: 9px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition:
        background 0.15s,
        border-color 0.15s;
}
.sr-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}
.sr-btn:focus-visible,
.sr-page input:focus-visible,
.sr-page select:focus-visible {
    outline: 2px solid var(--ms-focus-ring);
    outline-offset: 2px;
}
.sr-secondary {
    border-color: var(--ms-border);
    background: var(--ms-surface);
    color: var(--ms-text-heading);
}
.sr-secondary:hover:not(:disabled) {
    background: var(--ms-surface-muted);
}
.sr-primary {
    min-height: 42px;
    padding: 0 16px;
    background: var(--ms-primary);
    color: #fff;
}
.sr-primary:hover:not(:disabled) {
    filter: brightness(0.94);
}
.sr-alert {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 10px 12px;
    border: 1px solid;
    border-radius: 9px;
    font-size: 11px;
}
.sr-alert span {
    flex: 1;
}
.sr-alert button {
    display: grid;
    place-items: center;
    width: 26px;
    height: 26px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: inherit;
    cursor: pointer;
}
.sr-alert-error {
    border-color: var(--ms-danger);
    background: var(--ms-danger-bg);
    color: var(--ms-danger);
}
.sr-alert-success {
    border-color: var(--ms-success);
    background: var(--ms-success-bg);
    color: var(--ms-success);
}
.sr-kpis {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}
.sr-kpis article {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 78px;
    padding: 12px 14px;
    border: 1px solid var(--ms-border);
    border-radius: 12px;
    background: var(--ms-surface);
    box-shadow: var(--ms-shadow-card);
}
.sr-kpi-icon {
    display: grid;
    place-items: center;
    flex: 0 0 34px;
    height: 34px;
    border-radius: 9px;
    background: var(--ms-primary-soft);
    color: var(--ms-primary);
}
.sr-kpi-green {
    background: var(--ms-success-bg);
    color: var(--ms-success);
}
.sr-kpi-blue {
    background: var(--ms-info-bg, var(--ms-surface-muted));
    color: var(--ms-info, var(--ms-text-body));
}
.sr-kpis article div {
    display: grid;
    gap: 3px;
    min-width: 0;
}
.sr-kpis small {
    color: var(--ms-text-body);
    font-size: 10px;
    font-weight: 600;
}
.sr-kpis strong {
    overflow-wrap: anywhere;
    font-size: 19px;
    font-weight: 750;
    font-variant-numeric: tabular-nums;
}
.sr-card {
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--ms-border);
    border-radius: 14px;
    background: var(--ms-surface);
    box-shadow: var(--ms-shadow-card);
}
.sr-card-head {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 15px 16px;
    border-bottom: 1px solid var(--ms-border);
}
.sr-section-icon {
    display: grid;
    place-items: center;
    flex: 0 0 34px;
    height: 34px;
    border-radius: 9px;
    background: var(--ms-primary-soft);
    color: var(--ms-primary);
}
.sr-muted-icon {
    background: var(--ms-surface-muted);
    color: var(--ms-text-body);
}
.sr-head-copy {
    flex: 1;
    min-width: 0;
}
.sr-head-copy h2 {
    margin: 0;
    font-size: 14px;
    font-weight: 750;
}
.sr-head-copy p {
    margin: 3px 0 0;
    color: var(--ms-text-muted);
    font-size: 10px;
    line-height: 1.45;
}
.sr-chip {
    flex: 0 0 auto;
    padding: 5px 9px;
    border: 1px solid var(--ms-border);
    border-radius: 999px;
    background: var(--ms-surface-muted);
    color: var(--ms-text-body);
    font-size: 9px;
    font-weight: 700;
}
.sr-card-body {
    display: grid;
    gap: 17px;
    padding: 16px;
}
.sr-form-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 13px 14px;
}
.sr-form-grid label,
.sr-reason {
    display: grid;
    gap: 5px;
    min-width: 0;
}
.sr-form-grid label > span,
.sr-reason > span {
    font-size: 11px;
    font-weight: 650;
    color: var(--ms-text-body);
}
.sr-form-grid i {
    color: var(--ms-danger);
    font-style: normal;
}
.sr-form-grid small,
.sr-reason small {
    font-size: 10px;
    color: var(--ms-text-muted);
}
.sr-form-grid input,
.sr-form-grid select,
.sr-reason input {
    width: 100%;
    min-width: 0;
    height: 36px;
    padding: 0 10px;
    border: 1px solid var(--ms-border);
    border-radius: 8px;
    background: var(--ms-control-bg);
    color: var(--ms-text-heading);
    font: inherit;
    font-size: 12px;
}
.sr-wide {
    grid-column: 1/-1;
}
.sr-items {
    display: grid;
    gap: 10px;
    min-width: 0;
}
.sr-subhead {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.sr-subhead h3 {
    margin: 0;
    font-size: 12px;
    font-weight: 750;
}
.sr-subhead p {
    margin: 3px 0 0;
    color: var(--ms-text-muted);
    font-size: 10px;
}
.sr-table-wrap {
    width: 100%;
    min-width: 0;
    overflow-x: auto;
    border: 1px solid var(--ms-border);
    border-radius: 10px;
}
.sr-table {
    width: 100%;
    min-width: 820px;
    border-collapse: collapse;
    text-align: left;
}
.sr-table th {
    height: 38px;
    padding: 0 11px;
    background: var(--ms-table-header-bg);
    color: var(--ms-text-body);
    font-size: 9px;
    font-weight: 750;
    white-space: nowrap;
}
.sr-table td {
    padding: 9px 11px;
    border-top: 1px solid var(--ms-border);
    color: var(--ms-text-body);
    font-size: 10px;
    vertical-align: middle;
}
.sr-table tbody tr:hover {
    background: var(--ms-table-row-hover);
}
.sr-table td strong {
    display: block;
    color: var(--ms-text-heading);
    font-size: 10px;
    font-weight: 700;
}
.sr-table td small {
    display: block;
    margin-top: 3px;
    color: var(--ms-text-muted);
    font-size: 9px;
}
.sr-qty {
    padding: 4px 7px;
    border-radius: 6px;
    background: var(--ms-surface-muted);
    font-variant-numeric: tabular-nums;
}
.sr-qty-input {
    width: 94px;
    height: 30px;
    padding: 0 7px;
    border: 1px solid var(--ms-border);
    border-radius: 7px;
    background: var(--ms-control-bg);
    color: var(--ms-text-heading);
    font-size: 11px;
}
.sr-qty-input:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.sr-disposition-cell {
    display: grid;
    gap: 4px;
    min-width: 130px;
}
.sr-disposition-select {
    max-width: 155px;
    height: 30px;
    padding: 0 7px;
    border: 1px solid var(--ms-border);
    border-radius: 7px;
    background: var(--ms-control-bg);
    color: var(--ms-text-heading);
    font-size: 10px;
}
.sr-disposition-select:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.sr-disposition-note {
    width: 145px;
    height: 26px;
    padding: 0 7px;
    border: 1px solid var(--ms-border);
    border-radius: 6px;
    background: var(--ms-control-bg);
    color: var(--ms-text-heading);
    font-size: 9px;
}
.sr-disposition-note:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.sr-right {
    text-align: right !important;
}
.sr-money {
    color: var(--ms-text-heading) !important;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.sr-placeholder {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 15px;
    border: 1px dashed var(--ms-border);
    border-radius: 10px;
    background: var(--ms-surface-muted);
    color: var(--ms-text-muted);
}
.sr-placeholder strong {
    color: var(--ms-text-heading);
    font-size: 11px;
}
.sr-placeholder p {
    margin: 3px 0 0;
    font-size: 10px;
    line-height: 1.45;
}
.sr-reason {
    max-width: 100%;
}
.sr-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 13px 16px;
    border-top: 1px solid var(--ms-border);
    background: var(--ms-surface-muted);
}
.sr-footer > div {
    display: grid;
    gap: 3px;
}
.sr-footer small {
    color: var(--ms-text-muted);
    font-size: 10px;
    font-weight: 600;
}
.sr-footer strong {
    font-size: 19px;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}
.sr-note {
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 9px 16px;
    border-top: 1px solid var(--ms-border);
    color: var(--ms-text-muted);
    font-size: 10px;
}
.sr-note svg {
    color: var(--ms-success);
    flex: 0 0 auto;
}
.sr-record-table {
    min-width: 1050px;
}
.sr-disposition-summary {
    font-size: 10px;
    color: var(--ms-text-body);
    text-transform: capitalize;
}
.sr-ref {
    color: var(--ms-primary) !important;
}
.sr-nowrap {
    white-space: nowrap;
}
.sr-capitalize {
    text-transform: capitalize;
}
.sr-status {
    display: inline-flex;
    align-items: center;
    min-height: 22px;
    padding: 0 8px;
    border-radius: 999px;
    background: var(--ms-surface-muted);
    color: var(--ms-text-body);
    font-size: 9px;
    font-weight: 700;
    white-space: nowrap;
}
.status-completed,
.status-approved {
    background: var(--ms-success-bg);
    color: var(--ms-success);
}
.status-pending,
.status-processing {
    background: var(--ms-warning-bg);
    color: var(--ms-warning);
}
.status-failed,
.status-cancelled,
.status-rejected {
    background: var(--ms-danger-bg);
    color: var(--ms-danger);
}
.sr-state {
    display: grid;
    justify-items: center;
    gap: 7px;
    padding: 34px 16px;
    text-align: center;
    color: var(--ms-text-muted);
}
.sr-state strong {
    color: var(--ms-text-heading);
    font-size: 12px;
}
.sr-state p {
    margin: 0;
    font-size: 10px;
}
.sr-empty-icon {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: var(--ms-surface-muted);
}
.sr-loader {
    width: 22px;
    height: 22px;
    border: 2px solid var(--ms-border);
    border-top-color: var(--ms-primary);
    border-radius: 50%;
    animation: sr-spin 0.8s linear infinite;
}
@keyframes sr-spin {
    to {
        transform: rotate(360deg);
    }
}
@media (max-width: 900px) {
    .sr-form-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 760px) {
    .sr-page {
        gap: 13px;
        padding: 0;
    }
    .sr-header {
        align-items: flex-start;
    }
    .sr-title h1 {
        font-size: 21px;
    }
    .sr-kpis {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .sr-kpis article:last-child {
        grid-column: 1/-1;
    }
    .sr-card-head,
    .sr-card-body {
        padding: 13px;
    }
    .sr-footer {
        align-items: stretch;
        flex-direction: column;
    }
    .sr-footer .sr-btn {
        width: 100%;
    }
}
@media (max-width: 560px) {
    .sr-page {
        padding: 0;
    }
    .sr-title {
        align-items: flex-start;
    }
    .sr-title-icon {
        flex-basis: 38px;
        height: 38px;
    }
    .sr-title h1 {
        font-size: 20px;
    }
    .sr-title p {
        font-size: 11px;
    }
    .sr-kpis {
        grid-template-columns: 1fr;
    }
    .sr-kpis article:last-child {
        grid-column: auto;
    }
    .sr-form-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }
    .sr-wide {
        grid-column: auto;
    }
    .sr-chip {
        display: none;
    }
    .sr-footer {
        padding: 12px;
    }
    .sr-footer strong {
        font-size: 18px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .sr-page * {
        animation-duration: 0.01ms !important;
        transition-duration: 0.01ms !important;
    }
}

/* Sales Returns — modal workspace and global notification stack */
.sr-header-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 9px;
    flex-wrap: wrap;
}
.sr-modal-overlay,
.sr-confirm-overlay {
    position: fixed;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(12px, 2.5vw, 34px);
    background: rgb(8 15 30 / 62%);
    -webkit-backdrop-filter: blur(10px) saturate(1.15);
    backdrop-filter: blur(10px) saturate(1.15);
}
.sr-modal-overlay {
    z-index: 1000;
}
.sr-process-modal {
    display: flex;
    flex-direction: column;
    width: min(1120px, 100%);
    max-height: min(92dvh, 980px);
    margin: 0;
    overflow: hidden;
    border: 1px solid rgb(220 232 225 / 90%);
    border-radius: 20px;
    background: #fff;
    box-shadow: 0 28px 90px rgb(8 24 16 / 30%);
    animation: srModalIn .18s ease-out both;
}
.sr-process-modal .sr-card-head {
    position: relative;
    flex: 0 0 auto;
    padding-right: 58px;
}
.sr-process-modal .sr-card-body {
    min-height: 0;
    overflow: auto;
    overscroll-behavior: contain;
}
.sr-process-modal .sr-footer {
    flex: 0 0 auto;
}
.sr-modal-close {
    position: absolute;
    top: 15px;
    right: 16px;
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border: 1px solid #e4ebe6;
    border-radius: 10px;
    background: #f8faf9;
    color: #607168;
    cursor: pointer;
}
.sr-modal-close:hover {
    background: #edf5f0;
    color: #087c56;
}
.sr-footer-actions {
    display: flex;
    align-items: center;
    gap: 9px;
}
.sr-confirm-overlay {
    z-index: 2000;
}
.sr-confirm-dialog {
    width: min(480px, 100%);
    padding: 26px;
    border: 1px solid #e5ece7;
    border-radius: 20px;
    background: #fff;
    color: #24352d;
    box-shadow: 0 30px 100px rgb(8 24 16 / 32%);
    animation: srModalIn .16s ease-out both;
}
.sr-confirm-icon {
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    margin-bottom: 16px;
    border-radius: 14px;
    background: #eaf7f0;
    color: #07875e;
}
.sr-confirm-dialog h2 {
    margin: 0 0 9px;
    color: #1c3026;
    font-size: 20px;
    font-weight: 800;
    letter-spacing: -.025em;
}
.sr-confirm-dialog > p {
    margin: 0;
    color: #68776f;
    font-size: 13px;
    line-height: 1.65;
}
.sr-confirm-dialog > p strong {
    color: #087c56;
    white-space: nowrap;
}
.sr-confirm-summary {
    display: grid;
    gap: 9px;
    margin-top: 18px;
    padding: 13px 14px;
    border: 1px solid #e8efea;
    border-radius: 12px;
    background: #f8fbf9;
    font-size: 12px;
    color: #718078;
}
.sr-confirm-summary span {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    text-transform: capitalize;
}
.sr-confirm-summary strong {
    color: #263b30;
    text-align: right;
}
.sr-confirm-dialog footer {
    display: flex;
    justify-content: flex-end;
    gap: 9px;
    margin-top: 22px;
}
.sr-global-toast-stack {
    position: fixed !important;
    z-index: 99999999999999999999 !important;
    top: max(18px, env(safe-area-inset-top));
    right: max(18px, env(safe-area-inset-right));
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 10px;
    width: min(410px, calc(100vw - 28px));
    pointer-events: none !important;
}
.sr-global-toast-stack > * {
    width: 100%;
}
.sr-global-toast {
    display: grid;
    grid-template-columns: 38px minmax(0, 1fr) 28px;
    align-items: start;
    gap: 11px;
    width: 100%;
    padding: 14px 13px;
    border: 1px solid #dce9e2;
    border-radius: 15px;
    background: #fff;
    color: #20352b;
    box-shadow: 0 16px 44px rgb(15 35 25 / 18%), 0 3px 10px rgb(15 35 25 / 7%);
    pointer-events: auto;
}
.sr-global-toast.is-success { border-left: 4px solid #0f9f6e; }
.sr-global-toast.is-error { border-left: 4px solid #dc3939; }
.sr-global-toast.is-warning { border-left: 4px solid #d69a27; }
.sr-global-toast.is-info { border-left: 4px solid #3976d7; }
.sr-toast-icon {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 11px;
    background: #eaf8f1;
    color: #0b9465;
}
.sr-global-toast.is-error .sr-toast-icon { background: #fff0f0; color: #d92d20; }
.sr-global-toast.is-warning .sr-toast-icon { background: #fff8e7; color: #b7791f; }
.sr-global-toast.is-info .sr-toast-icon { background: #eef5ff; color: #2563c7; }
.sr-toast-copy { min-width: 0; }
.sr-toast-copy strong { display: block; margin: 1px 0 4px; font-size: 12px; font-weight: 800; }
.sr-toast-copy p { margin: 0; color: #66756d; font-size: 12px; line-height: 1.5; overflow-wrap: anywhere; }
.sr-global-toast > button {
    display: grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: #718078;
    cursor: pointer;
}
.sr-global-toast > button:hover { background: #f0f4f1; color: #263b30; }
.sr-toast-enter-active, .sr-toast-leave-active { transition: opacity .2s ease, transform .2s ease; }
.sr-toast-enter-from, .sr-toast-leave-to { opacity: 0; transform: translate3d(18px, -8px, 0); }
.sr-toast-leave-active { position: absolute; }
@keyframes srModalIn {
    from { opacity: 0; transform: translateY(8px) scale(.99); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}
@media (max-width: 700px) {
    .sr-modal-overlay,
    .sr-confirm-overlay { padding: 9px; }
    .sr-process-modal { max-height: 95dvh; border-radius: 15px; }
    .sr-process-modal .sr-card-head { padding: 14px 52px 14px 14px; }
    .sr-process-modal .sr-card-body { padding: 13px; }
    .sr-footer-actions { width: 100%; }
    .sr-footer-actions .sr-btn { flex: 1; }
    .sr-confirm-dialog { padding: 21px; border-radius: 16px; }
}
@media (max-width: 560px) {
    .sr-header-actions { width: 100%; justify-content: stretch; }
    .sr-header-actions .sr-btn { flex: 1; }
    .sr-global-toast-stack {
        top: max(10px, env(safe-area-inset-top));
        right: 10px;
        width: calc(100vw - 20px);
    }
    .sr-confirm-dialog footer { flex-direction: column-reverse; }
    .sr-confirm-dialog footer .sr-btn { width: 100%; }
}


/* ==========================================================
   SALES RETURNS — ORDER MANAGEMENT VISUAL + LAYERING SYSTEM
   Keep all overlay layers teleported to document.body.
   ========================================================== */
.sr-modal-overlay,
.sr-confirm-overlay {
    position: fixed !important;
    inset: 0 !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    padding: clamp(16px, 3vw, 44px) !important;
    background: #080f1e94 !important;
    -webkit-backdrop-filter: blur(12px) saturate(.78) !important;
    backdrop-filter: blur(12px) saturate(.78) !important;
}
.sr-modal-overlay {
    z-index: 1000 !important;
    isolation: isolate;
}
.sr-process-modal {
    width: min(1320px, 100%) !important;
    max-width: 1320px !important;
    max-height: min(94dvh, 1120px) !important;
    display: flex !important;
    flex-direction: column !important;
    overflow: hidden !important;
    margin: 0 !important;
    border: 1px solid #e4eaf0 !important;
    border-radius: 20px !important;
    background: #fff !important;
    color: #172033 !important;
    box-shadow: 0 30px 100px #02081750 !important;
    animation: srModalIn .18s ease-out both;
}
.sr-process-modal .sr-card-head {
    position: relative !important;
    display: flex !important;
    flex: 0 0 auto !important;
    align-items: center !important;
    gap: 14px !important;
    min-height: 112px;
    padding: 22px 76px 20px 26px !important;
    border-bottom: 1px solid #e8edf4 !important;
    background:
        radial-gradient(circle at 92% 0%, rgb(5 150 105 / 8%), transparent 35%),
        linear-gradient(120deg, #fff 0%, #f9fbfd 100%) !important;
}
.sr-process-modal .sr-section-icon {
    width: 44px !important;
    height: 44px !important;
    flex: 0 0 44px !important;
    border: 1px solid #d5eee4;
    border-radius: 13px !important;
    background: #edf8f3 !important;
    color: #078b68 !important;
}
.sr-workspace-eyebrow {
    display: block;
    margin-bottom: 5px;
    color: #078b68;
    font-size: 9px;
    font-weight: 850;
    letter-spacing: .14em;
    line-height: 1.3;
}
.sr-process-modal .sr-head-copy h2 {
    margin: 0 !important;
    color: #172b25 !important;
    font-size: clamp(21px, 2vw, 27px) !important;
    font-weight: 800 !important;
    letter-spacing: -.04em !important;
    line-height: 1.2;
}
.sr-process-modal .sr-head-copy p {
    margin: 6px 0 0 !important;
    color: #7b8783 !important;
    font-size: 11px !important;
    line-height: 1.5 !important;
}
.sr-process-modal .sr-chip {
    padding: 7px 11px !important;
    border: 1px solid #e5eaf0 !important;
    border-radius: 999px !important;
    background: #fff !important;
    color: #65716e !important;
    font-size: 10px !important;
    font-weight: 750 !important;
}
.sr-modal-close {
    top: 22px !important;
    right: 22px !important;
    width: 42px !important;
    height: 42px !important;
    border: 1px solid #e5eaf0 !important;
    border-radius: 12px !important;
    background: #f8fafb !important;
    color: #64748b !important;
}
.sr-modal-close:hover {
    border-color: #cfe8dd !important;
    background: #edf8f3 !important;
    color: #078b68 !important;
}
.sr-process-modal .sr-card-body {
    display: grid !important;
    align-content: start !important;
    gap: 18px !important;
    min-height: 0 !important;
    padding: 22px 26px 26px !important;
    overflow: auto !important;
    overscroll-behavior: contain;
    background: #f7f9fc !important;
}
.sr-process-modal .sr-form-grid {
    gap: 15px !important;
}
.sr-process-modal .sr-form-grid label {
    gap: 8px !important;
    color: #344054 !important;
    font-size: 12px !important;
    font-weight: 700 !important;
}
.sr-process-modal .sr-form-grid input,
.sr-process-modal .sr-form-grid select,
.sr-process-modal .sr-form-grid textarea {
    min-height: 44px;
    border: 1px solid #dfe5ec !important;
    border-radius: 10px !important;
    background: #fff !important;
    color: #263238 !important;
    box-shadow: none !important;
}
.sr-process-modal .sr-form-grid input:focus,
.sr-process-modal .sr-form-grid select:focus,
.sr-process-modal .sr-form-grid textarea:focus {
    outline: 3px solid rgb(16 163 127 / 12%) !important;
    border-color: #0f9f78 !important;
}
.sr-process-modal .sr-items,
.sr-process-modal .sr-subhead,
.sr-process-modal .sr-table-wrap {
    border-color: #e3e9ef !important;
}
.sr-process-modal .sr-items {
    padding: 17px !important;
    border: 1px solid #e3e9ef !important;
    border-radius: 14px !important;
    background: #fff !important;
}
.sr-process-modal .sr-subhead h3 {
    color: #263832 !important;
    font-size: 15px !important;
    font-weight: 800 !important;
}
.sr-process-modal .sr-table-wrap {
    overflow-x: auto;
    border: 1px solid #e8edf2 !important;
    border-radius: 12px !important;
}
.sr-process-modal .sr-footer {
    display: flex !important;
    flex: 0 0 auto !important;
    align-items: center !important;
    justify-content: space-between !important;
    gap: 16px !important;
    padding: 15px 26px !important;
    border-top: 1px solid #e8edf4 !important;
    background: #fff !important;
}
.sr-process-modal .sr-footer > div:first-child {
    display: grid;
    gap: 4px;
}
.sr-process-modal .sr-footer small {
    color: #7b8783 !important;
    font-size: 10px !important;
    font-weight: 650 !important;
}
.sr-process-modal .sr-footer strong {
    color: #087f5b !important;
    font-size: 23px !important;
    font-weight: 850 !important;
    letter-spacing: -.04em;
    font-variant-numeric: tabular-nums;
}
.sr-process-modal .sr-footer-actions {
    gap: 9px !important;
}
.sr-process-modal .sr-note {
    display: flex !important;
    flex: 0 0 auto;
    align-items: flex-start !important;
    gap: 9px !important;
    margin: 0 !important;
    padding: 10px 26px 13px !important;
    border-top: 1px solid #edf0f4 !important;
    background: #fff !important;
    color: #7b8783 !important;
    font-size: 10px !important;
    line-height: 1.5 !important;
}
.sr-process-modal .sr-note svg {
    flex: 0 0 auto;
    color: #078b68;
}
.sr-confirm-overlay {
    z-index: 2000 !important;
    isolation: isolate;
    background: rgb(12 22 18 / 46%) !important;
    -webkit-backdrop-filter: blur(5px) !important;
    backdrop-filter: blur(5px) !important;
}
.sr-confirm-dialog {
    width: min(520px, 100%) !important;
    padding: 0 !important;
    overflow: hidden;
    border: 1px solid #e2e8f0 !important;
    border-radius: 18px !important;
    background: #fff !important;
    color: #172033 !important;
    box-shadow: 0 30px 100px #02081750 !important;
}
.sr-confirm-icon {
    width: 46px !important;
    height: 46px !important;
    margin: 22px 22px 14px !important;
    border: 1px solid #b7eadb;
    border-radius: 14px !important;
    background: #eafaf4 !important;
    color: #078b68 !important;
}
.sr-confirm-dialog h2 {
    margin: 0 22px 9px !important;
    color: #172b25 !important;
    font-size: 21px !important;
    font-weight: 800 !important;
    letter-spacing: -.035em !important;
}
.sr-confirm-dialog > p {
    margin: 0 22px !important;
    color: #66756d !important;
    font-size: 12px !important;
    line-height: 1.65 !important;
}
.sr-confirm-summary {
    margin: 17px 22px 0 !important;
    padding: 15px !important;
    border: 1px solid #e2e8f0 !important;
    border-radius: 12px !important;
    background: #f8fafc !important;
}
.sr-confirm-dialog footer {
    justify-content: flex-end !important;
    margin: 20px 0 0 !important;
    padding: 15px 22px !important;
    border-top: 1px solid #e8edf4;
    background: #fbfcfd;
}
.sr-global-toast-stack {
    position: fixed !important;
    z-index: 99999999999999999999 !important;
    top: max(18px, env(safe-area-inset-top)) !important;
    right: max(18px, env(safe-area-inset-right)) !important;
    display: flex !important;
    flex-direction: column !important;
    align-items: flex-end !important;
    gap: 10px !important;
    width: min(410px, calc(100vw - 28px)) !important;
    pointer-events: none !important;
    isolation: isolate;
}
.sr-global-toast-stack > * { width: 100%; }
.sr-global-toast {
    display: grid !important;
    grid-template-columns: 38px minmax(0, 1fr) 28px !important;
    align-items: start !important;
    gap: 11px !important;
    width: 100% !important;
    padding: 14px 13px !important;
    border: 1px solid #dce9e2 !important;
    border-radius: 15px !important;
    background: #fff !important;
    color: #20352b !important;
    box-shadow: 0 16px 44px rgb(15 35 25 / 18%), 0 3px 10px rgb(15 35 25 / 7%) !important;
    pointer-events: auto !important;
}
.sr-global-toast.is-success { border-left: 4px solid #0f9f6e !important; }
.sr-global-toast.is-error { border-left: 4px solid #dc3939 !important; }
.sr-global-toast.is-warning { border-left: 4px solid #d69a27 !important; }
.sr-global-toast.is-info { border-left: 4px solid #3976d7 !important; }
.sr-toast-icon {
    display: grid !important;
    place-items: center !important;
    width: 36px !important;
    height: 36px !important;
    border-radius: 11px !important;
    background: #eaf8f1 !important;
    color: #0b9465 !important;
}
.sr-global-toast.is-error .sr-toast-icon { background: #fff0f0 !important; color: #d92d20 !important; }
.sr-global-toast.is-warning .sr-toast-icon { background: #fff8e7 !important; color: #b7791f !important; }
.sr-global-toast.is-info .sr-toast-icon { background: #eef5ff !important; color: #2563c7 !important; }
.sr-toast-copy { min-width: 0; }
.sr-toast-copy strong { display: block; margin: 1px 0 4px; color: #20352b; font-size: 12px; font-weight: 800; }
.sr-toast-copy p { margin: 0; color: #66756d; font-size: 12px; line-height: 1.5; overflow-wrap: anywhere; }
.sr-global-toast > button {
    display: grid !important;
    place-items: center !important;
    width: 28px !important;
    height: 28px !important;
    border: 0 !important;
    border-radius: 8px !important;
    background: transparent !important;
    color: #718078 !important;
    cursor: pointer;
}
.sr-global-toast > button:hover { background: #f0f4f1 !important; color: #263b30 !important; }
@media (max-width: 760px) {
    .sr-modal-overlay,
    .sr-confirm-overlay {
        padding: 10px !important;
    }
    .sr-process-modal {
        width: 100% !important;
        max-height: calc(100dvh - 20px) !important;
        border-radius: 16px !important;
    }
    .sr-process-modal .sr-card-head {
        min-height: 88px;
        padding: 16px 58px 15px 16px !important;
    }
    .sr-process-modal .sr-section-icon {
        width: 38px !important;
        height: 38px !important;
        flex-basis: 38px !important;
    }
    .sr-process-modal .sr-chip { display: none; }
    .sr-process-modal .sr-card-body { padding: 16px !important; }
    .sr-process-modal .sr-form-grid { grid-template-columns: 1fr !important; }
    .sr-process-modal .sr-footer {
        align-items: stretch !important;
        flex-direction: column !important;
        padding: 14px 16px !important;
    }
    .sr-process-modal .sr-footer-actions {
        display: grid !important;
        grid-template-columns: 1fr 1fr !important;
    }
    .sr-process-modal .sr-note { padding: 10px 16px 13px !important; }
    .sr-confirm-dialog { width: min(100%, 480px) !important; }
    .sr-global-toast-stack {
        top: max(10px, env(safe-area-inset-top)) !important;
        right: 10px !important;
        width: calc(100vw - 20px) !important;
    }
}


/* Dynamic return workflow controls and record exploration */
.sr-return-form {
    display: flex;
    min-height: 0;
    flex-direction: column;
    overflow: hidden;
}
.sr-return-form .sr-card-body { flex: 1 1 auto; }
.sr-process-modal .sr-form-grid small {
    color: #84908b;
    font-size: 10px;
    font-weight: 500;
    line-height: 1.45;
}
.sr-process-modal .sr-form-grid select:disabled,
.sr-process-modal .sr-form-grid input:disabled,
.sr-process-modal .sr-qty-input:disabled,
.sr-process-modal .sr-disposition-select:disabled,
.sr-process-modal .sr-disposition-note:disabled {
    cursor: not-allowed;
    opacity: .58;
}
.sr-process-modal .sr-qty-input.is-invalid {
    border-color: #dc3939 !important;
    background: #fff8f8 !important;
}
.sr-field-hint {
    grid-column: 1 / -1;
    margin: 0;
    font-size: 11px;
    line-height: 1.5;
}
.sr-field-error { color: #bd2929 !important; }
.sr-inline-empty {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 12px 13px;
    border: 1px solid #d9eee4;
    border-radius: 10px;
    background: #f2faf6;
    color: #087c56;
    font-size: 11px;
    font-weight: 650;
}
.sr-refund-preview {
    display: grid;
    gap: 12px;
    padding: 16px;
    border: 1px solid #dce9e2;
    border-radius: 13px;
    background: linear-gradient(145deg, #fbfefd, #f4faf7);
}
.sr-preview-heading {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
}
.sr-preview-heading h3 {
    margin: 0;
    color: #263832;
    font-size: 13px;
    font-weight: 800;
}
.sr-preview-heading p {
    margin: 4px 0 0;
    color: #7b8783;
    font-size: 10px;
    line-height: 1.5;
}
.sr-preview-heading > span {
    flex: 0 0 auto;
    padding: 5px 8px;
    border-radius: 8px;
    background: #e8f6ef;
    color: #087c56;
    font-size: 10px;
    font-weight: 750;
}
.sr-preview-lines { display: grid; gap: 9px; }
.sr-preview-line {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(280px, 1.4fr);
    gap: 12px;
    align-items: center;
    padding: 11px 12px;
    border: 1px solid #e8efeb;
    border-radius: 10px;
    background: #fff;
}
.sr-preview-product { display: grid; gap: 4px; min-width: 0; }
.sr-preview-product strong {
    color: #263832;
    font-size: 11px;
    line-height: 1.45;
    overflow-wrap: anywhere;
}
.sr-preview-product small { color: #89948f; font-size: 10px; }
.sr-preview-breakdown {
    display: flex;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 6px 13px;
}
.sr-preview-breakdown span {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    color: #89948f;
    font-size: 9px;
    white-space: nowrap;
}
.sr-preview-breakdown strong {
    color: #52615a;
    font-size: 10px;
    font-weight: 750;
}
.sr-preview-breakdown .sr-preview-line-total strong { color: #087c56; }
.sr-record-toolbar {
    display: grid;
    grid-template-columns: minmax(220px, 1fr) repeat(3, minmax(120px, auto));
    align-items: end;
    gap: 10px;
    padding: 14px 18px;
    border-bottom: 1px solid #edf0f4;
    background: #fff;
}
.sr-search-field {
    display: flex;
    align-items: center;
    gap: 9px;
    min-width: 0;
    min-height: 42px;
    padding: 0 12px;
    border: 1px solid #e1e7ed;
    border-radius: 10px;
    background: #fff;
    color: #89948f;
}
.sr-search-field:focus-within {
    border-color: #0f9f78;
    box-shadow: 0 0 0 3px rgb(16 163 127 / 10%);
}
.sr-search-field input {
    width: 100%;
    min-width: 0;
    border: 0;
    outline: 0;
    background: transparent;
    color: #263832;
    font: inherit;
    font-size: 11px;
}
.sr-filter-field {
    display: grid;
    gap: 5px;
    color: #718078;
    font-size: 10px;
    font-weight: 700;
}
.sr-filter-field select {
    min-height: 42px;
    min-width: 0;
    padding: 0 10px;
    border: 1px solid #e1e7ed;
    border-radius: 10px;
    background: #fff;
    color: #344054;
    font: inherit;
    font-size: 11px;
}
.sr-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 13px 18px;
    border-top: 1px solid #edf0f4;
    background: #fff;
    color: #7b8783;
    font-size: 10px;
}
.sr-pagination > div {
    display: flex;
    align-items: center;
    gap: 9px;
}
.sr-pagination .sr-btn {
    min-height: 34px;
    padding: 0 10px;
    font-size: 10px;
}
.sr-page-indicator {
    color: #52615a;
    font-size: 10px;
    font-weight: 750;
    white-space: nowrap;
}
.sr-confirm-dialog footer .sr-primary:disabled,
.sr-process-modal .sr-footer .sr-primary:disabled {
    cursor: not-allowed;
    opacity: .52;
}
.sr-confirm-dialog footer .sr-primary svg {
    flex: 0 0 auto;
}
@media (max-width: 900px) {
    .sr-record-toolbar {
        grid-template-columns: minmax(0, 1fr) repeat(2, minmax(120px, 160px));
    }
    .sr-record-toolbar .sr-page-size { grid-column: 2 / -1; }
    .sr-preview-line { grid-template-columns: 1fr; }
    .sr-preview-breakdown { justify-content: flex-start; }
}
@media (max-width: 640px) {
    .sr-record-toolbar { grid-template-columns: 1fr 1fr; padding: 12px; }
    .sr-search-field { grid-column: 1 / -1; }
    .sr-record-toolbar .sr-page-size { grid-column: auto; }
    .sr-preview-heading { flex-direction: column; }
    .sr-preview-breakdown { display: grid; grid-template-columns: 1fr 1fr; }
    .sr-pagination { align-items: flex-start; flex-direction: column; }
    .sr-pagination > div { width: 100%; justify-content: space-between; }
    .sr-process-modal .sr-footer-actions .sr-primary { min-width: 0; }
}


.sr-load-more {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 18px;
    border-top: 1px solid #edf0f4;
    background: #fbfcfd;
    color: #7b8783;
    font-size: 10px;
}
.sr-load-more .sr-btn { min-height: 34px; padding: 0 12px; font-size: 10px; }
@media (max-width: 640px) {
    .sr-load-more { align-items: flex-start; flex-direction: column; }
}


/* Sales return form alignment: each field now has a dedicated label/control/help row. */
.sr-process-modal .sr-form-grid {
    display: grid !important;
    grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
    align-items: start !important;
    gap: 18px 16px !important;
}
.sr-process-modal .sr-field {
    display: flex !important;
    flex-direction: column !important;
    align-items: stretch !important;
    gap: 7px !important;
    min-width: 0 !important;
}
.sr-process-modal .sr-field-label {
    display: flex !important;
    align-items: center !important;
    min-height: 18px !important;
    margin: 0 !important;
    color: #344054 !important;
    font-size: 11px !important;
    font-weight: 700 !important;
    line-height: 18px !important;
}
.sr-process-modal .sr-field-label i {
    margin-left: 3px;
    color: #dc4545 !important;
    font-style: normal;
}
.sr-process-modal .sr-field > input,
.sr-process-modal .sr-field > select,
.sr-process-modal .sr-account-control > select {
    display: block !important;
    box-sizing: border-box !important;
    width: 100% !important;
    min-width: 0 !important;
    height: 44px !important;
    min-height: 44px !important;
    margin: 0 !important;
    padding: 0 13px !important;
    border: 1px solid #dfe5ec !important;
    border-radius: 10px !important;
    background-color: #fff !important;
    color: #263238 !important;
    font: inherit !important;
    font-size: 12px !important;
    line-height: normal !important;
    box-shadow: 0 1px 2px rgb(16 24 40 / 3%) !important;
}
.sr-process-modal .sr-field > input:focus,
.sr-process-modal .sr-field > select:focus,
.sr-process-modal .sr-account-control > select:focus {
    outline: 3px solid rgb(16 163 127 / 12%) !important;
    border-color: #0f9f78 !important;
}
.sr-process-modal .sr-field-help {
    min-height: 28px;
    margin: 0 !important;
    color: #84908b !important;
    font-size: 10px !important;
    font-weight: 500 !important;
    line-height: 14px !important;
}
.sr-process-modal .sr-account-field {
    grid-column: 1 / -1 !important;
    display: grid !important;
    grid-template-columns: minmax(210px, .75fr) minmax(0, 2fr) !important;
    align-items: center !important;
    gap: 18px !important;
    padding: 15px 16px !important;
    border: 1px solid #e5ece8 !important;
    border-radius: 12px !important;
    background: #f8fbf9 !important;
}
.sr-process-modal .sr-account-copy {
    display: flex;
    flex-direction: column;
    gap: 5px;
    min-width: 0;
}
.sr-process-modal .sr-account-copy .sr-field-help {
    min-height: 0;
}
.sr-process-modal .sr-account-control {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 0;
}
.sr-process-modal .sr-account-control .sr-field-help {
    min-height: 0;
}
.sr-process-modal .sr-field-hint {
    grid-column: 1 / -1;
}
@media (max-width: 1024px) {
    .sr-process-modal .sr-form-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    }
    .sr-process-modal .sr-account-field {
        grid-template-columns: minmax(180px, .8fr) minmax(0, 1.5fr) !important;
    }
}
@media (max-width: 760px) {
    .sr-process-modal .sr-form-grid {
        grid-template-columns: minmax(0, 1fr) !important;
        gap: 14px !important;
    }
    .sr-process-modal .sr-account-field {
        grid-template-columns: minmax(0, 1fr) !important;
        gap: 10px !important;
        padding: 13px !important;
    }
    .sr-process-modal .sr-field-help {
        min-height: 0;
    }
}

</style>
