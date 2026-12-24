<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

interface Props {
    userName?: string;
    userEmail?: string;
}
interface LocationOption {
    id: number;
    name: string;
    code?: string;
}
interface VariantOption {
    id: number;
    product_id: number;
    name: string;
    sku?: string | null;
    price: string | number;
    available: string | number;
    image_url?: string | null;
    image_alt?: string | null;
}
interface CustomerOption {
    id: number;
    customer_code: string;
    name: string;
    phone?: string | null;
    email?: string | null;
    company_name?: string | null;
    status: 'active' | 'inactive';
}

interface OrderItem {
    id: number;
    product_name: string;
    variant_name?: string | null;
    sku?: string | null;
    product_variant_id?: number;
    quantity: string | number;
    unit_price: string | number;
    line_total: string | number;
    fulfilled_quantity?: string | number;
    remaining_quantity?: string | number;
    created_at?: string;
    updated_at?: string;
}
interface OrderHistory {
    id: number;
    from_status?: string | null;
    to_status?: string | null;
    status?: string | null;
    note?: string | null;
    reason?: string | null;
    created_at?: string;
    actor?: { id?: number; name?: string | null } | null;
}
interface Fulfillment {
    id: number;
    reference?: string | null;
    status?: string | null;
    notes?: string | null;
    fulfilled_at?: string | null;
    created_at?: string;
    actor?: { name?: string | null } | null;
    items?: Array<{
        id: number;
        quantity: string | number;
        order_item?: OrderItem | null;
        orderItem?: OrderItem | null;
    }>;
}
interface SmsLog {
    id: number;
    event?: string | null;
    status?: string | null;
    recipient?: string | null;
    phone?: string | null;
    provider?: string | null;
    message?: string | null;
    error_message?: string | null;
    created_at?: string;
}
interface RiskAssessment {
    id: number;
    score: number;
    level: string;
    decision: string;
    signals?: Array<{ code: string; message: string; points: number }>;
    review_note?: string | null;
}
interface Shipment {
    id: number;
    provider: string;
    tracking_code?: string | null;
    status: string;
    recipient_address: string;
    cod_amount: string | number;
    last_error?: string | null;
    updated_at?: string | null;
}
interface CustomerCourierHistory {
    phone: string;
    orders_count: number;
    received_count: number;
    cancelled_count: number;
    returned_count: number;
    failed_count: number;
    active_count: number;
    without_courier_count: number;
    provider_breakdown: Array<{
        provider: string;
        shipments: number;
        delivered: number;
        returned: number;
        cancelled: number;
        active: number;
    }>;
    recent_orders: Array<{
        id: number;
        order_number: string;
        order_status: string;
        created_at?: string | null;
        grand_total: string | number;
        courier?: {
            provider: string;
            status: string;
            tracking_code?: string | null;
            last_checked_at?: string | null;
            sync_source?: string;
            last_error?: string | null;
        } | null;
    }>;
    sync: { refreshed: number; failed: number; unsupported: number };
    coverage_note: string;
    checked_at: string;
}
interface Order {
    id: number;
    order_number: string;
    status:
        | 'pending'
        | 'confirmed'
        | 'processing'
        | 'partially_fulfilled'
        | 'fulfilled'
        | 'shipped'
        | 'in_transit'
        | 'at_courier'
        | 'partially_delivered'
        | 'delivered'
        | 'delivery_failed'
        | 'returned'
        | 'cancelled';
    customer_name: string;
    customer_phone?: string | null;
    customer_email?: string | null;
    grand_total: string | number;
    subtotal?: string | number;
    discount_total?: string | number;
    tax_total?: string | number;
    shipping_total?: string | number;
    delivery_charge?: string | number;
    delivery_zone?: string | null;
    delivery_quote_snapshot?: Record<string, unknown> | null;
    payment_method?: string | null;
    payment_status?: string | null;
    payment_details?: Record<string, unknown> | null;
    currency?: string;
    channel?: string | null;
    notes?: string | null;
    cancellation_reason?: string | null;
    created_at: string;
    updated_at?: string;
    confirmed_at?: string | null;
    cancelled_at?: string | null;
    location_id?: number;
    location?: LocationOption;
    creator?: { id?: number; name?: string | null } | null;
    items?: OrderItem[];
    status_history?: OrderHistory[];
    statusHistory?: OrderHistory[];
    fulfillments?: Fulfillment[];
    risk_assessments?: RiskAssessment[];
    riskAssessments?: RiskAssessment[];
    shipments?: Shipment[];
    sms_logs?: SmsLog[];
    adjustments?: Array<{
        id: number; adjustment_number: string; reason: string;
        previous_total: string | number; new_total: string | number;
        financial_delta: string | number; settlement_status: string;
        created_at: string; actor?: { name?: string | null } | null;
        settlements?: Array<{ id: number; settlement_type: string; amount: string | number; reference?: string | null; financial_transaction_id?: number | null; created_at: string }>;
    }>;
    smsLogs?: SmsLog[];
}
const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
});
const rows = ref<Order[]>([]);
const locations = ref<LocationOption[]>([]);
const variants = ref<VariantOption[]>([]);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const notice = ref('');

type OrderToastKind = 'success' | 'error' | 'warning' | 'info';
interface OrderToast {
    id: number;
    kind: OrderToastKind;
    title: string;
    message: string;
}
const orderToasts = ref<OrderToast[]>([]);
let lifecycleRefreshTimer: ReturnType<typeof setInterval> | null = null;
let toastSequence = 0;
const toastTimers = new Map<number, ReturnType<typeof setTimeout>>();
function dismissOrderToast(id: number) {
    orderToasts.value = orderToasts.value.filter((toast) => toast.id !== id);
    const timer = toastTimers.get(id);
    if (timer) clearTimeout(timer);
    toastTimers.delete(id);
}
function pushOrderToast(kind: OrderToastKind, message: string) {
    const cleanMessage = String(message || '').trim();
    if (!cleanMessage) return;
    const id = ++toastSequence;
    const title = kind === 'success' ? 'Successful' : kind === 'error' ? 'Something went wrong' : kind === 'warning' ? 'Attention' : 'Information';
    orderToasts.value = [...orderToasts.value.slice(-3), { id, kind, title, message: cleanMessage }];
    const timer = setTimeout(() => dismissOrderToast(id), 5200);
    toastTimers.set(id, timer);
}
watch(notice, (message) => {
    if (!message) return;
    pushOrderToast('success', message);
    notice.value = '';
}, { flush: 'sync' });
watch(error, (message) => {
    if (!message) return;
    pushOrderToast('error', message);
    error.value = '';
}, { flush: 'sync' });
const search = ref('');
const status = ref('all');
const channel = ref('all');
const page = ref(1);
const lastPage = ref(1);
const total = ref(0);
const createOpen = ref(false);
const detail = ref<Order | null>(null);
const detailLoading = ref(false);
const confirmingOrderId = ref<number | null>(null);
const cancelTarget = ref<Order | null>(null);
const confirmTarget = ref<Order | null>(null);
type InputDialogKind = 'text' | 'textarea' | 'otp';
interface InputDialogOptions {
    kind: InputDialogKind;
    title: string;
    description: string;
    label: string;
    placeholder?: string;
    confirmLabel?: string;
    initialValue?: string;
    minLength?: number;
    maxLength?: number;
}
const inputDialog = ref<(InputDialogOptions & { value: string; validationError: string }) | null>(null);
let resolveInputDialog: ((value: string | null) => void) | null = null;
let inputDialogReturnFocus: HTMLElement | null = null;
watch(inputDialog, async (dialog) => {
    if (!dialog || typeof document === 'undefined') return;
    inputDialogReturnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    await nextTick();
    document.getElementById('orders-input-value')?.focus();
});
function requestInputDialog(options: InputDialogOptions): Promise<string | null> {
    if (resolveInputDialog) resolveInputDialog(null);
    return new Promise((resolve) => {
        resolveInputDialog = resolve;
        inputDialog.value = { ...options, value: options.initialValue ?? '', validationError: '' };
    });
}
function closeInputDialog() {
    const resolve = resolveInputDialog;
    resolveInputDialog = null;
    inputDialog.value = null;
    resolve?.(null);
    void nextTick(() => inputDialogReturnFocus?.focus());
}
function submitInputDialog() {
    const dialog = inputDialog.value;
    if (!dialog) return;
    const value = dialog.value.trim();
    if (dialog.kind === 'otp' && !/^\d{6}$/.test(value)) {
        dialog.validationError = 'Enter the 6-digit verification code.';
        return;
    }
    if (value.length < (dialog.minLength ?? 1)) {
        dialog.validationError = `Please enter at least ${dialog.minLength ?? 1} characters.`;
        return;
    }
    if (dialog.maxLength && value.length > dialog.maxLength) {
        dialog.validationError = `Please keep this within ${dialog.maxLength} characters.`;
        return;
    }
    const resolve = resolveInputDialog;
    resolveInputDialog = null;
    inputDialog.value = null;
    resolve?.(value);
    void nextTick(() => inputDialogReturnFocus?.focus());
}

const hasOpenOrderDialog = computed(() =>
    createOpen.value || !!detail.value || !!cancelTarget.value || !!confirmTarget.value || !!inputDialog.value,
);
let previousBodyOverflow = '';
watch(hasOpenOrderDialog, async (isOpen) => {
    if (typeof document === 'undefined') return;
    if (isOpen) {
        previousBodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        await nextTick();
        const dialogs = document.querySelectorAll<HTMLElement>('.orders-overlay [role="dialog"]');
        const activeDialog = dialogs.item(dialogs.length - 1);
        const initialTarget = activeDialog?.querySelector<HTMLElement>(
            '[autofocus], button:not(:disabled), input:not(:disabled), textarea:not(:disabled), select:not(:disabled), [tabindex]:not([tabindex="-1"])',
        );
        initialTarget?.focus();
    } else {
        document.body.style.overflow = previousBodyOverflow;
    }
});
function trapOrderDialogTab(event: KeyboardEvent) {
    if (event.key !== 'Tab' || !hasOpenOrderDialog.value || typeof document === 'undefined') return;
    const dialogs = document.querySelectorAll<HTMLElement>('.orders-overlay [role="dialog"]');
    const activeDialog = dialogs.item(dialogs.length - 1);
    if (!activeDialog) return;
    const focusable = Array.from(activeDialog.querySelectorAll<HTMLElement>(
        'a[href], button:not(:disabled), input:not(:disabled), textarea:not(:disabled), select:not(:disabled), [tabindex]:not([tabindex="-1"])',
    )).filter((element) => element.offsetParent !== null);
    if (!focusable.length) return;
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (event.shiftKey && (document.activeElement === first || !activeDialog.contains(document.activeElement))) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
}
const cancelReason = ref('');
const fulfillmentQuantities = ref<Record<number, string>>({});
const fulfillmentNotes = ref('');
const courierProvider = ref('steadfast');
const courierRecipientName = ref('');
const courierRecipientPhone = ref('');
const courierAddress = ref('');
const courierCod = ref('');
const courierDeliveryArea = ref('');
const manualCourierMode = ref(false);
const manualTrackingCode = ref('');
const manualCourierReason = ref('');
const smsEvent = ref('confirmed');
const smsDraft = ref('');
const smsPreview = computed(() => {
    const order = detail.value;
    if (!order) return '';
    const name = order.customer_name || 'Customer';
    const orderNo = order.order_number || `#${order.id}`;
    const templates: Record<string, string> = {
        confirmed: `Dear ${name}, your order ${orderNo} has been confirmed. Total: ${currency(
            order.grand_total,
        )}. Thank you for shopping with Madina Scale.`,
        processing: `Dear ${name}, your order ${orderNo} is now being prepared. We will update you when it is ready for delivery.`,
        delivered: `Dear ${name}, your order ${orderNo} has been marked delivered. Thank you for shopping with Madina Scale.`,
        cancelled: `Dear ${name}, your order ${orderNo} has been cancelled. Please contact our support team if you need assistance.`,
    };
    return smsDraft.value || templates[smsEvent.value] || templates.confirmed;
});
const riskLoading = ref(false);
const customerCourierHistory = ref<CustomerCourierHistory | null>(null);
const latestRiskAssessment = computed(() => {
    const assessments = detail.value?.risk_assessments || detail.value?.riskAssessments || [];
    return [...assessments].sort((a, b) => b.id - a.id)[0] ?? null;
});
const orderProductHighlights = computed(() => {
    const items = detail.value?.items || [];
    const names = [...new Set(items.map((item) => item.product_name).filter(Boolean))];
    return {
        names: names.slice(0, 2),
        remaining: Math.max(0, names.length - 2),
        lineCount: items.length,
    };
});
const courierHistoryLoading = ref(false);
const courierHistoryError = ref('');
const adjustmentReason = ref('');
const adjustmentDiscount = ref('');
const adjustmentDelivery = ref('');
const adjustmentPrices = ref<Record<number, string>>({});
const adjustmentSaving = ref(false);
const deliveryStatusTarget = ref('');
const deliveryStatusReason = ref('');
const deliveryStatusSaving = ref(false);
const settlementDrafts = ref<Record<number, { settlement_type: string; amount: string; financial_transaction_id: string; reference: string }>>({});
const settlementSavingId = ref<number | null>(null);
function prepareSettlementDrafts(order: Order | null) {
    if (!order?.adjustments) return;
    for (const entry of order.adjustments) {
        if (!settlementDrafts.value[entry.id]) settlementDrafts.value[entry.id] = {
            settlement_type: Number(entry.financial_delta) > 0 ? 'collection' : 'customer_credit',
            amount: '', financial_transaction_id: '', reference: '',
        };
    }
}


const locationId = ref('');
const customerName = ref('');
const customerId = ref<number | null>(null);
const customerSearch = ref('');
const customerOptions = ref<CustomerOption[]>([]);
const customerLoading = ref(false);
const customerPickerOpen = ref(false);
const customerLookupError = ref('');
const customerPhone = ref('');
const customerEmail = ref('');
const notes = ref('');
const promotionCode = ref('');
const lineVariantId = ref('');
const lineQuantity = ref('1');
const cart = ref<
    Array<{
        product_variant_id: number;
        quantity: number;
        name: string;
        sku?: string | null;
        price: number;
        available: number;
    }>
>([]);
const selectedVariant = computed(() =>
    variants.value.find((v) => String(v.id) === lineVariantId.value),
);
const productDropdownOpen = ref(false);
const subtotal = computed(() =>
    cart.value.reduce((sum, line) => sum + line.price * line.quantity, 0),
);
const stats = ref({ total: 0, active: 0, pending: 0, fulfilled: 0 });
const currency = (value: string | number) =>
    new Intl.NumberFormat('en-BD', {
        style: 'currency',
        currency: 'BDT',
        maximumFractionDigits: 2,
    }).format(Number(value) || 0);
const date = (value: string) =>
    new Intl.DateTimeFormat('en-BD', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));

const lifecycleStages = [
    { key: 'pending', label: 'Placed', icon: 'clipboard-check' },
    { key: 'confirmed', label: 'Confirmed', icon: 'badge-check' },
    { key: 'processing', label: 'Processing', icon: 'package' },
    { key: 'fulfilled', label: 'Ready for courier', icon: 'package-check' },
    { key: 'shipped', label: 'Shipped', icon: 'truck' },
    { key: 'in_transit', label: 'In transit', icon: 'route' },
    { key: 'at_courier', label: 'At courier', icon: 'warehouse' },
    { key: 'delivered', label: 'Delivered', icon: 'check-circle-2' },
];
const lifecycleIndex = computed(() => {
    const current = detail.value?.status;
    if (!current) return -1;
    const ranks: Record<string, number> = {
        pending: 0, confirmed: 1, processing: 2, partially_fulfilled: 2,
        fulfilled: 3, shipped: 4, in_transit: 5, at_courier: 6,
        partially_delivered: 6, delivered: 7, delivery_failed: 6,
        returned: 6, cancelled: -1,
    };
    return ranks[current] ?? -1;
});

const hasActiveCourierShipment = computed(() =>
    (detail.value?.shipments || []).some((shipment: any) =>
        !['failed', 'cancelled', 'returned'].includes(String(shipment.status || '').toLowerCase()),
    ),
);
const nextStageAction = computed(() => {
    const current = detail.value?.status;
    if (current === 'pending') return { label: 'Confirm order', icon: 'check-circle', kind: 'confirm' };
    if (current === 'confirmed') return { label: 'Send to Processing', icon: 'arrow-right-circle', kind: 'process' };
    if (current === 'processing' || current === 'partially_fulfilled') return { label: 'Ready for Courier', icon: 'package-check', kind: 'fulfill' };
    if (current === 'fulfilled' && !hasActiveCourierShipment.value) return { label: 'Shipped', icon: 'truck', kind: 'ship' };
    return null;
});
const availableDeliveryStatuses = computed(() => {
    const transitions: Record<string, Array<{ value: string; label: string }>> = {
        fulfilled: [{ value: 'shipped', label: 'Mark as shipped' }],
        partially_fulfilled: [{ value: 'shipped', label: 'Mark as shipped' }],
        shipped: [
            { value: 'in_transit', label: 'In transit' },
            { value: 'at_courier', label: 'At courier facility' },
            { value: 'delivery_failed', label: 'Delivery failed' },
            { value: 'returned', label: 'Returned to sender' },
        ],
        in_transit: [
            { value: 'at_courier', label: 'At courier facility' },
            { value: 'delivered', label: 'Delivered' },
            { value: 'delivery_failed', label: 'Delivery failed' },
            { value: 'returned', label: 'Returned to sender' },
        ],
        at_courier: [
            { value: 'delivered', label: 'Delivered' },
            { value: 'delivery_failed', label: 'Delivery failed' },
            { value: 'returned', label: 'Returned to sender' },
        ],
        delivery_failed: [
            { value: 'in_transit', label: 'Back in transit' },
            { value: 'at_courier', label: 'At courier facility' },
            { value: 'returned', label: 'Returned to sender' },
        ],
        partially_delivered: [
            { value: 'delivered', label: 'Complete delivery' },
            { value: 'returned', label: 'Returned to sender' },
        ],
    };
    return transitions[detail.value?.status || ''] || [];
});
const adjustmentDraftHasChanges = computed(() => {
    const order = detail.value;
    if (!order) return false;
    const itemChanged = (order.items || []).some((item) => {
        const value = adjustmentPrices.value[item.id];
        return value !== undefined && value !== '' && Number(value) !== Number(item.unit_price);
    });
    return adjustmentDiscount.value !== '' || adjustmentDelivery.value !== '' || itemChanged;
});
const adjustmentDraftSummary = computed(() => {
    const order = detail.value;
    if (!order) return [];
    const changedItems = (order.items || []).filter((item) => {
        const value = adjustmentPrices.value[item.id];
        return value !== undefined && value !== '' && Number(value) !== Number(item.unit_price);
    }).length;
    return [
        { label: 'Order discount', value: adjustmentDiscount.value === '' ? 'No change' : currency(adjustmentDiscount.value) },
        { label: 'Delivery charge', value: adjustmentDelivery.value === '' ? 'No change' : currency(adjustmentDelivery.value) },
        { label: 'Product prices changed', value: String(changedItems) },
    ];
});
const orderFulfillmentSummary = computed(() => {
    const items = detail.value?.items || [];
    const ordered = items.reduce((sum, item) => sum + Number(item.quantity || 0), 0);
    const fulfilled = items.reduce((sum, item) => sum + Number(item.fulfilled_quantity || 0), 0);
    return {
        ordered,
        fulfilled,
        remaining: Math.max(0, ordered - fulfilled),
        percent: ordered > 0 ? Math.min(100, (fulfilled / ordered) * 100) : 0,
    };
});
function csrf(): string {
    return (
        document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
            ?.content ?? ''
    );
}
async function api(url: string, init: RequestInit = {}) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...init,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(init.body
                ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() }
                : {}),
            ...init.headers,
        },
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const first = payload.errors
            ? Object.values(
                  payload.errors as Record<string, string[]>,
              ).flat()[0]
            : null;
        throw new Error(
            String(
                first ||
                    payload.message ||
                    `Request failed (${response.status}).`,
            ),
        );
    }
    return payload;
}
async function applyOrderAdjustment() {
    if (!detail.value || adjustmentSaving.value) return;
    if (adjustmentReason.value.trim().length < 5) {
        error.value = 'Enter an adjustment reason with at least 5 characters.';
        return;
    }
    const payload: Record<string, unknown> = { reason: adjustmentReason.value.trim() };
    if (adjustmentDiscount.value !== '') payload.discount_total = Number(adjustmentDiscount.value);
    if (adjustmentDelivery.value !== '') payload.delivery_charge = Number(adjustmentDelivery.value);
    const itemChanges = (detail.value.items || [])
        .filter((item) => adjustmentPrices.value[item.id] !== undefined && adjustmentPrices.value[item.id] !== ''
            && Number(adjustmentPrices.value[item.id]) !== Number(item.unit_price))
        .map((item) => ({ id: item.id, unit_price: Number(adjustmentPrices.value[item.id]) }));
    if (itemChanges.length) payload.items = itemChanges;
    if (payload.discount_total === undefined && payload.delivery_charge === undefined && !itemChanges.length) {
        error.value = 'Enter at least one changed price, discount or delivery charge.';
        return;
    }
    adjustmentSaving.value = true;
    error.value = '';
    try {
        const result = await api(`/api/v1/backend/orders/${detail.value.id}/adjustments`, {
            method: 'POST', body: JSON.stringify(payload),
        });
        detail.value = { ...detail.value, ...result.order };
        prepareSettlementDrafts(detail.value);
        adjustmentReason.value = '';
        adjustmentDiscount.value = '';
        adjustmentDelivery.value = '';
        adjustmentPrices.value = {};
        notice.value = result.message || 'Order adjustment recorded.';
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Could not apply order adjustment.';
    } finally {
        adjustmentSaving.value = false;
    }
}

async function settleOrderAdjustment(entry: NonNullable<Order['adjustments']>[number]) {
    if (!detail.value) return;
    const draft = settlementDrafts.value[entry.id];
    if (!draft || !draft.amount) { error.value = 'Enter the settlement amount.'; return; }
    settlementSavingId.value = entry.id;
    error.value = '';
    try {
        await api(`/api/v1/backend/orders/${detail.value.id}/adjustments/${entry.id}/settlements`, {
            method: 'POST',
            body: JSON.stringify({
                settlement_type: draft.settlement_type,
                amount: Number(draft.amount),
                financial_transaction_id: draft.financial_transaction_id ? Number(draft.financial_transaction_id) : null,
                reference: draft.reference || null,
            }),
        });
        const refreshed = await api(`/api/v1/backend/orders/${detail.value.id}`);
        detail.value = refreshed.data;
        prepareSettlementDrafts(detail.value);
        settlementDrafts.value[entry.id] = { ...draft, amount: '', financial_transaction_id: '', reference: '' };
        notice.value = 'Adjustment settlement recorded.';
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Could not reconcile adjustment.';
    } finally { settlementSavingId.value = null; }
}

async function load(target = page.value) {
    loading.value = true;
    error.value = '';
    try {
        const params = new URLSearchParams({
            page: String(target),
            per_page: '15',
            status: status.value,
            channel: channel.value,
            search: search.value.trim(),
        });
        const payload = await api(`/api/v1/backend/orders?${params}`);
        rows.value = payload.data || [];
        page.value = payload.current_page || target;
        lastPage.value = payload.last_page || 1;
        total.value = payload.total || 0;
        stats.value = payload.stats || {
            total: total.value,
            active: 0,
            pending: 0,
            fulfilled: 0,
        };
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to load orders.';
    } finally {
        loading.value = false;
    }
}
async function loadOptions() {
    try {
        const payload = await api(
            `/api/v1/backend/orders/options${locationId.value ? `?location_id=${locationId.value}` : ''}`,
        );
        locations.value = payload.locations || [];
        variants.value = payload.variants || [];
    } catch (e) {
        // Never leave a previous location's catalogue visible after a failed refresh.
        locations.value = [];
        variants.value = [];
        lineVariantId.value = '';
        error.value =
            e instanceof Error ? e.message : 'Unable to load order options.';
    }
}
async function searchCustomers() {
    customerLoading.value = true;
    customerLookupError.value = '';
    try {
        const term = customerSearch.value.trim();
        const query = new URLSearchParams({ status: 'active', per_page: '10' });
        if (term) query.set('search', term);
        const payload = await api(
            `/api/v1/backend/customers?${query.toString()}`,
        );
        customerOptions.value = Array.isArray(payload.data) ? payload.data : [];
        customerPickerOpen.value = true;
        if (!customerOptions.value.length) {
            customerLookupError.value = term
                ? 'No active customer found. You can enter a one-time customer instead.'
                : 'No active customers found yet.';
        }
    } catch (e) {
        customerLookupError.value =
            e instanceof Error ? e.message : 'Unable to search customers.';
    } finally {
        customerLoading.value = false;
    }
}
function chooseCustomer(customer: CustomerOption) {
    customerId.value = customer.id;
    customerName.value = customer.name;
    customerPhone.value = customer.phone || '';
    customerEmail.value = customer.email || '';
    customerSearch.value = `${customer.name}${
        customer.phone ? ` · ${customer.phone}` : ''
    }`;
    customerPickerOpen.value = false;
    customerLookupError.value = '';
}
function useOneTimeCustomer() {
    customerId.value = null;
    customerSearch.value = '';
    customerPickerOpen.value = false;
    customerOptions.value = [];
    customerLookupError.value = '';
    customerName.value = '';
    customerId.value = null;
    customerSearch.value = '';
    customerOptions.value = [];
    customerPickerOpen.value = false;
    customerLookupError.value = '';
    customerPhone.value = '';
    customerEmail.value = '';
}
function openCreate() {
    error.value = '';
    notice.value = '';
    customerName.value = '';
    customerPhone.value = '';
    customerEmail.value = '';
    notes.value = '';
    promotionCode.value = '';
    cart.value = [];
    lineVariantId.value = '';
    lineQuantity.value = '1';
    createOpen.value = true;
    void loadOptions();
}
watch(locationId, () => {
    variants.value = [];
    lineVariantId.value = '';
    void loadOptions();
});
function addLine() {
    const v = selectedVariant.value;
    const qty = Number(lineQuantity.value);
    if (!v) {
        error.value = 'Choose a product variant.';
        return;
    }
    if (!Number.isFinite(qty) || qty <= 0) {
        error.value = 'Quantity must be greater than zero.';
        return;
    }
    const available = Number(v.available);
    const existing = cart.value.find((l) => l.product_variant_id === v.id);
    const nextQty = qty + (existing?.quantity || 0);
    if (nextQty > available) {
        error.value = `Only ${available} units are available for ${v.name}.`;
        return;
    }
    if (existing) existing.quantity = nextQty;
    else
        cart.value.push({
            product_variant_id: v.id,
            quantity: qty,
            name: v.name,
            sku: v.sku,
            price: Number(v.price),
            available,
        });
    lineVariantId.value = '';
    lineQuantity.value = '1';
    error.value = '';
}
function removeLine(id: number) {
    cart.value = cart.value.filter((line) => line.product_variant_id !== id);
}
async function createOrder() {
    if (saving.value) return;
    if (!locationId.value || !customerName.value.trim() || !cart.value.length) {
        error.value =
            'Choose a location, select or enter a customer, and add at least one item.';
        return;
    }
    saving.value = true;
    error.value = '';
    try {
        const key = crypto.randomUUID();
        const payload = await api('/api/v1/backend/orders', {
            method: 'POST',
            body: JSON.stringify({
                idempotency_key: key,
                location_id: Number(locationId.value),
                customer_id: customerId.value,
                customer_name: customerName.value.trim(),
                customer_phone: customerPhone.value.trim() || null,
                customer_email: customerEmail.value.trim() || null,
                notes: notes.value.trim() || null,
                promotion_code: promotionCode.value.trim() || null,
                items: cart.value.map((line) => ({
                    product_variant_id: line.product_variant_id,
                    quantity: line.quantity,
                })),
            }),
        });
        createOpen.value = false;
        notice.value = `${payload.data.order_number} created and stock reserved.`;
        await load(1);
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to create order.';
    } finally {
        saving.value = false;
    }
}
async function refreshOpenOrderLifecycle() {
    const orderId = detail.value?.id;
    if (!orderId || detailLoading.value || saving.value || confirmingOrderId.value !== null) return;
    try {
        const payload = await api(`/api/v1/backend/orders/${orderId}`);
        if (detail.value?.id !== orderId) return;
        const previousStatus = detail.value.status;
        detail.value = payload.data;
        if (previousStatus !== payload.data.status) {
            void load(page.value);
            pushOrderToast('info', `Order status updated to ${String(payload.data.status).replace(/_/g, ' ')}.`);
        }
    } catch {
        // Keep the current modal usable during temporary network failures.
    }
}

async function openDetail(order: Order) {
    detailLoading.value = true;
    error.value = '';
    try {
        const payload = await api(`/api/v1/backend/orders/${order.id}`);
        detail.value = payload.data;
        customerCourierHistory.value = null;
        courierHistoryError.value = '';
        void refreshCustomerCourierHistory(false, false);
        deliveryStatusTarget.value = '';
        deliveryStatusReason.value = '';
        prepareSettlementDrafts(detail.value);
        const existingShipment = payload.data.shipments?.[0];
        courierRecipientName.value =
            existingShipment?.recipient_name ||
            payload.data.customer?.name ||
            payload.data.customer_name ||
            '';
        courierRecipientPhone.value =
            existingShipment?.recipient_phone ||
            payload.data.customer?.phone ||
            payload.data.customer_phone ||
            '';
        courierAddress.value =
            existingShipment?.recipient_address ||
            courierAddressFromOrder(payload.data);
        courierProvider.value =
            existingShipment?.provider ||
            courierProviderFromOrder(payload.data);
        courierCod.value =
            existingShipment?.cod_amount != null
                ? String(existingShipment.cod_amount)
                : courierCodFromOrder(payload.data);
        courierDeliveryArea.value = String(
            payload.data.delivery_quote_snapshot?.delivery_area_id ||
            payload.data.delivery_quote_snapshot?.area_id ||
            '',
        );
        manualCourierMode.value = false; manualTrackingCode.value = ''; manualCourierReason.value = '';
        smsEvent.value =
            payload.data.status === 'fulfilled'
                ? 'delivered'
                : payload.data.status === 'cancelled'
                  ? 'cancelled'
                  : 'confirmed';
        smsDraft.value = '';
        fulfillmentQuantities.value = {};
        fulfillmentNotes.value = '';
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to load order.';
    } finally {
        detailLoading.value = false;
    }
}
function confirmOrder(order: Order) {
    if (confirmingOrderId.value !== null) return;
    confirmTarget.value = order;
}
async function confirmSelectedOrder() {
    const order = confirmTarget.value;
    if (!order || confirmingOrderId.value !== null) return;
    confirmingOrderId.value = order.id;
    error.value = '';
    try {
        const payload = await api(
            `/api/v1/backend/orders/${order.id}/confirm`,
            {
                method: 'POST',
                body: '{}',
            },
        );
        notice.value = payload.message;
        confirmTarget.value = null;
        await load(page.value);
        if (detail.value?.id === order.id) await openDetail(order);
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to confirm order.';
    } finally {
        confirmingOrderId.value = null;
    }
}
async function fulfillOrder() {
    const order = detail.value;
    if (!order || saving.value) return;
    // Quantities are derived from the secured order snapshot and remaining
    // fulfillment ledger. Operators never re-enter quantities manually.
    const items = (order.items || [])
        .map((item) => {
            const remaining = Number(
                item.remaining_quantity ??
                Math.max(0, Number(item.quantity || 0) - Number(item.fulfilled_quantity || 0)),
            );
            return { sales_order_item_id: item.id, quantity: remaining };
        })
        .filter((item) => Number.isFinite(item.quantity) && item.quantity > 0);
    if (!items.length) {
        error.value = 'There are no remaining quantities to prepare for this order.';
        return;
    }
    saving.value = true;
    error.value = '';
    try {
        const payload = await api(`/api/v1/backend/orders/${order.id}/fulfill`, {
            method: 'POST',
            body: JSON.stringify({
                idempotency_key: crypto.randomUUID(),
                notes: 'Automatically fulfilled using the ordered quantities.',
                items,
            }),
        });
        notice.value = payload.message || 'All remaining order quantities are prepared. Order is Ready for Courier.';
        fulfillmentNotes.value = '';
        fulfillmentQuantities.value = {};
        await load(page.value);
        await openDetail(order);
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to prepare all order items.';
    } finally {
        saving.value = false;
    }
}

async function processOrder() {
    const order = detail.value;
    if (!order || order.status !== 'confirmed' || saving.value) return;
    saving.value = true;
    error.value = '';
    try {
        const payload = await api(`/api/v1/backend/orders/${order.id}/process`, {
            method: 'POST',
            body: '{}',
        });
        notice.value = payload.message || 'Order moved to Processing.';
        await load(page.value);
        await openDetail(order);
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to move order to Processing.';
    } finally {
        saving.value = false;
    }
}

async function advanceOrderStage() {
    const action = nextStageAction.value;
    const order = detail.value;
    if (!action || !order || saving.value) return;
    if (action.kind === 'confirm') {
        confirmOrder(order);
        return;
    }
    if (action.kind === 'process') {
        await processOrder();
        return;
    }
    if (action.kind === 'fulfill') {
        await fulfillOrder();
        return;
    }
    if (action.kind === 'ship') {
        if (manualCourierMode.value) await manualBookCourier();
        else await bookCourier();
    }
}
async function refreshCustomerCourierHistory(refreshProviders = false, showNotice = false) {
    const order = detail.value;
    if (!order || courierHistoryLoading.value) return;
    if (!order.customer_phone) {
        customerCourierHistory.value = null;
        courierHistoryError.value = 'No customer phone number is available for courier history lookup.';
        return;
    }
    courierHistoryLoading.value = true;
    courierHistoryError.value = '';
    try {
        const payload = await api(
            refreshProviders
                ? `/api/v1/backend/orders/${order.id}/customer-courier-history/refresh`
                : `/api/v1/backend/orders/${order.id}/customer-courier-history`,
            refreshProviders ? { method: 'POST', body: '{}' } : undefined,
        );
        if (detail.value?.id === order.id) {
            customerCourierHistory.value = payload.data;
        }
        if (showNotice) {
            notice.value = `Courier history refreshed · ${payload.data.sync?.refreshed || 0} live tracking checks.`;
        }
    } catch (e) {
        courierHistoryError.value = e instanceof Error
            ? e.message
            : 'Unable to refresh customer courier history.';
    } finally {
        courierHistoryLoading.value = false;
    }
}
async function assessRisk() {
    const order = detail.value;
    if (!order || riskLoading.value) return;
    riskLoading.value = true;
    error.value = '';
    try {
        await refreshCustomerCourierHistory(true, false);
        const payload = await api(
            `/api/v1/backend/orders/${order.id}/risk-assessment`,
            {
                method: 'POST',
                body: '{}',
            },
        );
        notice.value = `Risk assessment: ${payload.data.level} (${payload.data.score}/100).`;
        await openDetail(order);
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to assess order risk.';
    } finally {
        riskLoading.value = false;
    }
}
async function reviewRisk(assessment: RiskAssessment, decision: string) {
    const order = detail.value;
    if (!order) return;
    const note = await requestInputDialog({
        kind: 'textarea',
        title: decision === 'allow' ? 'Approve risk review' : 'Flag for verification',
        description: `Add an audit note for order ${order.order_number}. This note will be saved with the risk review.`,
        label: 'Review note',
        placeholder: 'Explain the decision and any checks performed…',
        confirmLabel: decision === 'allow' ? 'Approve review' : 'Save review',
        initialValue: decision === 'allow' ? 'Reviewed and approved' : 'Requires additional verification',
        minLength: 3,
        maxLength: 1000,
    });
    if (!note) return;
    try {
        await api(
            `/api/v1/backend/orders/risk-assessments/${assessment.id}/review`,
            {
                method: 'POST',
                body: JSON.stringify({ decision, review_note: note.trim() }),
            },
        );
        notice.value = 'Risk review saved.';
        await openDetail(order);
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to save risk review.';
    }
}
async function requestPhoneOtp() {
    const order = detail.value;
    if (!order) return;
    try {
        const payload = await api(
            `/api/v1/backend/orders/${order.id}/phone-verification/request`,
            {
                method: 'POST',
                body: '{}',
            },
        );
        notice.value = payload.message;
        const code = await requestInputDialog({
            kind: 'otp',
            title: 'Verify customer phone',
            description: `Enter the 6-digit verification code sent to ${order.customer_phone || 'the customer'}.`,
            label: 'Verification code',
            placeholder: '000000',
            confirmLabel: 'Verify phone',
            minLength: 6,
            maxLength: 6,
        });
        if (!code) return;
        await api(
            `/api/v1/backend/orders/${order.id}/phone-verification/verify`,
            {
                method: 'POST',
                body: JSON.stringify({ code }),
            },
        );
        notice.value = 'Customer phone verified.';
        await assessRisk();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to verify customer phone.';
    }
}
function courierAddressFromOrder(order: any): string {
    const customer = order?.customer || {};
    const quote = order?.delivery_quote_snapshot || {};
    const quoteAddress = quote?.recipient_address || quote?.address || quote?.delivery_address || '';
    const parts = [
        customer.address_line,
        customer.area,
        customer.district,
        customer.division,
        customer.postal_code,
    ].map((value) => String(value || '').trim()).filter(Boolean);
    return String(quoteAddress || parts.join(', ')).trim();
}
function courierProviderFromOrder(order: any): string {
    const candidate = String(
        order?.assigned_courier_code ||
        order?.customer_preferred_courier_code ||
        order?.system_recommended_courier_code ||
        'steadfast',
    ).toLowerCase().replace(/[^a-z]/g, '');
    if (candidate.includes('steadfast')) return 'steadfast';
    if (candidate.includes('redx')) return 'redx';
    if (candidate.includes('pathao')) return 'pathao';
    if (candidate.includes('carrybee')) return 'carrybee';
    if (candidate === 'custom') return 'custom';
    return 'steadfast';
}
function courierCodFromOrder(order: any): string {
    // The detail endpoint calculates this from recorded payment allocations.
    // balance_due already reflects advance/partial payments and grand_total
    // already includes the saved delivery charge (including any free-delivery rule).
    if (order?.balance_due != null) {
        return String(Number(order.balance_due || 0).toFixed(2));
    }
    const paymentStatus = String(order?.payment_status || '').toLowerCase();
    const paid = ['paid', 'fully_paid', 'settled', 'completed'].includes(paymentStatus);
    return paid ? '0' : String(Number(order?.grand_total || 0).toFixed(2));
}
async function bookCourier() {
    const order = detail.value;
    if (!order || saving.value) return;
    if (courierRecipientName.value.trim().length < 2 ||
        courierRecipientPhone.value.trim().length < 8 ||
        courierAddress.value.trim().length < 8) {
        error.value = 'Check the recipient name, mobile number and complete delivery address before booking.';
        return;
    }
    const codAmount = Number(courierCod.value || 0);
    if (!Number.isFinite(codAmount) || codAmount < 0 || codAmount > Number(order.grand_total || 0)) {
        error.value = 'COD amount must be between BDT 0 and the order grand total.';
        return;
    }
    if (courierProvider.value === 'redx' && Number(courierDeliveryArea.value) < 1) {
        error.value = 'Enter the REDX delivery area ID from your merchant area list.';
        return;
    }
    saving.value = true;
    error.value = '';
    try {
        const payload = await api(
            `/api/v1/backend/orders/${order.id}/shipments`,
            {
                method: 'POST',
                body: JSON.stringify({
                    provider: courierProvider.value,
                    idempotency_key: crypto.randomUUID(),
                    recipient_name: courierRecipientName.value.trim(),
                    recipient_phone: courierRecipientPhone.value.trim(),
                    recipient_address: courierAddress.value.trim(),
                    cod_amount: Number(courierCod.value || 0),
                    ...(courierProvider.value === 'redx' && courierDeliveryArea.value
                        ? { delivery_area: Number(courierDeliveryArea.value) }
                        : {}),
                }),
            },
        );
        notice.value = payload.message;
        await openDetail(order);
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to book courier shipment.';
    } finally {
        saving.value = false;
    }
}
async function manualBookCourier() {
    const order = detail.value;
    if (!order || saving.value) return;
    if (manualTrackingCode.value.trim().length < 4 || courierAddress.value.trim().length < 8 || manualCourierReason.value.trim().length < 10) {
        error.value = 'Enter a tracking/reference code, complete address and a reason of at least 10 characters.';
        return;
    }
    saving.value = true; error.value = '';
    try {
        const payload = await api(`/api/v1/backend/orders/${order.id}/shipments/manual`, {
            method: 'POST', body: JSON.stringify({
                idempotency_key: crypto.randomUUID(), tracking_code: manualTrackingCode.value.trim(),
                recipient_address: courierAddress.value.trim(), cod_amount: Number(courierCod.value || 0),
                reason: manualCourierReason.value.trim(),
            }),
        });
        notice.value = payload.message; manualTrackingCode.value = ''; manualCourierReason.value = ''; manualCourierMode.value = false;
        await openDetail(order);
    } catch (e) { error.value = e instanceof Error ? e.message : 'Unable to record manual courier booking.'; }
    finally { saving.value = false; }
}
async function requestCourierReturn(shipment: Shipment) {
    const order = detail.value;
    if (!order || saving.value) return;
    const reason = await requestInputDialog({
        kind: 'textarea',
        title: 'Request shipment return',
        description: `Provide a clear reason for requesting a return for tracking ${shipment.tracking_code || `#${shipment.id}`}.`,
        label: 'Return reason',
        placeholder: 'Describe why this shipment needs to be returned…',
        confirmLabel: 'Submit return request',
        minLength: 5,
        maxLength: 1000,
    });
    if (!reason) return;
    saving.value = true; error.value = '';
    try {
        const payload = await api(`/api/v1/backend/orders/${order.id}/shipments/${shipment.id}/return-request`, {
            method: 'POST', body: JSON.stringify({ reason: reason.trim(), idempotency_key: crypto.randomUUID() }),
        });
        notice.value = payload.message; await openDetail(order);
    } catch (e) { error.value = e instanceof Error ? e.message : 'Unable to submit courier return request.'; }
    finally { saving.value = false; }
}
async function sendOrderSms() {
    const order = detail.value;
    if (!order) return;
    try {
        const payload = await api(`/api/v1/backend/orders/${order.id}/sms`, {
            method: 'POST',
            body: JSON.stringify({ event: smsEvent.value }),
        });
        notice.value = payload.message;
        smsDraft.value = '';
        await openDetail(order);
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to send order SMS.';
    }
}
async function transitionDeliveryStatus() {
    const order = detail.value;
    const target = deliveryStatusTarget.value;
    if (!order || !target || deliveryStatusSaving.value) return;
    if (['returned', 'delivery_failed'].includes(target) && deliveryStatusReason.value.trim().length < 5) {
        error.value = 'Add a short reason before recording a delivery exception.';
        return;
    }
    deliveryStatusSaving.value = true;
    error.value = '';
    try {
        const payload = await api(`/api/v1/backend/orders/${order.id}/delivery-status`, {
            method: 'POST',
            body: JSON.stringify({ status: target, reason: deliveryStatusReason.value.trim() || null }),
        });
        detail.value = payload.data;
        deliveryStatusTarget.value = '';
        deliveryStatusReason.value = '';
        notice.value = payload.message || 'Delivery status updated.';
        await load(page.value);
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to update delivery status.';
    } finally {
        deliveryStatusSaving.value = false;
    }
}

async function cancelOrder() {
    const target = cancelTarget.value;
    if (!target || cancelReason.value.trim().length < 3) {
        error.value =
            'Please provide a cancellation reason (at least 3 characters).';
        return;
    }
    saving.value = true;
    try {
        const payload = await api(
            `/api/v1/backend/orders/${target.id}/cancel`,
            {
                method: 'POST',
                body: JSON.stringify({ reason: cancelReason.value.trim() }),
            },
        );
        notice.value = payload.message;
        cancelTarget.value = null;
        cancelReason.value = '';
        await load(page.value);
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to cancel order.';
    } finally {
        saving.value = false;
    }
}
watch([status, channel, search], () => {
    page.value = 1;
    void load(1);
});
onMounted(async () => {
    document.addEventListener('keydown', trapOrderDialogTab);
    void load(1);
    lifecycleRefreshTimer = setInterval(() => {
        if (detail.value) void refreshOpenOrderLifecycle();
    }, 15000);
    const params = new URLSearchParams(window.location.search);
    if (params.get('create') !== '1' || !params.get('customer_id')) return;

    // Conversion hand-off: use query data only to prefill the form; the order API
    // remains responsible for validating customer, location, stock and pricing.
    locationId.value = params.get('location_id') || '';
    openCreate();
    customerId.value = Number(params.get('customer_id')) || null;
    customerName.value = params.get('customer_name') || '';
    customerPhone.value = params.get('customer_phone') || '';
    customerEmail.value = params.get('customer_email') || '';
    customerSearch.value = customerName.value;
    notes.value = `Created from lead ${params.get('lead_code') || params.get('lead_id') || ''}`;
    await loadOptions();

    const interested = (params.get('interested_product') || '')
        .trim()
        .toLocaleLowerCase();
    if (interested && variants.value.length) {
        const match = variants.value.find((variant) => {
            const name = variant.name.trim().toLocaleLowerCase();
            return (
                name === interested ||
                name.includes(interested) ||
                interested.includes(name)
            );
        });
        if (match && Number(match.available) > 0) {
            cart.value = [
                {
                    product_variant_id: match.id,
                    quantity: 1,
                    name: match.name,
                    sku: match.sku,
                    price: Number(match.price),
                    available: Number(match.available),
                },
            ];
            notice.value = `Order draft prepared for ${customerName.value}. Review the suggested product and current catalogue price before creating the order.`;
        } else if (interested) {
            notice.value = `Customer details are ready. We couldn't confidently match “${params.get('interested_product')}" to an in-stock variant, so please choose the correct product from the live catalogue.`;
        }
    }
    // Remove the hand-off query so refresh/back navigation does not re-open a second draft.
    window.history.replaceState({}, '', window.location.pathname);
});
onBeforeUnmount(() => {
    if (lifecycleRefreshTimer) {
        clearInterval(lifecycleRefreshTimer);
        lifecycleRefreshTimer = null;
    }
    toastTimers.forEach((timer) => clearTimeout(timer));
    toastTimers.clear();
    if (typeof document !== 'undefined') {
        document.removeEventListener('keydown', trapOrderDialogTab);
        document.body.style.overflow = previousBodyOverflow;
    }
});
</script>

<template>
    <Head title="Orders Management" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <section class="orders-page order-master-page">
            <header class="orders-hero">
                <div>
                    <div class="orders-breadcrumb">
                        <a href="/backend/dashboard">Workspace</a
                        ><Icon name="chevron-right" :size="13" /><strong
                            >Orders</strong
                        >
                    </div>
                    <div class="orders-title">
                        <span class="orders-title-icon"
                            ><Icon name="shopping-bag" :size="24"
                        /></span>
                        <div>
                            <h1>Orders Management</h1>
                            <p>
                                Manage customer orders, inventory reservations
                                and order lifecycle.
                            </p>
                        </div>
                    </div>
                </div>
                <button class="orders-primary" @click="openCreate">
                    <Icon name="plus" :size="17" /> Create order
                </button>
            </header>
            <section
                class="orders-metrics"
                aria-label="Order performance overview"
            >
                <article class="orders-metric-card metric-total">
                    <div class="metric-card-top">
                        <span class="metric-label">Total orders</span
                        ><span class="metric-icon"
                            ><Icon name="shopping-bag" :size="19"
                        /></span>
                    </div>
                    <strong>{{ stats.total.toLocaleString('en-BD') }}</strong>
                    <span class="metric-foot"
                        >Across your accessible locations</span
                    >
                </article>
                <article class="orders-metric-card metric-active">
                    <div class="metric-card-top">
                        <span class="metric-label">Active orders</span
                        ><span class="metric-icon"
                            ><Icon name="check-circle" :size="19"
                        /></span>
                    </div>
                    <strong>{{ stats.active.toLocaleString('en-BD') }}</strong>
                    <span class="metric-foot"
                        >Pending, confirmed or in fulfillment</span
                    >
                </article>
                <article class="orders-metric-card metric-pending">
                    <div class="metric-card-top">
                        <span class="metric-label">Pending orders</span
                        ><span class="metric-icon"
                            ><Icon name="clock" :size="19"
                        /></span>
                    </div>
                    <strong>{{ stats.pending.toLocaleString('en-BD') }}</strong>
                    <span class="metric-foot">Waiting for confirmation</span>
                </article>
                <article class="orders-metric-card metric-fulfilled">
                    <div class="metric-card-top">
                        <span class="metric-label">Fulfilled orders</span
                        ><span class="metric-icon"
                            ><Icon name="file-check" :size="19"
                        /></span>
                    </div>
                    <strong>{{
                        stats.fulfilled.toLocaleString('en-BD')
                    }}</strong>
                    <span class="metric-foot">Completed order workflows</span>
                </article>
            </section>
            <section class="orders-panel">
                <div class="orders-panel-head">
                    <div>
                        <h2>Order register</h2>
                        <p>Search by order number, customer name or phone.</p>
                    </div>
                    <span class="orders-count"
                        >{{ total.toLocaleString('en-BD') }} matching
                        records</span
                    >
                </div>
                <div class="orders-toolbar">
                    <label class="orders-search"
                        ><Icon name="search" :size="18" /><input
                            v-model="search"
                            type="search"
                            placeholder="Search orders, customers or phone…"
                    /></label>
                    <label class="orders-filter"
                        ><span>Channel</span
                        ><select v-model="channel">
                            <option value="all">All channels</option>
                            <option value="storefront">
                                Online storefront
                            </option>
                            <option value="backoffice">Backoffice</option>
                            <option value="mobile_app">Mobile app</option>
                        </select></label
                    ><label class="orders-filter"
                        ><span>Status</span
                        ><select v-model="status">
                            <option value="all">All statuses</option>
                            <option value="pending">Pending</option>
                            <option value="confirmed">Confirmed</option>
                            <option value="processing">Processing</option>
                            <option value="partially_fulfilled">
                                Partially fulfilled
                            </option>
                            <option value="fulfilled">Ready for courier</option>
                            <option value="shipped">Shipped</option>
                            <option value="in_transit">In transit</option>
                            <option value="at_courier">At courier</option>
                            <option value="partially_delivered">Partially delivered</option>
                            <option value="delivered">Delivered</option>
                            <option value="delivery_failed">Delivery failed</option>
                            <option value="returned">Returned</option>
                            <option value="cancelled">Cancelled</option>
                        </select></label
                    >
                </div>
                <div class="orders-table-wrap">
                    <table class="orders-table">
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>Location</th>
                                <th>Channel</th>
                                <th>Items</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="loading">
                                <td colspan="9" class="orders-empty">
                                    Loading orders…
                                </td>
                            </tr>
                            <tr v-else-if="!rows.length">
                                <td colspan="9" class="orders-empty">
                                    <Icon
                                        name="package-open"
                                        :size="26"
                                    /><strong>No orders found</strong
                                    ><span
                                        >Create your first order or change the
                                        filters.</span
                                    >
                                </td>
                            </tr>
                            <tr
                                v-for="order in rows"
                                :key="order.id"
                                class="orders-clickable-row"
                                tabindex="0"
                                role="button"
                                :aria-label="`View order ${order.order_number}`"
                                @click="openDetail(order)"
                                @keydown.enter.prevent="openDetail(order)"
                                @keydown.space.prevent="openDetail(order)"
                            >
                                <td>
                                    <button
                                        class="orders-number"
                                        @click.stop="openDetail(order)"
                                    >
                                        {{ order.order_number }}</button
                                    ><small>#{{ order.id }}</small>
                                </td>
                                <td>
                                    <strong>{{ order.customer_name }}</strong
                                    ><small>{{
                                        order.customer_phone ||
                                        'No phone provided'
                                    }}</small>
                                </td>
                                <td>{{ order.location?.name || '—' }}</td>
                                <td>
                                    <span class="orders-channel-chip">{{
                                        (
                                            order.channel || 'backoffice'
                                        ).replaceAll('_', ' ')
                                    }}</span>
                                </td>
                                <td>
                                    {{ order.items?.length || 0 }}
                                    {{
                                        (order.items?.length || 0) === 1
                                            ? 'line'
                                            : 'lines'
                                    }}
                                </td>
                                <td class="orders-money">
                                    {{ currency(order.grand_total) }}
                                </td>
                                <td>
                                    <span
                                        class="orders-status"
                                        :class="`status-${order.status}`"
                                        >{{ order.status.replaceAll('_', ' ') }}</span
                                    >
                                </td>
                                <td>{{ date(order.created_at) }}</td>
                                <td>
                                    <div class="orders-row-actions">
                                        <button
                                            title="View order"
                                            @click.stop="openDetail(order)"
                                        >
                                            <Icon
                                                name="eye"
                                                :size="16"
                                            /></button
                                        ><button
                                            v-if="order.status === 'pending'"
                                            title="Confirm order"
                                            :disabled="
                                                confirmingOrderId === order.id
                                            "
                                            @click.stop="confirmOrder(order)"
                                        >
                                            <Icon
                                                name="check"
                                                :size="16"
                                            /></button
                                        ><button
                                            v-if="
                                                order.status === 'pending' ||
                                                order.status === 'confirmed'
                                            "
                                            title="Cancel order"
                                            @click.stop="
                                                cancelTarget = order;
                                                cancelReason = '';
                                            "
                                        >
                                            <Icon name="x" :size="16" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <footer class="orders-pagination">
                    <span>Page {{ page }} of {{ lastPage }}</span>
                    <div>
                        <button
                            :disabled="page <= 1 || loading"
                            @click="load(page - 1)"
                        >
                            Previous</button
                        ><button
                            :disabled="page >= lastPage || loading"
                            @click="load(page + 1)"
                        >
                            Next
                        </button>
                    </div>
                </footer>
            </section>
            <Teleport to="body">
                <div
                    v-if="createOpen"
                    class="orders-overlay orders-create-overlay"
                    @click.self="createOpen = false"
                    @keydown.esc="createOpen = false"
                >
                    <section
                        class="orders-dialog orders-create-dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="create-order-title"
                    >
                        <header class="orders-dialog-head orders-create-head">
                            <div class="orders-create-heading">
                                <span class="orders-create-icon"
                                    ><Icon name="shopping-bag" :size="21"
                                /></span>
                                <div>
                                    <span class="orders-eyebrow"
                                        >NEW TRANSACTION</span
                                    >
                                    <h2 id="create-order-title">
                                        Create order
                                    </h2>
                                    <p>
                                        Set up the customer, choose products,
                                        and reserve stock in one place.
                                    </p>
                                </div>
                            </div>
                            <button
                                class="orders-close"
                                @click="createOpen = false"
                                aria-label="Close create order"
                            >
                                <Icon name="x" :size="19" />
                            </button>
                        </header>

                        <main
                            class="orders-dialog-body orders-create-body"
                            aria-label="Create order workspace"
                        >
                            <section class="orders-create-section" aria-labelledby="create-customer-section-title">
                                <div class="orders-create-section-title">
                                    <span class="orders-create-section-icon"
                                        ><Icon name="user-round" :size="17"
                                    /></span>
                                    <div>
                                        <h3 id="create-customer-section-title">Customer & destination</h3>
                                        <p>
                                            Where the order will be fulfilled
                                            and who it belongs to.
                                        </p>
                                    </div>
                                </div>
                                <div class="orders-form-grid">
                                    <label>
                                        <span
                                            >Fulfillment location <i>*</i></span
                                        >
                                        <select v-model="locationId" required>
                                            <option value="">
                                                Select location
                                            </option>
                                            <option
                                                v-for="loc in locations"
                                                :key="loc.id"
                                                :value="String(loc.id)"
                                            >
                                                {{ loc.name
                                                }}{{
                                                    loc.code
                                                        ? ` · ${loc.code}`
                                                        : ''
                                                }}
                                            </option>
                                        </select>
                                    </label>
                                    <div
                                        class="orders-form-wide customer-picker"
                                    >
                                        <div class="orders-customer-search-field">
                                            <span class="orders-field-label">
                                                <Icon name="search" :size="13" />
                                                Find existing customer
                                            </span>
                                            <div class="customer-search-row">
                                                <input
                                                    v-model="customerSearch"
                                                    type="search"
                                                    aria-label="Search existing customers by name, phone, email or customer code"
                                                    placeholder="Search by name, phone, email or customer code"
                                                    @keydown.enter.prevent="
                                                        searchCustomers
                                                    "
                                                />
                                                <button
                                                    type="button"
                                                    class="customer-search-button"
                                                    :disabled="customerLoading"
                                                    @click="searchCustomers"
                                                >
                                                    <Icon
                                                        :name="
                                                            customerLoading
                                                                ? 'loader-circle'
                                                                : 'search'
                                                        "
                                                        :size="15"
                                                    />
                                                    {{
                                                        customerLoading
                                                            ? 'Searching…'
                                                            : 'Search'
                                                    }}
                                                </button>
                                            </div>
                                        </div>
                                        <div
                                            v-if="
                                                customerPickerOpen &&
                                                customerOptions.length
                                            "
                                            class="customer-results"
                                        >
                                            <button
                                                v-for="customer in customerOptions"
                                                :key="customer.id"
                                                type="button"
                                                class="customer-result"
                                                @click="
                                                    chooseCustomer(customer)
                                                "
                                            >
                                                <span class="customer-avatar"
                                                    ><Icon
                                                        name="user-round"
                                                        :size="17"
                                                /></span>
                                                <span
                                                    class="customer-result-main"
                                                >
                                                    <strong>{{
                                                        customer.name
                                                    }}</strong>
                                                    <small
                                                        >{{
                                                            customer.customer_code
                                                        }}<template
                                                            v-if="
                                                                customer.phone
                                                            "
                                                        >
                                                            ·
                                                            {{
                                                                customer.phone
                                                            }}</template
                                                        ></small
                                                    >
                                                </span>
                                                <span
                                                    class="customer-result-meta"
                                                >
                                                    <small>{{
                                                        customer.email ||
                                                        'No email'
                                                    }}</small>
                                                    <Icon
                                                        name="arrow-up-left"
                                                        :size="15"
                                                    />
                                                </span>
                                            </button>
                                        </div>
                                        <p
                                            v-if="customerLookupError"
                                            class="customer-lookup-message"
                                        >
                                            {{ customerLookupError }}
                                        </p>
                                        <div
                                            v-if="customerId"
                                            class="customer-selected"
                                        >
                                            <Icon
                                                name="check-circle-2"
                                                :size="15"
                                            />
                                            <span
                                                >Linked to customer record</span
                                            >
                                            <button
                                                type="button"
                                                @click="useOneTimeCustomer"
                                            >
                                                Use one-time customer
                                            </button>
                                        </div>
                                        <button
                                            v-else
                                            type="button"
                                            class="customer-manual-toggle"
                                            @click="customerPickerOpen = false"
                                        >
                                            <Icon
                                                name="user-round-pen"
                                                :size="14"
                                            />
                                            Enter a one-time customer instead
                                        </button>
                                    </div>
                                    <label>
                                        <span>Customer name <i>*</i></span>
                                        <input
                                            v-model="customerName"
                                            required
                                            maxlength="160"
                                            placeholder="Customer or company name"
                                        />
                                    </label>
                                    <label>
                                        <span
                                            ><Icon name="phone" :size="13" />
                                            Phone</span
                                        >
                                        <input
                                            v-model="customerPhone"
                                            maxlength="40"
                                            inputmode="tel"
                                            placeholder="+880..."
                                        />
                                    </label>
                                    <label>
                                        <span
                                            ><Icon name="mail" :size="13" />
                                            Email</span
                                        >
                                        <input
                                            v-model="customerEmail"
                                            type="email"
                                            maxlength="190"
                                            placeholder="name@example.com"
                                        />
                                    </label>
                                    <label>
                                        <span
                                            ><Icon
                                                name="ticket-percent"
                                                :size="13"
                                            />
                                            Promotion / coupon code</span
                                        >
                                        <input
                                            v-model="promotionCode"
                                            type="text"
                                            maxlength="60"
                                            autocomplete="off"
                                            placeholder="Enter a promotion code (optional)"
                                        />
                                    </label>
                                    <label class="orders-form-wide">
                                        <span
                                            ><Icon
                                                name="notebook-pen"
                                                :size="13"
                                            />
                                            Internal notes</span
                                        >
                                        <textarea
                                            v-model="notes"
                                            rows="2"
                                            maxlength="5000"
                                            placeholder="Delivery instructions or internal context..."
                                        />
                                    </label>
                                </div>
                            </section>

                            <section
                                class="orders-create-section orders-create-products"
                                aria-labelledby="create-items-section-title"
                            >
                                <div class="orders-create-section-title">
                                    <span class="orders-create-section-icon"
                                        ><Icon name="package" :size="17"
                                    /></span>
                                    <div>
                                        <h3 id="create-items-section-title">Order items</h3>
                                        <p>
                                            Browse products in this location
                                            inventory, including out-of-stock
                                            items.
                                        </p>
                                    </div>
                                    <span class="orders-create-count"
                                        >{{ cart.length }}
                                        {{
                                            cart.length === 1 ? 'item' : 'items'
                                        }}</span
                                    >
                                </div>
                                <div class="orders-add-line">
                                    <label
                                        class="orders-form-wide orders-product-picker"
                                    >
                                        <span>Product / variant <i>*</i></span>
                                        <button
                                            type="button"
                                            class="orders-product-picker-trigger"
                                            :disabled="!locationId"
                                            :aria-expanded="productDropdownOpen"
                                            @click="
                                                productDropdownOpen =
                                                    !productDropdownOpen
                                            "
                                        >
                                            <span class="orders-product-thumb">
                                                <img
                                                    v-if="
                                                        selectedVariant?.image_url
                                                    "
                                                    :src="
                                                        selectedVariant.image_url
                                                    "
                                                    :alt="
                                                        selectedVariant.image_alt ||
                                                        selectedVariant.name
                                                    "
                                                    loading="lazy"
                                                />
                                                <Icon
                                                    v-else
                                                    name="package"
                                                    :size="22"
                                                />
                                            </span>
                                            <span
                                                class="orders-product-trigger-copy"
                                            >
                                                <strong>{{
                                                    selectedVariant?.name ||
                                                    (locationId
                                                        ? 'Choose a product variant'
                                                        : 'Select a location first')
                                                }}</strong>
                                                <small v-if="selectedVariant">{{
                                                    selectedVariant.sku ||
                                                    'SKU not set'
                                                }}</small>
                                                <small v-else
                                                    >Browse products with price
                                                    and stock details</small
                                                >
                                            </span>
                                            <span
                                                v-if="selectedVariant"
                                                class="orders-product-trigger-price"
                                            >
                                                {{
                                                    currency(
                                                        selectedVariant.price,
                                                    )
                                                }}
                                                <small
                                                    >{{
                                                        Number(
                                                            selectedVariant.available,
                                                        ) || 0
                                                    }}
                                                    in stock</small
                                                >
                                            </span>
                                            <Icon
                                                :name="
                                                    productDropdownOpen
                                                        ? 'chevron-up'
                                                        : 'chevron-down'
                                                "
                                                :size="18"
                                            />
                                        </button>
                                        <div
                                            v-if="
                                                productDropdownOpen &&
                                                locationId
                                            "
                                            class="orders-product-options"
                                        >
                                            <button
                                                v-for="variant in variants"
                                                :key="variant.id"
                                                type="button"
                                                class="orders-product-option"
                                                :class="{
                                                    'is-selected':
                                                        String(variant.id) ===
                                                        lineVariantId,
                                                }"
                                                @click="
                                                    lineVariantId = String(
                                                        variant.id,
                                                    );
                                                    productDropdownOpen = false;
                                                "
                                            >
                                                <span
                                                    class="orders-product-thumb"
                                                >
                                                    <img
                                                        v-if="variant.image_url"
                                                        :src="variant.image_url"
                                                        :alt="
                                                            variant.image_alt ||
                                                            variant.name
                                                        "
                                                        loading="lazy"
                                                    />
                                                    <Icon
                                                        v-else
                                                        name="package"
                                                        :size="22"
                                                    />
                                                </span>
                                                <span
                                                    class="orders-product-option-copy"
                                                >
                                                    <strong>{{
                                                        variant.name
                                                    }}</strong>
                                                    <small>{{
                                                        variant.sku ||
                                                        'SKU not set'
                                                    }}</small>
                                                    <span
                                                        class="orders-product-stock"
                                                        :class="{
                                                            'is-low':
                                                                Number(
                                                                    variant.available,
                                                                ) <= 5,
                                                            'is-empty':
                                                                Number(
                                                                    variant.available,
                                                                ) <= 0,
                                                        }"
                                                    >
                                                        <Icon
                                                            name="boxes"
                                                            :size="13"
                                                        />
                                                        {{
                                                            Number(
                                                                variant.available,
                                                            ) || 0
                                                        }}
                                                        available
                                                    </span>
                                                </span>
                                                <span
                                                    class="orders-product-option-price"
                                                >
                                                    <strong>{{
                                                        currency(variant.price)
                                                    }}</strong>
                                                    <small>Unit price</small>
                                                    <Icon
                                                        v-if="
                                                            String(
                                                                variant.id,
                                                            ) === lineVariantId
                                                        "
                                                        name="check-circle-2"
                                                        :size="17"
                                                    />
                                                </span>
                                            </button>
                                            <div
                                                v-if="!variants.length"
                                                class="orders-product-no-options"
                                            >
                                                <Icon
                                                    name="package-x"
                                                    :size="20"
                                                />
                                                No products are recorded in this
                                                location’s inventory.
                                            </div>
                                        </div>
                                    </label>
                                    <label>
                                        <span>Quantity <i>*</i></span>
                                        <input
                                            v-model="lineQuantity"
                                            type="number"
                                            min="0.0001"
                                            step="0.0001"
                                            inputmode="decimal"
                                            :disabled="!selectedVariant"
                                        />
                                    </label>
                                    <button
                                        class="orders-primary orders-add-item-button"
                                        @click="addLine"
                                        :disabled="!selectedVariant"
                                    >
                                        <Icon name="plus" :size="16" /> Add item
                                    </button>
                                </div>

                                <div class="orders-cart">
                                    <div
                                        v-if="!cart.length"
                                        class="orders-cart-empty"
                                    >
                                        <span class="orders-cart-empty-icon"
                                            ><Icon
                                                name="package-open"
                                                :size="24"
                                        /></span>
                                        <strong>Your order is empty</strong>
                                        <span
                                            >Select a product variant above, set
                                            the quantity, then click “Add
                                            item”.</span
                                        >
                                    </div>
                                    <div
                                        v-for="line in cart"
                                        :key="line.product_variant_id"
                                        class="orders-cart-line"
                                    >
                                        <span class="orders-cart-product-icon"
                                            ><Icon name="package" :size="17"
                                        /></span>
                                        <div class="orders-cart-product">
                                            <strong>{{ line.name }}</strong>
                                            <small
                                                >{{ line.sku || 'No SKU' }} ·
                                                {{ line.quantity }} ×
                                                {{
                                                    currency(line.price)
                                                }}</small
                                            >
                                        </div>
                                        <strong
                                            class="orders-cart-line-total"
                                            >{{
                                                currency(
                                                    line.quantity * line.price,
                                                )
                                            }}</strong
                                        >
                                        <button
                                            class="orders-remove-item"
                                            @click="
                                                removeLine(
                                                    line.product_variant_id,
                                                )
                                            "
                                            aria-label="Remove item"
                                            title="Remove item"
                                        >
                                            <Icon name="trash-2" :size="16" />
                                        </button>
                                    </div>
                                </div>

                                <div class="orders-total">
                                    <div>
                                        <span
                                            ><Icon name="receipt" :size="15" />
                                            Order subtotal</span
                                        >
                                        <small
                                            >Prices use the current product
                                            catalog.</small
                                        >
                                    </div>
                                    <strong>{{ currency(subtotal) }}</strong>
                                </div>
                            </section>
                        </main>

                        <footer
                            class="orders-dialog-footer orders-create-footer"
                        >
                            <div class="orders-create-footer-note">
                                <Icon name="shield-check" :size="16" />
                                <span
                                    >Stock is reserved automatically when the
                                    order is saved.</span
                                >
                            </div>
                            <div>
                                <button
                                    class="orders-secondary"
                                    @click="createOpen = false"
                                >
                                    <Icon name="x" :size="15" /> Cancel
                                </button>
                                <button
                                    class="orders-primary"
                                    :disabled="
                                        saving ||
                                        !cart.length ||
                                        !locationId ||
                                        !customerName.trim()
                                    "
                                    @click="createOrder"
                                >
                                    <Icon
                                        :name="
                                            saving
                                                ? 'loader-circle'
                                                : 'shield-check'
                                        "
                                        :size="16"
                                    />
                                    {{
                                        saving
                                            ? 'Creating order...'
                                            : 'Create order & reserve stock'
                                    }}
                                </button>
                            </div>
                        </footer>
                    </section>
                </div>
            </Teleport>
            <Teleport to="body">
                <div
                    v-if="detail || detailLoading"
                    class="orders-overlay orders-detail-overlay"
                    @click.self="detail = null"
                    @keydown.esc="detail = null"
                >
                    <section
                        class="orders-dialog orders-detail-dialog"
                        @click.stop
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="order-detail-title"
                    >
                        <header class="orders-detail-head">
                            <div class="orders-detail-heading">
                                <span class="orders-eyebrow"
                                    >ORDER WORKSPACE · #{{
                                        detail?.id ?? '—'
                                    }}</span
                                >
                                <h2 id="order-detail-title">
                                    {{
                                        detail?.order_number || 'Loading order…'
                                    }}
                                </h2>
                                <p>
                                    Complete order record, fulfillment, delivery
                                    and customer activity in one place.
                                </p>
                            </div>
                            <div
                                v-if="detail"
                                class="orders-detail-head-actions"
                            >
                                <span
                                    class="orders-status orders-detail-status"
                                    :class="`status-${detail.status}`"
                                    ><span class="orders-status-dot" />{{
                                        detail.status.replaceAll('_', ' ')
                                    }}</span
                                >
                                <button
                                    class="orders-close"
                                    @click="detail = null"
                                    aria-label="Close order details"
                                >
                                    ×
                                </button>
                            </div>
                            <button
                                v-else
                                class="orders-close"
                                @click="detail = null"
                                aria-label="Close order details"
                            >
                                ×
                            </button>
                        </header>
                        <div v-if="detailLoading" class="orders-detail-loading">
                            <span class="orders-spinner" /> Loading full order
                            record…
                        </div>
                        <main
                            v-else-if="detail"
                            class="orders-dialog-body orders-detail-body"
                            aria-label="Order details workspace"
                        >
                            <section class="orders-detail-summary">
                                <div class="orders-detail-total">
                                    <span class="orders-summary-label"
                                        ><Icon name="wallet" :size="14" /> Order
                                        total</span
                                    ><strong>{{
                                        currency(detail.grand_total)
                                    }}</strong
                                    ><small
                                        >BDT ·
                                        {{ detail.items?.length || 0 }} line
                                        items</small
                                    >
                                </div>
                                <div class="orders-summary-stat">
                                    <span class="orders-summary-label"
                                        ><Icon name="user" :size="14" />
                                        Customer</span
                                    ><strong>{{ detail.customer_name }}</strong
                                    ><small>{{
                                        detail.customer_phone || 'No phone'
                                    }}</small>
                                </div>
                                <div class="orders-summary-stat">
                                    <span class="orders-summary-label"
                                        ><Icon name="file-check" :size="14" />
                                        Items fulfilled</span
                                    ><strong
                                        >{{
                                            (detail.items || [])
                                                .reduce(
                                                    (sum, item) =>
                                                        sum +
                                                        Number(
                                                            item.fulfilled_quantity ||
                                                                0,
                                                        ),
                                                    0,
                                                )
                                                .toLocaleString('en-BD', {
                                                    maximumFractionDigits: 4,
                                                })
                                        }}
                                        /
                                        {{
                                            (detail.items || [])
                                                .reduce(
                                                    (sum, item) =>
                                                        sum +
                                                        Number(
                                                            item.quantity || 0,
                                                        ),
                                                    0,
                                                )
                                                .toLocaleString('en-BD', {
                                                    maximumFractionDigits: 4,
                                                })
                                        }}</strong
                                    ><small
                                        >Prepared / handed over · ordered
                                        units</small
                                    >
                                </div>
                                <div class="orders-summary-stat">
                                    <span class="orders-summary-label"
                                        ><Icon name="clock" :size="14" />
                                        Created</span
                                    ><strong>{{
                                        date(detail.created_at)
                                    }}</strong
                                    ><small>{{
                                        detail.creator?.name
                                            ? `By ${detail.creator.name}`
                                            : 'Order creator'
                                    }}</small>
                                </div>
                                <div class="orders-summary-stat orders-summary-product-highlight">
                                    <span class="orders-summary-label">
                                        <Icon name="package" :size="14" /> Products
                                    </span>
                                    <strong v-if="orderProductHighlights.names.length" class="orders-summary-product-names">
                                        {{ orderProductHighlights.names.join(' · ') }}
                                    </strong>
                                    <strong v-else>Not available</strong>
                                    <small>
                                        {{ orderProductHighlights.lineCount }} order lines
                                        <template v-if="orderProductHighlights.remaining">
                                            · +{{ orderProductHighlights.remaining }} more products
                                        </template>
                                    </small>
                                </div>
                                <div class="orders-summary-stat orders-summary-fraud-highlight">
                                    <span class="orders-summary-label">
                                        <Icon name="shield-check" :size="14" /> Fraud risk
                                    </span>
                                    <strong v-if="latestRiskAssessment" class="orders-fraud-score" :class="`risk-${String(latestRiskAssessment.level).toLowerCase()}`">
                                        {{ latestRiskAssessment.score }}<small>/100</small>
                                    </strong>
                                    <strong v-else class="orders-fraud-unassessed">Not assessed</strong>
                                    <small v-if="latestRiskAssessment">
                                        {{ latestRiskAssessment.level }} · {{ latestRiskAssessment.decision.replaceAll('_', ' ') }}
                                    </small>
                                    <small v-else>Run assessment below</small>
                                </div>
                            </section>

                            <section class="orders-lifecycle-card orders-lifecycle-card--advanced" aria-label="Order lifecycle overview">
                                <div class="orders-lifecycle-top">
                                    <div>
                                        <span class="orders-lifecycle-kicker">ORDER LIFECYCLE</span>
                                        <strong>Fulfilment & delivery progress</strong>
                                        <small>Inventory handover and customer delivery are tracked as separate milestones.</small>
                                    </div>
                                    <div class="orders-lifecycle-head-actions">
                                        <span class="orders-lifecycle-current" :class="`status-${detail.status}`">
                                            {{ detail.status.replaceAll('_', ' ') }}
                                        </span>
                                        <button type="button" class="orders-lifecycle-refresh" :disabled="detailLoading" @click.stop="openDetail(detail)">
                                            <Icon :name="detailLoading ? 'loader-circle' : 'refresh-cw'" :size="13" />
                                            Refresh
                                        </button>
                                    </div>
                                </div>

                                <div class="orders-lifecycle-track" :class="{ 'is-cancelled': detail.status === 'cancelled' }">
                                    <div
                                        v-for="(stage, index) in lifecycleStages"
                                        :key="stage.key"
                                        class="orders-lifecycle-stage"
                                        :class="{
                                            'is-reached': index <= lifecycleIndex,
                                            'is-current': index === lifecycleIndex,
                                        }"
                                    >
                                        <span class="orders-lifecycle-stage-marker">
                                            <Icon :name="stage.icon" :size="15" />
                                        </span>
                                        <span class="orders-lifecycle-stage-label">{{ stage.label }}</span>
                                        <span v-if="index < lifecycleIndex" class="orders-lifecycle-stage-check">
                                            <Icon name="check" :size="11" />
                                        </span>
                                    </div>
                                </div>

                                <div v-if="['returned', 'delivery_failed', 'cancelled'].includes(detail.status)" class="orders-lifecycle-terminal" :class="`is-${detail.status}`">
                                    <Icon :name="detail.status === 'returned' ? 'package-x' : 'alert-triangle'" :size="16" />
                                    <div>
                                        <strong>{{ detail.status === 'returned' ? 'Shipment returned' : detail.status === 'delivery_failed' ? 'Delivery exception' : 'Order cancelled' }}</strong>
                                        <span>{{ detail.status === 'cancelled' ? (detail.cancellation_reason || 'This order was cancelled.') : 'Review the courier event and order timeline for the recorded reason and next action.' }}</span>
                                    </div>
                                </div>
                                <div v-else-if="detail.status === 'fulfilled'" class="orders-lifecycle-note">
                                    <Icon name="package-check" :size="16" />
                                    <span>All order units have been prepared and handed over from inventory. Customer delivery is not yet confirmed.</span>
                                </div>

                                <div class="orders-lifecycle-meta">
                                    <span><Icon name="clock-3" :size="13" /> Placed {{ date(detail.created_at) }}</span>
                                    <span v-if="detail.confirmed_at"><Icon name="badge-check" :size="13" /> Confirmed {{ date(detail.confirmed_at) }}</span>
                                    <span><Icon name="refresh-cw" :size="13" /> Updated {{ detail.updated_at ? date(detail.updated_at) : '—' }}</span>
                                </div>

                                <div v-if="detail.shipments?.length && ['fulfilled', 'shipped', 'in_transit', 'at_courier'].includes(detail.status)" class="orders-lifecycle-note is-muted">
                                    <Icon name="radio-tower" :size="15" />
                                    <span>Shipped, In Transit, At Courier and Delivered are synchronized from the courier partner's verified tracking events.</span>
                                </div>
                                <div v-else-if="['fulfilled', 'partially_fulfilled'].includes(detail.status) && !detail.shipments?.length" class="orders-lifecycle-note is-muted">
                                    <Icon name="truck" :size="15" />
                                    <span>Book or record a courier shipment to enable delivery-stage tracking.</span>
                                </div>
                            </section>

                            <div class="orders-detail-grid">
                                <section
                                    class="orders-detail-card orders-detail-customer"
                                >
                                    <div class="orders-section-heading">
                                        <span class="orders-section-icon"
                                            ><Icon name="user" :size="17"
                                        /></span>
                                        <div>
                                            <h3>Customer & Destination</h3>
                                            <p>
                                                Contact details captured on this
                                                order
                                            </p>
                                        </div>
                                    </div>
                                    <dl
                                        class="orders-info-grid orders-customer-info-grid"
                                    >
                                        <div class="orders-customer-primary">
                                            <dt>
                                                <Icon name="user" :size="12" />
                                                Customer
                                            </dt>
                                            <dd>
                                                {{
                                                    detail.customer_name ||
                                                    'Not recorded'
                                                }}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>
                                                <Icon name="phone" :size="12" />
                                                Phone
                                            </dt>
                                            <dd>
                                                <a
                                                    v-if="detail.customer_phone"
                                                    :href="`tel:${detail.customer_phone}`"
                                                    >{{
                                                        detail.customer_phone
                                                    }}</a
                                                ><span
                                                    v-else
                                                    class="orders-field-missing"
                                                    >Not provided</span
                                                >
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>
                                                <Icon name="mail" :size="12" />
                                                Email
                                            </dt>
                                            <dd>
                                                <a
                                                    v-if="detail.customer_email"
                                                    :href="`mailto:${detail.customer_email}`"
                                                    >{{
                                                        detail.customer_email
                                                    }}</a
                                                ><span
                                                    v-else
                                                    class="orders-field-missing"
                                                    >Not provided</span
                                                >
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>
                                                <Icon
                                                    name="map-pin"
                                                    :size="12"
                                                />
                                                Fulfillment location
                                            </dt>
                                            <dd>
                                                {{
                                                    detail.location?.name ||
                                                    'Location #' +
                                                        (detail.location_id ??
                                                            '—')
                                                }}
                                                <small
                                                    v-if="detail.location?.code"
                                                    >·
                                                    {{
                                                        detail.location.code
                                                    }}</small
                                                >
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>
                                                <Icon
                                                    name="shopping-bag"
                                                    :size="12"
                                                />
                                                Order channel
                                            </dt>
                                            <dd>
                                                <span
                                                    class="orders-channel-chip"
                                                    >{{
                                                        (
                                                            detail.channel ||
                                                            'backoffice'
                                                        ).replaceAll('_', ' ')
                                                    }}</span
                                                >
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>
                                                <Icon name="clock" :size="12" />
                                                Last updated
                                            </dt>
                                            <dd>
                                                {{
                                                    detail.updated_at
                                                        ? date(
                                                              detail.updated_at,
                                                          )
                                                        : 'Not available'
                                                }}
                                            </dd>
                                        </div>
                                    </dl>
                                    <div
                                        v-if="detail.notes"
                                        class="orders-note-block"
                                    >
                                        <span
                                            ><Icon name="bookmark" :size="13" />
                                            Order notes / delivery
                                            instructions</span
                                        >
                                        <p>{{ detail.notes }}</p>
                                    </div>
                                    <div
                                        v-if="detail.cancellation_reason"
                                        class="orders-note-block orders-note-danger"
                                    >
                                        <span
                                            ><Icon
                                                name="alert-triangle"
                                                :size="13"
                                            />
                                            Cancellation reason</span
                                        >
                                        <p>{{ detail.cancellation_reason }}</p>
                                    </div>
                                </section>
                                <section
                                    class="orders-detail-card orders-detail-card--financial orders-detail-pricing"
                                >
                                    <div class="orders-section-heading">
                                        <span class="orders-section-icon"
                                            ><Icon name="receipt" :size="17"
                                        /></span>
                                        <div>
                                            <h3>Financial summary</h3>
                                            <p>Recorded order amounts</p>
                                        </div>
                                    </div>
                                    <dl class="orders-price-list">
                                        <div>
                                            <dt>Subtotal</dt>
                                            <dd>
                                                {{
                                                    currency(
                                                        detail.subtotal ??
                                                            (
                                                                detail.items ||
                                                                []
                                                            ).reduce(
                                                                (sum, item) =>
                                                                    sum +
                                                                    Number(
                                                                        item.line_total ||
                                                                            0,
                                                                    ),
                                                                0,
                                                            ),
                                                    )
                                                }}
                                            </dd>
                                        </div>
                                        <div
                                            v-if="
                                                Number(
                                                    detail.discount_total || 0,
                                                ) !== 0
                                            "
                                        >
                                            <dt>Discount</dt>
                                            <dd>
                                                −{{
                                                    currency(
                                                        detail.discount_total ||
                                                            0,
                                                    )
                                                }}
                                            </dd>
                                        </div>
                                        <div
                                            v-if="
                                                Number(
                                                    detail.tax_total || 0,
                                                ) !== 0
                                            "
                                        >
                                            <dt>Tax</dt>
                                            <dd>
                                                {{
                                                    currency(
                                                        detail.tax_total || 0,
                                                    )
                                                }}
                                            </dd>
                                        </div>
                                        <div class="orders-price-delivery">
                                            <dt>
                                                Delivery charge
                                                <small v-if="detail.delivery_zone">· {{ detail.delivery_zone }}</small>
                                                <small class="orders-price-source">
                                                    {{ detail.delivery_quote_snapshot ? 'Calculated from saved delivery quote' : 'Saved order delivery pricing' }}
                                                </small>
                                            </dt>
                                            <dd>
                                                {{ currency(detail.delivery_charge ?? detail.shipping_total ?? 0) }}
                                            </dd>
                                        </div>
                                        <div class="orders-price-grand">
                                            <dt>Grand total</dt>
                                            <dd>
                                                {{
                                                    currency(detail.grand_total)
                                                }}
                                            </dd>
                                        </div>
                                    </dl>
                                </section>
                            </div>

                            <section
                                class="orders-detail-card orders-detail-card--items orders-detail-items"
                            >
                                <div
                                    class="orders-section-heading orders-items-heading"
                                >
                                    <span class="orders-section-icon"
                                        ><Icon name="package" :size="17"
                                    /></span>
                                    <div>
                                        <h3>Ordered items</h3>
                                        <p>
                                            Snapshot pricing and per-item
                                            fulfillment quantities
                                        </p>
                                    </div>
                                    <span class="orders-items-count"
                                        >{{
                                            detail.items?.length || 0
                                        }}
                                        items</span
                                    >
                                </div>
                                <div class="orders-items-fulfillment-summary">
                                    <div class="orders-items-fulfillment-copy">
                                        <span><strong>{{ orderFulfillmentSummary.fulfilled.toLocaleString('en-BD', { maximumFractionDigits: 4 }) }}</strong> of {{ orderFulfillmentSummary.ordered.toLocaleString('en-BD', { maximumFractionDigits: 4 }) }} units fulfilled</span>
                                        <small>{{ orderFulfillmentSummary.remaining.toLocaleString('en-BD', { maximumFractionDigits: 4 }) }} units remaining</small>
                                    </div>
                                    <div class="orders-items-progress-track"><span :style="{ width: `${orderFulfillmentSummary.percent}%` }" /></div>
                                </div>
                                <div class="orders-detail-table-wrap">
                                    <table class="orders-detail-table">
                                        <thead>
                                            <tr>
                                                <th>Product / variant</th>
                                                <th>SKU</th>
                                                <th>Unit price</th>
                                                <th>Ordered</th>
                                                <th>Fulfilled</th>
                                                <th>Remaining</th>
                                                <th class="orders-align-right">
                                                    Line total
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr
                                                v-for="item in detail.items ||
                                                []"
                                                :key="item.id"
                                            >
                                                <td>
                                                    <strong
                                                        >{{ item.product_name
                                                        }}{{
                                                            item.variant_name
                                                                ? ` · ${item.variant_name}`
                                                                : ''
                                                        }}</strong
                                                    ><small
                                                        >Order line #{{
                                                            item.id
                                                        }}</small
                                                    >
                                                </td>
                                                <td>{{ item.sku || '—' }}</td>
                                                <td>
                                                    {{
                                                        currency(
                                                            item.unit_price,
                                                        )
                                                    }}
                                                </td>
                                                <td>
                                                    {{
                                                        Number(
                                                            item.quantity,
                                                        ).toLocaleString(
                                                            'en-BD',
                                                            {
                                                                maximumFractionDigits: 4,
                                                            },
                                                        )
                                                    }}
                                                </td>
                                                <td>
                                                    <span
                                                        class="orders-fulfilled-value"
                                                        >{{
                                                            Number(
                                                                item.fulfilled_quantity ||
                                                                    0,
                                                            ).toLocaleString(
                                                                'en-BD',
                                                                {
                                                                    maximumFractionDigits: 4,
                                                                },
                                                            )
                                                        }}</span
                                                    >
                                                </td>
                                                <td>
                                                    {{
                                                        Number(
                                                            item.remaining_quantity ??
                                                                Number(
                                                                    item.quantity,
                                                                ) -
                                                                    Number(
                                                                        item.fulfilled_quantity ||
                                                                            0,
                                                                    ),
                                                        ).toLocaleString(
                                                            'en-BD',
                                                            {
                                                                maximumFractionDigits: 4,
                                                            },
                                                        )
                                                    }}
                                                </td>
                                                <td class="orders-align-right">
                                                    <strong>{{
                                                        currency(
                                                            item.line_total,
                                                        )
                                                    }}</strong>
                                                </td>
                                            </tr>
                                            <tr v-if="!detail.items?.length">
                                                <td
                                                    colspan="7"
                                                    class="orders-empty"
                                                >
                                                    No item details returned for
                                                    this order.
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </section>

                            <section
                                class="orders-operations-insights orders-detail-card--metrics"
                                aria-label="Operational order insights"
                            >
                                <article>
                                    <span class="orders-insight-icon"
                                        ><Icon name="package" :size="16"
                                    /></span>
                                    <div>
                                        <small>Units ordered</small
                                        ><strong>{{
                                            (detail.items || [])
                                                .reduce(
                                                    (sum, item) =>
                                                        sum +
                                                        Number(
                                                            item.quantity || 0,
                                                        ),
                                                    0,
                                                )
                                                .toLocaleString('en-BD', {
                                                    maximumFractionDigits: 4,
                                                })
                                        }}</strong
                                        ><span
                                            >Across
                                            {{ detail.items?.length || 0 }}
                                            order lines</span
                                        >
                                    </div>
                                </article>
                                <article>
                                    <span class="orders-insight-icon is-green"
                                        ><Icon name="file-check" :size="16"
                                    /></span>
                                    <div>
                                        <small>Units fulfilled</small
                                        ><strong>{{
                                            (detail.items || [])
                                                .reduce(
                                                    (sum, item) =>
                                                        sum +
                                                        Number(
                                                            item.fulfilled_quantity ||
                                                                0,
                                                        ),
                                                    0,
                                                )
                                                .toLocaleString('en-BD', {
                                                    maximumFractionDigits: 4,
                                                })
                                        }}</strong
                                        ><span
                                            >{{
                                                (detail.items || [])
                                                    .reduce(
                                                        (sum, item) =>
                                                            sum +
                                                            Number(
                                                                item.remaining_quantity ??
                                                                    Number(
                                                                        item.quantity ||
                                                                            0,
                                                                    ) -
                                                                        Number(
                                                                            item.fulfilled_quantity ||
                                                                                0,
                                                                        ),
                                                            ),
                                                        0,
                                                    )
                                                    .toLocaleString('en-BD', {
                                                        maximumFractionDigits: 4,
                                                    })
                                            }}
                                            units remaining</span
                                        >
                                    </div>
                                </article>
                                <article>
                                    <span class="orders-insight-icon is-blue"
                                        ><Icon name="truck" :size="16"
                                    /></span>
                                    <div>
                                        <small>Shipment records</small
                                        ><strong>{{
                                            detail.shipments?.length || 0
                                        }}</strong
                                        ><span>{{
                                            detail.shipments?.some(
                                                (shipment) =>
                                                    shipment.tracking_code,
                                            )
                                                ? 'Tracking information available'
                                                : 'No tracking code recorded'
                                        }}</span>
                                    </div>
                                </article>
                                <article>
                                    <span class="orders-insight-icon is-violet"
                                        ><Icon name="message-circle" :size="16"
                                    /></span>
                                    <div>
                                        <small>SMS activity</small
                                        ><strong>{{
                                            (
                                                detail.sms_logs ||
                                                detail.smsLogs ||
                                                []
                                            ).length
                                        }}</strong
                                        ><span
                                            >{{
                                                (
                                                    detail.sms_logs ||
                                                    detail.smsLogs ||
                                                    []
                                                ).filter(
                                                    (log) =>
                                                        (
                                                            log.status || ''
                                                        ).toLowerCase() ===
                                                            'sent' ||
                                                        (
                                                            log.status || ''
                                                        ).toLowerCase() ===
                                                            'delivered',
                                                ).length
                                            }}
                                            successful log(s)</span
                                        >
                                    </div>
                                </article>
                            </section>

                            <section
                                v-if="['processing', 'partially_fulfilled', 'fulfilled'].includes(detail.status)"
                                class="orders-detail-card orders-fulfillment orders-detail-action-card"
                            >
                                <div class="orders-section-heading">
                                    <span class="orders-section-icon"><Icon name="package-check" :size="17" /></span>
                                    <div>
                                        <h3>Automatic item preparation</h3>
                                        <p>Order quantities are read directly from the order. When you advance to Ready for Courier, the system automatically prepares every remaining unit and updates inventory and the stock ledger.</p>
                                    </div>
                                </div>
                                <div class="orders-fulfillment-summary">
                                    <article v-for="item in detail.items || []" :key="`auto-fulfill-${item.id}`" class="orders-fulfillment-summary-line">
                                        <div>
                                            <strong>{{ item.product_name }}{{ item.variant_name ? ` · ${item.variant_name}` : '' }}</strong>
                                            <small>Ordered {{ Number(item.quantity || 0).toLocaleString() }} · Prepared {{ Number(item.fulfilled_quantity || 0).toLocaleString() }} · Remaining {{ Number(item.remaining_quantity ?? Math.max(0, Number(item.quantity || 0) - Number(item.fulfilled_quantity || 0))).toLocaleString() }}</small>
                                        </div>
                                        <span class="orders-fulfillment-quantity">{{ Number(item.quantity || 0).toLocaleString() }} pcs</span>
                                    </article>
                                </div>
                                <div v-if="detail.status === 'fulfilled'" class="orders-lifecycle-note">
                                    <Icon name="check-circle-2" :size="15" />
                                    <span>All ordered quantities have been prepared. The next action is courier dispatch.</span>
                                </div>
                            </section>

                            <div class="orders-detail-grid">
                                <section class="orders-detail-card orders-detail-card--timeline">
                                    <div class="orders-section-heading">
                                        <span class="orders-section-icon"
                                            ><Icon name="activity" :size="17"
                                        /></span>
                                        <div>
                                            <h3>Order timeline</h3>
                                            <p>
                                                Status changes and audit trail
                                            </p>
                                        </div>
                                    </div>
                                    <div
                                        v-if="
                                            (
                                                detail.status_history ||
                                                detail.statusHistory ||
                                                []
                                            ).length
                                        "
                                        class="orders-timeline"
                                    >
                                        <div
                                            v-for="event in detail.status_history ||
                                            detail.statusHistory ||
                                            []"
                                            :key="event.id"
                                            class="orders-timeline-item"
                                        >
                                            <span class="orders-timeline-dot" />
                                            <div>
                                                <strong>{{
                                                    (
                                                        event.to_status ||
                                                        event.status ||
                                                        'Order updated'
                                                    ).replaceAll('_', ' ')
                                                }}</strong>
                                                <p v-if="event.from_status">
                                                    {{
                                                        event.from_status.replaceAll(
                                                            '_',
                                                            ' ',
                                                        )
                                                    }}
                                                    →
                                                    {{
                                                        (
                                                            event.to_status ||
                                                            event.status ||
                                                            'updated'
                                                        ).replaceAll('_', ' ')
                                                    }}
                                                </p>
                                                <p
                                                    v-if="
                                                        event.note ||
                                                        event.reason
                                                    "
                                                >
                                                    {{
                                                        event.note ||
                                                        event.reason
                                                    }}
                                                </p>
                                                <small
                                                    >{{
                                                        event.actor?.name ||
                                                        'System'
                                                    }}<template
                                                        v-if="event.created_at"
                                                    >
                                                        ·
                                                        {{
                                                            date(
                                                                event.created_at,
                                                            )
                                                        }}</template
                                                    ></small
                                                >
                                            </div>
                                        </div>
                                    </div>
                                    <div v-else class="orders-detail-empty">
                                        No status history is available for this
                                        order.
                                    </div>
                                </section>
                                <section class="orders-detail-card orders-detail-card--handover">
                                    <div class="orders-section-heading">
                                        <span class="orders-section-icon"
                                            ><Icon name="layers" :size="17"
                                        /></span>
                                        <div>
                                            <h3>
                                                Preparation & handover history
                                            </h3>
                                            <p>
                                                Recorded item packing and stock
                                                handover events—not proof of
                                                customer delivery
                                            </p>
                                        </div>
                                    </div>
                                    <div
                                        v-if="
                                            (detail.fulfillments || []).length
                                        "
                                        class="orders-record-list"
                                    >
                                        <article
                                            v-for="fulfillment in detail.fulfillments ||
                                            []"
                                            :key="fulfillment.id"
                                        >
                                            <div>
                                                <strong>{{
                                                    fulfillment.reference ||
                                                    `Fulfillment #${fulfillment.id}`
                                                }}</strong
                                                ><span
                                                    class="orders-mini-status"
                                                    >{{
                                                        fulfillment.status ||
                                                        'recorded'
                                                    }}</span
                                                >
                                            </div>
                                            <p v-if="fulfillment.notes">
                                                {{ fulfillment.notes }}
                                            </p>
                                            <small
                                                >{{
                                                    fulfillment.actor?.name ||
                                                    'Operator'
                                                }}<template
                                                    v-if="
                                                        fulfillment.fulfilled_at ||
                                                        fulfillment.created_at
                                                    "
                                                >
                                                    ·
                                                    {{
                                                        date(
                                                            fulfillment.fulfilled_at ||
                                                                fulfillment.created_at ||
                                                                detail.created_at,
                                                        )
                                                    }}</template
                                                ></small
                                            >
                                            <ul
                                                v-if="fulfillment.items?.length"
                                            >
                                                <li
                                                    v-for="line in fulfillment.items"
                                                    :key="line.id"
                                                >
                                                    {{
                                                        line.order_item
                                                            ?.product_name ||
                                                        line.orderItem
                                                            ?.product_name ||
                                                        'Order item'
                                                    }}
                                                    · {{ line.quantity }} units
                                                </li>
                                            </ul>
                                        </article>
                                    </div>
                                    <div v-else class="orders-detail-empty">
                                        No fulfillment events recorded yet.
                                    </div>
                                </section>
                            </div>

                            <section class="orders-detail-card orders-risk-workspace">
                                <div class="orders-section-heading">
                                    <span class="orders-section-icon"><Icon name="shield-check" :size="17" /></span>
                                    <div>
                                        <h3>Fraud & customer verification</h3>
                                        <p>Customer delivery behaviour is checked against accessible orders and available courier tracking records.</p>
                                    </div>
                                    <div class="orders-risk-head-actions">
                                        <button type="button" class="orders-secondary" :disabled="courierHistoryLoading || !detail.customer_phone" @click="refreshCustomerCourierHistory(true, true)">
                                            <Icon :name="courierHistoryLoading ? 'loader-circle' : 'refresh-cw'" :size="14" />
                                            {{ courierHistoryLoading ? 'Refreshing…' : 'Refresh courier history' }}
                                        </button>
                                        <button type="button" class="orders-primary" :disabled="riskLoading" @click="assessRisk">
                                            {{ riskLoading ? 'Assessing…' : 'Run risk assessment' }}
                                        </button>
                                    </div>
                                </div>

                                <div class="orders-customer-history-banner">
                                    <div class="orders-customer-history-identity">
                                        <span class="orders-customer-history-avatar"><Icon name="phone" :size="17" /></span>
                                        <div>
                                            <strong>{{ detail.customer_name || 'Customer' }}</strong>
                                            <span>{{ detail.customer_phone || 'No customer phone on this order' }}</span>
                                        </div>
                                    </div>
                                    <div class="orders-customer-history-freshness">
                                        <span :class="['orders-sync-dot', courierHistoryLoading ? 'is-loading' : customerCourierHistory ? 'is-ready' : '']"></span>
                                        {{ courierHistoryLoading ? 'Checking provider records' : customerCourierHistory ? `Checked ${date(customerCourierHistory.checked_at)}` : 'Courier history not checked' }}
                                    </div>
                                </div>

                                <div v-if="customerCourierHistory" class="orders-customer-history-stats">
                                    <article><small>Total orders</small><strong>{{ customerCourierHistory.orders_count }}</strong><span>Accessible order records</span></article>
                                    <article class="is-success"><small>Received</small><strong>{{ customerCourierHistory.received_count }}</strong><span>Courier marked delivered</span></article>
                                    <article class="is-warning"><small>Cancelled</small><strong>{{ customerCourierHistory.cancelled_count }}</strong><span>Order or courier cancelled</span></article>
                                    <article class="is-danger"><small>Returned</small><strong>{{ customerCourierHistory.returned_count }}</strong><span>Returned to origin</span></article>
                                    <article class="is-danger"><small>Delivery failed</small><strong>{{ customerCourierHistory.failed_count }}</strong><span>Failed delivery records</span></article>
                                    <article class="is-info"><small>Active deliveries</small><strong>{{ customerCourierHistory.active_count }}</strong><span>Booked / in transit</span></article>
                                </div>
                                <div v-else-if="courierHistoryLoading" class="orders-history-loading">
                                    <Icon name="loader-circle" :size="18" />
                                    <span>Checking customer order history and refreshing supported courier tracking records…</span>
                                </div>
                                <div v-else class="orders-detail-empty">
                                    {{ courierHistoryError || 'Customer courier history will appear here after the first refresh.' }}
                                </div>

                                <div v-if="customerCourierHistory" class="orders-courier-history-detail">
                                    <div class="orders-courier-history-subhead">
                                        <strong>Courier provider coverage</strong>
                                        <span>{{ customerCourierHistory.sync.refreshed }} live checks · {{ customerCourierHistory.sync.failed }} failed · {{ customerCourierHistory.sync.unsupported }} not refreshable</span>
                                    </div>
                                    <div v-if="customerCourierHistory.provider_breakdown.length" class="orders-provider-breakdown">
                                        <article v-for="provider in customerCourierHistory.provider_breakdown" :key="provider.provider">
                                            <div><strong>{{ provider.provider.replaceAll('_', ' ') }}</strong><span>{{ provider.shipments }} shipment(s)</span></div>
                                            <div class="orders-provider-breakdown-counts">
                                                <span>{{ provider.delivered }} delivered</span>
                                                <span>{{ provider.returned }} returned</span>
                                                <span>{{ provider.cancelled }} cancelled</span>
                                                <span>{{ provider.active }} active</span>
                                            </div>
                                        </article>
                                    </div>
                                    <p class="orders-courier-coverage-note"><Icon name="info" :size="14" />{{ customerCourierHistory.coverage_note }}</p>
                                    <div class="orders-customer-history-subhead">
                                        <strong>Recent customer orders</strong>
                                        <span>Latest {{ customerCourierHistory.recent_orders.length }} records</span>
                                    </div>
                                    <div v-if="customerCourierHistory.recent_orders.length" class="orders-customer-history-table-wrap">
                                        <table class="orders-customer-history-table">
                                            <thead><tr><th>Order</th><th>Date</th><th>Order status</th><th>Courier / tracking</th><th>Total</th></tr></thead>
                                            <tbody>
                                                <tr v-for="historyOrder in customerCourierHistory.recent_orders" :key="historyOrder.id">
                                                    <td><strong>{{ historyOrder.order_number }}</strong></td>
                                                    <td>{{ historyOrder.created_at ? date(historyOrder.created_at) : '—' }}</td>
                                                    <td><span class="orders-history-status">{{ historyOrder.order_status.replaceAll('_', ' ') }}</span></td>
                                                    <td>
                                                        <strong v-if="historyOrder.courier">{{ historyOrder.courier.provider }} · {{ historyOrder.courier.status.replaceAll('_', ' ') }}</strong>
                                                        <span v-if="historyOrder.courier?.tracking_code" class="orders-history-tracking">{{ historyOrder.courier.tracking_code }}</span>
                                                        <span v-if="!historyOrder.courier">No courier record</span>
                                                        <small v-if="historyOrder.courier?.last_checked_at">{{ historyOrder.courier.sync_source === 'live_api' ? 'API checked' : historyOrder.courier.sync_source === 'provider_event' ? 'Provider event' : 'Saved record' }} · {{ date(historyOrder.courier.last_checked_at) }}</small>
                                                    </td>
                                                    <td>{{ currency(historyOrder.grand_total) }}</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <div v-else class="orders-detail-empty">No previous orders were found for this customer in the accessible locations.</div>
                                </div>

                                <div class="orders-risk-assessment-history">
                                    <div class="orders-courier-history-subhead">
                                        <strong>Risk assessment & review history</strong>
                                        <span>Advisory signals; decisions remain operator-controlled</span>
                                    </div>
                                    <div v-if="(detail.risk_assessments || detail.riskAssessments || []).length" class="orders-record-grid">
                                        <article v-for="risk in detail.risk_assessments || detail.riskAssessments || []" :key="risk.id" class="orders-risk-card">
                                            <div class="orders-record-top">
                                                <strong>Risk {{ risk.level }} · {{ risk.score }}/100</strong>
                                                <span class="orders-mini-status">{{ risk.decision.replaceAll('_', ' ') }}</span>
                                            </div>
                                            <ul>
                                                <li v-for="signal in risk.signals || []" :key="signal.code">{{ signal.message }} <small>(+{{ signal.points }})</small></li>
                                            </ul>
                                            <p v-if="risk.review_note" class="orders-review-note">Review note: {{ risk.review_note }}</p>
                                            <div v-if="['manual_review', 'reject', 'verify'].includes(risk.decision)" class="orders-risk-actions">
                                                <button type="button" class="orders-secondary" @click="reviewRisk(risk, 'allow')">Approve order</button>
                                                <button type="button" class="orders-secondary" :disabled="!detail.customer_phone" @click="requestPhoneOtp">Verify phone</button>
                                                <button type="button" class="orders-danger" @click="reviewRisk(risk, 'manual_review')">Keep on hold</button>
                                            </div>
                                        </article>
                                    </div>
                                    <div v-else class="orders-detail-empty">Risk assessment has not been run for this order.</div>
                                </div>
                                <div class="orders-detail-inline-actions">
                                    <button type="button" class="orders-secondary" :disabled="!detail.customer_phone || saving" @click="sendOrderSms">
                                        <Icon name="message-circle" :size="15" /> Send customer SMS
                                    </button>
                                    <span v-if="!detail.customer_phone" class="orders-inline-hint">Add a customer phone number to enable SMS and phone-history matching.</span>
                                </div>
                            </section>

                            <section
                                v-if="detail.status === 'fulfilled' || (detail.shipments || []).length"
                                class="orders-detail-card orders-fulfillment orders-detail-action-card"
                            >
                                <div class="orders-section-heading">
                                    <span class="orders-section-icon"
                                        ><Icon name="truck" :size="17"
                                    /></span>
                                    <div>
                                        <h3>
                                            Courier integration & delivery
                                            tracking
                                        </h3>
                                        <p>
                                            Prepare a shipment request, record
                                            provider response, and follow
                                            tracking status. Live actions
                                            require configured API credentials.
                                        </p>
                                    </div>
                                </div>
                                <div
                                    class="orders-detail-grid orders-shipment-grid"
                                >
                                    <div class="orders-shipment-form">
                                        <label
                                            ><span
                                                ><Icon
                                                    name="truck"
                                                    :size="12"
                                                />
                                                Courier provider</span
                                            ><select v-model="courierProvider">
                                                <option value="steadfast">
                                                    Steadfast
                                                </option>
                                                <option value="redx">
                                                    REDX
                                                </option>
                                                <option value="pathao">
                                                    Pathao
                                                </option>
                                                <option value="carrybee">
                                                    Carrybee (configured API)
                                                </option>
                                                <option value="custom">
                                                    Other configured courier
                                                </option>
                                            </select></label
                                        ><label
                                            ><span
                                                ><Icon name="user-round" :size="12" />
                                                Recipient name</span
                                            ><input
                                                v-model="courierRecipientName"
                                                maxlength="160"
                                                autocomplete="name"
                                                placeholder="Customer name"
                                            /></label
                                        ><label
                                            ><span
                                                ><Icon name="phone" :size="12" />
                                                Recipient mobile number</span
                                            ><input
                                                v-model="courierRecipientPhone"
                                                maxlength="40"
                                                inputmode="tel"
                                                autocomplete="tel"
                                                placeholder="+8801XXXXXXXXX"
                                            /></label
                                        ><label class="orders-form-wide"
                                            ><span
                                                ><Icon
                                                    name="map-pin"
                                                    :size="12"
                                                />
                                                Recipient delivery address</span
                                            ><textarea
                                                v-model="courierAddress"
                                                rows="2"
                                                maxlength="500"
                                                placeholder="House, road, area, district"
                                            /></label
                                        ><label v-if="courierProvider === 'redx'"
                                            ><span>REDX delivery area ID</span
                                            ><input
                                                v-model="courierDeliveryArea"
                                                type="number"
                                                min="1"
                                                step="1"
                                                placeholder="Required by REDX"
                                            /></label
                                        ><label
                                            ><span
                                                ><Icon
                                                    name="wallet"
                                                    :size="12"
                                                />
                                                Cash on delivery amount (BDT)</span
                                            ><input
                                                v-model="courierCod"
                                                type="number"
                                                min="0"
                                                :max="Number(detail.grand_total)"
                                                step="0.01"
                                            /><small class="orders-courier-cod-help">
                                                Order total {{ currency(detail.grand_total || 0) }} · Delivery charge {{ currency(detail.delivery_charge || 0) }} · Paid {{ currency(detail.paid_amount || 0) }}.
                                                COD defaults to the outstanding balance {{ currency(detail.balance_due ?? detail.grand_total ?? 0) }}. Edit if needed.
                                            </small></label>
                                        <div class="orders-courier-checklist">
                                            <span
                                                ><Icon
                                                    name="check-circle-2"
                                                    :size="13"
                                                />
                                                {{ courierRecipientName.trim() ? 'Recipient name ready' : 'Recipient name required' }}</span
                                            ><span
                                                ><Icon
                                                    name="banknote"
                                                    :size="13"
                                                />
                                                COD:
                                                {{
                                                    currency(courierCod || 0)
                                                }}</span
                                            ><span
                                                ><Icon
                                                    name="key-round"
                                                    :size="13"
                                                />
                                                {{ courierRecipientPhone.trim() ? 'Mobile number ready' : 'Mobile number required' }}</span
                                            >
                                        </div>
                                        <button type="button" class="orders-secondary" @click="manualCourierMode = !manualCourierMode">
                                            {{ manualCourierMode ? 'Back to API booking' : 'Use manual courier booking' }}
                                        </button>
                                        <div v-if="manualCourierMode" class="space-y-2 rounded-lg border border-amber-200 bg-amber-50 p-3">
                                            <label><span>Manual tracking / consignment reference</span><input v-model="manualTrackingCode" maxlength="160" placeholder="Courier reference number" /></label>
                                            <label><span>Manual booking reason</span><textarea v-model="manualCourierReason" rows="2" maxlength="1000" placeholder="Provider portal booking, courier unavailable, etc." /></label>
                                            <small>Manual booking is audited and does not call a courier API. Verify the consignment in the courier portal first.</small>
                                        </div>
                                        <small class="orders-courier-cod-help">
                                            The single order action below sends this prepared shipment request. The order becomes Shipped only after the courier confirms pickup.
                                        </small>
                                    </div>
                                    <div class="orders-shipment-list">
                                        <article
                                            v-for="shipment in detail.shipments ||
                                            []"
                                            :key="shipment.id"
                                            class="orders-shipment-card"
                                        >
                                            <div class="orders-record-top">
                                                <strong
                                                    >{{
                                                        shipment.provider
                                                    }}
                                                    shipment</strong
                                                ><span
                                                    class="orders-mini-status"
                                                    >{{ shipment.status.replaceAll('_', ' ') }}</span
                                                >
                                            </div>
                                            <dl class="orders-info-grid">
                                                <div>
                                                    <dt>Tracking code</dt>
                                                    <dd>
                                                        {{
                                                            shipment.tracking_code ||
                                                            'Pending provider response'
                                                        }}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt>COD amount</dt>
                                                    <dd>
                                                        {{
                                                            currency(
                                                                shipment.cod_amount,
                                                            )
                                                        }}
                                                    </dd>
                                                </div>
                                                <div>
                                                    <dt>Recipient address</dt>
                                                    <dd>
                                                        {{
                                                            shipment.recipient_address ||
                                                            '—'
                                                        }}
                                                    </dd>
                                                </div>
                                                <div v-if="shipment.updated_at">
                                                    <dt>Last tracking update</dt>
                                                    <dd>{{ date(shipment.updated_at) }}</dd>
                                                </div>
                                            </dl>
                                            <button
                                                v-if="shipment.provider === 'steadfast' && ['booked','in_transit','at_courier','delivery_failed','delivered'].includes(shipment.status)"
                                                class="orders-secondary mt-2"
                                                :disabled="saving"
                                                @click="requestCourierReturn(shipment)"
                                            >Request Steadfast return</button>
                                            <p
                                                v-if="shipment.last_error"
                                                class="orders-shipment-error"
                                            >
                                                {{ shipment.last_error }}
                                            </p>
                                        </article>
                                        <div
                                            v-if="!detail.shipments?.length"
                                            class="orders-detail-empty"
                                        >
                                            No shipment has been booked yet.
                                        </div>
                                    </div>
                                </div>
                            </section>

                            <section class="orders-detail-card orders-detail-card--adjustments" @click.stop @keydown.stop>
                                <div class="orders-section-heading">
                                    <span class="orders-section-icon"><Icon name="calculator" :size="17" /></span>
                                    <div>
                                        <h3>Financial adjustments</h3>
                                        <p>Make an audited change to this order only. Catalogue prices and other orders remain unchanged.</p>
                                    </div>
                                    <span class="orders-items-count">{{ (detail.adjustments || []).length }} recorded adjustments</span>
                                </div>

                                <div class="orders-adjustment-editor">
                                    <div class="orders-adjustment-editor-heading">
                                        <div>
                                            <strong>Adjustment editor</strong>
                                            <span>Draft your changes, review the summary, then submit once to save.</span>
                                        </div>
                                        <span class="orders-draft-indicator"><i /> Draft · not saved</span>
                                    </div>

                                    <div class="orders-adjustment-editor-grid">
                                        <div class="orders-adjustment-products">
                                            <div class="orders-adjustment-subheading">
                                                <Icon name="package" :size="14" />
                                                <strong>Product price overrides</strong>
                                            </div>
                                            <label v-for="item in (detail.items || [])" :key="item.id" class="orders-adjustment-field">
                                                <span>
                                                    <strong>{{ item.product_name }}</strong>
                                                    <small>{{ item.variant_name || item.sku || 'Standard item' }} · Current {{ currency(item.unit_price) }}</small>
                                                </span>
                                                <div class="orders-adjustment-input-wrap">
                                                    <span>BDT</span>
                                                    <input
                                                        v-model="adjustmentPrices[item.id]"
                                                        type="number"
                                                        inputmode="decimal"
                                                        min="0"
                                                        step="0.01"
                                                        :placeholder="String(item.unit_price)"
                                                        autocomplete="off"
                                                        @click.stop
                                                        @keydown.enter.prevent.stop
                                                        @keydown.stop
                                                        @keyup.stop
                                                    />
                                                </div>
                                            </label>
                                            <p v-if="!(detail.items || []).length" class="orders-detail-empty">No order lines are available to adjust.</p>
                                        </div>

                                        <div class="orders-adjustment-commercial">
                                            <div class="orders-adjustment-subheading">
                                                <Icon name="receipt" :size="14" />
                                                <strong>Order-level changes</strong>
                                            </div>
                                            <label class="orders-adjustment-field">
                                                <span><strong>Order discount</strong><small>Current {{ currency(detail.discount_total || 0) }}</small></span>
                                                <div class="orders-adjustment-input-wrap">
                                                    <span>BDT</span>
                                                    <input v-model="adjustmentDiscount" type="number" inputmode="decimal" min="0" step="0.01" placeholder="No change" autocomplete="off" @click.stop @keydown.enter.prevent.stop @keydown.stop @keyup.stop />
                                                </div>
                                            </label>
                                            <label class="orders-adjustment-field">
                                                <span><strong>Delivery charge</strong><small>Current {{ currency(detail.delivery_charge ?? detail.shipping_total ?? 0) }}</small></span>
                                                <div class="orders-adjustment-input-wrap">
                                                    <span>BDT</span>
                                                    <input v-model="adjustmentDelivery" type="number" inputmode="decimal" min="0" step="0.01" placeholder="No change" autocomplete="off" @click.stop @keydown.enter.prevent.stop @keydown.stop @keyup.stop />
                                                </div>
                                            </label>
                                            <label class="orders-adjustment-reason">
                                                <span><strong>Reason for adjustment</strong><small>Required for audit trail · 5–1,000 characters</small></span>
                                                <textarea v-model="adjustmentReason" rows="3" maxlength="1000" minlength="5" placeholder="Explain the business reason for changing this order…" @click.stop @keydown.stop />
                                                <small class="orders-character-count">{{ adjustmentReason.length }}/1000</small>
                                            </label>
                                        </div>
                                    </div>

                                    <div class="orders-adjustment-review">
                                        <div class="orders-adjustment-review-heading">
                                            <div>
                                                <strong>Change review</strong>
                                                <span>Nothing is saved until you submit the adjustment.</span>
                                            </div>
                                            <span :class="adjustmentDraftHasChanges ? 'is-pending' : 'is-clean'">{{ adjustmentDraftHasChanges ? 'Changes drafted' : 'No changes yet' }}</span>
                                        </div>
                                        <div class="orders-adjustment-review-grid">
                                            <div v-for="item in adjustmentDraftSummary" :key="item.label">
                                                <small>{{ item.label }}</small>
                                                <strong>{{ item.value }}</strong>
                                            </div>
                                        </div>
                                        <div class="orders-adjustment-review-note">
                                            <Icon name="shield-check" :size="15" />
                                            <span>The server recalculates the final order total, validates the adjustment and records an immutable audit entry when submitted.</span>
                                        </div>
                                        <div class="orders-detail-actions orders-adjustment-actions">
                                            <button type="button" class="orders-secondary" :disabled="adjustmentSaving || !adjustmentDraftHasChanges" @click.stop="adjustmentPrices = {}; adjustmentDiscount = ''; adjustmentDelivery = ''; adjustmentReason = ''">Reset draft</button>
                                            <button type="button" class="orders-primary" :disabled="adjustmentSaving || !adjustmentDraftHasChanges || adjustmentReason.trim().length < 5" @click.stop="applyOrderAdjustment">
                                                <Icon :name="adjustmentSaving ? 'loader-circle' : 'save'" :size="15" />
                                                {{ adjustmentSaving ? 'Submitting adjustment…' : 'Submit audited adjustment' }}
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div class="orders-adjustment-history">
                                    <div class="orders-adjustment-history-heading">
                                        <div><strong>Adjustment history</strong><span>Previous changes, settlement progress and responsible operator.</span></div>
                                    </div>
                                    <div class="orders-history-list">
                                        <article v-for="entry in (detail.adjustments || [])" :key="entry.id">
                                            <div>
                                                <strong>{{ entry.adjustment_number }}</strong>
                                                <small>{{ entry.reason }} · {{ entry.actor?.name || 'System' }} · {{ date(entry.created_at) }}</small>
                                            </div>
                                            <div>
                                                <strong>{{ currency(entry.previous_total) }} → {{ currency(entry.new_total) }}</strong>
                                                <small>Delta {{ currency(entry.financial_delta) }} · {{ (entry.settlements || []).reduce((sum, x) => sum + Number(x.amount), 0) >= Math.abs(Number(entry.financial_delta)) ? 'settled' : entry.settlement_status.replaceAll('_', ' ') }}</small>
                                                <small v-for="settlement in (entry.settlements || [])" :key="settlement.id">{{ settlement.settlement_type.replaceAll('_', ' ') }}: {{ currency(settlement.amount) }} · {{ settlement.reference || 'Recorded' }}</small>
                                                <div v-if="entry.settlement_status !== 'not_required' && (entry.settlements || []).reduce((sum, x) => sum + Number(x.amount), 0) < Math.abs(Number(entry.financial_delta))" class="orders-adjustment-settle">
                                                    <select v-model="settlementDrafts[entry.id].settlement_type">
                                                        <option v-if="Number(entry.financial_delta) > 0" value="collection">Collection</option>
                                                        <option v-if="Number(entry.financial_delta) < 0" value="refund">Refund</option>
                                                        <option v-if="Number(entry.financial_delta) < 0" value="customer_credit">Customer credit</option>
                                                    </select>
                                                    <input v-model="settlementDrafts[entry.id].amount" type="number" min="0.01" step="0.01" placeholder="Amount" @keydown.enter.prevent.stop @keydown.stop />
                                                    <input v-if="(settlementDrafts[entry.id]?.settlement_type || (Number(entry.financial_delta) > 0 ? 'collection' : 'customer_credit')) !== 'customer_credit'" v-model="settlementDrafts[entry.id].financial_transaction_id" type="number" min="1" placeholder="Financial transaction ID" @keydown.enter.prevent.stop @keydown.stop />
                                                    <input v-model="settlementDrafts[entry.id].reference" placeholder="Reference (optional)" @keydown.enter.prevent.stop @keydown.stop />
                                                    <button type="button" class="orders-primary" :disabled="settlementSavingId === entry.id" @click.stop="settleOrderAdjustment(entry)">{{ settlementSavingId === entry.id ? 'Saving…' : 'Record settlement' }}</button>
                                                </div>
                                            </div>
                                        </article>
                                        <p v-if="!(detail.adjustments || []).length" class="orders-detail-empty">No financial adjustments have been recorded.</p>
                                    </div>
                                </div>
                            </section>

                            <section
                                class="orders-detail-card orders-detail-card--sms orders-sms-workspace"
                            >
                                <div class="orders-section-heading">
                                    <span class="orders-section-icon"
                                        ><Icon name="history" :size="17"
                                    /></span>
                                    <div>
                                        <h3>Customer SMS & message history</h3>
                                        <p>
                                            Choose a notification event, review
                                            its preview, then send using the
                                            configured SMS provider template.
                                        </p>
                                    </div>
                                    <span class="orders-items-count"
                                        >{{
                                            (
                                                detail.sms_logs ||
                                                detail.smsLogs ||
                                                []
                                            ).length
                                        }}
                                        log entries</span
                                    >
                                </div>
                                <div class="orders-sms-composer">
                                    <div class="orders-sms-composer-top">
                                        <div class="orders-sms-recipient">
                                            <span class="orders-sms-avatar"
                                                ><Icon name="user" :size="16"
                                            /></span>
                                            <div>
                                                <strong>{{
                                                    detail.customer_name
                                                }}</strong
                                                ><small>{{
                                                    detail.customer_phone ||
                                                    'No phone number on this order'
                                                }}</small>
                                            </div>
                                        </div>
                                        <span class="orders-sms-provider"
                                            ><Icon
                                                name="shield-check"
                                                :size="13"
                                            />
                                            Server-side template</span
                                        >
                                    </div>
                                    <div class="orders-sms-compose-fields">
                                        <label
                                            >Notification type<select
                                                v-model="smsEvent"
                                            >
                                                <option value="confirmed">
                                                    Order confirmed
                                                </option>
                                                <option value="processing">
                                                    Order is being prepared
                                                </option>
                                                <option value="delivered">
                                                    Order delivered
                                                </option>
                                                <option value="cancelled">
                                                    Order cancelled
                                                </option>
                                            </select></label
                                        ><label
                                            >Message preview<textarea
                                                v-model="smsDraft"
                                                rows="3"
                                                maxlength="500"
                                                :placeholder="smsPreview"
                                            />
                                        </label>
                                    </div>
                                    <div class="orders-sms-preview-note">
                                        <Icon
                                            name="info-circle"
                                            :size="14"
                                        /><span>{{
                                            smsDraft.trim()
                                                ? 'This is a local draft preview. The current SMS API accepts an event key and may send its configured server-side template; this draft is not transmitted as custom message text.'
                                                : smsPreview
                                        }}</span>
                                    </div>
                                    <div class="orders-sms-compose-actions">
                                        <span
                                            ><Icon name="phone" :size="13" />
                                            Recipient:
                                            {{
                                                detail.customer_phone ||
                                                'Unavailable'
                                            }}</span
                                        ><button
                                            class="orders-primary"
                                            :disabled="
                                                !detail.customer_phone || saving
                                            "
                                            @click="sendOrderSms"
                                        >
                                            <Icon name="send" :size="15" />
                                            {{
                                                saving
                                                    ? 'Sending…'
                                                    : 'Send selected SMS event'
                                            }}
                                        </button>
                                    </div>
                                </div>
                                <div class="orders-sms-history-head">
                                    <strong
                                        ><Icon name="history" :size="15" />
                                        Delivery activity</strong
                                    ><span>Most recent service records</span>
                                </div>
                                <div
                                    v-if="
                                        (
                                            detail.sms_logs ||
                                            detail.smsLogs ||
                                            []
                                        ).length
                                    "
                                    class="orders-sms-log-list"
                                >
                                    <article
                                        v-for="log in [
                                            ...(detail.sms_logs ||
                                                detail.smsLogs ||
                                                []),
                                        ].reverse()"
                                        :key="log.id"
                                        class="orders-sms-log-card"
                                    >
                                        <span
                                            class="orders-sms-log-icon"
                                            :class="{
                                                'is-error':
                                                    /fail|error|reject/i.test(
                                                        log.status || '',
                                                    ) || !!log.error_message,
                                                'is-success':
                                                    /sent|success|deliver/i.test(
                                                        log.status || '',
                                                    ) && !log.error_message,
                                            }"
                                            ><Icon
                                                :name="
                                                    /fail|error|reject/i.test(
                                                        log.status || '',
                                                    ) || !!log.error_message
                                                        ? 'alert-circle'
                                                        : /sent|success|deliver/i.test(
                                                                log.status ||
                                                                    '',
                                                            )
                                                          ? 'check-circle'
                                                          : 'message-circle'
                                                "
                                                :size="16"
                                        /></span>
                                        <div class="orders-sms-log-content">
                                            <div class="orders-sms-log-title">
                                                <strong>{{
                                                    (
                                                        log.event || 'SMS event'
                                                    ).replaceAll('_', ' ')
                                                }}</strong
                                                ><span
                                                    class="orders-mini-status"
                                                    >{{
                                                        log.status ||
                                                        'Unknown status'
                                                    }}</span
                                                >
                                            </div>
                                            <p>
                                                {{
                                                    log.error_message ||
                                                    log.message ||
                                                    'No message body returned by provider.'
                                                }}
                                            </p>
                                            <div class="orders-sms-log-meta">
                                                <span
                                                    ><Icon
                                                        name="phone"
                                                        :size="11"
                                                    />
                                                    {{
                                                        log.recipient ||
                                                        log.phone ||
                                                        detail.customer_phone ||
                                                        'Unknown recipient'
                                                    }}</span
                                                ><span
                                                    ><Icon
                                                        name="radio-tower"
                                                        :size="11"
                                                    />
                                                    {{
                                                        log.provider ||
                                                        'Provider not reported'
                                                    }}</span
                                                ><span
                                                    ><Icon
                                                        name="clock-3"
                                                        :size="11"
                                                    />
                                                    {{
                                                        log.created_at
                                                            ? date(
                                                                  log.created_at,
                                                              )
                                                            : 'Time unavailable'
                                                    }}</span
                                                >
                                            </div>
                                        </div>
                                    </article>
                                </div>
                                <div v-else class="orders-detail-empty">
                                    <Icon
                                        name="messages-square"
                                        :size="22"
                                    /><strong>No messages sent yet</strong
                                    ><span
                                        >Choose a notification type above to
                                        start a message event.</span
                                    >
                                </div>
                            </section>
                        </main>
                        <footer class="orders-dialog-footer orders-detail-footer">
                            <span>Order #{{ detail?.id ?? '—' }} · Status changes follow the order lifecycle.</span>
                            <div>
                                <button
                                    v-if="nextStageAction"
                                    class="orders-primary orders-next-stage-button"
                                    type="button"
                                    :disabled="saving || detailLoading || (nextStageAction.kind === 'ship' && hasActiveCourierShipment)"
                                    @click="advanceOrderStage"
                                >
                                    <Icon :name="saving ? 'loader-circle' : nextStageAction.icon" :size="16" />
                                    {{ saving ? 'Updating…' : nextStageAction.label }}
                                </button>
                                <span v-else-if="detail?.status === 'fulfilled' && hasActiveCourierShipment" class="orders-awaiting-courier">
                                    <Icon name="clock-3" :size="14" /> Waiting for courier pickup
                                </span>
                                <button
                                    v-if="detail && ['pending', 'confirmed'].includes(detail.status)"
                                    class="orders-danger"
                                    type="button"
                                    @click="cancelTarget = detail; cancelReason = ''"
                                >
                                    <Icon name="x" :size="15" /> Cancel order
                                </button>
                                <button class="orders-secondary" type="button" @click="detail = null">Close details</button>
                            </div>
                        </footer>
                    </section>
                </div>
            </Teleport>
            <Teleport to="body">
            <div
                v-if="cancelTarget"
                class="orders-overlay orders-cancel-overlay"
                @click.self="cancelTarget = null"
                @keydown.esc="cancelTarget = null"
            >
                <section
                    class="orders-dialog orders-cancel-dialog"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="cancel-order-title"
                >
                    <header class="orders-dialog-head">
                        <div>
                            <span class="orders-eyebrow"
                                >CONTROLLED ACTION</span
                            >
                            <h2 id="cancel-order-title">
                                Cancel {{ cancelTarget.order_number }}?
                            </h2>
                            <p>Active stock reservations will be released.</p>
                        </div>
                        <button
                            class="orders-close"
                            @click="cancelTarget = null"
                            aria-label="Close"
                        >
                            ×
                        </button>
                    </header>
                    <div class="orders-dialog-body">
                        <label
                            >Cancellation reason
                            <textarea
                                v-model="cancelReason"
                                rows="4"
                                minlength="3"
                                maxlength="1000"
                                placeholder="Explain why this order is being cancelled…"
                            />
                        </label>
                    </div>
                    <footer class="orders-dialog-footer">
                        <span>This action is recorded in order history.</span>
                        <div>
                            <button
                                class="orders-secondary"
                                @click="cancelTarget = null"
                            >
                                Keep order</button
                            ><button
                                class="orders-danger"
                                :disabled="
                                    saving || cancelReason.trim().length < 3
                                "
                                @click="cancelOrder"
                            >
                                {{
                                    saving
                                        ? 'Cancelling…'
                                        : 'Confirm cancellation'
                                }}
                            </button>
                        </div>
                    </footer>
                </section>
            </div>
            </Teleport>
            <Teleport to="body">
            <div
                v-if="confirmTarget"
                class="orders-overlay orders-confirm-overlay"
                @click.self="confirmTarget = null"
                @keydown.esc="confirmTarget = null"
            >
                <section
                    class="orders-dialog orders-confirm-dialog"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="confirm-order-title"
                    aria-describedby="confirm-order-description"
                >
                    <header class="orders-dialog-head orders-confirm-head">
                        <div class="orders-confirm-heading">
                            <span class="orders-confirm-icon">
                                <Icon name="shield-check" :size="22" />
                            </span>
                            <div>
                                <span class="orders-eyebrow">ORDER CONTROL</span>
                                <h2 id="confirm-order-title">
                                    Confirm {{ confirmTarget.order_number }}?
                                </h2>
                                <p id="confirm-order-description">
                                    {{
                                        confirmTarget.channel === 'storefront'
                                            ? 'Verify the customer, items, delivery details and order total before confirming.'
                                            : 'This will finalize the order confirmation and reserve the required stock.'
                                    }}
                                </p>
                            </div>
                        </div>
                        <button
                            class="orders-close"
                            type="button"
                            @click="confirmTarget = null"
                            aria-label="Close confirmation"
                        >
                            ×
                        </button>
                    </header>
                    <div class="orders-dialog-body orders-confirm-body">
                        <div class="orders-confirm-summary">
                            <span class="orders-confirm-summary-label">Order total</span>
                            <strong>{{ currency(confirmTarget.grand_total) }}</strong>
                            <span class="orders-confirm-order">
                                {{ confirmTarget.customer_name }}
                                <span aria-hidden="true">·</span>
                                {{ confirmTarget.customer_phone || 'No phone number' }}
                            </span>
                        </div>
                        <div class="orders-confirm-note">
                            <Icon name="info" :size="17" />
                            <span>
                                Stock reservation and order history will be updated after successful confirmation.
                            </span>
                        </div>
                    </div>
                    <footer class="orders-dialog-footer">
                        <span>This action will be recorded in order history.</span>
                        <div>
                            <button
                                class="orders-secondary"
                                type="button"
                                :disabled="confirmingOrderId !== null"
                                @click="confirmTarget = null"
                            >
                                Review later
                            </button>
                            <button
                                class="orders-primary orders-confirm-submit"
                                type="button"
                                :disabled="confirmingOrderId !== null"
                                @click="confirmSelectedOrder"
                            >
                                <Icon
                                    v-if="confirmingOrderId === confirmTarget.id"
                                    name="loader-circle"
                                    :size="15"
                                />
                                {{
                                    confirmingOrderId === confirmTarget.id
                                        ? 'Confirming…'
                                        : 'Confirm order'
                                }}
                            </button>
                        </div>
                    </footer>
                </section>
            </div>
            </Teleport>
        </section>
    </ErpLayout>

            <Teleport to="body">
                <div
                    v-if="inputDialog"
                    class="orders-overlay orders-input-overlay"
                    @click.self="closeInputDialog"
                    @keydown.esc="closeInputDialog"
                >
                    <section
                        class="orders-dialog orders-input-dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="orders-input-title"
                        aria-describedby="orders-input-description"
                    >
                        <header class="orders-dialog-head orders-input-head">
                            <div class="orders-input-heading">
                                <span class="orders-input-icon">
                                    <Icon :name="inputDialog.kind === 'otp' ? 'shield-check' : 'file-edit'" :size="21" />
                                </span>
                                <div>
                                    <span class="orders-eyebrow">SECURE WORKFLOW</span>
                                    <h2 id="orders-input-title">{{ inputDialog.title }}</h2>
                                    <p id="orders-input-description">{{ inputDialog.description }}</p>
                                </div>
                            </div>
                            <button class="orders-close" type="button" aria-label="Close dialog" @click="closeInputDialog">×</button>
                        </header>
                        <form class="orders-dialog-body orders-input-body" @submit.prevent="submitInputDialog">
                            <label class="orders-input-label" for="orders-input-value">{{ inputDialog.label }}</label>
                            <input
                                v-if="inputDialog.kind !== 'textarea'"
                                id="orders-input-value"
                                v-model="inputDialog.value"
                                type="text"
                                :inputmode="inputDialog.kind === 'otp' ? 'numeric' : 'text'"
                                :autocomplete="inputDialog.kind === 'otp' ? 'one-time-code' : 'off'"
                                :maxlength="inputDialog.maxLength"
                                :placeholder="inputDialog.placeholder"
                                :class="{ 'is-invalid': !!inputDialog.validationError, 'orders-otp-input': inputDialog.kind === 'otp' }"
                                autofocus
                            />
                            <textarea
                                v-else
                                id="orders-input-value"
                                v-model="inputDialog.value"
                                rows="5"
                                :maxlength="inputDialog.maxLength"
                                :placeholder="inputDialog.placeholder"
                                :class="{ 'is-invalid': !!inputDialog.validationError }"
                                autofocus
                            />
                            <p v-if="inputDialog.validationError" class="orders-input-error" role="alert">
                                <Icon name="alert-circle" :size="14" /> {{ inputDialog.validationError }}
                            </p>
                            <div class="orders-input-meta">
                                <span>{{ inputDialog.kind === 'otp' ? 'A one-time code is required.' : 'This entry will be recorded in the order activity.' }}</span>
                                <span v-if="inputDialog.maxLength">{{ inputDialog.value.length }} / {{ inputDialog.maxLength }}</span>
                            </div>
                        </form>
                        <footer class="orders-dialog-footer orders-input-footer">
                            <span>Secure action · Changes are recorded in order history where applicable.</span>
                            <div>
                                <button class="orders-secondary" type="button" @click="closeInputDialog">Cancel</button>
                                <button class="orders-primary" type="button" @click="submitInputDialog">
                                    <Icon name="check" :size="16" /> {{ inputDialog.confirmLabel || 'Continue' }}
                                </button>
                            </div>
                        </footer>
                    </section>
                </div>
            </Teleport>

            <Teleport to="body">
                <section class="orders-global-toast-stack" aria-label="Order notifications" aria-live="polite" aria-relevant="additions">
                    <TransitionGroup name="orders-toast">
                        <article
                            v-for="toast in orderToasts"
                            :key="toast.id"
                            class="orders-global-toast"
                            :class="`is-${toast.kind}`"
                            role="status"
                        >
                            <span class="orders-global-toast-icon">
                                <Icon :name="toast.kind === 'success' ? 'check-circle-2' : toast.kind === 'error' ? 'alert-circle' : toast.kind === 'warning' ? 'alert-triangle' : 'info'" :size="19" />
                            </span>
                            <div class="orders-global-toast-copy">
                                <strong>{{ toast.title }}</strong>
                                <p>{{ toast.message }}</p>
                            </div>
                            <button type="button" aria-label="Dismiss notification" @click="dismissOrderToast(toast.id)">
                                <Icon name="x" :size="16" />
                            </button>
                        </article>
                    </TransitionGroup>
                </section>
            </Teleport>
</template>

<style scoped>
.orders-page {
    max-width: 1600px;
    margin: 0 auto;
    padding: clamp(18px, 2.2vw, 32px);
    color: var(--foreground, #172033);
    display: grid;
    gap: 20px;
}
.orders-hero {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
}
.orders-breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
    margin-bottom: 14px;
}
.orders-breadcrumb a {
    color: inherit;
    text-decoration: none;
}
.orders-title {
    display: flex;
    align-items: center;
    gap: 14px;
}
.orders-title-icon {
    width: 50px;
    height: 50px;
    display: grid;
    place-items: center;
    border: 1px solid #d8e4ff;
    border-radius: 16px;
    background: linear-gradient(145deg, #f0f5ff, #e7eeff);
    color: #3159c9;
}
.orders-title h1 {
    font-size: clamp(24px, 2.2vw, 32px);
    font-weight: 750;
    letter-spacing: -0.04em;
    margin: 0;
}
.orders-title p,
.orders-panel-head p,
.orders-dialog-head p {
    color: var(--muted-foreground, #788397);
    font-size: 13px;
    margin: 5px 0 0;
}
.orders-primary,
.orders-secondary,
.orders-danger {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    border-radius: 11px;
    min-height: 42px;
    padding: 0 15px;
    font-size: 13px;
    font-weight: 650;
    border: 1px solid transparent;
    cursor: pointer;
    transition: 0.15s ease;
}
.orders-primary {
    background: linear-gradient(135deg, #3159c9, #4777e8);
    color: white;
    box-shadow: 0 6px 16px #3159c926;
}
.orders-primary:hover:not(:disabled) {
    filter: brightness(1.05);
    transform: translateY(-1px);
}
.orders-secondary {
    background: var(--card, #fff);
    border-color: var(--border, #dfe5ef);
    color: var(--foreground, #172033);
}
.orders-danger {
    background: #b42318;
    color: white;
}
.orders-primary:disabled,
.orders-secondary:disabled,
.orders-danger:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.orders-notice,
.orders-error {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    border-radius: 12px;
    font-size: 13px;
}
.orders-notice {
    background: #ecfdf3;
    color: #067647;
    border: 1px solid #abefc6;
}
.orders-error {
    background: #fff1f0;
    color: #b42318;
    border: 1px solid #fecdca;
}
.orders-notice span,
.orders-error span {
    flex: 1;
}
.orders-notice button,
.orders-error button {
    border: 0;
    background: transparent;
    color: inherit;
    font-size: 20px;
    cursor: pointer;
}
.orders-metrics {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}
.orders-metrics article {
    display: grid;
    gap: 8px;
    padding: 18px 20px;
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 16px;
    background: var(--card, #fff);
    box-shadow: 0 2px 8px #10204005;
}
.metric-label,
.metric-foot {
    color: var(--muted-foreground, #788397);
    font-size: 12px;
}
.orders-metrics article > strong {
    font-size: 27px;
    letter-spacing: -0.04em;
}
.metric-workflow {
    font-size: 18px !important;
}
.metric-foot {
    font-size: 11px;
}
.orders-panel {
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 18px;
    background: var(--card, #fff);
    overflow: hidden;
    box-shadow: 0 8px 24px #10204006;
}
.orders-panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 20px 22px;
    border-bottom: 1px solid var(--border, #e8edf4);
}
.orders-panel-head h2 {
    font-size: 17px;
    font-weight: 700;
    margin: 0;
}
.orders-count {
    font-size: 11px;
    padding: 6px 9px;
    border-radius: 999px;
    background: var(--muted, #f3f5f9);
    color: var(--muted-foreground, #68758b);
}
.orders-toolbar {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 15px 22px;
    border-bottom: 1px solid var(--border, #e8edf4);
}
.orders-search {
    display: flex;
    align-items: center;
    gap: 10px;
    flex: 1;
    min-width: 180px;
    height: 42px;
    padding: 0 12px;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 11px;
    color: #788397;
}
.orders-search input {
    width: 100%;
    border: 0;
    outline: 0;
    background: transparent;
    color: var(--foreground, #172033);
    font-size: 13px;
}
.orders-filter {
    display: flex;
    align-items: center;
    gap: 9px;
    font-size: 12px;
    color: var(--muted-foreground, #788397);
}
.orders-filter select,
.orders-form-grid input,
.orders-form-grid select,
.orders-form-grid textarea,
.orders-add-line select,
.orders-add-line input,
.orders-dialog-body textarea {
    width: 100%;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 10px;
    background: var(--background, #fff);
    color: var(--foreground, #172033);
    padding: 10px 11px;
    font: inherit;
    font-size: 13px;
    outline: 0;
}
.orders-filter select {
    min-width: 145px;
}
.orders-table-wrap {
    overflow: auto;
}
.orders-table {
    width: 100%;
    border-collapse: collapse;
    white-space: nowrap;
}
.orders-table th {
    text-align: left;
    padding: 12px 16px;
    background: var(--muted, #f8fafc);
    color: var(--muted-foreground, #788397);
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    font-weight: 700;
}
.orders-table td {
    padding: 14px 16px;
    border-top: 1px solid var(--border, #edf0f5);
    font-size: 12px;
}
.orders-table tbody tr:hover {
    background: color-mix(in srgb, var(--muted, #f8fafc) 65%, transparent);
}
.orders-table td:first-child small,
.orders-table td:nth-child(2) small {
    display: block;
    color: var(--muted-foreground, #788397);
    font-size: 10px;
    margin-top: 4px;
}
.orders-number {
    padding: 0;
    border: 0;
    background: transparent;
    color: #3159c9;
    font-weight: 750;
    cursor: pointer;
}
.orders-money {
    font-weight: 750;
    font-variant-numeric: tabular-nums;
}
.orders-status {
    display: inline-flex;
    padding: 5px 8px;
    border-radius: 999px;
    font-size: 10px;
    text-transform: capitalize;
    font-weight: 750;
}
.status-pending {
    background: #fff4d6;
    color: #935c00;
}
.status-confirmed {
    background: #e8f2ff;
    color: #2458b8;
}
.status-processing {
    background: #e8f2ff;
    color: #2458b8;
}
.status-partially_fulfilled {
    background: #f3e8ff;
    color: #6b21a8;
}
.status-fulfilled {
    background: #dcfce7;
    color: #166534;
}
.status-cancelled {
    background: #feeceb;
    color: #b42318;
}
.orders-row-actions {
    display: flex;
    gap: 5px;
}
.orders-row-actions button {
    display: grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border: 1px solid var(--border, #e1e6ef);
    border-radius: 8px;
    background: var(--card, #fff);
    color: var(--muted-foreground, #68758b);
    cursor: pointer;
}
.orders-row-actions button:hover {
    color: #3159c9;
    border-color: #b8caff;
}
.orders-empty {
    height: 140px;
    text-align: center;
    color: var(--muted-foreground, #788397);
}
.orders-empty > * {
    display: block;
    margin: 5px auto;
}
.orders-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 14px 20px;
    border-top: 1px solid var(--border, #e8edf4);
    font-size: 12px;
    color: var(--muted-foreground, #788397);
}
.orders-pagination div {
    display: flex;
    gap: 8px;
}
.orders-pagination button {
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 9px;
    background: var(--card, #fff);
    padding: 8px 11px;
    color: var(--foreground, #172033);
    cursor: pointer;
}
.orders-pagination button:disabled {
    opacity: 0.4;
    cursor: not-allowed;
}
.orders-overlay {
    position: fixed;
    inset: 0;
display: flex;
    align-items: center;
    justify-content: center;
    padding: 18px;
    background: #07101f9c;
    backdrop-filter: blur(8px);
}
.orders-dialog {
    width: min(620px, 100%);
    max-height: min(90dvh, 900px);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 20px;
    background: var(--card, #fff);
    box-shadow: 0 30px 100px #02081750;
}
.orders-create-dialog {
    width: min(860px, 100%);
}
.orders-dialog-head {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    padding: 22px 24px;
    border-bottom: 1px solid var(--border, #e8edf4);
    background: linear-gradient(
        125deg,
        color-mix(in srgb, var(--card, #fff) 92%, #dce7ff),
        var(--card, #fff) 65%
    );
}
.orders-eyebrow {
    font-size: 9px;
    letter-spacing: 0.14em;
    color: #5271bd;
    font-weight: 800;
}
.orders-dialog-head h2 {
    font-size: 23px;
    letter-spacing: -0.035em;
    margin: 5px 0 0;
}
.orders-close {
    width: 34px;
    height: 34px;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 10px;
    background: var(--card, #fff);
    font-size: 22px;
    cursor: pointer;
}
.orders-dialog-body {
    padding: 22px 24px;
    overflow: auto;
    min-height: 0;
}
.orders-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}
.orders-form-grid label,
.orders-add-line label,
.orders-dialog-body > label {
    display: grid;
    gap: 7px;
    font-size: 12px;
    font-weight: 650;
}
.orders-form-wide {
    grid-column: 1/-1;
}
.orders-form-grid textarea,
.orders-dialog-body textarea {
    resize: vertical;
}
.orders-add-line {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 100px auto;
    align-items: end;
    gap: 10px;
    padding: 17px 0;
    border-top: 1px solid var(--border, #e8edf4);
    margin-top: 18px;
}
.orders-cart {
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 12px;
    overflow: hidden;
}
.orders-cart-empty {
    padding: 20px;
    text-align: center;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
}
.orders-cart-line {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    border-bottom: 1px solid var(--border, #edf0f5);
}
.orders-cart-line:last-child {
    border-bottom: 0;
}
.orders-cart-line > div {
    flex: 1;
    min-width: 0;
}
.orders-cart-line strong,
.orders-cart-line small {
    display: block;
}
.orders-cart-line small {
    font-size: 11px;
    color: var(--muted-foreground, #788397);
    margin-top: 4px;
}
.orders-cart-line > button {
    border: 0;
    background: transparent;
    color: #b42318;
    font-size: 20px;
    cursor: pointer;
}
.orders-total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px 2px;
    font-size: 13px;
}
.orders-total strong,
.orders-detail-meta strong {
    font-size: 22px;
    letter-spacing: -0.03em;
}
.orders-dialog-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 15px 24px;
    border-top: 1px solid var(--border, #e8edf4);
    background: color-mix(in srgb, var(--card, #fff) 94%, transparent);
}
.orders-dialog-footer > span {
    font-size: 10px;
    color: var(--muted-foreground, #788397);
}
.orders-dialog-footer > div {
    display: flex;
    gap: 8px;
}
.orders-detail-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
}
.orders-fulfillment {
    display: grid;
    gap: 10px;
    margin-top: 20px;
    padding: 16px;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 14px;
    background: var(--muted, #f8fafc);
}
.orders-fulfillment h3 {
    margin: 0;
    font-size: 15px;
}
.orders-fulfillment p {
    margin: 0;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
}
.orders-fulfillment-line {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 130px;
    align-items: center;
    gap: 12px;
    padding: 10px 0;
    border-top: 1px solid var(--border, #e2e8f0);
}
.orders-fulfillment-line strong,
.orders-fulfillment-line small {
    display: block;
}
.orders-fulfillment-line small {
    margin-top: 4px;
    color: var(--muted-foreground, #788397);
    font-size: 11px;
}
.orders-fulfillment-line label,
.orders-fulfillment-notes {
    display: grid;
    gap: 6px;
    font-size: 11px;
    font-weight: 650;
}
.orders-fulfillment input,
.orders-fulfillment textarea {
    width: 100%;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 9px;
    padding: 9px;
    background: var(--background, #fff);
    color: var(--foreground, #172033);
    font: inherit;
}
.orders-fulfillment .orders-primary {
    justify-self: start;
}
.orders-risk-card,
.orders-shipment-card {
    display: grid;
    gap: 7px;
    padding: 12px;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 11px;
    background: var(--card, #fff);
    font-size: 12px;
}
.orders-risk-card ul {
    margin: 0;
    padding-left: 18px;
    color: var(--muted-foreground, #788397);
}
.orders-risk-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
}
.orders-fulfillment > label {
    display: grid;
    gap: 6px;
    font-size: 12px;
    font-weight: 650;
}
.orders-fulfillment select,
.orders-fulfillment input,
.orders-fulfillment textarea {
    width: 100%;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 9px;
    padding: 9px;
    background: var(--background, #fff);
    color: var(--foreground, #172033);
    font: inherit;
}
.sr-only {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}
@media (max-width: 760px) {
    .orders-page {
        padding: 15px;
        gap: 14px;
    }
    .orders-metrics {
        grid-template-columns: 1fr;
    }
    .orders-metrics article {
        padding: 14px 16px;
    }
    .orders-toolbar {
        align-items: stretch;
        flex-direction: column;
        padding: 13px;
    }
    .orders-filter {
        justify-content: space-between;
    }
    .orders-filter select {
        flex: 1;
    }
    .orders-panel-head {
        padding: 16px;
    }
    .orders-dialog-head,
    .orders-dialog-body {
        padding: 17px;
    }
    .orders-form-grid {
        grid-template-columns: 1fr;
    }
    .orders-form-wide {
        grid-column: auto;
    }
    .orders-add-line {
        grid-template-columns: minmax(0, 1fr) 85px;
    }
    .orders-add-line .orders-form-wide {
        grid-column: 1/-1;
    }
    .orders-add-line button {
        grid-column: 1/-1;
    }
    .orders-dialog-footer {
        align-items: stretch;
        flex-direction: column;
        padding: 13px 17px;
    }
    .orders-dialog-footer > div {
        justify-content: flex-end;
    }
    .orders-overlay {
        padding: 8px;
        align-items: flex-end;
    }
    .orders-dialog {
        max-height: 94dvh;
        border-radius: 18px 18px 10px 10px;
    }
    .orders-title h1 {
        font-size: 23px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .orders-primary,
    .orders-secondary,
    .orders-danger {
        transition: none;
    }
}

/* Madina Scale design-system alignment: Inventory/Index.vue is the source of truth. */
.orders-page {
    --orders-page-bg: var(--background, #f6f8fb);
    --orders-surface: var(--surface, #fff);
    --orders-border: var(--border, #e5e7eb);
    --orders-text: var(--text-primary, #111827);
    --orders-muted: var(--text-secondary, #667085);
    --orders-tertiary: var(--text-tertiary, #98a2b3);
    --orders-primary-color: var(--primary, #059669);
    width: 100%;
    min-width: 0;
    max-width: 1480px;
    margin: 0 auto;
    padding: 0;
    display: grid;
    align-content: start;
    gap: 20px;
    color: var(--orders-text);
    background: transparent;
    font-size: 12px;
}
.orders-hero {
    align-items: flex-start;
    margin: 0;
    gap: 24px;
}
.orders-breadcrumb {
    gap: 7px;
    margin-bottom: 9px;
    font-size: 10px;
}
.orders-breadcrumb a {
    text-decoration: none;
}
.orders-breadcrumb strong {
    color: var(--orders-muted);
    font-weight: 600;
}
.orders-title {
    align-items: flex-start;
    gap: 12px;
}
.orders-title-icon {
    width: 42px;
    height: 42px;
    flex: 0 0 auto;
    margin-top: 2px;
    border: 1px solid rgb(37 99 235 / 11%);
    border-radius: 12px;
    background: rgb(37 99 235 / 8%);
    color: #2563eb;
}
.orders-title h1 {
    color: var(--orders-text);
    font-size: 20px;
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -0.03em;
}
.orders-title p {
    max-width: 680px;
    margin-top: 6px;
    color: var(--orders-muted);
    font-size: 11px;
    line-height: 1.5;
}
.orders-primary,
.orders-secondary,
.orders-danger {
    min-height: 38px;
    gap: 7px;
    padding: 0 13px;
    border-radius: 9px;
    font-size: 11px;
    font-weight: 650;
    box-shadow: none;
    transition:
        border-color 0.18s ease,
        background 0.18s ease,
        color 0.18s ease,
        transform 0.18s ease;
}
.orders-primary {
    border: 1px solid var(--orders-primary-color);
    background: var(--orders-primary-color);
    color: var(--primary-foreground, #fff);
}
.orders-primary:hover:not(:disabled) {
    filter: brightness(0.94);
    transform: translateY(-1px);
}
.orders-secondary {
    border-color: var(--orders-border);
    background: var(--orders-surface);
    color: var(--orders-muted);
}
.orders-secondary:hover:not(:disabled) {
    border-color: var(--orders-primary-color);
    color: var(--orders-primary-color);
    background: var(--orders-surface);
}
.orders-danger {
    background: #dc2626;
    color: #fff;
}
.orders-notice,
.orders-error {
    gap: 9px;
    padding: 11px 13px;
    border-radius: 10px;
    font-size: 11px;
}
.orders-metrics {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    margin: 0;
}
.orders-metrics article {
    min-width: 0;
    gap: 8px;
    padding: 17px 18px;
    border: 1px solid var(--orders-border);
    border-radius: 14px;
    background: var(--orders-surface);
    box-shadow: 0 2px 10px rgb(16 24 40 / 2.5%);
}
.metric-label {
    color: var(--orders-tertiary);
    font-size: 10px;
    font-weight: 600;
}
.orders-metrics article > strong {
    color: var(--orders-text);
    font-size: 21px;
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -0.035em;
    font-variant-numeric: tabular-nums;
}
.metric-workflow {
    font-size: 16px !important;
}
.metric-foot {
    color: var(--orders-tertiary);
    font-size: 10px;
    line-height: 1.5;
}
.orders-panel {
    min-width: 0;
    border: 1px solid var(--orders-border);
    border-radius: 14px;
    background: var(--orders-surface);
    box-shadow: 0 2px 10px rgb(16 24 40 / 2.5%);
}
.orders-panel-head {
    align-items: flex-start;
    gap: 11px;
    padding: 21px 21px 0;
    border-bottom: 0;
}
.orders-panel-head h2 {
    margin: 1px 0 3px;
    color: var(--orders-text);
    font-size: 13px;
    font-weight: 700;
}
.orders-panel-head p {
    margin: 0;
    color: var(--orders-muted);
    font-size: 10px;
    line-height: 1.5;
}
.orders-count {
    flex: 0 0 auto;
    margin-left: auto;
    padding: 6px 9px;
    border: 1px solid var(--orders-border);
    border-radius: 7px;
    background: #fafbfc;
    color: var(--orders-muted);
    font-size: 10px;
    font-weight: 650;
}
.orders-toolbar {
    gap: 14px;
    padding: 18px 21px;
    border-bottom: 0;
}
.orders-search {
    width: min(100%, 520px);
    min-width: 0;
    height: 39px;
    gap: 9px;
    padding: 0 11px;
    border-color: var(--orders-border);
    border-radius: 9px;
    background: var(--orders-surface);
    color: var(--orders-tertiary);
}
.orders-search:focus-within {
    border-color: var(--orders-primary-color);
    box-shadow: 0 0 0 3px rgb(5 150 105 / 8%);
}
.orders-search input {
    height: 100%;
    font-size: 11px;
}
.orders-search input::placeholder {
    color: var(--orders-tertiary);
}
.orders-filter {
    gap: 8px;
    color: var(--orders-muted);
    font-size: 11px;
    font-weight: 600;
}
.orders-filter select {
    min-width: 145px;
    height: 39px;
    padding: 0 10px;
    border-color: var(--orders-border);
    border-radius: 9px;
    background: var(--orders-surface);
    color: var(--orders-text);
    font-size: 11px;
}
.orders-table-wrap {
    border-top: 1px solid var(--orders-border);
}
.orders-table {
    border-collapse: separate;
    border-spacing: 0;
    text-align: left;
}
.orders-table thead {
    background: #f8fafc;
}
.orders-table th {
    padding: 12px 15px;
    border-bottom: 1px solid var(--orders-border);
    background: #f8fafc;
    color: var(--orders-muted);
    font-size: 9px;
    letter-spacing: 0.025em;
    text-transform: uppercase;
    font-weight: 700;
}
.orders-table th:first-child,
.orders-table td:first-child {
    padding-left: 21px;
}
.orders-table th:last-child,
.orders-table td:last-child {
    padding-right: 21px;
}
.orders-table td {
    padding: 13px 15px;
    border-top: 0;
    border-bottom: 1px solid #eef0f4;
    color: var(--orders-muted);
    font-size: 11px;
    vertical-align: middle;
}
.orders-table tbody tr {
    transition: background 0.16s ease;
}
.orders-table tbody tr {
    animation: order-row-enter 220ms ease both;
}
@keyframes order-row-enter {
    from {
        opacity: 0;
        transform: translateY(4px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
.orders-table tbody tr:hover {
    background: #fafcff;
}
.orders-table tbody tr:last-child td {
    border-bottom: 0;
}
.orders-table td:first-child small,
.orders-table td:nth-child(2) small {
    margin-top: 4px;
    color: var(--orders-tertiary);
    font-size: 10px;
}
.orders-table td:nth-child(2) strong {
    color: var(--orders-text);
    font-size: 11px;
    font-weight: 650;
}
.orders-number {
    color: #2563eb;
    font-size: 11px;
    font-weight: 700;
}
.orders-money {
    color: var(--orders-text);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.orders-status {
    gap: 6px;
    padding: 5px 8px;
    border: 1px solid transparent;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 650;
}
.status-pending {
    border-color: #fde68a;
    background: #fffbeb;
    color: #a16207;
}
.status-confirmed,
.status-processing {
    border-color: #bfdbfe;
    background: #eff6ff;
    color: #1d4ed8;
}
.status-partially_fulfilled {
    border-color: #ddd6fe;
    background: #f5f3ff;
    color: #6d28d9;
}
.status-fulfilled {
    border-color: #bbf7d0;
    background: #f0fdf4;
    color: #15803d;
}
.status-cancelled {
    border-color: #fecaca;
    background: #fef2f2;
    color: #b91c1c;
}
.orders-row-actions {
    gap: 5px;
}
.orders-row-actions button {
    width: 30px;
    height: 30px;
    border-color: var(--orders-border);
    border-radius: 8px;
    background: var(--orders-surface);
}
.orders-row-actions button:hover {
    border-color: var(--orders-primary-color);
    color: var(--orders-primary-color);
}
.orders-empty {
    height: 190px;
    padding: 24px;
    text-align: center;
    color: var(--orders-muted);
}
.orders-empty > * {
    display: block;
    margin: 6px auto;
}
.orders-empty strong {
    color: var(--orders-text);
    font-size: 12px;
}
.orders-empty span {
    color: var(--orders-tertiary);
    font-size: 10px;
}
.orders-pagination {
    gap: 15px;
    padding: 15px 21px;
    border-top: 1px solid var(--orders-border);
    color: var(--orders-muted);
    font-size: 10px;
}
.orders-pagination button {
    min-height: 32px;
    padding: 0 11px;
    border-color: var(--orders-border);
    border-radius: 8px;
    background: var(--orders-surface);
    font-size: 10px;
}
.orders-pagination button:hover:not(:disabled) {
    border-color: var(--orders-primary-color);
    color: var(--orders-primary-color);
}
.orders-overlay {padding: 22px;
    background: rgb(15 23 42 / 58%);
    backdrop-filter: blur(7px);
}
.orders-dialog {
    border-color: var(--orders-border);
    border-radius: 18px;
    background: var(--orders-surface);
    box-shadow: 0 30px 90px rgb(15 23 42 / 28%);
}
.orders-create-dialog {
    width: min(760px, 100%);
}
.orders-dialog-head {
    align-items: center;
    padding: 22px 24px;
    border-color: var(--orders-border);
    background: linear-gradient(125deg, #fff 0%, #fbfcff 100%);
}
.orders-eyebrow {
    color: var(--orders-primary-color);
    font-size: 9px;
    letter-spacing: 0.12em;
}
.orders-dialog-head h2 {
    color: var(--orders-text);
    font-size: 21px;
    line-height: 1.25;
    font-weight: 760;
}
.orders-dialog-head p {
    font-size: 11px;
    line-height: 1.5;
}
.orders-close {
    flex: 0 0 auto;
    border-color: var(--orders-border);
    border-radius: 10px;
    color: var(--orders-muted);
}
.orders-close:hover {
    border-color: var(--orders-primary-color);
    color: var(--orders-primary-color);
}
.orders-dialog-body {
    padding: 20px 24px;
}
.orders-form-grid {
    gap: 15px 13px;
}
.orders-form-grid label,
.orders-add-line label,
.orders-dialog-body > label,
.orders-fulfillment > label {
    gap: 7px;
    color: #344054;
    font-size: 11px;
    font-weight: 700;
}
.orders-form-grid input,
.orders-form-grid select,
.orders-form-grid textarea,
.orders-add-line select,
.orders-add-line input,
.orders-dialog-body textarea,
.orders-fulfillment select,
.orders-fulfillment input,
.orders-fulfillment textarea {
    min-height: 40px;
    padding: 10px 11px;
    border-color: var(--input, #d6deea);
    border-radius: 9px;
    background: var(--background, #fff);
    color: var(--foreground, #101828);
    font-size: 11px;
}
.orders-form-grid input:focus,
.orders-form-grid select:focus,
.orders-form-grid textarea:focus,
.orders-add-line select:focus,
.orders-add-line input:focus,
.orders-fulfillment select:focus,
.orders-fulfillment input:focus,
.orders-fulfillment textarea:focus {
    outline: none;
    border-color: var(--orders-primary-color);
    box-shadow: 0 0 0 3px rgb(5 150 105 / 10%);
}
.orders-add-line {
    gap: 10px;
    margin-top: 18px;
    padding: 17px 0;
    border-color: var(--orders-border);
}
.orders-cart {
    border-color: var(--orders-border);
    border-radius: 11px;
}
.orders-cart-line {
    border-color: #eef0f4;
    font-size: 11px;
}
.orders-cart-line strong {
    color: var(--orders-text);
    font-size: 11px;
}
.orders-cart-line small {
    color: var(--orders-tertiary);
    font-size: 10px;
}
.orders-cart-empty {
    color: var(--orders-tertiary);
    font-size: 11px;
}
.orders-total {
    font-size: 11px;
}
.orders-total strong,
.orders-detail-meta strong {
    color: var(--orders-text);
    font-size: 21px;
}
.orders-dialog-footer {
    gap: 12px;
    padding: 14px 24px;
    border-color: var(--orders-border);
    background: #fbfcfe;
}
.orders-dialog-footer > span {
    color: var(--orders-tertiary);
    font-size: 10px;
    line-height: 1.5;
}
.orders-fulfillment {
    gap: 10px;
    padding: 15px;
    border-color: var(--orders-border);
    border-radius: 12px;
    background: #f8fafc;
}
.orders-fulfillment h3 {
    color: var(--orders-text);
    font-size: 13px;
    font-weight: 750;
}
.orders-fulfillment p {
    color: var(--orders-muted);
    font-size: 10px;
    line-height: 1.5;
}
.orders-fulfillment-line {
    border-color: #e8edf4;
}
.orders-risk-card,
.orders-shipment-card {
    border-color: var(--orders-border);
    border-radius: 10px;
    font-size: 11px;
}
.orders-risk-card strong,
.orders-shipment-card strong {
    color: var(--orders-text);
}
@media (max-width: 1100px) {
    .orders-metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 760px) {
    .orders-page {
        padding: 0;
        gap: 14px;
    }
    .orders-hero {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
    }
    .orders-hero > .orders-primary {
        align-self: flex-start;
    }
    .orders-title h1 {
        font-size: 18px;
    }
    .orders-title p {
        font-size: 11px;
    }
    .orders-metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 11px;
    }
    .orders-metrics article {
        padding: 14px;
    }
    .orders-metrics article > strong {
        font-size: 19px;
    }
    .orders-toolbar {
        align-items: stretch;
        flex-direction: column;
        padding: 15px;
    }
    .orders-search {
        width: 100%;
    }
    .orders-filter {
        justify-content: space-between;
    }
    .orders-filter select {
        flex: 1;
    }
    .orders-panel-head {
        padding: 16px 15px 0;
    }
    .orders-table th:first-child,
    .orders-table td:first-child {
        padding-left: 15px;
    }
    .orders-table th:last-child,
    .orders-table td:last-child {
        padding-right: 15px;
    }
    .orders-pagination {
        align-items: flex-start;
        flex-direction: column;
        padding: 14px 15px;
    }
    .orders-pagination div {
        align-self: flex-end;
    }
    .orders-dialog-head,
    .orders-dialog-body {
        padding: 16px;
    }
    .orders-form-grid {
        grid-template-columns: minmax(0, 1fr);
    }
    .orders-form-wide {
        grid-column: auto;
    }
    .orders-add-line {
        grid-template-columns: minmax(0, 1fr) 85px;
    }
    .orders-add-line .orders-form-wide,
    .orders-add-line button {
        grid-column: 1 / -1;
    }
    .orders-dialog-footer {
        align-items: stretch;
        flex-direction: column;
        padding: 13px 16px;
    }
    .orders-dialog-footer > div {
        justify-content: flex-end;
    }
    .orders-overlay {
        align-items: flex-end;
        padding: 7px;
    }
    .orders-dialog {
        max-height: 96dvh;
        border-radius: 17px 17px 12px 12px;
    }
}
@media (max-width: 430px) {
    .orders-metrics {
        grid-template-columns: minmax(0, 1fr);
    }
}
@media (prefers-reduced-motion: reduce) {
    .orders-page *,
    .orders-page *::before,
    .orders-page *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
    }
}

/* Advanced order details workspace */
.orders-clickable-row {
    cursor: pointer;
}
.orders-clickable-row:focus-visible {
    outline: 2px solid var(--orders-primary-color, #059669);
    outline-offset: -2px;
}
.orders-clickable-row:hover td {
    background: color-mix(
        in srgb,
        var(--orders-primary-color, #059669) 4%,
        var(--orders-surface, #fff)
    );
}
.orders-detail-overlay {
    align-items: center;
    padding: clamp(8px, 2vw, 26px);
}
.orders-detail-dialog {
    width: min(1320px, 100%);
    max-width: 1320px;
    max-height: min(94dvh, 1120px);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border-radius: 20px;
}
.orders-detail-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 20px;
    padding: 22px 26px 20px;
    border-bottom: 1px solid var(--orders-border);
    background:
        radial-gradient(circle at 92% 0%, rgb(5 150 105 / 8%), transparent 35%),
        linear-gradient(
            120deg,
            var(--orders-surface) 0%,
            color-mix(in srgb, var(--orders-surface) 94%, #dbeafe) 100%
        );
}
.orders-detail-heading h2 {
    margin: 5px 0 0;
    color: var(--orders-text);
    font-size: clamp(20px, 2vw, 27px);
    font-weight: 800;
    letter-spacing: -0.04em;
}
.orders-detail-heading p {
    margin-top: 6px;
    color: var(--orders-muted);
    font-size: 11px;
}
.orders-detail-head-actions {
    display: flex;
    align-items: center;
    gap: 12px;
}
.orders-detail-status {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 7px 10px;
    text-transform: capitalize;
    white-space: nowrap;
}
.orders-status-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}
.orders-detail-body {
    overflow-y: auto;
    min-height: 0;
    padding: 22px 26px 28px;
    display: grid;
    gap: 16px;
    overscroll-behavior: contain;
}
.orders-detail-summary {
    display: grid;
    grid-template-columns: 1.15fr repeat(3, minmax(0, 1fr));
    gap: 10px;
}
.orders-detail-total,
.orders-summary-stat {
    min-width: 0;
    display: grid;
    align-content: center;
    gap: 5px;
    padding: 15px 16px;
    border: 1px solid var(--orders-border);
    border-radius: 12px;
    background: var(--orders-surface);
}
.orders-detail-total {
    border-color: color-mix(
        in srgb,
        var(--orders-primary-color) 30%,
        var(--orders-border)
    );
    background: color-mix(
        in srgb,
        var(--orders-primary-color) 5%,
        var(--orders-surface)
    );
}
.orders-detail-total span,
.orders-summary-stat span {
    color: var(--orders-muted);
    font-size: 10px;
    font-weight: 650;
}
.orders-detail-total strong {
    color: var(--orders-primary-color);
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -0.04em;
    font-variant-numeric: tabular-nums;
}
.orders-summary-stat strong {
    overflow-wrap: anywhere;
    color: var(--orders-text);
    font-size: 12px;
    font-weight: 750;
}
.orders-detail-total small,
.orders-summary-stat small {
    color: var(--orders-tertiary);
    font-size: 10px;
}
.orders-detail-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}
.orders-detail-card {
    min-width: 0;
    padding: 17px;
    border: 1px solid var(--orders-border);
    border-radius: 13px;
    background: var(--orders-surface);
}
.orders-section-heading {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
}
.orders-section-icon {
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    width: 33px;
    height: 33px;
    border: 1px solid
        color-mix(
            in srgb,
            var(--orders-primary-color) 17%,
            var(--orders-border)
        );
    border-radius: 10px;
    background: color-mix(
        in srgb,
        var(--orders-primary-color) 7%,
        var(--orders-surface)
    );
    color: var(--orders-primary-color);
}
.orders-section-heading h3 {
    margin: 0;
    color: var(--orders-text);
    font-size: 12px;
    font-weight: 750;
}
.orders-section-heading p {
    margin: 4px 0 0;
    color: var(--orders-muted);
    font-size: 10px;
    line-height: 1.45;
}
.orders-info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 13px 18px;
    margin: 0;
}
.orders-info-grid div {
    min-width: 0;
}
.orders-info-grid dt,
.orders-price-list dt {
    margin-bottom: 4px;
    color: var(--orders-tertiary);
    font-size: 9px;
    font-weight: 650;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}
.orders-info-grid dd,
.orders-price-list dd {
    margin: 0;
    color: var(--orders-text);
    font-size: 11px;
    font-weight: 650;
    overflow-wrap: anywhere;
}
.orders-info-grid dd small {
    color: var(--orders-muted);
    font-weight: 500;
}
.orders-note-block {
    margin-top: 15px;
    padding: 11px 12px;
    border: 1px solid var(--orders-border);
    border-radius: 9px;
    background: color-mix(
        in srgb,
        var(--orders-muted) 4%,
        var(--orders-surface)
    );
}
.orders-note-block span {
    color: var(--orders-muted);
    font-size: 9px;
    font-weight: 700;
    text-transform: uppercase;
}
.orders-note-block p {
    margin: 5px 0 0;
    color: var(--orders-text);
    font-size: 11px;
    line-height: 1.6;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}
.orders-note-danger {
    border-color: #fecaca;
    background: #fff7f7;
}
.orders-note-danger span {
    color: #b42318;
}
.orders-price-list {
    display: grid;
    gap: 13px;
    margin: 0;
}
.orders-price-list div {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
}
.orders-price-list dt {
    margin: 0;
    text-transform: none;
    letter-spacing: 0;
    font-size: 11px;
    font-weight: 500;
}
.orders-price-list dd {
    font-variant-numeric: tabular-nums;
}
.orders-price-grand {
    margin-top: 2px;
    padding-top: 13px;
    border-top: 1px dashed var(--orders-border);
}
.orders-price-grand dt,
.orders-price-grand dd {
    color: var(--orders-text);
    font-size: 13px;
    font-weight: 800;
}
.orders-items-heading {
    margin-bottom: 12px;
}
.orders-items-count {
    margin-left: auto;
    padding: 5px 8px;
    border: 1px solid var(--orders-border);
    border-radius: 7px;
    color: var(--orders-muted);
    font-size: 10px;
    font-weight: 650;
    white-space: nowrap;
}
.orders-detail-table-wrap {
    max-width: 100%;
    overflow: auto;
    border: 1px solid var(--orders-border);
    border-radius: 9px;
}
.orders-detail-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    text-align: left;
}
.orders-detail-table th {
    padding: 10px 11px;
    border-bottom: 1px solid var(--orders-border);
    background: color-mix(
        in srgb,
        var(--orders-muted) 5%,
        var(--orders-surface)
    );
    color: var(--orders-muted);
    font-size: 9px;
    font-weight: 750;
    text-transform: uppercase;
    white-space: nowrap;
}
.orders-detail-table td {
    padding: 12px 11px;
    border-bottom: 1px solid
        color-mix(in srgb, var(--orders-border) 70%, transparent);
    color: var(--orders-muted);
    font-size: 10px;
    white-space: nowrap;
}
.orders-detail-table tbody tr:last-child td {
    border-bottom: 0;
}
.orders-detail-table td strong {
    color: var(--orders-text);
    font-size: 10px;
}
.orders-detail-table td small {
    display: block;
    margin-top: 4px;
    color: var(--orders-tertiary);
    font-size: 9px;
}
.orders-detail-table .orders-align-right {
    text-align: right;
}
.orders-fulfilled-value {
    color: var(--orders-primary-color);
    font-weight: 750;
}
.orders-detail-action-card {
    margin: 0;
    background: color-mix(
        in srgb,
        var(--orders-muted) 3%,
        var(--orders-surface)
    );
}
.orders-detail-action-card > .orders-primary {
    justify-self: start;
}
.orders-timeline {
    display: grid;
    gap: 0;
}
.orders-timeline-item {
    position: relative;
    display: grid;
    grid-template-columns: 10px minmax(0, 1fr);
    gap: 10px;
    padding-bottom: 16px;
}
.orders-timeline-item:not(:last-child)::before {
    position: absolute;
    top: 10px;
    bottom: -1px;
    left: 4px;
    width: 1px;
    background: var(--orders-border);
    content: '';
}
.orders-timeline-dot {
    z-index: 1;
    width: 9px;
    height: 9px;
    margin-top: 3px;
    border: 2px solid var(--orders-primary-color);
    border-radius: 50%;
    background: var(--orders-surface);
}
.orders-timeline-item strong {
    color: var(--orders-text);
    font-size: 11px;
    text-transform: capitalize;
}
.orders-timeline-item p {
    margin: 4px 0 0;
    color: var(--orders-muted);
    font-size: 10px;
    line-height: 1.5;
}
.orders-timeline-item small,
.orders-record-list small {
    display: block;
    margin-top: 5px;
    color: var(--orders-tertiary);
    font-size: 9px;
}
.orders-record-list {
    display: grid;
    gap: 10px;
}
.orders-record-list article,
.orders-record-grid article {
    min-width: 0;
    padding: 12px;
    border: 1px solid var(--orders-border);
    border-radius: 10px;
    background: var(--orders-surface);
}
.orders-record-list article > div,
.orders-record-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
}
.orders-record-list article strong,
.orders-record-grid article > strong {
    color: var(--orders-text);
    font-size: 11px;
}
.orders-record-list article p,
.orders-review-note {
    margin: 7px 0 0;
    color: var(--orders-muted);
    font-size: 10px;
    line-height: 1.5;
}
.orders-record-list ul,
.orders-record-grid ul {
    margin: 8px 0 0;
    padding-left: 17px;
    color: var(--orders-muted);
    font-size: 10px;
    line-height: 1.7;
}
.orders-mini-status {
    display: inline-flex;
    padding: 4px 7px;
    border-radius: 6px;
    background: color-mix(
        in srgb,
        var(--orders-muted) 8%,
        var(--orders-surface)
    );
    color: var(--orders-muted);
    font-size: 9px;
    font-weight: 700;
    text-transform: capitalize;
    overflow-wrap: anywhere;
}
.orders-record-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}
.orders-section-action {
    margin-left: auto;
    min-height: 31px;
    padding: 0 9px;
    font-size: 10px;
}
.orders-detail-inline-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 14px;
}
.orders-inline-hint {
    color: var(--orders-tertiary);
    font-size: 10px;
}
.orders-shipment-grid {
    grid-template-columns: minmax(240px, 0.8fr) minmax(0, 1.2fr);
}
.orders-shipment-form {
    display: grid;
    align-content: start;
    gap: 11px;
}
.orders-shipment-form label {
    display: grid;
    gap: 6px;
    color: var(--orders-muted);
    font-size: 10px;
    font-weight: 650;
}
.orders-shipment-form select,
.orders-shipment-form input,
.orders-shipment-form textarea {
    width: 100%;
    min-height: 36px;
    padding: 9px 10px;
    border: 1px solid var(--orders-border);
    border-radius: 8px;
    background: var(--orders-surface);
    color: var(--orders-text);
    font: inherit;
}
.orders-shipment-form small {
    color: var(--orders-tertiary);
    font-size: 9px;
    line-height: 1.5;
}
.orders-shipment-list {
    display: grid;
    align-content: start;
    gap: 10px;
}
.orders-shipment-error {
    margin: 8px 0 0;
    color: #b42318;
    font-size: 10px;
}
.orders-sms-table td {
    white-space: normal;
    min-width: 90px;
}
.orders-sms-table .orders-sms-message {
    min-width: 180px;
    max-width: 300px;
    overflow-wrap: anywhere;
}
.orders-detail-empty {
    padding: 18px 10px;
    color: var(--orders-tertiary);
    font-size: 10px;
    text-align: center;
}
.orders-detail-loading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 11px;
    min-height: 240px;
    color: var(--orders-muted);
    font-size: 12px;
}
.orders-spinner {
    width: 18px;
    height: 18px;
    border: 2px solid var(--orders-border);
    border-top-color: var(--orders-primary-color);
    border-radius: 50%;
    animation: orders-spin 0.7s linear infinite;
}
@keyframes orders-spin {
    to {
        transform: rotate(360deg);
    }
}
.orders-detail-footer {
    flex-shrink: 0;
    gap: 12px;
}
.orders-detail-footer > div {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
    flex-wrap: wrap;
}
@media (max-width: 900px) {
    .orders-detail-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .orders-detail-grid {
        grid-template-columns: 1fr;
    }
    .orders-detail-dialog {
        max-height: 96dvh;
    }
}
@media (max-width: 600px) {
    .orders-detail-overlay {
        align-items: flex-end;
        padding: 0;
    }
    .orders-detail-dialog {
        width: 100%;
        max-height: 96dvh;
        border-radius: 18px 18px 0 0;
    }
    .orders-detail-head {
        padding: 17px;
    }
    .orders-detail-body {
        padding: 13px;
        gap: 11px;
    }
    .orders-detail-summary {
        grid-template-columns: 1fr 1fr;
        gap: 7px;
    }
    .orders-detail-total,
    .orders-summary-stat {
        padding: 11px;
    }
    .orders-detail-total strong {
        font-size: 20px;
    }
    .orders-detail-card {
        padding: 12px;
    }
    .orders-info-grid {
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }
    .orders-record-grid,
    .orders-shipment-grid {
        grid-template-columns: 1fr;
    }
    .orders-detail-footer {
        padding: 12px 14px;
    }
    .orders-detail-footer > div {
        justify-content: stretch;
    }
    .orders-detail-footer button {
        flex: 1 1 auto;
    }
    .orders-detail-heading h2 {
        font-size: 19px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .orders-spinner {
        animation: none;
    }
    .orders-clickable-row {
        animation: none !important;
    }
}

/* Order index polish: icon-led KPI cards and a restrained page-entry animation. */
.orders-page {
    animation: orders-page-enter 420ms cubic-bezier(0.2, 0.7, 0.25, 1) both;
}
.orders-metrics {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
}
.orders-metric-card {
    position: relative;
    min-height: 132px;
    overflow: hidden;
    animation: orders-metric-enter 480ms cubic-bezier(0.2, 0.7, 0.25, 1) both;
    transition:
        transform 0.18s ease,
        border-color 0.18s ease,
        box-shadow 0.18s ease;
}
.orders-metric-card:nth-child(2) {
    animation-delay: 55ms;
}
.orders-metric-card:nth-child(3) {
    animation-delay: 110ms;
}
.orders-metric-card:nth-child(4) {
    animation-delay: 165ms;
}
.metric-card-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.metric-icon {
    display: inline-grid;
    place-items: center;
    flex: 0 0 auto;
    width: 38px;
    height: 38px;
    border: 1px solid transparent;
    border-radius: 12px;
}
.metric-total .metric-icon {
    color: #2563eb;
    background: #eff6ff;
    border-color: #dbeafe;
}
.metric-active .metric-icon {
    color: #0d9488;
    background: #f0fdfa;
    border-color: #ccfbf1;
}
.metric-pending .metric-icon {
    color: #b7791f;
    background: #fffbeb;
    border-color: #fef3c7;
}
.metric-fulfilled .metric-icon {
    color: #15803d;
    background: #f0fdf4;
    border-color: #dcfce7;
}
.orders-metric-card > strong {
    display: block;
    margin-top: 3px;
}
.orders-metric-card:hover {
    transform: translateY(-2px);
    border-color: color-mix(
        in srgb,
        var(--orders-primary-color) 28%,
        var(--orders-border)
    );
    box-shadow: 0 8px 22px rgb(16 24 40 / 5%);
}
.orders-table tbody tr:nth-child(1) {
    animation-delay: 20ms;
}
.orders-table tbody tr:nth-child(2) {
    animation-delay: 40ms;
}
.orders-table tbody tr:nth-child(3) {
    animation-delay: 60ms;
}
.orders-table tbody tr:nth-child(4) {
    animation-delay: 80ms;
}
.orders-table tbody tr:nth-child(5) {
    animation-delay: 100ms;
}
.orders-table tbody tr:nth-child(n + 6) {
    animation-delay: 120ms;
}
@keyframes orders-page-enter {
    from {
        opacity: 0;
        transform: translateY(7px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
@keyframes orders-metric-enter {
    from {
        opacity: 0;
        transform: translateY(10px) scale(0.99);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}
@media (max-width: 1100px) {
    .orders-metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 430px) {
    .orders-metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 9px;
    }
    .orders-metric-card {
        min-height: 122px;
        padding: 12px;
    }
    .metric-icon {
        width: 32px;
        height: 32px;
        border-radius: 10px;
    }
    .orders-metric-card > strong {
        font-size: 18px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .orders-page,
    .orders-metric-card,
    .orders-table tbody tr {
        animation: none !important;
        transition: none !important;
    }
    .orders-metric-card:hover {
        transform: none;
    }
}

/* Corrected modal layering and opaque surface overrides */

/* Order detail workspace: richer hierarchy, lifecycle and operational signals */
.orders-detail-dialog {
    width: min(1440px, 100%);
    max-width: 1440px;
    box-shadow: 0 36px 110px rgb(2 8 23 / 32%);
}
.orders-detail-head {
    position: relative;
    flex: 0 0 auto;
    padding: 22px 28px;
}
.orders-detail-head::after {
    position: absolute;
    inset: auto 0 0;
    height: 2px;
    content: '';
    background: linear-gradient(
        90deg,
        var(--orders-primary-color),
        color-mix(in srgb, var(--orders-primary-color) 12%, transparent) 75%,
        transparent
    );
}
.orders-detail-body {
    gap: 18px;
    padding: 22px 28px 30px;
    background: color-mix(
        in srgb,
        var(--orders-page-bg, #f7f9fc) 52%,
        var(--orders-surface, #fff)
    );
}
.orders-detail-total,
.orders-summary-stat {
    box-shadow: 0 2px 8px rgb(16 24 40 / 3%);
    transition:
        transform 0.18s ease,
        box-shadow 0.18s ease;
}
.orders-detail-total:hover,
.orders-summary-stat:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgb(16 24 40 / 7%);
}
.orders-lifecycle-card {
    display: grid;
    gap: 15px;
    padding: 17px 19px;
    border: 1px solid var(--orders-border);
    border-radius: 14px;
    background: var(--orders-surface);
    box-shadow: 0 2px 8px rgb(16 24 40 / 3%);
}
.orders-lifecycle-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.orders-lifecycle-top > div {
    display: grid;
    gap: 4px;
}
.orders-lifecycle-kicker {
    color: var(--orders-tertiary);
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 0.13em;
}
.orders-lifecycle-top strong {
    color: var(--orders-text);
    font-size: 13px;
}
.orders-lifecycle-current {
    padding: 6px 10px;
    border: 1px solid
        color-mix(
            in srgb,
            var(--orders-primary-color) 22%,
            var(--orders-border)
        );
    border-radius: 999px;
    background: color-mix(
        in srgb,
        var(--orders-primary-color) 7%,
        var(--orders-surface)
    );
    color: var(--orders-primary-color);
    font-size: 10px;
    font-weight: 750;
    text-transform: capitalize;
}
.orders-lifecycle-steps {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 8px;
}
.orders-lifecycle-step {
    position: relative;
    display: flex;
    align-items: center;
    gap: 9px;
    color: var(--orders-tertiary);
    font-size: 10px;
    font-weight: 650;
}
.orders-lifecycle-step:not(:last-child)::after {
    position: absolute;
    top: 14px;
    left: 35px;
    right: 0;
    height: 2px;
    background: var(--orders-border);
    content: '';
    transform: translateX(8px);
}
.orders-lifecycle-step.is-reached {
    color: var(--orders-text);
}
.orders-lifecycle-step.is-reached:not(:last-child)::after {
    background: color-mix(
        in srgb,
        var(--orders-primary-color) 45%,
        var(--orders-border)
    );
}
.orders-lifecycle-marker {
    z-index: 1;
    display: grid;
    place-items: center;
    flex: 0 0 29px;
    width: 29px;
    height: 29px;
    border: 1px solid var(--orders-border);
    border-radius: 50%;
    background: var(--orders-surface);
    color: var(--orders-tertiary);
    font-size: 10px;
}
.orders-lifecycle-step.is-reached .orders-lifecycle-marker {
    border-color: var(--orders-primary-color);
    background: var(--orders-primary-color);
    color: #fff;
}
.orders-lifecycle-steps.is-cancelled .orders-lifecycle-step {
    color: var(--orders-tertiary);
}
.orders-lifecycle-steps.is-cancelled .orders-lifecycle-marker {
    border-color: #fda29b;
    background: #fff1f0;
    color: #b42318;
}
.orders-lifecycle-bottom {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 18px;
    padding-top: 12px;
    border-top: 1px solid var(--orders-border);
}
.orders-lifecycle-bottom span {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    color: var(--orders-muted);
    font-size: 10px;
}
.orders-lifecycle-bottom svg {
    color: var(--orders-tertiary);
}
.orders-lifecycle-alert {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 10px 12px;
    border: 1px solid #fecaca;
    border-radius: 9px;
    background: #fff7f7;
    color: #b42318;
    font-size: 10px;
    line-height: 1.5;
}
.orders-lifecycle-alert.is-info {
    border-color: #bfdbfe;
    background: #eff6ff;
    color: #1d4ed8;
}
.orders-operations-insights {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
}
.orders-operations-insights article {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    min-width: 0;
    padding: 14px;
    border: 1px solid var(--orders-border);
    border-radius: 12px;
    background: var(--orders-surface);
}
.orders-insight-icon {
    display: grid;
    place-items: center;
    flex: 0 0 34px;
    width: 34px;
    height: 34px;
    border-radius: 10px;
    background: #fff4d6;
    color: #9a6700;
}
.orders-insight-icon.is-green {
    background: #dcfce7;
    color: #15803d;
}
.orders-insight-icon.is-blue {
    background: #dbeafe;
    color: #1d4ed8;
}
.orders-insight-icon.is-violet {
    background: #ede9fe;
    color: #6d28d9;
}
.orders-operations-insights article > div {
    display: grid;
    gap: 4px;
    min-width: 0;
}
.orders-operations-insights small {
    color: var(--orders-muted);
    font-size: 9px;
    font-weight: 650;
}
.orders-operations-insights strong {
    color: var(--orders-text);
    font-size: 18px;
    line-height: 1.1;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}
.orders-operations-insights article span:last-child {
    color: var(--orders-tertiary);
    font-size: 9px;
    line-height: 1.4;
    overflow-wrap: anywhere;
}
.orders-detail-card {
    box-shadow: 0 2px 8px rgb(16 24 40 / 3%);
}
.orders-section-heading {
    padding-bottom: 11px;
    border-bottom: 1px solid
        color-mix(in srgb, var(--orders-border) 72%, transparent);
}
.orders-detail-footer {
    position: relative;
    z-index: 2;
    flex: 0 0 auto;
    box-shadow: 0 -5px 20px rgb(16 24 40 / 4%);
}
.orders-detail-footer > span {
    line-height: 1.5;
}
@media (max-width: 900px) {
    .orders-operations-insights {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .orders-detail-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 600px) {
    .orders-detail-head {
        padding: 17px;
    }
    .orders-detail-body {
        padding: 14px;
        gap: 12px;
    }
    .orders-lifecycle-card {
        padding: 13px;
    }
    .orders-lifecycle-steps {
        gap: 3px;
    }
    .orders-lifecycle-step {
        flex-direction: column;
        align-items: flex-start;
        gap: 5px;
        font-size: 9px;
    }
    .orders-lifecycle-step:not(:last-child)::after {
        top: 14px;
        left: 27px;
        transform: none;
    }
    .orders-lifecycle-bottom {
        display: grid;
        gap: 8px;
    }
    .orders-operations-insights {
        gap: 7px;
    }
    .orders-operations-insights article {
        padding: 10px;
        gap: 8px;
    }
    .orders-insight-icon {
        flex-basis: 28px;
        width: 28px;
        height: 28px;
    }
    .orders-operations-insights strong {
        font-size: 16px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .orders-detail-total,
    .orders-summary-stat {
        transition: none;
    }
}

/* Order details is teleported to body so transformed ERP shells cannot trap fixed positioning. */
body:has(.orders-detail-overlay) {
    overflow: hidden !important;
}
.orders-overlay.orders-detail-overlay {
    position: fixed !important;
    inset: 0 !important;
isolation: isolate;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 100vw !important;
    height: 100vh !important;
    height: 100dvh !important;
    max-width: none !important;
    max-height: none !important;
    margin: 0 !important;
    padding: clamp(16px, 3vw, 44px) !important;
    overflow: hidden !important;
    box-sizing: border-box !important;
    background: rgb(8 15 30 / 58%) !important;
    -webkit-backdrop-filter: blur(12px) saturate(0.78) !important;
    backdrop-filter: blur(12px) saturate(0.78) !important;
    animation: orderBackdropIn 0.18s ease-out both;
}
.orders-overlay.orders-detail-overlay > .orders-dialog.orders-detail-dialog {
    position: relative !important;
    z-index: 1 !important;
    flex: 0 1 auto !important;
    width: min(1240px, calc(100vw - 88px)) !important;
    max-width: 1240px !important;
    height: auto !important;
    max-height: min(92vh, 1120px) !important;
    max-height: min(92dvh, 1120px) !important;
    margin: auto !important;
    border-radius: 22px !important;
    overflow: hidden !important;
    background: #ffffff !important;
    background-color: #ffffff !important;
    color: #101828 !important;
    opacity: 1 !important;
    box-shadow:
        0 32px 100px rgb(2 8 23 / 42%),
        0 0 0 1px rgb(255 255 255 / 18%) !important;
    animation: orderDialogIn 0.22s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
@keyframes orderBackdropIn {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}
@keyframes orderDialogIn {
    from {
        opacity: 0;
        transform: translateY(12px) scale(0.985);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}
@media (max-width: 900px) {
    .orders-overlay.orders-detail-overlay
        > .orders-dialog.orders-detail-dialog {
        width: calc(100vw - 32px) !important;
        max-width: calc(100vw - 32px) !important;
    }
}
@media (max-width: 760px) {
    .orders-overlay.orders-detail-overlay {
        padding: 10px !important;
    }
    .orders-overlay.orders-detail-overlay
        > .orders-dialog.orders-detail-dialog {
        width: 100% !important;
        max-width: 100% !important;
    }
    .orders-overlay.orders-detail-overlay
        > .orders-dialog.orders-detail-dialog {
        max-height: 96vh !important;
        max-height: 96dvh !important;
        border-radius: 18px !important;
    }
}
@media (prefers-reduced-motion: reduce) {
    .orders-overlay.orders-detail-overlay,
    .orders-overlay.orders-detail-overlay
        > .orders-dialog.orders-detail-dialog {
        animation: none !important;
    }
}

/* Keep the dialog surface fully opaque regardless of the ERP theme variables. */
.orders-overlay.orders-detail-overlay .orders-detail-dialog,
.orders-overlay.orders-detail-overlay .orders-detail-head,
.orders-overlay.orders-detail-overlay .orders-detail-footer {
    background-color: #ffffff !important;
    opacity: 1 !important;
}
.orders-overlay.orders-detail-overlay .orders-detail-body {
    background-color: #f7f9fc !important;
    opacity: 1 !important;
}
.orders-overlay.orders-detail-overlay .orders-detail-card,
.orders-overlay.orders-detail-overlay .orders-detail-total,
.orders-overlay.orders-detail-overlay .orders-summary-stat,
.orders-overlay.orders-detail-overlay .orders-lifecycle-card,
.orders-overlay.orders-detail-overlay .orders-operations-insights article,
.orders-overlay.orders-detail-overlay .orders-record-list article,
.orders-overlay.orders-detail-overlay .orders-record-grid article {
    background-color: #ffffff !important;
    opacity: 1 !important;
}
.orders-overlay.orders-detail-overlay .orders-detail-dialog button {
    opacity: 1;
}

/* Final modal surface contract: backdrop is translucent; dialog is fully opaque. */
.orders-overlay.orders-detail-overlay > .orders-dialog.orders-detail-dialog {
    background: #fff !important;
    background-color: #fff !important;
    opacity: 1 !important;
    isolation: isolate !important;
}
.orders-overlay.orders-detail-overlay
    > .orders-dialog.orders-detail-dialog
    > .orders-detail-head,
.orders-overlay.orders-detail-overlay
    > .orders-dialog.orders-detail-dialog
    > .orders-detail-footer {
    background: #fff !important;
    background-color: #fff !important;
    opacity: 1 !important;
}
.orders-overlay.orders-detail-overlay
    > .orders-dialog.orders-detail-dialog
    > .orders-detail-body {
    background: #f7f9fc !important;
    background-color: #f7f9fc !important;
    opacity: 1 !important;
}
.orders-overlay.orders-detail-overlay .orders-detail-card,
.orders-overlay.orders-detail-overlay .orders-detail-total,
.orders-overlay.orders-detail-overlay .orders-summary-stat,
.orders-overlay.orders-detail-overlay .orders-lifecycle-card,
.orders-overlay.orders-detail-overlay .orders-operations-insights article,
.orders-overlay.orders-detail-overlay .orders-record-list article,
.orders-overlay.orders-detail-overlay .orders-record-grid article {
    background: #fff !important;
    background-color: #fff !important;
    opacity: 1 !important;
}

/* Refined order workspace: narrower dialog, clearer icon-led metadata. */
.orders-overlay.orders-detail-overlay .orders-summary-label {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: #64748b;
    font-size: 11px;
    font-weight: 750;
    letter-spacing: 0.01em;
}
.orders-overlay.orders-detail-overlay .orders-summary-label :deep(svg) {
    flex: 0 0 auto;
    color: #0f9f6e;
}
.orders-overlay.orders-detail-overlay .orders-detail-total,
.orders-overlay.orders-detail-overlay .orders-summary-stat {
    border-radius: 16px;
    border: 1px solid #e5ebf3;
    box-shadow: 0 4px 14px rgb(15 23 42 / 3%);
}
.orders-overlay.orders-detail-overlay .orders-detail-total {
    border-color: #b8ead8;
    background: linear-gradient(145deg, #f0fbf6, #ffffff) !important;
}
.orders-overlay.orders-detail-overlay .orders-section-icon {
    box-shadow: inset 0 0 0 1px rgb(15 159 110 / 7%);
}
.orders-overlay.orders-detail-overlay .orders-detail-head {
    background: linear-gradient(115deg, #ffffff 58%, #f0faf6 100%) !important;
}
.orders-overlay.orders-detail-overlay .orders-detail-body {
    padding: 22px 24px !important;
    gap: 16px;
}
.orders-overlay.orders-detail-overlay .orders-detail-card {
    border-radius: 16px;
    border-color: #e6ebf2;
    box-shadow: 0 5px 18px rgb(15 23 42 / 3%);
}
@media (max-width: 760px) {
    .orders-overlay.orders-detail-overlay .orders-detail-body {
        padding: 14px !important;
    }
}

/* Order details UX upgrades: status chips, customer contact clarity, SMS composer and courier workflow. */
.orders-lifecycle-badges {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 9px;
}
.orders-stage-badge {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-width: 0;
    padding: 11px 10px;
    border: 1px solid #e1e7ef;
    border-radius: 12px;
    background: #fff;
    color: #667085;
    font-size: 11px;
    font-weight: 750;
    text-align: center;
}
.orders-stage-badge.is-reached {
    border-color: #a7f3d0;
    background: #ecfdf5;
    color: #047857;
}
.orders-stage-badge.is-current {
    border-color: #059669;
    background: #059669;
    color: #fff;
    box-shadow: 0 5px 14px rgb(5 150 105 / 18%);
}
.orders-stage-badge.is-current .orders-stage-active-check {
    margin-left: auto;
}
.orders-lifecycle-steps.is-cancelled .orders-stage-badge {
    border-color: #fecaca;
    background: #fff1f2;
    color: #b42318;
}
.orders-lifecycle-alert.is-success {
    border-color: #a7f3d0;
    background: #ecfdf5;
    color: #047857;
}
.orders-customer-info-grid > div {
    min-width: 0;
    padding: 10px 11px;
    border: 1px solid #edf0f5;
    border-radius: 10px;
    background: #fbfcfe;
}
.orders-customer-info-grid dt {
    display: flex;
    align-items: center;
    gap: 5px;
    color: #667085;
}
.orders-customer-info-grid dd {
    overflow-wrap: anywhere;
    line-height: 1.55;
}
.orders-customer-info-grid dd a {
    color: #175cd3;
    text-decoration: none;
}
.orders-customer-info-grid dd a:hover {
    text-decoration: underline;
}
.orders-field-missing {
    color: #98a2b3;
    font-weight: 500;
}
.orders-channel-chip {
    display: inline-flex;
    padding: 4px 7px;
    border-radius: 6px;
    background: #eef4ff;
    color: #3538cd;
    font-size: 10px;
    font-weight: 750;
    text-transform: capitalize;
}
.orders-note-block > span {
    display: flex;
    align-items: center;
    gap: 6px;
}
.orders-sms-workspace {
    display: grid;
    gap: 15px;
}
.orders-sms-composer {
    display: grid;
    gap: 13px;
    padding: 16px;
    border: 1px solid #dbe5f0;
    border-radius: 14px;
    background: linear-gradient(145deg, #f8fbff, #fff 72%);
}
.orders-sms-composer-top,
.orders-sms-recipient,
.orders-sms-compose-actions,
.orders-sms-history-head,
.orders-sms-log-title,
.orders-sms-log-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.orders-sms-recipient {
    justify-content: flex-start;
}
.orders-sms-avatar {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 11px;
    background: #dbeafe;
    color: #1d4ed8;
}
.orders-sms-recipient strong,
.orders-sms-recipient small {
    display: block;
}
.orders-sms-recipient strong {
    color: #101828;
    font-size: 12px;
}
.orders-sms-recipient small {
    margin-top: 3px;
    color: #667085;
    font-size: 10px;
}
.orders-sms-provider {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 8px;
    border-radius: 999px;
    background: #ecfdf3;
    color: #027a48;
    font-size: 9px;
    font-weight: 750;
}
.orders-sms-compose-fields {
    display: grid;
    grid-template-columns: minmax(180px, 0.7fr) minmax(0, 1.5fr);
    gap: 12px;
}
.orders-sms-compose-fields label {
    display: grid;
    align-content: start;
    gap: 6px;
    color: #344054;
    font-size: 11px;
    font-weight: 750;
}
.orders-sms-compose-fields select,
.orders-sms-compose-fields textarea {
    width: 100%;
    min-width: 0;
    border: 1px solid #d0d5dd;
    border-radius: 9px;
    padding: 10px 11px;
    background: #fff;
    color: #101828;
    font: inherit;
    font-size: 11px;
}
.orders-sms-compose-fields textarea {
    resize: vertical;
    line-height: 1.6;
}
.orders-sms-preview-note {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 9px 10px;
    border-radius: 9px;
    background: #eff8ff;
    color: #175cd3;
    font-size: 10px;
    line-height: 1.55;
}
.orders-sms-preview-note svg {
    flex: 0 0 auto;
    margin-top: 1px;
}
.orders-sms-compose-actions {
    padding-top: 11px;
    border-top: 1px solid #e4e7ec;
}
.orders-sms-compose-actions > span {
    display: flex;
    align-items: center;
    gap: 5px;
    color: #667085;
    font-size: 10px;
}
.orders-sms-history-head {
    justify-content: flex-start;
    padding-top: 3px;
}
.orders-sms-history-head strong {
    display: flex;
    align-items: center;
    gap: 7px;
    color: #344054;
    font-size: 12px;
}
.orders-sms-history-head > span {
    color: #98a2b3;
    font-size: 10px;
}
.orders-sms-log-list {
    display: grid;
    gap: 9px;
}
.orders-sms-log-card {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 13px;
    border: 1px solid #eaecf0;
    border-radius: 12px;
    background: #fff;
}
.orders-sms-log-icon {
    display: grid;
    place-items: center;
    flex: 0 0 32px;
    width: 32px;
    height: 32px;
    border-radius: 9px;
    background: #eff8ff;
    color: #1570ef;
}
.orders-sms-log-icon.is-success {
    background: #ecfdf3;
    color: #039855;
}
.orders-sms-log-icon.is-error {
    background: #fef3f2;
    color: #d92d20;
}
.orders-sms-log-content {
    flex: 1;
    min-width: 0;
}
.orders-sms-log-title {
    justify-content: flex-start;
    flex-wrap: wrap;
}
.orders-sms-log-title strong {
    color: #344054;
    font-size: 11px;
    text-transform: capitalize;
}
.orders-sms-log-content > p {
    margin: 7px 0;
    color: #475467;
    font-size: 11px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}
.orders-sms-log-meta {
    justify-content: flex-start;
    flex-wrap: wrap;
    gap: 7px 15px;
    color: #98a2b3;
    font-size: 9px;
}
.orders-sms-log-meta span {
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
.orders-detail-empty {
    display: grid;
    justify-items: center;
    gap: 6px;
    padding: 25px 15px;
    color: #98a2b3;
    text-align: center;
}
.orders-detail-empty strong {
    color: #475467;
    font-size: 12px;
}
.orders-detail-empty span {
    font-size: 10px;
}
.orders-courier-checklist {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
}
.orders-courier-checklist span {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 8px;
    border: 1px solid #e4e7ec;
    border-radius: 8px;
    background: #fff;
    color: #667085;
    font-size: 9px;
    font-weight: 650;
}
.orders-shipment-form > label > span {
    display: flex;
    align-items: center;
    gap: 5px;
}
.orders-shipment-card {
    padding: 15px;
}
@media (max-width: 700px) {
    .orders-lifecycle-badges {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .orders-sms-compose-fields {
        grid-template-columns: 1fr;
    }
    .orders-sms-compose-actions {
        align-items: stretch;
        flex-direction: column;
    }
    .orders-sms-compose-actions .orders-primary {
        justify-content: center;
    }
}

/* Create Order modal refinements */
.orders-create-dialog {
    width: min(920px, 100%);
    max-height: min(92dvh, 940px);
    border-radius: 22px;
    box-shadow: 0 34px 110px rgb(2 8 23 / 32%);
}

.orders-create-dialog .orders-dialog-head {
    position: relative;
    flex: 0 0 auto;
    padding: 23px 28px;
    background:
        radial-gradient(
            ellipse at top right,
            rgb(219 231 255 / 72%),
            transparent 48%
        ),
        var(--card, #fff);
}

.orders-create-dialog .orders-dialog-head h2 {
    font-size: clamp(22px, 2.3vw, 27px);
    font-weight: 800;
    letter-spacing: -0.045em;
}

.orders-create-dialog .orders-dialog-head p {
    max-width: 560px;
    line-height: 1.55;
}

.orders-create-dialog .orders-dialog-body {
    flex: 1 1 auto;
    overscroll-behavior: contain;
    padding: 24px 28px;
    background: var(--background, #fff);
}

.orders-create-dialog .orders-form-grid {
    gap: 18px 16px;
}

.orders-create-dialog .orders-form-grid label,
.orders-create-dialog .orders-add-line label {
    color: var(--foreground, #263247);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.005em;
}

.orders-create-dialog .orders-form-grid input,
.orders-create-dialog .orders-form-grid select,
.orders-create-dialog .orders-form-grid textarea,
.orders-create-dialog .orders-add-line select,
.orders-create-dialog .orders-add-line input {
    min-height: 42px;
    border-color: var(--border, #dce3ed);
    border-radius: 11px;
    background: var(--card, #fff);
    transition:
        border-color 0.18s ease,
        box-shadow 0.18s ease,
        background 0.18s ease;
}

.orders-create-dialog .orders-form-grid textarea {
    min-height: 76px;
}

.orders-create-dialog .orders-form-grid input:focus,
.orders-create-dialog .orders-form-grid select:focus,
.orders-create-dialog .orders-form-grid textarea:focus,
.orders-create-dialog .orders-add-line select:focus,
.orders-create-dialog .orders-add-line input:focus {
    border-color: #7898f5;
    box-shadow: 0 0 0 3px rgb(76 110 245 / 12%);
    outline: none;
}

.orders-create-dialog .orders-add-line {
    grid-template-columns: minmax(0, 1fr) 112px auto;
    gap: 12px;
    margin-top: 24px;
    padding: 22px 0 18px;
    border-top: 1px solid var(--border, #e8edf4);
}

.orders-create-dialog .orders-secondary,
.orders-create-dialog .orders-primary {
    min-height: 42px;
    border-radius: 11px;
    white-space: nowrap;
}

.orders-create-dialog .orders-cart {
    border-color: var(--border, #e0e7f0);
    border-radius: 14px;
    background: var(--card, #fff);
}

.orders-create-dialog .orders-cart-empty {
    padding: 28px 18px;
    line-height: 1.6;
}

.orders-create-dialog .orders-cart-line {
    gap: 14px;
    padding: 14px 16px;
}

.orders-create-dialog .orders-cart-line > div strong {
    overflow-wrap: anywhere;
    line-height: 1.45;
}

.orders-create-dialog .orders-cart-line > strong {
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}

.orders-create-dialog .orders-cart-line > button {
    flex: 0 0 30px;
    width: 30px;
    height: 30px;
    border: 1px solid #fee2e2;
    border-radius: 9px;
    background: #fff7f7;
    line-height: 1;
}

.orders-create-dialog .orders-total {
    margin-top: 12px;
    padding: 17px 18px;
    border: 1px solid #dbe5ff;
    border-radius: 14px;
    background: linear-gradient(120deg, #f5f8ff, #fff);
}

.orders-create-dialog .orders-total span {
    color: #52617a;
    font-size: 12px;
    font-weight: 700;
}

.orders-create-dialog .orders-total strong {
    color: #254bb5;
    font-size: clamp(21px, 2.5vw, 27px);
    font-variant-numeric: tabular-nums;
}

.orders-create-dialog .orders-dialog-footer {
    position: relative;
    flex: 0 0 auto;
    padding: 16px 28px;
    background: var(--card, #fff);
}

.orders-create-dialog .orders-dialog-footer > span {
    max-width: 250px;
    line-height: 1.5;
}

@media (max-width: 640px) {
    .orders-overlay {
        align-items: flex-end;
        padding: 8px;
    }

    .orders-create-dialog {
        width: 100%;
        max-height: 94dvh;
        border-radius: 20px 20px 14px 14px;
    }

    .orders-create-dialog .orders-dialog-head {
        padding: 18px 18px;
    }

    .orders-create-dialog .orders-dialog-body {
        padding: 18px;
    }

    .orders-create-dialog .orders-form-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 14px;
    }

    .orders-create-dialog .orders-form-wide {
        grid-column: auto;
    }

    .orders-create-dialog .orders-add-line {
        grid-template-columns: minmax(0, 1fr) 88px;
        align-items: end;
        gap: 10px;
    }

    .orders-create-dialog .orders-add-line .orders-form-wide {
        grid-column: 1 / -1;
    }

    .orders-create-dialog .orders-add-line > button {
        grid-column: 1 / -1;
        width: 100%;
    }

    .orders-create-dialog .orders-dialog-footer {
        align-items: stretch;
        flex-direction: column;
        padding: 14px 18px;
    }

    .orders-create-dialog .orders-dialog-footer > span {
        max-width: none;
    }

    .orders-create-dialog .orders-dialog-footer > div {
        display: grid;
        grid-template-columns: 1fr;
    }

    .orders-create-dialog .orders-dialog-footer button {
        width: 100%;
    }
}

/* Create Order modal — aligned with the Order Details visual system */
.orders-create-overlay {display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(10px, 2.2vw, 28px);
}
.orders-create-dialog {
    display: flex;
    flex-direction: column;
    width: min(1100px, 100%);
    max-width: 1100px;
    max-height: min(88dvh, 920px);
    min-height: 0;
    overflow: hidden;
    border: 1px solid rgb(226 232 240 / 90%);
    border-radius: 24px;
    background: #f5f8fc;
    box-shadow: 0 32px 100px rgb(15 23 42 / 32%);
    animation: orders-create-enter 180ms ease-out;
}
@keyframes orders-create-enter {
    from {
        opacity: 0;
        transform: translateY(8px) scale(0.99);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}
.orders-create-head {
    position: relative;
    z-index: 1;
    flex: 0 0 auto;
    display: flex;
    justify-content: space-between;
    gap: 20px;
    padding: 24px 30px;
    background: #fff;
    border-bottom: 1px solid #e8edf4;
}
.orders-create-heading {
    display: flex;
    align-items: center;
    gap: 15px;
    min-width: 0;
}
.orders-create-icon {
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    flex: 0 0 48px;
    border: 1px solid #ccefe2;
    border-radius: 15px;
    background: #ecfdf5;
    color: #059669;
}
.orders-create-head h2 {
    margin: 4px 0 5px;
    font-size: clamp(22px, 2.2vw, 28px);
    font-weight: 780;
    letter-spacing: -0.035em;
}
.orders-create-head p {
    margin: 0;
    color: #64748b;
    font-size: 12px;
}
.orders-create-head .orders-close {
    display: grid;
    place-items: center;
    width: 42px;
    height: 42px;
    border: 1px solid #d7e0eb;
    border-radius: 12px;
    background: #fff;
}
.orders-create-body {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 22px 28px 26px;
    background: #f5f8fc;
    scrollbar-gutter: stable;
}
.orders-create-section {
    padding: 22px;
    border: 1px solid #e5ebf3;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 3px 12px rgb(15 23 42 / 3%);
}
.orders-create-section + .orders-create-section {
    margin-top: 18px;
}
.orders-create-section-title {
    display: flex;
    align-items: center;
    gap: 11px;
    margin-bottom: 20px;
}
.orders-create-section-icon {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    border: 1px solid #e0f2eb;
    border-radius: 12px;
    background: #f0fdf7;
    color: #059669;
}
.orders-create-section-title h3 {
    margin: 0 0 4px;
    color: #101828;
    font-size: 14px;
    font-weight: 750;
}
.orders-create-section-title p {
    margin: 0;
    color: #667085;
    font-size: 11px;
    line-height: 1.5;
}
.orders-create-count {
    margin-left: auto;
    padding: 6px 10px;
    border: 1px solid #d1fae5;
    border-radius: 999px;
    background: #ecfdf5;
    color: #047857;
    font-size: 11px;
    font-weight: 750;
    white-space: nowrap;
}
.orders-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 17px 18px;
}
.orders-form-grid label,
.orders-add-line label {
    display: flex;
    flex-direction: column;
    min-width: 0;
    gap: 8px;
    color: #344054;
    font-size: 12px;
    font-weight: 650;
}
.orders-form-grid label > span,
.orders-add-line label > span {
    display: flex;
    align-items: center;
    gap: 6px;
}
.orders-form-grid label > span svg,
.orders-add-line label > span svg {
    color: #667085;
}
.orders-form-grid label i,
.orders-add-line label i {
    color: #dc2626;
    font-style: normal;
}
.orders-form-grid input,
.orders-form-grid select,
.orders-form-grid textarea,
.orders-add-line select,
.orders-add-line input {
    width: 100%;
    min-width: 0;
    min-height: 46px;
    padding: 11px 13px;
    border: 1px solid #dce4ee;
    border-radius: 11px;
    background: #fff;
    color: #101828;
    font-size: 12px;
    transition:
        border-color 0.16s ease,
        box-shadow 0.16s ease;
}
.orders-form-grid textarea {
    min-height: 88px;
    resize: vertical;
}
.orders-form-grid input::placeholder,
.orders-form-grid textarea::placeholder {
    color: #98a2b3;
}
.orders-form-grid input:focus,
.orders-form-grid select:focus,
.orders-form-grid textarea:focus,
.orders-add-line select:focus,
.orders-add-line input:focus {
    outline: none;
    border-color: #10a879;
    box-shadow: 0 0 0 4px rgb(16 168 121 / 10%);
}
.orders-form-grid input:disabled,
.orders-add-line select:disabled,
.orders-add-line input:disabled {
    cursor: not-allowed;
    background: #f2f4f7;
    color: #98a2b3;
}
.orders-form-wide {
    grid-column: 1 / -1;
}
.orders-create-products .orders-create-section-title {
    margin-bottom: 18px;
}
.orders-add-line {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 140px auto;
    align-items: end;
    gap: 12px;
    margin: 0;
    padding: 0 0 20px;
    border: 0;
    border-bottom: 1px solid #edf1f6;
}
.orders-add-item-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 46px;
    padding: 0 18px;
    white-space: nowrap;
}
.orders-cart {
    margin-top: 16px;
    overflow: hidden;
    border: 1px solid #e6ecf3;
    border-radius: 14px;
    background: #fff;
}
.orders-cart-empty {
    display: flex;
    align-items: center;
    flex-direction: column;
    gap: 7px;
    padding: 30px 18px;
    color: #667085;
    text-align: center;
    font-size: 12px;
}
.orders-cart-empty strong {
    color: #344054;
    font-size: 13px;
}
.orders-cart-empty-icon {
    display: grid;
    place-items: center;
    width: 46px;
    height: 46px;
    margin-bottom: 3px;
    border-radius: 14px;
    background: #f2f6fb;
    color: #667085;
}
.orders-cart-line {
    display: grid;
    grid-template-columns: 38px minmax(0, 1fr) auto 36px;
    align-items: center;
    gap: 12px;
    padding: 13px 15px;
    border-bottom: 1px solid #edf1f6;
}
.orders-cart-line:last-child {
    border-bottom: 0;
}
.orders-cart-product-icon {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: #f0fdf7;
    color: #059669;
}
.orders-cart-product {
    display: flex;
    flex-direction: column;
    gap: 5px;
    min-width: 0;
}
.orders-cart-product strong {
    overflow-wrap: anywhere;
    color: #101828;
    font-size: 12px;
    font-weight: 700;
}
.orders-cart-product small {
    color: #667085;
    font-size: 10px;
}
.orders-cart-line-total {
    color: #101828;
    font-size: 12px;
    white-space: nowrap;
}
.orders-remove-item {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    border: 1px solid #fee2e2;
    border-radius: 10px;
    background: #fff7f7;
    color: #dc2626;
    transition:
        background 0.15s ease,
        border-color 0.15s ease;
}
.orders-remove-item:hover {
    border-color: #fca5a5;
    background: #fee2e2;
}
.orders-total {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    margin-top: 16px;
    padding: 17px 19px;
    border: 1px solid #ccefe2;
    border-radius: 14px;
    background: linear-gradient(110deg, #f0fdf7, #fff);
}
.orders-total > div {
    display: flex;
    flex-direction: column;
    gap: 5px;
}
.orders-total span {
    display: flex;
    align-items: center;
    gap: 7px;
    color: #344054;
    font-size: 12px;
    font-weight: 700;
}
.orders-total span svg {
    color: #059669;
}
.orders-total small {
    color: #667085;
    font-size: 10px;
}
.orders-total strong {
    color: #047857;
    font-size: 23px;
    font-weight: 800;
    letter-spacing: -0.03em;
    white-space: nowrap;
}
.orders-create-footer {
    position: relative;
    z-index: 1;
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 15px 28px;
    border-top: 1px solid #e5ebf3;
    background: #fff;
}
.orders-create-footer-note {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #667085;
    font-size: 11px;
    line-height: 1.5;
}
.orders-create-footer-note svg {
    flex: 0 0 auto;
    color: #059669;
}
.orders-create-footer > div:last-child {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 9px;
}
.orders-create-footer button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 42px;
    border-radius: 11px;
    padding: 0 15px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}
.orders-create-footer .orders-primary {
    box-shadow: 0 5px 14px rgb(5 150 105 / 16%);
}
.orders-create-footer button:disabled {
    cursor: not-allowed;
    opacity: 0.55;
    box-shadow: none;
}
@media (max-width: 760px) {
    .orders-create-overlay {
        padding: 8px;
    }
    .orders-create-dialog {
        max-height: 94dvh;
        border-radius: 18px;
    }
    .orders-create-head {
        padding: 18px;
    }
    .orders-create-heading {
        gap: 11px;
    }
    .orders-create-icon {
        width: 42px;
        height: 42px;
        flex-basis: 42px;
    }
    .orders-create-head p {
        max-width: 42ch;
    }
    .orders-create-body {
        padding: 14px;
    }
    .orders-create-section {
        padding: 15px;
        border-radius: 15px;
    }
    .orders-form-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 14px;
    }
    .orders-form-wide {
        grid-column: auto;
    }
    .orders-add-line {
        grid-template-columns: minmax(0, 1fr) 100px;
    }
    .orders-add-line .orders-form-wide {
        grid-column: 1 / -1;
    }
    .orders-add-item-button {
        grid-column: 1 / -1;
        width: 100%;
    }
    .orders-create-footer {
        align-items: stretch;
        flex-direction: column;
        padding: 13px 16px;
    }
    .orders-create-footer > div:last-child {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
    }
    .orders-create-footer button {
        padding: 0 11px;
    }
}
@media (max-width: 420px) {
    .orders-create-head h2 {
        font-size: 21px;
    }
    .orders-create-head p {
        font-size: 11px;
    }
    .orders-create-section-title {
        align-items: flex-start;
    }
    .orders-create-count {
        font-size: 10px;
    }
    .orders-cart-line {
        grid-template-columns: 32px minmax(0, 1fr) auto;
        gap: 8px;
        padding: 11px;
    }
    .orders-cart-product-icon {
        width: 32px;
        height: 32px;
    }
    .orders-cart-line-total {
        grid-column: 2;
    }
    .orders-remove-item {
        grid-column: 3;
        grid-row: 1 / span 2;
    }
    .orders-total strong {
        font-size: 19px;
    }
}

/* Focused Create Order fixes: product picker and visible submit action */
.orders-product-picker {
    position: relative;
}
.orders-product-picker-trigger {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    min-height: 68px;
    padding: 10px 13px;
    border: 1px solid #dce4ee;
    border-radius: 13px;
    background: #fff;
    color: #101828;
    text-align: left;
    transition:
        border-color 0.16s ease,
        box-shadow 0.16s ease,
        background 0.16s ease;
}
.orders-product-picker-trigger:hover:not(:disabled),
.orders-product-picker-trigger[aria-expanded='true'] {
    border-color: #10a879;
    box-shadow: 0 0 0 3px rgb(16 168 121 / 8%);
}
.orders-product-picker-trigger:disabled {
    cursor: not-allowed;
    background: #f2f4f7;
    color: #98a2b3;
}
.orders-product-thumb {
    overflow: hidden;
    display: grid;
    place-items: center;
    flex: 0 0 46px;
    width: 46px;
    height: 46px;
    border: 1px solid #d1fae5;
    border-radius: 12px;
    background: linear-gradient(145deg, #ecfdf5, #f8fffb);
    color: #059669;
}
.orders-product-thumb img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.orders-product-trigger-copy,
.orders-product-option-copy {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
}
.orders-product-trigger-copy strong,
.orders-product-option-copy strong {
    overflow-wrap: anywhere;
    color: #101828;
    font-size: 12px;
    font-weight: 750;
}
.orders-product-trigger-copy small,
.orders-product-option-copy small,
.orders-product-option-price small {
    color: #667085;
    font-size: 10px;
    font-weight: 500;
}
.orders-product-trigger-price {
    display: flex;
    flex: 0 0 auto;
    flex-direction: column;
    gap: 4px;
    color: #047857;
    font-size: 13px;
    font-weight: 800;
    text-align: right;
}
.orders-product-trigger-price small {
    color: #667085;
    font-size: 10px;
    font-weight: 600;
}
.orders-product-options {
    position: absolute;
    z-index: 20;
    top: calc(100% + 7px);
    left: 0;
    right: 0;
    max-height: 290px;
    overflow-y: auto;
    padding: 6px;
    border: 1px solid #e1e8f0;
    border-radius: 15px;
    background: #fff;
    box-shadow: 0 18px 42px rgb(15 23 42 / 16%);
}
.orders-product-option {
    display: flex;
    align-items: center;
    gap: 11px;
    width: 100%;
    padding: 10px;
    border: 1px solid transparent;
    border-radius: 11px;
    background: #fff;
    color: #101828;
    text-align: left;
    transition:
        background 0.15s ease,
        border-color 0.15s ease;
}
.orders-product-option + .orders-product-option {
    margin-top: 3px;
}
.orders-product-option:hover,
.orders-product-option.is-selected {
    border-color: #ccefe2;
    background: #f4fcf8;
}
.orders-product-option-price {
    display: flex;
    align-items: flex-end;
    flex: 0 0 110px;
    flex-direction: column;
    gap: 4px;
    text-align: right;
}
.orders-product-option-price strong {
    color: #047857;
    font-size: 13px;
    font-weight: 800;
    white-space: nowrap;
}
.orders-product-option-price svg {
    color: #059669;
}
.orders-product-stock {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    align-self: flex-start;
    margin-top: 3px;
    color: #047857;
    font-size: 10px;
    font-weight: 700;
}
.orders-product-stock.is-low {
    color: #b45309;
}
.orders-product-stock.is-empty {
    color: #dc2626;
}
.orders-product-no-options {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 22px 12px;
    color: #667085;
    font-size: 12px;
}
.orders-create-footer {
    min-width: 0;
}
.orders-create-footer > div:last-child {
    flex: 0 0 auto;
    min-width: max-content;
}
.orders-create-footer .orders-primary {
    min-width: 225px;
    min-height: 46px;
    padding: 0 18px;
    border: 1px solid #059669;
    background: #059669;
    color: #fff;
    opacity: 1;
}
.orders-create-footer .orders-primary:disabled {
    border-color: #9bd8c2;
    background: #9bd8c2;
    color: #fff;
    opacity: 1;
}
.orders-create-footer .orders-primary:not(:disabled):hover {
    border-color: #047857;
    background: #047857;
}
@media (max-width: 760px) {
    .orders-create-footer > div:last-child {
        min-width: 0;
        width: 100%;
    }
    .orders-create-footer .orders-primary {
        min-width: 0;
    }
    .orders-product-trigger-price {
        display: none;
    }
    .orders-product-option-price {
        flex-basis: 88px;
    }
}

/* Customer directory lookup in Create Order; scoped to this form only. */
.customer-picker {
    min-width: 0;
    position: relative;
}
.customer-search-row {
    display: flex;
    gap: 8px;
    align-items: stretch;
}
.customer-search-row input {
    flex: 1;
    min-width: 0;
}
.customer-search-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-width: 100px;
    padding: 0 14px;
    border: 1px solid #dbe3ee;
    border-radius: 11px;
    background: #fff;
    color: #334155;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
}
.customer-search-button:disabled {
    opacity: 0.6;
    cursor: wait;
}
.customer-results {
    display: grid;
    gap: 5px;
    margin-top: 8px;
    padding: 6px;
    border: 1px solid #e2e8f0;
    border-radius: 13px;
    background: #fff;
    box-shadow: 0 12px 28px rgba(15, 23, 42, 0.08);
    max-height: 220px;
    overflow: auto;
}
.customer-result {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 9px;
    border: 0;
    border-radius: 9px;
    text-align: left;
    background: transparent;
    cursor: pointer;
}
.customer-result:hover,
.customer-result:focus-visible {
    background: #f1f5f9;
    outline: none;
}
.customer-avatar {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    flex: 0 0 34px;
    border-radius: 10px;
    background: #e0f2fe;
    color: #0369a1;
}
.customer-result-main,
.customer-result-meta {
    display: grid;
    gap: 3px;
    min-width: 0;
}
.customer-result-main {
    flex: 1;
}
.customer-result strong {
    color: #0f172a;
    font-size: 12px;
}
.customer-result small {
    color: #64748b;
    font-size: 10px;
    overflow-wrap: anywhere;
}
.customer-result-meta {
    justify-items: end;
}
.customer-lookup-message {
    margin: 7px 2px 0;
    color: #64748b;
    font-size: 11px;
}
.customer-selected {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
    margin-top: 8px;
    padding: 9px 11px;
    border: 1px solid #bbf7d0;
    border-radius: 10px;
    background: #f0fdf4;
    color: #166534;
    font-size: 11px;
    font-weight: 700;
}
.customer-selected button,
.customer-manual-toggle {
    border: 0;
    background: transparent;
    color: #0369a1;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
}
.customer-selected button {
    margin-left: auto;
}
.customer-manual-toggle {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 8px;
    padding: 2px 0;
}
@media (max-width: 560px) {
    .customer-search-row {
        flex-direction: column;
    }
    .customer-search-button {
        min-height: 38px;
    }
    .customer-result-meta {
        display: none;
    }
}

.orders-add-item-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    min-height: 40px;
    padding: 0.5rem 1rem;
    border-radius: 12px;
    background: #059669;
    color: #ffffff;
    border: 1px solid #059669;
    font-weight: 600;
    font-size: 13px;
    white-space: nowrap;
    cursor: pointer;
    transition:
        background-color 180ms ease,
        box-shadow 180ms ease,
        transform 180ms ease;
}

.orders-add-item-button:hover:not(:disabled) {
    background: #047857;
    border-color: #047857;
    box-shadow: 0 4px 10px rgb(5 150 105 / 18%);
}

.orders-add-item-button:focus-visible {
    outline: 2px solid #10b981;
    outline-offset: 3px;
}

.orders-add-item-button:disabled {
    opacity: 0.55;
    cursor: not-allowed;
    box-shadow: none;
}

/* Master UI source-of-truth alignment and theme-aware component surfaces. */
.orders-page {
    color: var(--ms-text-heading);
    gap: 16px;
    padding: clamp(14px, 1.8vw, 24px);
}
.orders-breadcrumb {
    font-size: 11px;
    margin-bottom: 9px;
}
.orders-title {
    gap: 11px;
}
.orders-title-icon {
    width: 42px;
    height: 42px;
    flex-basis: 42px;
    border-radius: 12px;
    border-color: var(--ms-border);
    background: var(--ms-primary-soft);
    color: var(--ms-primary);
}
.orders-title h1 {
    font-size: 24px;
    letter-spacing: -0.035em;
}
.orders-title p,
.orders-panel-head p {
    font-size: 12px;
}
.orders-primary {
    min-height: 38px;
    border-radius: 9px;
    padding: 0 13px;
    font-size: 12px;
    background: var(--ms-primary);
    box-shadow: none;
}
.orders-primary:hover:not(:disabled) {
    background: var(--ms-primary);
    filter: brightness(0.94);
}
.orders-metrics {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
}
.orders-metrics article {
    min-height: 78px;
    padding: 12px 14px;
    border-radius: 12px;
    border-color: var(--ms-border);
    background: var(--ms-surface);
    box-shadow: var(--ms-shadow-card);
}
.metric-label,
.metric-foot {
    color: var(--ms-text-body);
}
.orders-metrics article > strong {
    color: var(--ms-text-heading);
    font-size: 21px;
}
.metric-icon {
    width: 34px;
    height: 34px;
    border-radius: 9px;
}
.orders-panel {
    border-color: var(--ms-border);
    border-radius: 14px;
    background: var(--ms-surface);
    box-shadow: var(--ms-shadow-card);
}
.orders-panel-head {
    padding: 15px 16px;
    border-color: var(--ms-border);
}
.orders-panel-head h2 {
    color: var(--ms-text-heading);
    font-size: 14px;
}
.orders-count {
    background: var(--ms-surface-muted);
    color: var(--ms-text-body);
}
.orders-toolbar {
    padding: 12px 16px;
    border-color: var(--ms-border);
}
.orders-search,
.orders-filter select {
    height: 36px;
    border-color: var(--ms-border);
    border-radius: 8px;
    background: var(--ms-control-bg);
    color: var(--ms-text-heading);
}
.orders-search input {
    color: var(--ms-text-heading);
    font-size: 12px;
}
.orders-filter {
    color: var(--ms-text-body);
    font-size: 11px;
}
.orders-table th {
    height: 38px;
    padding: 0 10px;
    background: var(--ms-table-header-bg);
    color: var(--ms-text-body);
    font-size: 9px;
}
.orders-table td {
    padding: 9px 10px;
    border-color: var(--ms-border);
    color: var(--ms-text-body);
    font-size: 10px;
}
.orders-table tbody tr:hover {
    background: var(--ms-table-row-hover);
}
.orders-table td strong,
.orders-number {
    color: var(--ms-text-heading);
}
.orders-notice {
    background: var(--ms-success-bg);
    color: var(--ms-success);
    border-color: var(--ms-border);
}
.orders-error {
    background: var(--ms-danger-bg);
    color: var(--ms-danger);
    border-color: var(--ms-border);
}
.orders-primary:focus-visible,
.orders-secondary:focus-visible,
.orders-danger:focus-visible,
.orders-row-actions button:focus-visible,
.orders-pagination button:focus-visible {
    outline: 2px solid var(--ms-primary);
    outline-offset: 2px;
}
@media (max-width: 1100px) {
    .orders-metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 480px) {
    .orders-page {
        padding: 12px;
        gap: 13px;
    }
    .orders-title h1 {
        font-size: 20px;
    }
    .orders-title-icon {
        width: 38px;
        height: 38px;
        flex-basis: 38px;
    }
    .orders-metrics {
        grid-template-columns: 1fr;
    }
    .orders-panel-head {
        align-items: flex-start;
        padding: 13px;
    }
    .orders-toolbar {
        align-items: stretch;
        flex-direction: column;
        padding: 12px;
    }
    .orders-search {
        min-width: 0;
        width: 100%;
    }
    .orders-filter {
        justify-content: space-between;
    }
    .orders-filter select {
        flex: 1;
        min-width: 0;
    }
}
:global(html[data-theme='dark']) .orders-page .orders-panel,
:global(html[data-theme='dark']) .orders-page .orders-metrics article,
:global(html[data-theme='dark']) .orders-page .orders-dialog,
:global(html[data-theme='dark']) .orders-page .orders-create-section {
    background: var(--ms-surface);
    border-color: var(--ms-border);
}
:global(html[data-theme='dark']) .orders-page .orders-panel-head,
:global(html[data-theme='dark']) .orders-page .orders-toolbar,
:global(html[data-theme='dark']) .orders-page .orders-pagination,
:global(html[data-theme='dark']) .orders-page .orders-dialog-head,
:global(html[data-theme='dark']) .orders-page .orders-dialog-footer,
:global(html[data-theme='dark']) .orders-page .orders-create-footer {
    border-color: var(--ms-border);
}
:global(html[data-theme='dark']) .orders-page .orders-table th,
:global(html[data-theme='dark']) .orders-page .orders-count,
:global(html[data-theme='dark']) .orders-page .orders-pagination,
:global(html[data-theme='dark']) .orders-page .orders-dialog-section,
:global(html[data-theme='dark']) .orders-page .orders-cart-line {
    background: var(--ms-surface-muted);
    color: var(--ms-text-body);
}
:global(html[data-theme='dark']) .orders-page .orders-table td,
:global(html[data-theme='dark']) .orders-page .orders-table td strong,
:global(html[data-theme='dark']) .orders-page .orders-title h1,
:global(html[data-theme='dark']) .orders-page .orders-panel-head h2,
:global(html[data-theme='dark']) .orders-page .orders-dialog h2,
:global(html[data-theme='dark']) .orders-page .orders-dialog h3,
:global(html[data-theme='dark']) .orders-page .orders-cart-line strong {
    color: var(--ms-text-heading);
}
:global(html[data-theme='dark']) .orders-page .orders-title-icon,
:global(html[data-theme='dark']) .orders-page .metric-icon,
:global(html[data-theme='dark']) .orders-page .orders-create-icon,
:global(html[data-theme='dark']) .orders-page .orders-create-section-icon,
:global(html[data-theme='dark']) .orders-page .orders-product-thumb,
:global(html[data-theme='dark']) .orders-page .customer-avatar {
    border-color: var(--ms-border);
    background: var(--ms-primary-soft);
    color: var(--ms-primary);
}
:global(html[data-theme='dark']) .orders-page .orders-search,
:global(html[data-theme='dark']) .orders-page .orders-filter select,
:global(html[data-theme='dark']) .orders-page .orders-form-grid input,
:global(html[data-theme='dark']) .orders-page .orders-form-grid select,
:global(html[data-theme='dark']) .orders-page .orders-form-grid textarea,
:global(html[data-theme='dark']) .orders-page .orders-add-line input,
:global(html[data-theme='dark']) .orders-page .orders-add-line select,
:global(html[data-theme='dark']) .orders-page .orders-dialog-body textarea,
:global(html[data-theme='dark']) .orders-page .orders-product-picker-trigger,
:global(html[data-theme='dark']) .orders-page .customer-search-button {
    border-color: var(--ms-border);
    background: var(--ms-control-bg);
    color: var(--ms-text-heading);
}
:global(html[data-theme='dark']) .orders-page .orders-product-options,
:global(html[data-theme='dark']) .orders-page .orders-product-option,
:global(html[data-theme='dark']) .orders-page .customer-results {
    border-color: var(--ms-border);
    background: var(--ms-surface);
    color: var(--ms-text-heading);
}
:global(html[data-theme='dark']) .orders-page .orders-product-option:hover,
:global(html[data-theme='dark'])
    .orders-page
    .orders-product-option.is-selected,
:global(html[data-theme='dark']) .orders-page .customer-result:hover {
    border-color: var(--ms-border-strong);
    background: var(--ms-surface-muted);
}
:global(html[data-theme='dark']) .orders-page .orders-secondary,
:global(html[data-theme='dark']) .orders-page .orders-close {
    border-color: var(--ms-border);
    background: var(--ms-surface-muted);
    color: var(--ms-text-heading);
}
:global(html[data-theme='dark']) .orders-page .orders-dialog p,
:global(html[data-theme='dark']) .orders-page .orders-dialog small,
:global(html[data-theme='dark']) .orders-page .orders-dialog label {
    color: var(--ms-text-body);
}

/* Dark-mode coverage for legacy order detail/create workflows. */
:global(html[data-theme='dark']) .orders-page .orders-status,
:global(html[data-theme='dark']) .orders-page .orders-stage-badge,
:global(html[data-theme='dark']) .orders-page .orders-lifecycle-alert,
:global(html[data-theme='dark']) .orders-page .orders-insight-card,
:global(html[data-theme='dark']) .orders-page .orders-note,
:global(html[data-theme='dark']) .orders-page .orders-sms-log,
:global(html[data-theme='dark']) .orders-page .orders-product-trigger-copy,
:global(html[data-theme='dark']) .orders-page .orders-cart-line,
:global(html[data-theme='dark']) .orders-page .customer-selected {
    border-color: var(--ms-border);
    background: var(--ms-surface-muted);
    color: var(--ms-text-body);
}
:global(html[data-theme='dark'])
    .orders-page
    .orders-overlay.orders-detail-overlay
    > .orders-dialog.orders-detail-dialog,
:global(html[data-theme='dark'])
    .orders-page
    .orders-overlay.orders-detail-overlay
    .orders-detail-head,
:global(html[data-theme='dark'])
    .orders-page
    .orders-overlay.orders-detail-overlay
    .orders-detail-footer,
:global(html[data-theme='dark'])
    .orders-page
    .orders-overlay.orders-detail-overlay
    .orders-record-list
    article,
:global(html[data-theme='dark'])
    .orders-page
    .orders-overlay.orders-detail-overlay
    .orders-record-grid
    article,
:global(html[data-theme='dark'])
    .orders-page
    .orders-overlay.orders-detail-overlay
    .orders-detail-total {
    background: var(--ms-surface) !important;
    background-color: var(--ms-surface) !important;
    border-color: var(--ms-border) !important;
    color: var(--ms-text-heading) !important;
}
:global(html[data-theme='dark'])
    .orders-page
    .orders-overlay.orders-detail-overlay
    .orders-detail-body,
:global(html[data-theme='dark'])
    .orders-page
    .orders-overlay.orders-detail-overlay
    .orders-detail-section,
:global(html[data-theme='dark'])
    .orders-page
    .orders-overlay.orders-detail-overlay
    .orders-record-list,
:global(html[data-theme='dark'])
    .orders-page
    .orders-overlay.orders-detail-overlay
    .orders-record-grid {
    background: var(--ms-surface-muted) !important;
    background-color: var(--ms-surface-muted) !important;
    border-color: var(--ms-border) !important;
    color: var(--ms-text-body) !important;
}
:global(html[data-theme='dark']) .orders-page .orders-dialog [style],
:global(html[data-theme='dark'])
    .orders-page
    .orders-dialog
    .orders-detail-total
    *,
:global(html[data-theme='dark'])
    .orders-page
    .orders-dialog
    .orders-detail-head
    *,
:global(html[data-theme='dark'])
    .orders-page
    .orders-dialog
    .orders-detail-body
    * {
    border-color: var(--ms-border);
}
:global(html[data-theme='dark'])
    .orders-page
    .orders-dialog
    .orders-detail-head
    h2,
:global(html[data-theme='dark'])
    .orders-page
    .orders-dialog
    .orders-detail-body
    strong,
:global(html[data-theme='dark'])
    .orders-page
    .orders-dialog
    .orders-detail-total
    strong,
:global(html[data-theme='dark'])
    .orders-page
    .orders-dialog
    .orders-create-section-title
    h3 {
    color: var(--ms-text-heading) !important;
}
:global(html[data-theme='dark']) .orders-page .orders-dialog input,
:global(html[data-theme='dark']) .orders-page .orders-dialog select,
:global(html[data-theme='dark']) .orders-page .orders-dialog textarea,
:global(html[data-theme='dark'])
    .orders-page
    .orders-dialog
    button:not(.orders-primary):not(.orders-danger) {
    color: var(--ms-text-heading);
}

.orders-history-list { display:grid; gap:10px; margin-top:16px; }
.orders-history-list article { display:flex; justify-content:space-between; gap:16px; align-items:flex-start; border:1px solid var(--ms-border); border-radius:12px; padding:12px 14px; }
.orders-history-list article > div { display:grid; gap:4px; }
.orders-history-list small { color:var(--ms-text-muted); font-size:12px; }
.orders-span-2 { grid-column:1 / -1; }
.orders-adjustment-settle { display:flex; flex-wrap:wrap; gap:6px; margin-top:8px; }
.orders-adjustment-settle input, .orders-adjustment-settle select { min-width:120px; max-width:180px; border:1px solid var(--ms-border); border-radius:8px; padding:7px 9px; font-size:12px; }
@media (max-width:700px) { .orders-history-list article { flex-direction:column; } }

/* Order modal, confirmation and alert visual refinement. */
.orders-overlay {padding: clamp(12px, 2.4vw, 28px);
    background: rgb(8 15 30 / 58%);
    backdrop-filter: blur(12px) saturate(125%);
    -webkit-backdrop-filter: blur(12px) saturate(125%);
    animation: orders-overlay-in 160ms ease-out both;
}
.orders-dialog {
    border: 1px solid color-mix(in srgb, var(--border, #dfe5ef) 78%, white);
    border-radius: 22px;
    box-shadow:
        0 34px 100px rgb(2 8 23 / 28%),
        0 8px 24px rgb(2 8 23 / 10%);
    animation: orders-dialog-in 190ms cubic-bezier(.2,.75,.25,1) both;
}
.orders-dialog-head,
.orders-detail-head {
    position: relative;
    padding: 22px clamp(18px, 2.5vw, 28px);
}
.orders-dialog-head h2,
.orders-detail-head h2 {
    line-height: 1.2;
}
.orders-dialog-body {
    overscroll-behavior: contain;
    scrollbar-width: thin;
    scrollbar-color: #c5cfdd transparent;
}
.orders-dialog-footer,
.orders-detail-footer,
.orders-create-footer {
    flex-shrink: 0;
    padding: 14px clamp(16px, 2.5vw, 26px);
    background: color-mix(in srgb, var(--card, #fff) 96%, #eef3f8);
}
.orders-close {
    flex: 0 0 auto;
    display: grid;
    place-items: center;
    line-height: 1;
    transition: background .16s ease, border-color .16s ease, color .16s ease, transform .16s ease;
}
.orders-close:hover {
    background: #f1f5f9;
    border-color: #cbd5e1;
    color: #0f172a;
    transform: rotate(4deg);
}
.orders-dialog input,
.orders-dialog select,
.orders-dialog textarea,
.orders-dialog button,
.orders-notice button,
.orders-error button {
    transition: border-color .16s ease, box-shadow .16s ease, background .16s ease, transform .16s ease;
}
.orders-dialog input:focus-visible,
.orders-dialog select:focus-visible,
.orders-dialog textarea:focus-visible,
.orders-dialog button:focus-visible,
.orders-overlay button:focus-visible,
.orders-notice button:focus-visible,
.orders-error button:focus-visible {
    outline: 3px solid rgb(16 163 127 / 22%);
    outline-offset: 2px;
}
.orders-dialog input:focus,
.orders-dialog select:focus,
.orders-dialog textarea:focus {
    border-color: #10a37f;
    box-shadow: 0 0 0 3px rgb(16 163 127 / 10%);
}
.orders-dialog .orders-primary,
.orders-dialog .orders-secondary,
.orders-dialog .orders-danger {
    min-height: 42px;
    border-radius: 11px;
    font-weight: 700;
}
.orders-dialog .orders-primary {
    background: linear-gradient(135deg, #078b68, #10a37f);
    box-shadow: 0 7px 18px rgb(8 145 110 / 18%);
}
.orders-dialog .orders-primary:hover:not(:disabled) {
    background: linear-gradient(135deg, #067a5d, #0b9473);
    filter: none;
}
.orders-dialog .orders-secondary:hover:not(:disabled) {
    border-color: #b9c7d8;
    background: #f8fafc;
}
.orders-dialog .orders-danger {
    background: linear-gradient(135deg, #b42318, #d92d20);
    box-shadow: 0 7px 18px rgb(180 35 24 / 15%);
}
.orders-notice,
.orders-error {
    position: relative;
    padding: 13px 15px;
    border-radius: 14px;
    box-shadow: 0 5px 16px rgb(15 23 42 / 4%);
}
.orders-notice {
    background: linear-gradient(110deg, #ecfdf5, #f6fef9);
    color: #067647;
    border-color: #a6f4c5;
}
.orders-error {
    background: linear-gradient(110deg, #fff1f0, #fff8f7);
    color: #b42318;
    border-color: #fecdca;
}
.orders-notice > svg,
.orders-error > svg {
    flex: 0 0 auto;
}
.orders-confirm-dialog {
    width: min(520px, 100%);
}
.orders-confirm-head {
    align-items: flex-start;
    background:
        radial-gradient(circle at 95% 0%, rgb(16 163 127 / 11%), transparent 38%),
        var(--card, #fff);
}
.orders-confirm-heading {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    min-width: 0;
}
.orders-confirm-heading > div {
    min-width: 0;
}
.orders-confirm-icon {
    display: grid;
    place-items: center;
    width: 46px;
    height: 46px;
    flex: 0 0 46px;
    border: 1px solid #b7eadb;
    border-radius: 14px;
    background: #eafaf4;
    color: #078b68;
}
.orders-confirm-head .orders-eyebrow {
    color: #078b68;
}
.orders-confirm-head h2 {
    font-size: clamp(19px, 2vw, 23px);
}
.orders-confirm-body {
    display: grid;
    gap: 16px;
}
.orders-confirm-summary {
    display: grid;
    gap: 5px;
    padding: 17px 18px;
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 15px;
    background: var(--muted, #f8fafc);
}
.orders-confirm-summary-label {
    color: var(--muted-foreground, #788397);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
}
.orders-confirm-summary strong {
    color: var(--foreground, #172033);
    font-size: 25px;
    letter-spacing: -.04em;
    font-variant-numeric: tabular-nums;
}
.orders-confirm-order {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
}
.orders-confirm-note {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 13px;
    border: 1px solid #bfdbfe;
    border-radius: 12px;
    background: #eff6ff;
    color: #1d4ed8;
    font-size: 12px;
    line-height: 1.55;
}
.orders-confirm-note svg {
    flex: 0 0 auto;
    margin-top: 1px;
}
.orders-confirm-submit {
    min-width: 142px;
}
.orders-confirm-submit svg {
    animation: orders-spin .9s linear infinite;
}
.orders-cancel-dialog {
    width: min(540px, 100%);
}
.orders-cancel-dialog .orders-dialog-head {
    background:
        radial-gradient(circle at 95% 0%, rgb(217 45 32 / 9%), transparent 38%),
        var(--card, #fff);
}
.orders-cancel-dialog .orders-eyebrow {
    color: #c43226;
}
.orders-cancel-dialog .orders-dialog-body label {
    display: grid;
    gap: 9px;
    color: var(--foreground, #172033);
    font-size: 13px;
    font-weight: 700;
}
.orders-cancel-dialog .orders-dialog-body textarea {
    min-height: 112px;
    line-height: 1.55;
}
.orders-create-dialog {
    border-radius: 24px;
}
.orders-detail-dialog {
    border-radius: 24px;
}
@keyframes orders-overlay-in {
    from { opacity: 0; }
    to { opacity: 1; }
}
@keyframes orders-dialog-in {
    from { opacity: 0; transform: translateY(10px) scale(.985); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}
@keyframes orders-spin {
    to { transform: rotate(360deg); }
}
:global(html[data-theme='dark']) .orders-confirm-dialog,
:global(html[data-theme='dark']) .orders-cancel-dialog {
    background: var(--ms-surface, #111827);
    border-color: var(--ms-border, #334155);
}
:global(html[data-theme='dark']) .orders-confirm-head,
:global(html[data-theme='dark']) .orders-cancel-dialog .orders-dialog-head {
    background:
        radial-gradient(circle at 95% 0%, rgb(16 163 127 / 12%), transparent 38%),
        var(--ms-surface, #111827);
    border-color: var(--ms-border, #334155);
}
:global(html[data-theme='dark']) .orders-confirm-summary {
    background: var(--ms-surface-muted, #1f2937);
    border-color: var(--ms-border, #334155);
}
:global(html[data-theme='dark']) .orders-confirm-summary strong,
:global(html[data-theme='dark']) .orders-cancel-dialog .orders-dialog-body label {
    color: var(--ms-text-heading, #f8fafc);
}
:global(html[data-theme='dark']) .orders-confirm-icon {
    background: rgb(16 163 127 / 14%);
    border-color: rgb(16 163 127 / 30%);
    color: #5ee0b5;
}
:global(html[data-theme='dark']) .orders-confirm-note {
    background: rgb(30 64 175 / 18%);
    border-color: rgb(96 165 250 / 28%);
    color: #bfdbfe;
}
:global(html[data-theme='dark']) .orders-notice {
    background: rgb(6 95 70 / 18%);
    border-color: rgb(52 211 153 / 28%);
    color: #6ee7b7;
}
:global(html[data-theme='dark']) .orders-error {
    background: rgb(127 29 29 / 18%);
    border-color: rgb(248 113 113 / 28%);
    color: #fca5a5;
}
:global(html[data-theme='dark']) .orders-close:hover,
:global(html[data-theme='dark']) .orders-secondary:hover:not(:disabled) {
    background: var(--ms-surface-muted, #1f2937);
    border-color: var(--ms-border-strong, #475569);
    color: var(--ms-text-heading, #f8fafc);
}
@media (max-width: 640px) {
    .orders-overlay {
        align-items: flex-end;
        padding: 0;
    }
    .orders-dialog,
    .orders-create-dialog,
    .orders-detail-dialog,
    .orders-confirm-dialog,
    .orders-cancel-dialog {
        width: 100%;
        max-width: 100%;
        max-height: min(94dvh, 900px);
        border-radius: 22px 22px 0 0;
    }
    .orders-dialog-head,
    .orders-detail-head {
        padding: 18px 18px 16px;
    }
    .orders-dialog-body {
        padding: 18px;
    }
    .orders-dialog-footer,
    .orders-detail-footer,
    .orders-create-footer {
        padding: 12px 16px calc(12px + env(safe-area-inset-bottom));
        align-items: stretch;
        flex-direction: column;
    }
    .orders-dialog-footer > div {
        width: 100%;
    }
    .orders-dialog-footer > div > button {
        flex: 1;
    }
    .orders-confirm-heading {
        gap: 10px;
    }
    .orders-confirm-icon {
        width: 40px;
        height: 40px;
        flex-basis: 40px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .orders-overlay,
    .orders-dialog,
    .orders-confirm-submit svg {
        animation: none !important;
    }
    .orders-dialog *,
    .orders-overlay * {
        scroll-behavior: auto !important;
        transition-duration: .01ms !important;
    }
}

/* Unified Order Workspace modal system — consistent across details, create,
   confirmation, cancellation and secure input dialogs. */
.orders-overlay {padding: clamp(12px, 2.4vw, 34px);
    background: rgb(9 18 32 / 62%);
    backdrop-filter: blur(10px) saturate(125%);
    -webkit-backdrop-filter: blur(10px) saturate(125%);
}
.orders-dialog {
    --orders-modal-radius: 22px;
    width: min(760px, 100%);
    max-height: min(92dvh, 980px);
    border: 1px solid rgb(226 232 240 / 88%);
    border-radius: var(--orders-modal-radius);
    background: #fff;
    color: #182230;
    box-shadow: 0 36px 100px rgb(2 8 23 / 28%), 0 8px 24px rgb(2 8 23 / 10%), 0 0 0 1px rgb(255 255 255 / 34%);
    overflow: hidden;
}
.orders-create-dialog { width: min(920px, 100%); }
.orders-detail-dialog {
    width: min(1480px, 100%);
    max-width: 1480px;
    max-height: min(94dvh, 1160px);
    border-radius: 24px;
}
.orders-dialog-head,
.orders-detail-head {
    position: sticky;
    top: 0;
    z-index: 5;
    flex: 0 0 auto;
    padding: 22px 26px;
    border-bottom: 1px solid #e8edf3;
    background: radial-gradient(circle at 96% 0%, rgb(16 163 127 / 9%), transparent 34%), linear-gradient(135deg, #fff 0%, #fbfdfd 100%);
}
.orders-dialog-head h2,
.orders-detail-head h2 {
    color: #172333;
    font-size: clamp(19px, 2vw, 25px);
    font-weight: 780;
    line-height: 1.2;
    letter-spacing: -.04em;
}
.orders-dialog-head p,
.orders-detail-head p {
    max-width: 720px;
    margin-top: 6px;
    color: #667487;
    font-size: 12px;
    line-height: 1.55;
}
.orders-eyebrow { color: #078765; font-size: 9px; font-weight: 800; letter-spacing: .14em; }
.orders-close {
    display: inline-grid;
    place-items: center;
    width: 40px;
    height: 40px;
    flex: 0 0 40px;
    border: 1px solid #dce4eb;
    border-radius: 12px;
    background: #fff;
    color: #344054;
    font-size: 22px;
    line-height: 1;
    transition: .18s ease;
}
.orders-close:hover { border-color: #0b9872; background: #effaf6; color: #087b5d; transform: translateY(-1px); }
.orders-dialog-body,
.orders-detail-body {
    min-height: 0;
    padding: 24px 26px;
    overflow: auto;
    overscroll-behavior: contain;
    scrollbar-gutter: stable;
}
.orders-dialog-footer,
.orders-detail-footer {
    position: sticky;
    bottom: 0;
    z-index: 5;
    flex: 0 0 auto;
    padding: 15px 26px;
    border-top: 1px solid #e8edf3;
    background: rgb(255 255 255 / 96%);
    backdrop-filter: blur(12px);
}
.orders-dialog-footer > span,
.orders-detail-footer > span { color: #7a8797; font-size: 10px; line-height: 1.5; }
.orders-dialog-footer > div,
.orders-detail-footer > div { display: flex; flex-wrap: wrap; align-items: center; gap: 9px; }
.orders-primary,
.orders-secondary,
.orders-danger {
    min-height: 42px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 0 16px;
    border-radius: 12px;
    font-size: 12px;
    font-weight: 750;
    transition: transform .18s ease, box-shadow .18s ease, background .18s ease, border-color .18s ease;
}
.orders-primary { border: 1px solid #07966e; background: linear-gradient(135deg, #0aa77c, #07845f); color: #fff; box-shadow: 0 7px 18px rgb(7 150 110 / 18%); }
.orders-primary:hover:not(:disabled) { transform: translateY(-1px); box-shadow: 0 10px 22px rgb(7 150 110 / 25%); }
.orders-secondary { border: 1px solid #dce4eb; background: #fff; color: #344054; }
.orders-secondary:hover:not(:disabled) { border-color: #aebdca; background: #f7f9fb; }
.orders-danger { border: 1px solid #dc3d35; background: linear-gradient(135deg, #e54840, #c92e2a); color: #fff; box-shadow: 0 7px 18px rgb(201 46 42 / 15%); }
.orders-primary:disabled,
.orders-secondary:disabled,
.orders-danger:disabled { opacity: .52; cursor: not-allowed; transform: none; box-shadow: none; }
.orders-dialog input,
.orders-dialog textarea,
.orders-dialog select,
.orders-detail-dialog input,
.orders-detail-dialog textarea,
.orders-detail-dialog select {
    border: 1px solid #dce4eb;
    border-radius: 11px;
    background: #fff;
    color: #1d2939;
    transition: border-color .16s ease, box-shadow .16s ease, background .16s ease;
}
.orders-dialog input:focus,
.orders-dialog textarea:focus,
.orders-dialog select:focus,
.orders-detail-dialog input:focus,
.orders-detail-dialog textarea:focus,
.orders-detail-dialog select:focus { outline: none; border-color: #0aa77c; box-shadow: 0 0 0 3px rgb(10 167 124 / 12%); }
.orders-dialog input::placeholder,
.orders-dialog textarea::placeholder,
.orders-detail-dialog input::placeholder,
.orders-detail-dialog textarea::placeholder { color: #98a4b3; }
.orders-notice,
.orders-error {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    margin: 0 0 14px;
    padding: 13px 15px;
    border: 1px solid;
    border-radius: 14px;
    box-shadow: 0 4px 14px rgb(15 23 42 / 4%);
    font-size: 12px;
    line-height: 1.55;
    animation: ordersAlertIn .22s ease-out both;
}
.orders-notice { border-color: #b7ead6; background: linear-gradient(135deg, #f0fdf7, #f8fffb); color: #087452; }
.orders-error { border-color: #fecaca; background: linear-gradient(135deg, #fff5f5, #fffafa); color: #b42318; }
.orders-notice > span,
.orders-error > span { flex: 1; min-width: 0; }
.orders-notice > button,
.orders-error > button { width: 28px; height: 28px; flex: 0 0 28px; border: 1px solid currentColor; border-radius: 9px; background: transparent; color: inherit; opacity: .72; }
.orders-notice > button:hover,
.orders-error > button:hover { opacity: 1; background: rgb(255 255 255 / 70%); }
.orders-detail-summary,
.orders-detail-section,
.orders-create-section,
.orders-operations-insights,
.orders-fulfillment { border-color: #e7edf2; border-radius: 16px; }
.orders-detail-summary { background: linear-gradient(135deg, #f8fbfa, #fff); }
.orders-detail-section,
.orders-create-section { background: #fff; box-shadow: 0 3px 12px rgb(16 24 40 / 3%); }
.orders-lifecycle-alert { border-radius: 12px; padding: 12px 14px; font-size: 11px; line-height: 1.55; }
.orders-input-dialog { width: min(560px, 100%); }
.orders-input-heading { display: flex; align-items: flex-start; gap: 14px; min-width: 0; }
.orders-input-icon {
    width: 46px; height: 46px; flex: 0 0 46px; display: grid; place-items: center;
    border: 1px solid #ccefe2; border-radius: 15px; background: #effaf6; color: #078765;
}
.orders-input-body { display: grid; gap: 10px; }
.orders-input-label { color: #344054; font-size: 11px; font-weight: 750; }
.orders-input-body input,
.orders-input-body textarea { width: 100%; min-height: 46px; padding: 12px 14px; font-size: 13px; }
.orders-input-body textarea { min-height: 130px; resize: vertical; }
.orders-input-body .is-invalid { border-color: #dc3d35; box-shadow: 0 0 0 3px rgb(220 61 53 / 9%); }
.orders-otp-input { text-align: center; font-size: 24px !important; font-weight: 800; letter-spacing: .42em; font-variant-numeric: tabular-nums; }
.orders-input-error { display: flex; align-items: center; gap: 6px; margin: 0; color: #b42318; font-size: 11px; }
.orders-input-meta { display: flex; justify-content: space-between; gap: 10px; color: #8390a0; font-size: 10px; }
.orders-input-footer { gap: 12px; }
.orders-input-footer > div { margin-left: auto; }
@keyframes ordersAlertIn { from { opacity: 0; transform: translateY(-5px); } to { opacity: 1; transform: translateY(0); } }
:global(html[data-theme='dark']) .orders-dialog,
:global(html[data-theme='dark']) .orders-detail-dialog { border-color: #344255; background: #111c2b; color: #e5edf6; box-shadow: 0 36px 100px rgb(0 0 0 / 48%); }
:global(html[data-theme='dark']) .orders-dialog-head,
:global(html[data-theme='dark']) .orders-detail-head {
    border-color: #344255;
    background: radial-gradient(circle at 96% 0%, rgb(16 163 127 / 15%), transparent 34%), linear-gradient(135deg, #152235, #111c2b);
}
:global(html[data-theme='dark']) .orders-dialog-head h2,
:global(html[data-theme='dark']) .orders-detail-head h2,
:global(html[data-theme='dark']) .orders-input-label { color: #f1f5f9; }
:global(html[data-theme='dark']) .orders-dialog-head p,
:global(html[data-theme='dark']) .orders-detail-head p,
:global(html[data-theme='dark']) .orders-dialog-footer > span,
:global(html[data-theme='dark']) .orders-detail-footer > span,
:global(html[data-theme='dark']) .orders-input-meta { color: #9aa9bb; }
:global(html[data-theme='dark']) .orders-dialog-footer,
:global(html[data-theme='dark']) .orders-detail-footer { border-color: #344255; background: rgb(17 28 43 / 96%); }
:global(html[data-theme='dark']) .orders-close,
:global(html[data-theme='dark']) .orders-secondary,
:global(html[data-theme='dark']) .orders-dialog input,
:global(html[data-theme='dark']) .orders-dialog textarea,
:global(html[data-theme='dark']) .orders-dialog select,
:global(html[data-theme='dark']) .orders-detail-dialog input,
:global(html[data-theme='dark']) .orders-detail-dialog textarea,
:global(html[data-theme='dark']) .orders-detail-dialog select { border-color: #3a4a60; background: #172538; color: #e5edf6; }
:global(html[data-theme='dark']) .orders-detail-section,
:global(html[data-theme='dark']) .orders-create-section,
:global(html[data-theme='dark']) .orders-detail-summary { border-color: #344255; background: #152235; }
:global(html[data-theme='dark']) .orders-notice { border-color: #17694f; background: #102e27; color: #8ce5c2; }
:global(html[data-theme='dark']) .orders-error { border-color: #783b42; background: #351f28; color: #ffb4b4; }
@media (max-width: 760px) {
    .orders-overlay { padding: 10px; }
    .orders-detail-dialog { width: calc(100vw - 20px); max-width: calc(100vw - 20px); max-height: 95dvh; border-radius: 20px; }
    .orders-dialog-head, .orders-detail-head { padding: 17px 18px; }
    .orders-dialog-body, .orders-detail-body { padding: 18px; }
    .orders-dialog-footer, .orders-detail-footer { padding: 13px 18px; }
}
@media (max-width: 600px) {
    .orders-overlay,
    .orders-overlay.orders-detail-overlay,
    .orders-overlay.orders-create-overlay { align-items: flex-end; padding: 0; }
    .orders-dialog,
    .orders-create-dialog,
    .orders-detail-dialog,
    .orders-confirm-dialog,
    .orders-cancel-dialog,
    .orders-input-dialog { width: 100%; max-width: 100%; max-height: min(95dvh, 960px); border-radius: 22px 22px 0 0; }
    .orders-dialog-footer, .orders-detail-footer { padding-bottom: calc(12px + env(safe-area-inset-bottom)); }
    .orders-input-footer { flex-direction: column; align-items: stretch; }
    .orders-input-footer > div { width: 100%; margin-left: 0; }
    .orders-input-footer > div > button { flex: 1; }
}
@media (prefers-reduced-motion: reduce) {
    .orders-notice, .orders-error { animation: none; }
    .orders-dialog *, .orders-overlay * { transition-duration: .01ms !important; }
}

/* Order detail workspace — shared premium section language */
.orders-overlay.orders-detail-overlay .orders-detail-card {
    border: 1px solid #e6edf0;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 5px 18px rgb(16 24 40 / 3%);
    padding: 20px;
}
.orders-overlay.orders-detail-overlay .orders-section-heading {
    align-items: flex-start;
    gap: 13px;
    margin-bottom: 18px;
}
.orders-overlay.orders-detail-overlay .orders-section-heading h3 {
    color: #172b36;
    font-size: 14px;
    font-weight: 750;
    letter-spacing: -.02em;
}
.orders-overlay.orders-detail-overlay .orders-section-heading p {
    margin-top: 4px;
    color: #7a8991;
    font-size: 11px;
    line-height: 1.55;
}
.orders-overlay.orders-detail-overlay .orders-section-icon {
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    display: grid;
    place-items: center;
    border: 1px solid #e5f1eb;
    border-radius: 12px;
    background: #f1faf5;
    color: #07966a;
}
.orders-detail-card--financial,
.orders-detail-card--items,
.orders-detail-card--adjustments,
.orders-detail-card--sms,
.orders-detail-card--timeline,
.orders-detail-card--handover,
.orders-detail-card--metrics {
    position: relative;
    overflow: hidden;
}
.orders-detail-card--financial::before,
.orders-detail-card--items::before,
.orders-detail-card--adjustments::before,
.orders-detail-card--sms::before,
.orders-detail-card--timeline::before,
.orders-detail-card--handover::before {
    position: absolute;
    inset: 0 auto 0 0;
    width: 3px;
    border-radius: 18px 0 0 18px;
    background: linear-gradient(180deg, #08a477, #b8e8d2);
    content: '';
    opacity: .85;
}
.orders-price-delivery {
    padding: 10px 11px;
    border: 1px solid #e5f1eb;
    border-radius: 12px;
    background: #f7fcf9;
}
.orders-price-delivery dt {
    display: flex;
    flex-wrap: wrap;
    gap: 3px 6px;
    align-items: center;
}
.orders-price-delivery dt small {
    color: #7b8b86;
    font-size: 10px;
    font-weight: 500;
}
.orders-price-delivery dt .orders-price-source {
    flex-basis: 100%;
    color: #15966d;
    font-size: 9px;
}
.orders-items-fulfillment-summary {
    display: grid;
    gap: 9px;
    margin: 0 0 15px;
    padding: 13px 15px;
    border: 1px solid #e8f0ec;
    border-radius: 13px;
    background: linear-gradient(110deg, #f7fcf9, #fbfdfc);
}
.orders-items-fulfillment-copy {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    color: #52636b;
    font-size: 11px;
}
.orders-items-fulfillment-copy strong { color: #078b64; font-size: 13px; }
.orders-items-fulfillment-copy small { color: #87949a; font-size: 10px; }
.orders-items-progress-track {
    height: 6px;
    overflow: hidden;
    border-radius: 99px;
    background: #e7efeb;
}
.orders-items-progress-track span {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: linear-gradient(90deg, #07966a, #46c79a);
    transition: width .25s ease;
}
.orders-operations-insights.orders-detail-card--metrics {
    gap: 12px;
    margin: 0;
}
.orders-operations-insights.orders-detail-card--metrics > article {
    min-height: 94px;
    padding: 15px;
    border: 1px solid #e8edf0;
    border-radius: 15px;
    background: #fff;
    box-shadow: 0 3px 12px rgb(16 24 40 / 3%);
}
.orders-operations-insights.orders-detail-card--metrics > article > div > small {
    color: #74838b;
    font-size: 10px;
    font-weight: 650;
}
.orders-operations-insights.orders-detail-card--metrics > article > div > strong {
    color: #172b36;
    font-size: 22px;
    letter-spacing: -.04em;
}
.orders-lifecycle-card--advanced {
    display: grid;
    gap: 18px;
    padding: 21px;
    border: 1px solid #dfece6;
    border-radius: 19px;
    background:
        radial-gradient(circle at 95% 0%, rgb(11 164 116 / 7%), transparent 30%),
        linear-gradient(135deg, #fbfefd, #fff 65%);
    box-shadow: 0 6px 20px rgb(16 24 40 / 3%);
}
.orders-lifecycle-card--advanced .orders-lifecycle-top {
    align-items: flex-start;
    gap: 16px;
}
.orders-lifecycle-card--advanced .orders-lifecycle-top > div {
    display: grid;
    gap: 4px;
}
.orders-lifecycle-card--advanced .orders-lifecycle-top > div > strong {
    color: #172b36;
    font-size: 16px;
    font-weight: 780;
}
.orders-lifecycle-card--advanced .orders-lifecycle-top > div > small {
    color: #7c8b92;
    font-size: 10px;
}
.orders-lifecycle-head-actions {
    display: flex;
    align-items: center;
    gap: 8px;
}
.orders-lifecycle-refresh {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 10px;
    border: 1px solid #e2ebe6;
    border-radius: 10px;
    background: #fff;
    color: #168765;
    font-size: 10px;
    font-weight: 700;
}
.orders-lifecycle-refresh:disabled { opacity: .55; cursor: wait; }
.orders-lifecycle-track {
    display: grid;
    grid-template-columns: repeat(8, minmax(0, 1fr));
    gap: 7px;
}
.orders-lifecycle-stage {
    position: relative;
    display: grid;
    justify-items: center;
    align-content: start;
    gap: 8px;
    min-width: 0;
    color: #9aa6ab;
    text-align: center;
}
.orders-lifecycle-stage:not(:last-child)::after {
    position: absolute;
    z-index: 0;
    top: 17px;
    left: calc(50% + 19px);
    width: calc(100% - 30px);
    height: 2px;
    background: #e8eeeb;
    content: '';
}
.orders-lifecycle-stage.is-reached:not(:last-child)::after {
    background: linear-gradient(90deg, #18a879, #b9e8d5);
}
.orders-lifecycle-stage-marker {
    z-index: 1;
    display: grid;
    width: 35px;
    height: 35px;
    place-items: center;
    border: 1px solid #e4ebe7;
    border-radius: 12px;
    background: #fff;
    color: #93a09e;
    box-shadow: 0 2px 6px rgb(16 24 40 / 3%);
}
.orders-lifecycle-stage.is-reached { color: #168765; }
.orders-lifecycle-stage.is-reached .orders-lifecycle-stage-marker {
    border-color: #bce8d5;
    background: #effaf4;
    color: #078e66;
}
.orders-lifecycle-stage.is-current .orders-lifecycle-stage-marker {
    border-color: #07966a;
    background: #07966a;
    color: #fff;
    box-shadow: 0 0 0 4px rgb(7 150 106 / 10%);
}
.orders-lifecycle-stage-label {
    max-width: 100%;
    color: inherit;
    font-size: 9px;
    font-weight: 700;
    line-height: 1.35;
}
.orders-lifecycle-stage-check { display: none; }
.orders-lifecycle-terminal,
.orders-lifecycle-note {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 14px;
    border: 1px solid #dceee5;
    border-radius: 12px;
    background: #f5fbf7;
    color: #168765;
    font-size: 11px;
    line-height: 1.5;
}
.orders-lifecycle-terminal > div { display: grid; gap: 3px; }
.orders-lifecycle-terminal strong { color: #17684f; font-size: 11px; }
.orders-lifecycle-terminal span { color: #71847b; }
.orders-lifecycle-terminal.is-returned,
.orders-lifecycle-terminal.is-delivery_failed,
.orders-lifecycle-terminal.is-cancelled {
    border-color: #f4dfd5;
    background: #fff9f6;
    color: #bd5b36;
}
.orders-lifecycle-terminal.is-returned strong,
.orders-lifecycle-terminal.is-delivery_failed strong,
.orders-lifecycle-terminal.is-cancelled strong { color: #a94c2c; }
.orders-lifecycle-note.is-muted {
    border-color: #e8edf0;
    background: #f8fafb;
    color: #6f8088;
}
.orders-lifecycle-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 9px 18px;
    padding-top: 2px;
    color: #7c8a90;
    font-size: 10px;
}
.orders-lifecycle-meta span { display: inline-flex; align-items: center; gap: 6px; }
.orders-delivery-transition {
    display: grid;
    grid-template-columns: minmax(190px, .7fr) minmax(0, 1.6fr);
    gap: 18px;
    padding: 15px;
    border: 1px solid #e5eee9;
    border-radius: 14px;
    background: #fbfdfc;
}
.orders-delivery-transition-copy,
.orders-adjustment-editor-heading > div,
.orders-adjustment-review-heading > div,
.orders-adjustment-history-heading > div {
    display: grid;
    align-content: start;
    gap: 4px;
}
.orders-delivery-transition-copy strong,
.orders-adjustment-editor-heading strong,
.orders-adjustment-review-heading strong,
.orders-adjustment-history-heading strong {
    color: #21343d;
    font-size: 12px;
    font-weight: 750;
}
.orders-delivery-transition-copy span,
.orders-adjustment-editor-heading span,
.orders-adjustment-review-heading span,
.orders-adjustment-history-heading span {
    color: #839097;
    font-size: 10px;
    line-height: 1.5;
}
.orders-delivery-transition-controls {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
    align-items: end;
}
.orders-delivery-transition-controls label,
.orders-adjustment-field,
.orders-adjustment-reason {
    display: grid;
    gap: 7px;
    min-width: 0;
    color: #51616a;
    font-size: 10px;
    font-weight: 650;
}
.orders-delivery-transition-controls label > span,
.orders-adjustment-field > span,
.orders-adjustment-reason > span {
    display: grid;
    gap: 3px;
}
.orders-delivery-transition-controls label em {
    color: #c05b35;
    font-size: 9px;
    font-style: normal;
}
.orders-delivery-transition-controls select,
.orders-delivery-transition-controls input,
.orders-adjustment-input-wrap input,
.orders-adjustment-reason textarea {
    width: 100%;
    min-width: 0;
    border: 1px solid #dfe8e4;
    border-radius: 10px;
    background: #fff;
    color: #20343d;
    font-size: 11px;
    outline: none;
    transition: border-color .16s ease, box-shadow .16s ease;
}
.orders-delivery-transition-controls select,
.orders-delivery-transition-controls input { min-height: 38px; padding: 0 10px; }
.orders-delivery-transition-controls select:focus,
.orders-delivery-transition-controls input:focus,
.orders-adjustment-input-wrap input:focus,
.orders-adjustment-reason textarea:focus {
    border-color: #26a77d;
    box-shadow: 0 0 0 3px rgb(38 167 125 / 10%);
}
.orders-delivery-transition-controls button { grid-column: 1 / -1; justify-self: end; }
.orders-detail-card--adjustments { display: grid; gap: 16px; }
.orders-adjustment-editor {
    display: grid;
    gap: 16px;
    padding: 17px;
    border: 1px solid #e5ece8;
    border-radius: 16px;
    background: linear-gradient(135deg, #fbfdfc, #fff);
}
.orders-adjustment-editor-heading,
.orders-adjustment-review-heading,
.orders-adjustment-history-heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
}
.orders-draft-indicator {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 9px;
    border: 1px solid #f1e5c9;
    border-radius: 99px;
    background: #fffbef;
    color: #9b742a;
    font-size: 9px;
    font-weight: 700;
    white-space: nowrap;
}
.orders-draft-indicator i {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #d39a2e;
}
.orders-adjustment-editor-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.1fr) minmax(0, .9fr);
    gap: 14px;
}
.orders-adjustment-products,
.orders-adjustment-commercial {
    display: grid;
    align-content: start;
    gap: 10px;
    min-width: 0;
    padding: 13px;
    border: 1px solid #e9efec;
    border-radius: 13px;
    background: #fff;
}
.orders-adjustment-subheading {
    display: flex;
    align-items: center;
    gap: 7px;
    padding-bottom: 9px;
    border-bottom: 1px solid #edf1ef;
    color: #168765;
}
.orders-adjustment-subheading strong { color: #34474f; font-size: 10px; font-weight: 750; }
.orders-adjustment-field {
    grid-template-columns: minmax(0, 1fr) minmax(115px, .55fr);
    align-items: center;
    gap: 12px;
    padding: 10px 0;
    border-bottom: 1px solid #f0f3f1;
}
.orders-adjustment-field:last-child { border-bottom: 0; }
.orders-adjustment-field > span strong,
.orders-adjustment-reason > span strong { color: #3b4c54; font-size: 10px; font-weight: 700; }
.orders-adjustment-field > span small,
.orders-adjustment-reason > span small { color: #8a969b; font-size: 9px; font-weight: 450; }
.orders-adjustment-input-wrap {
    display: flex;
    min-width: 0;
    align-items: center;
    overflow: hidden;
    border: 1px solid #dfe8e4;
    border-radius: 10px;
    background: #fff;
}
.orders-adjustment-input-wrap > span {
    padding-left: 9px;
    color: #8a9893;
    font-size: 9px;
    font-weight: 700;
}
.orders-adjustment-input-wrap input {
    min-height: 36px;
    padding: 0 8px;
    border: 0;
    border-radius: 0;
    text-align: right;
}
.orders-adjustment-input-wrap:focus-within {
    border-color: #26a77d;
    box-shadow: 0 0 0 3px rgb(38 167 125 / 10%);
}
.orders-adjustment-input-wrap input:focus { border: 0; box-shadow: none; }
.orders-adjustment-reason { position: relative; padding-top: 8px; }
.orders-adjustment-reason textarea { min-height: 76px; padding: 10px 11px; resize: vertical; }
.orders-character-count { justify-self: end; color: #9aa5a9; font-size: 9px; font-weight: 500; }
.orders-adjustment-review {
    display: grid;
    gap: 12px;
    padding: 14px;
    border: 1px solid #dcece4;
    border-radius: 13px;
    background: #f8fcfa;
}
.orders-adjustment-review-heading > span {
    padding: 5px 8px;
    border-radius: 99px;
    font-size: 9px;
    font-weight: 750;
}
.orders-adjustment-review-heading > span.is-pending { background: #fff5dc; color: #987124; }
.orders-adjustment-review-heading > span.is-clean { background: #edf3f0; color: #73817b; }
.orders-adjustment-review-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 9px;
}
.orders-adjustment-review-grid > div {
    display: grid;
    gap: 5px;
    min-width: 0;
    padding: 10px;
    border: 1px solid #e5eee9;
    border-radius: 10px;
    background: #fff;
}
.orders-adjustment-review-grid small { color: #85928d; font-size: 9px; }
.orders-adjustment-review-grid strong { overflow-wrap: anywhere; color: #34474f; font-size: 11px; }
.orders-adjustment-review-note {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    color: #6d8278;
    font-size: 9px;
    line-height: 1.5;
}
.orders-adjustment-review-note :deep(svg) { flex: 0 0 auto; color: #15966d; }
.orders-adjustment-actions { justify-content: flex-end; gap: 9px; }
.orders-adjustment-actions button { min-height: 38px; }
.orders-adjustment-history {
    display: grid;
    gap: 12px;
    padding-top: 3px;
}
.orders-adjustment-history-heading { padding: 0 2px; }
.orders-adjustment-history .orders-history-list article {
    padding: 13px 14px;
    border: 1px solid #e8eeeb;
    border-radius: 12px;
    background: #fff;
}
.orders-detail-card--timeline .orders-timeline-item,
.orders-detail-card--handover .orders-record-list article {
    padding: 13px 14px;
    border: 1px solid #e8eeeb;
    border-radius: 13px;
    background: #fbfdfc;
}
.orders-detail-card--timeline .orders-timeline-item + .orders-timeline-item,
.orders-detail-card--handover .orders-record-list article + article { margin-top: 9px; }
.orders-detail-card--timeline .orders-timeline-item strong,
.orders-detail-card--handover .orders-record-list article strong { color: #2d4149; font-size: 11px; }
.orders-detail-card--timeline .orders-timeline-item small,
.orders-detail-card--handover .orders-record-list article small { color: #87949a; font-size: 9px; }
.orders-detail-card--sms .orders-sms-composer {
    padding: 16px;
    border: 1px solid #e6eee9;
    border-radius: 15px;
    background: #fbfdfc;
}
.orders-detail-card--sms .orders-sms-composer-top { padding-bottom: 13px; border-bottom: 1px solid #e9efec; }
.orders-detail-card--sms .orders-sms-compose-fields { gap: 13px; padding-top: 14px; }
.orders-detail-card--sms .orders-sms-preview-note {
    margin-top: 12px;
    border: 1px solid #dcebf5;
    border-radius: 10px;
}
.orders-detail-card--sms .orders-sms-compose-actions { padding-top: 13px; }
.orders-detail-card--sms .orders-sms-log-card { padding: 12px 14px; border: 1px solid #e9efec; border-radius: 12px; background: #fff; }
.orders-detail-card--sms .orders-sms-log-card + .orders-sms-log-card { margin-top: 8px; }
@media (max-width: 900px) {
    .orders-lifecycle-track { grid-template-columns: repeat(4, minmax(0, 1fr)); row-gap: 15px; }
    .orders-lifecycle-stage:nth-child(4)::after { display: none; }
    .orders-delivery-transition { grid-template-columns: 1fr; }
}
@media (max-width: 640px) {
    .orders-overlay.orders-detail-overlay .orders-detail-card { padding: 14px; }
    .orders-lifecycle-card--advanced { padding: 15px; }
    .orders-lifecycle-card--advanced .orders-lifecycle-top { flex-direction: column; }
    .orders-lifecycle-track { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .orders-lifecycle-stage:not(:last-child)::after { display: none; }
    .orders-lifecycle-head-actions { width: 100%; justify-content: space-between; }
    .orders-delivery-transition-controls,
    .orders-adjustment-editor-grid { grid-template-columns: 1fr; }
    .orders-adjustment-field { grid-template-columns: minmax(0, 1fr) minmax(105px, .55fr); }
    .orders-adjustment-review-grid { grid-template-columns: 1fr; }
    .orders-adjustment-editor-heading,
    .orders-adjustment-review-heading,
    .orders-adjustment-history-heading { flex-direction: column; }
    .orders-adjustment-actions { flex-direction: column-reverse; }
    .orders-adjustment-actions button { width: 100%; }
    .orders-items-fulfillment-copy { align-items: flex-start; flex-direction: column; gap: 4px; }
}


.orders-status.status-shipped,
.orders-status.status-in_transit,
.orders-status.status-at_courier { border-color: #c9e2f5; background: #f0f8ff; color: #27638e; }
.orders-status.status-delivered { border-color: #bce8d5; background: #effaf4; color: #087b58; }
.orders-status.status-returned,
.orders-status.status-delivery_failed { border-color: #f4d8c9; background: #fff5ef; color: #b4532d; }
.orders-status.status-partially_delivered { border-color: #d8d0f7; background: #f6f3ff; color: #6652a4; }
:global(html[data-theme='dark']) .orders-overlay.orders-detail-overlay .orders-detail-card,
:global(html[data-theme='dark']) .orders-adjustment-products,
:global(html[data-theme='dark']) .orders-adjustment-commercial,
:global(html[data-theme='dark']) .orders-adjustment-review-grid > div,
:global(html[data-theme='dark']) .orders-adjustment-history .orders-history-list article,
:global(html[data-theme='dark']) .orders-detail-card--timeline .orders-timeline-item,
:global(html[data-theme='dark']) .orders-detail-card--handover .orders-record-list article,
:global(html[data-theme='dark']) .orders-detail-card--sms .orders-sms-composer {
    border-color: #2a3c43;
    background: #142329;
    color: #e5edf0;
}
:global(html[data-theme='dark']) .orders-lifecycle-card--advanced,
:global(html[data-theme='dark']) .orders-adjustment-editor,
:global(html[data-theme='dark']) .orders-adjustment-review,
:global(html[data-theme='dark']) .orders-delivery-transition {
    border-color: #29443b;
    background: linear-gradient(135deg, #142820, #142329 75%);
}
:global(html[data-theme='dark']) .orders-lifecycle-card--advanced .orders-lifecycle-top > div > strong,
:global(html[data-theme='dark']) .orders-adjustment-editor-heading strong,
:global(html[data-theme='dark']) .orders-adjustment-review-heading strong,
:global(html[data-theme='dark']) .orders-adjustment-history-heading strong,
:global(html[data-theme='dark']) .orders-adjustment-field > span strong,
:global(html[data-theme='dark']) .orders-adjustment-reason > span strong,
:global(html[data-theme='dark']) .orders-adjustment-review-grid strong,
:global(html[data-theme='dark']) .orders-detail-card--timeline .orders-timeline-item strong,
:global(html[data-theme='dark']) .orders-detail-card--handover .orders-record-list article strong {
    color: #e5edf0;
}
:global(html[data-theme='dark']) .orders-delivery-transition-controls select,
:global(html[data-theme='dark']) .orders-delivery-transition-controls input,
:global(html[data-theme='dark']) .orders-adjustment-input-wrap,
:global(html[data-theme='dark']) .orders-adjustment-input-wrap input,
:global(html[data-theme='dark']) .orders-adjustment-reason textarea {
    border-color: #3a5057;
    background: #102027;
    color: #e5edf0;
}
:global(html[data-theme='dark']) .orders-items-fulfillment-summary,
:global(html[data-theme='dark']) .orders-adjustment-review-grid > div {
    border-color: #2a3c43;
    background: #172b30;
}


.orders-detail-card--items .orders-detail-table tbody tr {
    transition: background .15s ease;
}
.orders-detail-card--items .orders-detail-table tbody tr:hover { background: #f8fcfa; }
.orders-detail-card--items .orders-detail-table td { padding-top: 13px; padding-bottom: 13px; }
.orders-detail-card--sms .orders-sms-log-card {
    display: flex;
    gap: 11px;
    padding: 13px;
    border: 1px solid #e8eeeb;
    border-radius: 12px;
    background: #fff;
}
.orders-detail-card--sms .orders-sms-log-card + .orders-sms-log-card { margin-top: 8px; }
.orders-detail-card--sms .orders-sms-log-title { color: #2e424a; font-size: 11px; font-weight: 700; }
.orders-detail-card--sms .orders-sms-log-meta { color: #87949a; font-size: 9px; }
:global(html[data-theme='dark']) .orders-detail-card--sms .orders-sms-log-card {
    border-color: #2a3c43;
    background: #142329;
}
:global(html[data-theme='dark']) .orders-detail-card--sms .orders-sms-log-title { color: #e5edf0; }


/* Completed order-detail sections: keep every workspace body visible and independently scroll-safe. */
.orders-overlay.orders-detail-overlay .orders-detail-card--items,
.orders-overlay.orders-detail-overlay .orders-detail-card--adjustments,
.orders-overlay.orders-detail-overlay .orders-detail-card--sms,
.orders-overlay.orders-detail-overlay .orders-detail-card--timeline,
.orders-overlay.orders-detail-overlay .orders-detail-card--handover,
.orders-overlay.orders-detail-overlay .orders-detail-card--metrics,
.orders-overlay.orders-detail-overlay .orders-risk-workspace {
    display: grid !important;
    grid-auto-rows: min-content;
    grid-auto-flow: row;
    gap: 16px;
    height: auto !important;
    min-height: 0;
    max-height: none !important;
    overflow: visible !important;
    align-self: stretch;
}
.orders-overlay.orders-detail-overlay .orders-detail-card--items > :not(.orders-section-heading),
.orders-overlay.orders-detail-overlay .orders-detail-card--adjustments > :not(.orders-section-heading),
.orders-overlay.orders-detail-overlay .orders-detail-card--sms > :not(.orders-section-heading),
.orders-overlay.orders-detail-overlay .orders-detail-card--timeline > :not(.orders-section-heading),
.orders-overlay.orders-detail-overlay .orders-detail-card--handover > :not(.orders-section-heading) {
    visibility: visible;
    opacity: 1;
}
.orders-overlay.orders-detail-overlay .orders-detail-card--items .orders-detail-table-wrap,
.orders-overlay.orders-detail-overlay .orders-detail-card--adjustments .orders-adjustment-editor,
.orders-overlay.orders-detail-overlay .orders-detail-card--adjustments .orders-adjustment-history,
.orders-overlay.orders-detail-overlay .orders-detail-card--sms .orders-sms-composer,
.orders-overlay.orders-detail-overlay .orders-detail-card--sms .orders-sms-history-head {
    width: 100%;
}
.orders-risk-workspace { display: grid; gap: 16px; }
.orders-risk-head-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; margin-left: auto; }
.orders-customer-history-banner {
    display: flex; align-items: center; justify-content: space-between; gap: 14px;
    padding: 13px 15px; border: 1px solid #e4eee9; border-radius: 14px;
    background: linear-gradient(110deg, #f7fcf9, #fbfdff);
}
.orders-customer-history-identity { display: flex; align-items: center; gap: 10px; min-width: 0; }
.orders-customer-history-avatar {
    display: grid; place-items: center; width: 38px; height: 38px; flex: 0 0 38px;
    border: 1px solid #d7eee3; border-radius: 12px; color: #07875f; background: #eaf8f0;
}
.orders-customer-history-identity > div { display: grid; gap: 3px; min-width: 0; }
.orders-customer-history-identity strong { color: #23353d; font-size: 12px; font-weight: 750; }
.orders-customer-history-identity span { color: #74848b; font-size: 10px; overflow-wrap: anywhere; }
.orders-customer-history-freshness { display: flex; align-items: center; gap: 7px; color: #71818a; font-size: 10px; }
.orders-sync-dot { width: 7px; height: 7px; border-radius: 50%; background: #b6c1c7; }
.orders-sync-dot.is-ready { background: #0caa78; box-shadow: 0 0 0 3px rgb(12 170 120 / 10%); }
.orders-sync-dot.is-loading { background: #e0a12a; animation: orders-sync-pulse 1s ease-in-out infinite; }
@keyframes orders-sync-pulse { 50% { opacity: .35; } }
.orders-customer-history-stats { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 9px; }
.orders-customer-history-stats article {
    display: grid; gap: 5px; min-width: 0; padding: 12px;
    border: 1px solid #e8edf0; border-radius: 12px; background: #fff;
}
.orders-customer-history-stats small { color: #7b8990; font-size: 9px; font-weight: 650; }
.orders-customer-history-stats strong { color: #1f3039; font-size: 22px; line-height: 1.1; font-weight: 780; }
.orders-customer-history-stats span { color: #8a969c; font-size: 9px; line-height: 1.4; }
.orders-customer-history-stats article.is-success { border-color: #d9eee3; background: #f7fcf9; }
.orders-customer-history-stats article.is-success strong { color: #07875f; }
.orders-customer-history-stats article.is-warning { border-color: #f3e8cc; background: #fffdf7; }
.orders-customer-history-stats article.is-warning strong { color: #a66b10; }
.orders-customer-history-stats article.is-danger { border-color: #f2e0dc; background: #fffaf9; }
.orders-customer-history-stats article.is-danger strong { color: #b84c3e; }
.orders-customer-history-stats article.is-info { border-color: #dceaf6; background: #f8fbff; }
.orders-customer-history-stats article.is-info strong { color: #276b9b; }
.orders-courier-history-detail { display: grid; gap: 12px; }
.orders-courier-history-subhead,
.orders-customer-history-subhead { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.orders-courier-history-subhead strong,
.orders-customer-history-subhead strong { color: #2b3c44; font-size: 11px; font-weight: 750; }
.orders-courier-history-subhead span,
.orders-customer-history-subhead span { color: #89959a; font-size: 9px; text-align: right; }
.orders-provider-breakdown { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; }
.orders-provider-breakdown article { display: grid; gap: 8px; padding: 11px 12px; border: 1px solid #e8edf0; border-radius: 11px; background: #fff; }
.orders-provider-breakdown article > div:first-child { display: flex; justify-content: space-between; gap: 8px; }
.orders-provider-breakdown article strong { color: #2b3d45; font-size: 10px; text-transform: capitalize; }
.orders-provider-breakdown article span { color: #89959a; font-size: 9px; }
.orders-provider-breakdown-counts { display: flex; flex-wrap: wrap; gap: 6px; }
.orders-provider-breakdown-counts span { padding: 4px 6px; border-radius: 6px; background: #f4f7f6; color: #62737a !important; }
.orders-courier-coverage-note { display: flex; align-items: flex-start; gap: 7px; margin: 0; padding: 10px 12px; border: 1px solid #dceaf6; border-radius: 10px; background: #f5faff; color: #4e718d; font-size: 10px; line-height: 1.5; }
.orders-courier-coverage-note :deep(svg) { flex: 0 0 auto; margin-top: 1px; }
.orders-customer-history-table-wrap { overflow-x: auto; border: 1px solid #e8edf0; border-radius: 12px; }
.orders-customer-history-table { width: 100%; min-width: 650px; border-collapse: collapse; font-size: 10px; }
.orders-customer-history-table th { padding: 10px 11px; background: #f8faf9; color: #7b8990; font-size: 9px; font-weight: 750; text-align: left; white-space: nowrap; }
.orders-customer-history-table td { padding: 11px; border-top: 1px solid #edf1ef; color: #586970; vertical-align: top; }
.orders-customer-history-table td strong { display: block; color: #2c3e46; font-size: 10px; }
.orders-customer-history-table td small,
.orders-customer-history-table td > span { display: block; margin-top: 3px; color: #8b979c; font-size: 9px; }
.orders-history-status { width: fit-content; padding: 3px 6px; border-radius: 6px; background: #f1f5f4; color: #5e7076 !important; text-transform: capitalize; }
.orders-history-tracking { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
.orders-history-loading { display: flex; align-items: center; gap: 9px; padding: 18px; color: #70828a; font-size: 11px; }
.orders-risk-assessment-history { display: grid; gap: 12px; padding-top: 14px; border-top: 1px solid #edf1ef; }
.orders-risk-assessment-history .orders-record-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
@media (max-width: 1050px) {
    .orders-customer-history-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (max-width: 720px) {
    .orders-risk-head-actions { width: 100%; margin-left: 0; justify-content: stretch; }
    .orders-risk-head-actions button { flex: 1 1 100%; }
    .orders-customer-history-banner { align-items: flex-start; flex-direction: column; }
    .orders-customer-history-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .orders-provider-breakdown,
    .orders-risk-assessment-history .orders-record-grid { grid-template-columns: 1fr; }
    .orders-courier-history-subhead,
    .orders-customer-history-subhead { align-items: flex-start; flex-direction: column; }
    .orders-courier-history-subhead span,
    .orders-customer-history-subhead span { text-align: left; }
}



/* --------------------------------------------------------------------------
   Order Details Modal — unified responsive workspace refresh
   Keeps the existing order, courier, fraud, SMS and financial workflows.
   -------------------------------------------------------------------------- */
.orders-overlay.orders-detail-overlay {
    align-items: center;
    justify-content: center;
    padding: clamp(10px, 2vw, 28px);
    background: rgb(12 22 35 / 58%);
    backdrop-filter: blur(9px);
}
.orders-overlay.orders-detail-overlay > .orders-dialog.orders-detail-dialog {
    width: min(1480px, calc(100vw - 56px)) !important;
    max-width: 1480px !important;
    height: min(94dvh, 1120px);
    max-height: 94dvh !important;
    min-height: 0;
    display: flex !important;
    flex-direction: column;
    overflow: hidden !important;
    border: 1px solid #e2e9e6;
    border-radius: 22px;
    background: #f6f8f7 !important;
    box-shadow: 0 32px 100px rgb(10 25 20 / 28%);
}
.orders-overlay.orders-detail-overlay .orders-detail-head {
    position: relative;
    z-index: 3;
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    padding: 20px 26px;
    border-bottom: 1px solid #e7ece9;
    background: #fff !important;
}
.orders-overlay.orders-detail-overlay .orders-detail-heading {
    min-width: 0;
}
.orders-overlay.orders-detail-overlay .orders-detail-heading .orders-eyebrow {
    color: #0b8a63;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .13em;
}
.orders-overlay.orders-detail-overlay .orders-detail-heading h2 {
    margin: 5px 0 0;
    color: #172b25;
    font-size: clamp(19px, 2vw, 25px);
    font-weight: 780;
    line-height: 1.2;
    letter-spacing: -.035em;
    overflow-wrap: anywhere;
}
.orders-overlay.orders-detail-overlay .orders-detail-heading p {
    margin: 6px 0 0;
    color: #75837d;
    font-size: 11px;
    line-height: 1.5;
}
.orders-overlay.orders-detail-overlay .orders-detail-head-actions {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    gap: 10px;
}
.orders-overlay.orders-detail-overlay .orders-detail-status {
    padding: 7px 11px;
    border: 1px solid #dcece4;
    border-radius: 999px;
    font-size: 10px;
    font-weight: 750;
}
.orders-overlay.orders-detail-overlay .orders-close {
    display: grid;
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    place-items: center;
    border: 1px solid #e3eae6;
    border-radius: 11px;
    background: #f8faf9;
    color: #53645c;
    font-size: 22px;
    transition: .18s ease;
}
.orders-overlay.orders-detail-overlay .orders-close:hover {
    border-color: #b9ddce;
    background: #eef8f3;
    color: #087b58;
}
.orders-overlay.orders-detail-overlay .orders-detail-body {
    flex: 1 1 auto;
    min-height: 0;
    display: grid;
    align-content: start;
    gap: 17px;
    padding: 20px 24px 28px !important;
    overflow-x: hidden;
    overflow-y: auto;
    overscroll-behavior: contain;
    background: #f6f8f7 !important;
}
.orders-overlay.orders-detail-overlay .orders-detail-summary {
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 10px;
    padding: 0;
    border: 0;
    background: transparent;
}
.orders-overlay.orders-detail-overlay .orders-detail-total,
.orders-overlay.orders-detail-overlay .orders-summary-stat {
    min-width: 0;
    min-height: 108px;
    align-content: start;
    gap: 7px;
    padding: 14px;
    border: 1px solid #e4ebe7;
    border-radius: 14px;
    background: #fff !important;
    box-shadow: 0 3px 12px rgb(22 42 32 / 3%);
}
.orders-overlay.orders-detail-overlay .orders-detail-total {
    border-color: #cfe9dc;
    background: linear-gradient(145deg, #f0faf5, #fff 82%) !important;
}
.orders-overlay.orders-detail-overlay .orders-summary-label {
    display: flex;
    align-items: center;
    gap: 6px;
    color: #75847c;
    font-size: 9px;
    font-weight: 750;
    letter-spacing: .035em;
    text-transform: uppercase;
}
.orders-overlay.orders-detail-overlay .orders-summary-label :deep(svg) {
    color: #138760;
}
.orders-overlay.orders-detail-overlay .orders-detail-total > strong {
    color: #087b58;
    font-size: clamp(18px, 1.65vw, 23px);
    line-height: 1.2;
    font-weight: 800;
    letter-spacing: -.035em;
    overflow-wrap: anywhere;
}
.orders-overlay.orders-detail-overlay .orders-summary-stat > strong {
    color: #263a32;
    font-size: 14px;
    line-height: 1.35;
    font-weight: 750;
    overflow-wrap: anywhere;
}
.orders-overlay.orders-detail-overlay .orders-detail-total > small,
.orders-overlay.orders-detail-overlay .orders-summary-stat > small {
    color: #87938d;
    font-size: 9px;
    line-height: 1.4;
    overflow-wrap: anywhere;
}
.orders-overlay.orders-detail-overlay .orders-summary-product-highlight {
    border-color: #dce8f3;
    background: linear-gradient(145deg, #f5f9ff, #fff 82%) !important;
}
.orders-overlay.orders-detail-overlay .orders-summary-product-highlight .orders-summary-label :deep(svg) {
    color: #3975b8;
}
.orders-overlay.orders-detail-overlay .orders-summary-stat > strong.orders-summary-product-names {
    display: -webkit-box;
    overflow: hidden;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    font-size: 12px;
}
.orders-overlay.orders-detail-overlay .orders-summary-fraud-highlight {
    border-color: #f0dfc5;
    background: linear-gradient(145deg, #fffaf1, #fff 82%) !important;
}
.orders-overlay.orders-detail-overlay .orders-summary-fraud-highlight .orders-summary-label :deep(svg) {
    color: #b7791f;
}
.orders-overlay.orders-detail-overlay .orders-fraud-score {
    display: flex;
    align-items: baseline;
    gap: 3px;
    color: #16835f !important;
    font-size: 25px !important;
    font-weight: 850 !important;
    letter-spacing: -.04em;
}
.orders-overlay.orders-detail-overlay .orders-fraud-score small {
    color: #8a958f;
    font-size: 10px;
    font-weight: 650;
}
.orders-overlay.orders-detail-overlay .orders-fraud-score.risk-high,
.orders-overlay.orders-detail-overlay .orders-fraud-score.risk-critical,
.orders-overlay.orders-detail-overlay .orders-fraud-score.risk-danger {
    color: #c24136 !important;
}
.orders-overlay.orders-detail-overlay .orders-fraud-score.risk-medium,
.orders-overlay.orders-detail-overlay .orders-fraud-score.risk-moderate {
    color: #b7791f !important;
}
.orders-overlay.orders-detail-overlay .orders-fraud-unassessed {
    color: #9a6a25 !important;
    font-size: 13px !important;
}
.orders-overlay.orders-detail-overlay .orders-lifecycle-card--advanced,
.orders-overlay.orders-detail-overlay .orders-detail-card {
    min-width: 0;
    height: auto !important;
    min-height: 0;
    max-height: none !important;
    overflow: visible !important;
    padding: 18px;
    border: 1px solid #e3eae6;
    border-radius: 16px;
    background: #fff !important;
    box-shadow: 0 3px 14px rgb(22 42 32 / 3%);
}
.orders-overlay.orders-detail-overlay .orders-lifecycle-card--advanced {
    border-color: #d8e9df;
    background: linear-gradient(135deg, #f5fbf7, #fff 70%) !important;
}
.orders-overlay.orders-detail-overlay .orders-lifecycle-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
}
.orders-overlay.orders-detail-overlay .orders-lifecycle-top > div:first-child {
    display: grid;
    gap: 5px;
    min-width: 0;
}
.orders-overlay.orders-detail-overlay .orders-lifecycle-kicker {
    color: #138760;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .12em;
}
.orders-overlay.orders-detail-overlay .orders-lifecycle-top > div > strong {
    color: #263b32;
    font-size: 14px;
    font-weight: 780;
}
.orders-overlay.orders-detail-overlay .orders-lifecycle-top small {
    color: #84918a;
    font-size: 10px;
    line-height: 1.5;
}
.orders-overlay.orders-detail-overlay .orders-lifecycle-track {
    margin-top: 19px;
}
.orders-overlay.orders-detail-overlay .orders-detail-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}
.orders-overlay.orders-detail-overlay .orders-section-heading {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
    margin-bottom: 2px;
}
.orders-overlay.orders-detail-overlay .orders-section-heading > div {
    min-width: 0;
    flex: 1 1 auto;
}
.orders-overlay.orders-detail-overlay .orders-section-heading h3 {
    margin: 0;
    color: #263a32;
    font-size: 13px;
    font-weight: 780;
    line-height: 1.35;
}
.orders-overlay.orders-detail-overlay .orders-section-heading p {
    margin: 4px 0 0;
    color: #85918b;
    font-size: 10px;
    line-height: 1.5;
}
.orders-overlay.orders-detail-overlay .orders-section-icon {
    display: grid;
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    place-items: center;
    border: 1px solid #dceee4;
    border-radius: 11px;
    background: #eff8f3;
    color: #12845e;
}
.orders-overlay.orders-detail-overlay .orders-detail-table-wrap,
.orders-overlay.orders-detail-overlay .orders-customer-history-table-wrap {
    max-width: 100%;
    overflow-x: auto;
    overscroll-behavior-x: contain;
    border: 1px solid #e7ede9;
    border-radius: 12px;
}
.orders-overlay.orders-detail-overlay .orders-detail-table {
    min-width: 760px;
    border-collapse: separate;
    border-spacing: 0;
}
.orders-overlay.orders-detail-overlay .orders-detail-table th {
    padding: 12px 13px;
    background: #f5f8f6;
    color: #77857e;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .055em;
}
.orders-overlay.orders-detail-overlay .orders-detail-table td {
    padding: 12px 13px;
    border-top: 1px solid #edf1ee;
    color: #64736b;
    font-size: 10px;
    vertical-align: middle;
}
.orders-overlay.orders-detail-overlay .orders-detail-table td strong {
    color: #2c4036;
    font-size: 10px;
}
.orders-overlay.orders-detail-overlay .orders-detail-table td small {
    color: #929d96;
    font-size: 9px;
}
.orders-overlay.orders-detail-overlay .orders-operations-insights {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
}
.orders-overlay.orders-detail-overlay .orders-operations-insights article {
    min-width: 0;
    padding: 13px;
    border: 1px solid #e5ece8;
    border-radius: 13px;
    background: #fff;
}
.orders-overlay.orders-detail-overlay .orders-risk-workspace {
    display: grid !important;
    gap: 15px;
}
.orders-overlay.orders-detail-overlay .orders-risk-head-actions {
    flex: 0 0 auto;
}
.orders-overlay.orders-detail-overlay .orders-customer-history-stats {
    grid-template-columns: repeat(6, minmax(0, 1fr));
}
.orders-overlay.orders-detail-overlay .orders-adjustment-editor {
    padding: 16px;
    border-color: #e0eae4;
    border-radius: 14px;
    background: #f8fbf9;
}
.orders-overlay.orders-detail-overlay .orders-adjustment-editor-grid {
    grid-template-columns: minmax(0, 1.1fr) minmax(0, .9fr);
    align-items: start;
}
.orders-overlay.orders-detail-overlay .orders-adjustment-products,
.orders-overlay.orders-detail-overlay .orders-adjustment-commercial {
    min-width: 0;
}
.orders-overlay.orders-detail-overlay .orders-adjustment-field {
    min-width: 0;
}
.orders-overlay.orders-detail-overlay .orders-adjustment-input-wrap {
    min-width: 0;
}
.orders-overlay.orders-detail-overlay .orders-adjustment-input-wrap input,
.orders-overlay.orders-detail-overlay .orders-adjustment-reason textarea,
.orders-overlay.orders-detail-overlay .orders-sms-compose-fields select,
.orders-overlay.orders-detail-overlay .orders-sms-compose-fields textarea,
.orders-overlay.orders-detail-overlay .orders-delivery-transition-controls input,
.orders-overlay.orders-detail-overlay .orders-delivery-transition-controls select {
    max-width: 100%;
    min-width: 0;
    font: inherit;
}
.orders-overlay.orders-detail-overlay .orders-adjustment-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
}
.orders-overlay.orders-detail-overlay .orders-adjustment-actions button {
    min-width: 0;
}
.orders-overlay.orders-detail-overlay .orders-detail-card--sms .orders-sms-composer {
    min-width: 0;
    padding: 16px;
    border-color: #e4ebe7;
    background: #f9fbfa;
}
.orders-overlay.orders-detail-overlay .orders-sms-compose-fields {
    display: grid;
    grid-template-columns: minmax(180px, .7fr) minmax(0, 1.3fr);
    gap: 12px;
}
.orders-overlay.orders-detail-overlay .orders-sms-compose-fields label {
    min-width: 0;
}
.orders-overlay.orders-detail-overlay .orders-sms-compose-fields select,
.orders-overlay.orders-detail-overlay .orders-sms-compose-fields textarea {
    width: 100%;
    border: 1px solid #dfe8e3;
    border-radius: 10px;
    padding: 10px 11px;
    background: #fff;
    color: #304139;
    font-size: 11px;
}
.orders-overlay.orders-detail-overlay .orders-detail-empty {
    padding: 18px;
    border: 1px dashed #dce6e0;
    border-radius: 12px;
    background: #fafcfb;
    color: #87938d;
    font-size: 10px;
    text-align: center;
}
.orders-overlay.orders-detail-overlay .orders-detail-loading {
    flex: 1 1 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    min-height: 220px;
    color: #718078;
    font-size: 12px;
}
.orders-overlay.orders-detail-overlay button:focus-visible,
.orders-overlay.orders-detail-overlay input:focus-visible,
.orders-overlay.orders-detail-overlay select:focus-visible,
.orders-overlay.orders-detail-overlay textarea:focus-visible {
    outline: 3px solid rgb(16 150 103 / 20%);
    outline-offset: 2px;
}
@media (max-width: 1180px) {
    .orders-overlay.orders-detail-overlay .orders-detail-summary {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .orders-overlay.orders-detail-overlay .orders-customer-history-stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}
@media (max-width: 900px) {
    .orders-overlay.orders-detail-overlay > .orders-dialog.orders-detail-dialog {
        width: calc(100vw - 28px) !important;
        max-width: calc(100vw - 28px) !important;
        height: 94dvh;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-grid {
        grid-template-columns: 1fr;
    }
    .orders-overlay.orders-detail-overlay .orders-operations-insights {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .orders-overlay.orders-detail-overlay .orders-adjustment-editor-grid {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 640px) {
    .orders-overlay.orders-detail-overlay {
        align-items: flex-end;
        padding: 0;
    }
    .orders-overlay.orders-detail-overlay > .orders-dialog.orders-detail-dialog {
        width: 100% !important;
        max-width: 100% !important;
        height: 96dvh;
        max-height: 96dvh !important;
        border-radius: 19px 19px 0 0;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-head {
        padding: 14px 15px;
        gap: 9px;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-heading p {
        max-width: 245px;
        font-size: 10px;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-status {
        max-width: 112px;
        overflow-wrap: anywhere;
        text-align: center;
    }
    .orders-overlay.orders-detail-overlay .orders-close {
        width: 34px;
        height: 34px;
        flex-basis: 34px;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-body {
        gap: 12px;
        padding: 12px 12px 22px !important;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-total,
    .orders-overlay.orders-detail-overlay .orders-summary-stat {
        min-height: 94px;
        padding: 11px;
        border-radius: 12px;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-total > strong {
        font-size: 18px;
    }
    .orders-overlay.orders-detail-overlay .orders-summary-stat > strong {
        font-size: 12px;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-card,
    .orders-overlay.orders-detail-overlay .orders-lifecycle-card--advanced {
        padding: 13px;
        border-radius: 13px;
    }
    .orders-overlay.orders-detail-overlay .orders-section-heading {
        align-items: flex-start;
        gap: 9px;
    }
    .orders-overlay.orders-detail-overlay .orders-section-icon {
        width: 32px;
        height: 32px;
        flex-basis: 32px;
    }
    .orders-overlay.orders-detail-overlay .orders-section-heading h3 {
        font-size: 12px;
    }
    .orders-overlay.orders-detail-overlay .orders-section-heading p {
        font-size: 9px;
    }
    .orders-overlay.orders-detail-overlay .orders-items-count {
        margin-left: auto;
        white-space: nowrap;
    }
    .orders-overlay.orders-detail-overlay .orders-lifecycle-track {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px 8px;
    }
    .orders-overlay.orders-detail-overlay .orders-lifecycle-stage::after {
        display: none !important;
    }
    .orders-overlay.orders-detail-overlay .orders-lifecycle-top {
        flex-direction: column;
    }
    .orders-overlay.orders-detail-overlay .orders-lifecycle-head-actions {
        width: 100%;
    }
    .orders-overlay.orders-detail-overlay .orders-operations-insights,
    .orders-overlay.orders-detail-overlay .orders-customer-history-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .orders-overlay.orders-detail-overlay .orders-risk-head-actions {
        display: grid;
        grid-template-columns: 1fr;
        width: 100%;
    }
    .orders-overlay.orders-detail-overlay .orders-risk-head-actions button {
        width: 100%;
    }
    .orders-overlay.orders-detail-overlay .orders-customer-history-banner {
        align-items: flex-start;
        flex-direction: column;
    }
    .orders-overlay.orders-detail-overlay .orders-adjustment-editor {
        padding: 11px;
    }
    .orders-overlay.orders-detail-overlay .orders-adjustment-field {
        grid-template-columns: minmax(0, 1fr);
        gap: 7px;
    }
    .orders-overlay.orders-detail-overlay .orders-adjustment-input-wrap {
        width: 100%;
    }
    .orders-overlay.orders-detail-overlay .orders-adjustment-review-grid {
        grid-template-columns: 1fr;
    }
    .orders-overlay.orders-detail-overlay .orders-adjustment-actions {
        display: grid;
        grid-template-columns: 1fr;
    }
    .orders-overlay.orders-detail-overlay .orders-adjustment-actions button {
        width: 100%;
    }
    .orders-overlay.orders-detail-overlay .orders-sms-compose-fields {
        grid-template-columns: 1fr;
    }
    .orders-overlay.orders-detail-overlay .orders-sms-compose-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }
    .orders-overlay.orders-detail-overlay .orders-delivery-transition-controls {
        grid-template-columns: 1fr;
    }
}
@media (prefers-reduced-motion: reduce) {
    .orders-overlay.orders-detail-overlay *,
    .orders-overlay.orders-detail-overlay *::before,
    .orders-overlay.orders-detail-overlay *::after {
        scroll-behavior: auto !important;
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
    }
}


/* --------------------------------------------------------------------------
   Order Details Workspace — structural layout and semantic/responsive repair
   This block intentionally comes last to neutralize legacy modal overrides.
   -------------------------------------------------------------------------- */
.orders-overlay.orders-detail-overlay {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(10px, 2vw, 28px);
}

.orders-overlay.orders-detail-overlay > .orders-dialog.orders-detail-dialog {
    display: flex !important;
    flex-direction: column !important;
    width: min(1480px, calc(100vw - 48px)) !important;
    max-width: 1480px !important;
    height: min(94dvh, 1160px) !important;
    max-height: 94dvh !important;
    min-height: 0 !important;
    margin: auto;
    overflow: hidden !important;
}

.orders-overlay.orders-detail-overlay .orders-detail-head {
    position: relative !important;
    inset: auto !important;
    z-index: 2;
    flex: 0 0 auto !important;
    min-width: 0;
}

.orders-overlay.orders-detail-overlay .orders-detail-body {
    position: relative;
    display: grid !important;
    grid-template-columns: minmax(0, 1fr);
    grid-auto-flow: row;
    grid-auto-rows: max-content;
    align-content: start;
    align-items: stretch;
    justify-items: stretch;
    flex: 1 1 auto !important;
    width: 100%;
    min-width: 0;
    min-height: 0 !important;
    max-height: none !important;
    gap: 18px !important;
    padding: clamp(14px, 1.8vw, 26px) !important;
    overflow-x: hidden !important;
    overflow-y: auto !important;
    overscroll-behavior: contain;
    scrollbar-gutter: stable;
}

.orders-overlay.orders-detail-overlay .orders-detail-body > * {
    position: relative !important;
    inset: auto !important;
    float: none !important;
    clear: both;
    width: 100%;
    min-width: 0;
    min-height: 0;
    max-width: 100%;
    max-height: none !important;
    margin: 0 !important;
    transform: none;
    align-self: stretch;
    grid-column: 1 / -1;
}

.orders-overlay.orders-detail-overlay .orders-detail-summary {
    display: grid !important;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    align-items: stretch;
    gap: 12px;
}

.orders-overlay.orders-detail-overlay .orders-detail-total,
.orders-overlay.orders-detail-overlay .orders-summary-stat {
    position: relative !important;
    display: flex;
    flex-direction: column;
    justify-content: flex-start;
    min-width: 0;
    min-height: 116px;
    height: auto !important;
    margin: 0 !important;
    overflow: visible !important;
}

.orders-overlay.orders-detail-overlay .orders-detail-grid {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: stretch;
    gap: 16px;
    min-width: 0;
    min-height: 0;
    margin: 0 !important;
}

.orders-overlay.orders-detail-overlay .orders-detail-card,
.orders-overlay.orders-detail-overlay .orders-lifecycle-card,
.orders-overlay.orders-detail-overlay .orders-operations-insights {
    position: relative !important;
    display: flex;
    flex-direction: column;
    align-self: stretch;
    min-width: 0;
    min-height: 0 !important;
    width: 100%;
    height: auto !important;
    max-height: none !important;
    margin: 0 !important;
    overflow: visible !important;
    transform: none !important;
}

.orders-overlay.orders-detail-overlay .orders-section-heading,
.orders-overlay.orders-detail-overlay .orders-lifecycle-top,
.orders-overlay.orders-detail-overlay .orders-adjustment-editor-heading,
.orders-overlay.orders-detail-overlay .orders-sms-composer-top {
    position: relative;
    display: flex;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 10px 14px;
    min-width: 0;
    width: 100%;
}

.orders-overlay.orders-detail-overlay .orders-section-heading > div,
.orders-overlay.orders-detail-overlay .orders-lifecycle-top > div:first-child {
    flex: 1 1 220px;
    min-width: 0;
}

.orders-overlay.orders-detail-overlay .orders-section-heading h3,
.orders-overlay.orders-detail-overlay .orders-section-heading p,
.orders-overlay.orders-detail-overlay .orders-lifecycle-top strong,
.orders-overlay.orders-detail-overlay .orders-lifecycle-top small {
    overflow-wrap: anywhere;
}

.orders-overlay.orders-detail-overlay .orders-items-count {
    flex: 0 1 auto;
    max-width: 100%;
    margin-left: auto;
    white-space: normal;
    text-align: right;
}

.orders-overlay.orders-detail-overlay .orders-detail-body article,
.orders-overlay.orders-detail-overlay .orders-detail-body form,
.orders-overlay.orders-detail-overlay .orders-detail-body fieldset,
.orders-overlay.orders-detail-overlay .orders-detail-body table,
.orders-overlay.orders-detail-overlay .orders-detail-body input,
.orders-overlay.orders-detail-overlay .orders-detail-body select,
.orders-overlay.orders-detail-overlay .orders-detail-body textarea {
    min-width: 0;
    max-width: 100%;
}

.orders-overlay.orders-detail-overlay .orders-detail-body article {
    overflow-wrap: anywhere;
}

.orders-overlay.orders-detail-overlay .orders-detail-footer {
    position: relative !important;
    inset: auto !important;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex: 0 0 auto !important;
    flex-wrap: wrap;
    gap: 12px 18px;
    min-width: 0;
}

.orders-overlay.orders-detail-overlay .orders-detail-footer > span {
    flex: 1 1 220px;
    min-width: 0;
    line-height: 1.5;
}

.orders-overlay.orders-detail-overlay .orders-detail-footer > div {
    display: flex;
    flex: 0 1 auto;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: 9px;
    min-width: 0;
}

@media (max-width: 1100px) {
    .orders-overlay.orders-detail-overlay .orders-detail-summary {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .orders-overlay.orders-detail-overlay .orders-detail-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}

@media (max-width: 700px) {
    .orders-overlay.orders-detail-overlay {
        align-items: flex-end;
        padding: 0;
    }
    .orders-overlay.orders-detail-overlay > .orders-dialog.orders-detail-dialog {
        width: 100% !important;
        max-width: 100% !important;
        height: 96dvh !important;
        max-height: 96dvh !important;
        border-radius: 18px 18px 0 0 !important;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-head {
        padding: 16px !important;
        gap: 12px;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-body {
        gap: 12px !important;
        padding: 12px 12px 18px !important;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 9px;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-total,
    .orders-overlay.orders-detail-overlay .orders-summary-stat {
        min-height: 100px;
        padding: 12px;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 12px;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-card,
    .orders-overlay.orders-detail-overlay .orders-lifecycle-card {
        padding: 14px !important;
    }
    .orders-overlay.orders-detail-overlay .orders-items-count {
        margin-left: 0;
        text-align: left;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-footer {
        align-items: stretch;
        flex-direction: column;
        padding: 12px 14px calc(12px + env(safe-area-inset-bottom)) !important;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-footer > div {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        width: 100%;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-footer > div button {
        width: 100%;
        min-width: 0;
        white-space: normal;
    }
    .orders-overlay.orders-detail-overlay .orders-detail-footer > div button:last-child:nth-child(odd) {
        grid-column: 1 / -1;
    }
}

@media (max-width: 380px) {
    .orders-overlay.orders-detail-overlay .orders-detail-summary {
        grid-template-columns: minmax(0, 1fr);
    }
    .orders-overlay.orders-detail-overlay .orders-detail-footer > div {
        grid-template-columns: minmax(0, 1fr);
    }
    .orders-overlay.orders-detail-overlay .orders-detail-footer > div button {
        grid-column: 1 / -1;
    }
}


/* --------------------------------------------------------------------------
   Create Order Workspace — aligned with the Order Details modal system
   Semantic main/section structure, independent scroll region and responsive
   content flow. Kept last to override legacy create-modal declarations.
   -------------------------------------------------------------------------- */
.orders-overlay.orders-create-overlay {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(10px, 2vw, 28px);
}

.orders-overlay.orders-create-overlay > .orders-dialog.orders-create-dialog {
    display: flex !important;
    flex-direction: column !important;
    width: min(1160px, calc(100vw - 48px)) !important;
    max-width: 1160px !important;
    height: min(94dvh, 1080px) !important;
    max-height: 94dvh !important;
    min-height: 0 !important;
    margin: auto;
    overflow: hidden !important;
    border: 1px solid #e2e9e6;
    border-radius: 22px;
    background: #f6f8f7 !important;
    color: #182b24;
    box-shadow: 0 32px 100px rgb(10 25 20 / 28%);
}

.orders-overlay.orders-create-overlay .orders-create-head {
    position: relative !important;
    inset: auto !important;
    z-index: 3;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex: 0 0 auto !important;
    gap: 18px;
    min-width: 0;
    padding: 20px clamp(18px, 2.4vw, 28px);
    border-bottom: 1px solid #e7ece9;
    background: #fff !important;
}

.orders-overlay.orders-create-overlay .orders-create-heading {
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
}

.orders-overlay.orders-create-overlay .orders-create-heading > div {
    min-width: 0;
}

.orders-overlay.orders-create-overlay .orders-create-head h2 {
    margin: 4px 0 5px;
    color: #172b23;
    font-size: clamp(21px, 2vw, 27px);
    font-weight: 780;
    line-height: 1.2;
    letter-spacing: -.04em;
}

.orders-overlay.orders-create-overlay .orders-create-head p {
    margin: 0;
    color: #66756e;
    font-size: 12px;
    line-height: 1.55;
}

.orders-overlay.orders-create-overlay .orders-create-body {
    position: relative;
    display: grid !important;
    grid-template-columns: minmax(0, 1fr);
    grid-auto-flow: row;
    grid-auto-rows: max-content;
    align-content: start;
    align-items: stretch;
    justify-items: stretch;
    flex: 1 1 auto !important;
    width: 100%;
    min-width: 0;
    min-height: 0 !important;
    max-height: none !important;
    gap: 18px !important;
    padding: clamp(14px, 1.8vw, 26px) !important;
    overflow-x: hidden !important;
    overflow-y: auto !important;
    overscroll-behavior: contain;
    scrollbar-gutter: stable;
    background: #f6f8f7 !important;
}

.orders-overlay.orders-create-overlay .orders-create-body > .orders-create-section {
    position: relative !important;
    display: flex;
    flex-direction: column;
    align-self: stretch;
    width: 100%;
    min-width: 0;
    min-height: 0 !important;
    height: auto !important;
    max-height: none !important;
    margin: 0 !important;
    padding: clamp(16px, 1.8vw, 22px) !important;
    overflow: visible !important;
    border: 1px solid #e3eae6;
    border-radius: 17px;
    background: #fff !important;
    box-shadow: 0 3px 14px rgb(22 42 32 / 3%);
    transform: none !important;
}

.orders-overlay.orders-create-overlay .orders-create-section-title {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px 12px;
    width: 100%;
    min-width: 0;
    margin: 0 0 19px;
}

.orders-overlay.orders-create-overlay .orders-create-section-title > div {
    flex: 1 1 220px;
    min-width: 0;
}

.orders-overlay.orders-create-overlay .orders-create-section-title h3 {
    margin: 0 0 4px;
    color: #1d3028;
    font-size: 14px;
    font-weight: 760;
    line-height: 1.35;
}

.orders-overlay.orders-create-overlay .orders-create-section-title p {
    margin: 0;
    color: #738078;
    font-size: 11px;
    line-height: 1.55;
}

.orders-overlay.orders-create-overlay .orders-form-grid {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: start;
    gap: 16px 18px;
    width: 100%;
    min-width: 0;
}

.orders-overlay.orders-create-overlay .orders-form-grid > label,
.orders-overlay.orders-create-overlay .orders-form-grid > .customer-picker {
    min-width: 0;
    max-width: 100%;
}

.orders-overlay.orders-create-overlay .orders-form-grid label {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    gap: 8px;
    color: #34463d;
    font-size: 12px;
    font-weight: 680;
    line-height: 1.4;
}

.orders-overlay.orders-create-overlay .orders-form-grid label > span,
.orders-overlay.orders-create-overlay .orders-field-label {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
    color: #42534a;
    font-size: 11px;
    font-weight: 720;
}

.orders-overlay.orders-create-overlay .orders-form-grid input,
.orders-overlay.orders-create-overlay .orders-form-grid select,
.orders-overlay.orders-create-overlay .orders-form-grid textarea,
.orders-overlay.orders-create-overlay .orders-add-line input,
.orders-overlay.orders-create-overlay .orders-add-line select,
.orders-overlay.orders-create-overlay .customer-search-row input {
    width: 100%;
    min-width: 0;
    min-height: 44px;
    padding: 10px 12px;
    border: 1px solid #d9e3dd;
    border-radius: 10px;
    background: #fff;
    color: #20352b;
    font: inherit;
    font-size: 12px;
    transition: border-color .16s ease, box-shadow .16s ease;
}

.orders-overlay.orders-create-overlay .orders-form-grid textarea {
    min-height: 84px;
    resize: vertical;
    line-height: 1.55;
}

.orders-overlay.orders-create-overlay .orders-form-grid input:focus,
.orders-overlay.orders-create-overlay .orders-form-grid select:focus,
.orders-overlay.orders-create-overlay .orders-form-grid textarea:focus,
.orders-overlay.orders-create-overlay .orders-add-line input:focus,
.orders-overlay.orders-create-overlay .orders-add-line select:focus,
.orders-overlay.orders-create-overlay .customer-search-row input:focus {
    border-color: #0f9f6e;
    outline: 0;
    box-shadow: 0 0 0 3px rgb(15 159 110 / 12%);
}

.orders-overlay.orders-create-overlay .orders-customer-search-field {
    display: grid;
    gap: 8px;
    min-width: 0;
}

.orders-overlay.orders-create-overlay .customer-search-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: stretch;
    gap: 8px;
    min-width: 0;
}

.orders-overlay.orders-create-overlay .customer-search-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 44px;
    padding: 0 14px;
    border: 1px solid #b9e5d4;
    border-radius: 10px;
    background: #effaf5;
    color: #087c56;
    font-size: 11px;
    font-weight: 750;
    white-space: nowrap;
}

.orders-overlay.orders-create-overlay .orders-add-line {
    display: grid !important;
    grid-template-columns: minmax(0, 1fr) minmax(110px, 150px) auto;
    align-items: end;
    gap: 12px;
    min-width: 0;
    margin: 0 0 16px !important;
    padding: 0 0 17px !important;
    border: 0 !important;
    border-bottom: 1px solid #edf1ee !important;
}

.orders-overlay.orders-create-overlay .orders-add-line > label {
    min-width: 0;
}

.orders-overlay.orders-create-overlay .orders-add-item-button {
    min-height: 44px;
    white-space: nowrap;
}

.orders-overlay.orders-create-overlay .orders-product-picker {
    position: relative;
    z-index: 1;
}

.orders-overlay.orders-create-overlay .orders-product-picker-trigger {
    width: 100%;
    min-width: 0;
    min-height: 66px;
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 10px 12px;
    border: 1px solid #d9e3dd;
    border-radius: 12px;
    background: #fff;
    text-align: left;
}

.orders-overlay.orders-create-overlay .orders-product-trigger-copy,
.orders-overlay.orders-create-overlay .orders-product-option-copy {
    flex: 1 1 auto;
    min-width: 0;
}

.orders-overlay.orders-create-overlay .orders-product-trigger-copy strong,
.orders-overlay.orders-create-overlay .orders-product-option-copy strong {
    display: block;
    overflow-wrap: anywhere;
    color: #263a30;
    font-size: 12px;
    line-height: 1.45;
}

.orders-overlay.orders-create-overlay .orders-product-trigger-copy small,
.orders-overlay.orders-create-overlay .orders-product-option-copy small {
    display: block;
    margin-top: 3px;
    color: #78857e;
    font-size: 10px;
}

.orders-overlay.orders-create-overlay .orders-product-options {
    position: absolute;
    z-index: 10;
    top: calc(100% + 7px);
    right: 0;
    left: 0;
    max-height: min(340px, 45dvh);
    overflow: auto;
    border: 1px solid #dfe8e2;
    border-radius: 13px;
    background: #fff;
    box-shadow: 0 16px 38px rgb(15 35 25 / 14%);
}

.orders-overlay.orders-create-overlay .orders-cart {
    min-width: 0;
    overflow: hidden;
    border: 1px solid #e3eae6;
    border-radius: 13px;
    background: #fff;
}

.orders-overlay.orders-create-overlay .orders-cart-line {
    display: grid;
    grid-template-columns: 34px minmax(0, 1fr) auto 32px;
    align-items: center;
    gap: 11px;
    min-width: 0;
}

.orders-overlay.orders-create-overlay .orders-cart-product {
    min-width: 0;
}

.orders-overlay.orders-create-overlay .orders-cart-product strong,
.orders-overlay.orders-create-overlay .orders-cart-product small {
    overflow-wrap: anywhere;
}

.orders-overlay.orders-create-overlay .orders-cart-line-total {
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}

.orders-overlay.orders-create-overlay .orders-total {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    min-width: 0;
    margin-top: 14px;
    padding: 16px 18px;
    border: 1px solid #ccebdd;
    border-radius: 13px;
    background: linear-gradient(120deg, #f0fbf5, #fff);
}

.orders-overlay.orders-create-overlay .orders-total strong {
    color: #07845c;
    font-size: clamp(20px, 2.2vw, 25px);
    font-variant-numeric: tabular-nums;
}

.orders-overlay.orders-create-overlay .orders-create-footer {
    position: relative !important;
    inset: auto !important;
    z-index: 3;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex: 0 0 auto !important;
    flex-wrap: wrap;
    gap: 12px 18px;
    min-width: 0;
    padding: 14px clamp(16px, 2.2vw, 26px) !important;
    border-top: 1px solid #e7ece9;
    background: #fff !important;
    box-shadow: 0 -5px 20px rgb(16 24 40 / 4%);
}

.orders-overlay.orders-create-overlay .orders-create-footer-note {
    display: flex;
    align-items: center;
    gap: 8px;
    flex: 1 1 220px;
    min-width: 0;
    color: #68786f;
    font-size: 11px;
    line-height: 1.5;
}

.orders-overlay.orders-create-overlay .orders-create-footer > div:last-child {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 9px;
    min-width: 0;
}

.orders-overlay.orders-create-overlay .orders-create-footer button {
    min-height: 42px;
    white-space: normal;
}

@media (max-width: 900px) {
    .orders-overlay.orders-create-overlay > .orders-dialog.orders-create-dialog {
        width: min(760px, calc(100vw - 32px)) !important;
    }
    .orders-overlay.orders-create-overlay .orders-form-grid {
        gap: 14px;
    }
}

@media (max-width: 700px) {
    .orders-overlay.orders-create-overlay {
        align-items: flex-end;
        padding: 0;
    }
    .orders-overlay.orders-create-overlay > .orders-dialog.orders-create-dialog {
        width: 100% !important;
        max-width: 100% !important;
        height: 96dvh !important;
        max-height: 96dvh !important;
        border-radius: 18px 18px 0 0 !important;
    }
    .orders-overlay.orders-create-overlay .orders-create-head {
        padding: 15px 16px !important;
        gap: 10px;
    }
    .orders-overlay.orders-create-overlay .orders-create-icon {
        width: 42px;
        height: 42px;
        flex-basis: 42px;
        border-radius: 13px;
    }
    .orders-overlay.orders-create-overlay .orders-create-body {
        gap: 12px !important;
        padding: 12px !important;
    }
    .orders-overlay.orders-create-overlay .orders-create-body > .orders-create-section {
        padding: 14px !important;
        border-radius: 14px;
    }
    .orders-overlay.orders-create-overlay .orders-form-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 13px;
    }
    .orders-overlay.orders-create-overlay .orders-form-wide {
        grid-column: auto !important;
    }
    .orders-overlay.orders-create-overlay .orders-add-line {
        grid-template-columns: minmax(0, 1fr) 100px;
        gap: 10px;
    }
    .orders-overlay.orders-create-overlay .orders-add-line .orders-product-picker {
        grid-column: 1 / -1;
    }
    .orders-overlay.orders-create-overlay .orders-add-line > button {
        grid-column: 1 / -1;
        width: 100%;
    }
    .orders-overlay.orders-create-overlay .customer-search-row {
        grid-template-columns: minmax(0, 1fr);
    }
    .orders-overlay.orders-create-overlay .customer-search-button {
        width: 100%;
    }
    .orders-overlay.orders-create-overlay .orders-cart-line {
        grid-template-columns: 30px minmax(0, 1fr) auto;
        gap: 8px;
        padding: 12px;
    }
    .orders-overlay.orders-create-overlay .orders-cart-line-total {
        grid-column: 2;
    }
    .orders-overlay.orders-create-overlay .orders-cart-line .orders-remove-item {
        grid-column: 3;
        grid-row: 1 / span 2;
    }
    .orders-overlay.orders-create-overlay .orders-create-footer {
        align-items: stretch;
        flex-direction: column;
        padding: 11px 14px calc(11px + env(safe-area-inset-bottom)) !important;
    }
    .orders-overlay.orders-create-overlay .orders-create-footer > div:last-child {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        width: 100%;
    }
    .orders-overlay.orders-create-overlay .orders-create-footer button {
        width: 100%;
    }
}

@media (max-width: 380px) {
    .orders-overlay.orders-create-overlay .orders-add-line {
        grid-template-columns: minmax(0, 1fr);
    }
    .orders-overlay.orders-create-overlay .orders-add-line .orders-product-picker,
    .orders-overlay.orders-create-overlay .orders-add-line > button {
        grid-column: 1;
    }
    .orders-overlay.orders-create-overlay .orders-cart-line {
        grid-template-columns: 28px minmax(0, 1fr);
    }
    .orders-overlay.orders-create-overlay .orders-cart-line-total {
        grid-column: 2;
    }
    .orders-overlay.orders-create-overlay .orders-cart-line .orders-remove-item {
        grid-column: 2;
        grid-row: auto;
        justify-self: end;
    }
}



/* Order-to-courier one-click booking: editable, order-prefilled recipient data. */
.orders-overlay.orders-detail-overlay .orders-shipment-form {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-content: start;
    align-items: start;
    gap: 12px;
    min-width: 0;
}
.orders-overlay.orders-detail-overlay .orders-shipment-form > label {
    display: flex;
    flex-direction: column;
    gap: 7px;
    min-width: 0;
}
.orders-overlay.orders-detail-overlay .orders-shipment-form > label > span {
    display: flex;
    align-items: center;
    gap: 6px;
    color: #34463d;
    font-size: 11px;
    font-weight: 720;
}
.orders-overlay.orders-detail-overlay .orders-shipment-form input,
.orders-overlay.orders-detail-overlay .orders-shipment-form select,
.orders-overlay.orders-detail-overlay .orders-shipment-form textarea {
    width: 100%;
    min-width: 0;
    min-height: 42px;
    padding: 10px 12px;
    border: 1px solid #d9e3dd;
    border-radius: 10px;
    background: #fff;
    color: #20352b;
    font: inherit;
    font-size: 12px;
}
.orders-overlay.orders-detail-overlay .orders-shipment-form textarea {
    min-height: 72px;
    resize: vertical;
}
.orders-overlay.orders-detail-overlay .orders-shipment-form .orders-form-wide,
.orders-overlay.orders-detail-overlay .orders-shipment-form .orders-courier-checklist,
.orders-overlay.orders-detail-overlay .orders-shipment-form > button,
.orders-overlay.orders-detail-overlay .orders-shipment-form > small {
    grid-column: 1 / -1;
}
.orders-overlay.orders-detail-overlay .orders-shipment-form .orders-courier-cod-help {
    display: block;
    margin-top: 5px;
    color: #718078;
    font-size: 10px;
    font-weight: 450;
    line-height: 1.55;
}
.orders-overlay.orders-detail-overlay .orders-shipment-form > button {
    width: 100%;
    min-height: 44px;
}
@media (max-width: 700px) {
    .orders-overlay.orders-detail-overlay .orders-shipment-form {
        grid-template-columns: minmax(0, 1fr);
    }
    .orders-overlay.orders-detail-overlay .orders-shipment-form > * {
        grid-column: 1 !important;
    }
}


/* Global SweetAlert-style order notifications: always above page and modal layers. */
.orders-global-toast-stack {
    position: fixed;
top: max(18px, env(safe-area-inset-top));
    right: max(18px, env(safe-area-inset-right));
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 10px;
    width: min(410px, calc(100vw - 28px));
    pointer-events: none;
}
.orders-global-toast-stack > * {
    width: 100%;
}
.orders-global-toast {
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
.orders-global-toast.is-success { border-left: 4px solid #0f9f6e; }
.orders-global-toast.is-error { border-left: 4px solid #dc3939; }
.orders-global-toast.is-warning { border-left: 4px solid #d69a27; }
.orders-global-toast.is-info { border-left: 4px solid #3976d7; }
.orders-global-toast-icon {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 11px;
    background: #eaf8f1;
    color: #0b9465;
}
.orders-global-toast.is-error .orders-global-toast-icon { background: #fff0f0; color: #d92d20; }
.orders-global-toast.is-warning .orders-global-toast-icon { background: #fff8e7; color: #b7791f; }
.orders-global-toast.is-info .orders-global-toast-icon { background: #eef5ff; color: #2563c7; }
.orders-global-toast-copy { min-width: 0; }
.orders-global-toast-copy strong { display: block; margin: 1px 0 4px; font-size: 12px; font-weight: 800; }
.orders-global-toast-copy p { margin: 0; color: #66756d; font-size: 12px; line-height: 1.5; overflow-wrap: anywhere; }
.orders-global-toast > button {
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
.orders-global-toast > button:hover { background: #f0f4f1; color: #263b30; }
.orders-toast-enter-active, .orders-toast-leave-active { transition: opacity .2s ease, transform .2s ease; }
.orders-toast-enter-from, .orders-toast-leave-to { opacity: 0; transform: translate3d(18px, -8px, 0); }
.orders-toast-leave-active { position: absolute; }

.orders-confirm-overlay {background: rgb(12 22 18 / 46%) !important;
    backdrop-filter: blur(5px);
}
.orders-confirm-overlay .orders-confirm-dialog {
    position: relative;
    z-index: 1;
    box-shadow: 0 28px 90px rgb(8 24 16 / 30%);
}
.orders-detail-footer .orders-next-stage-button {
    min-width: 190px;
    min-height: 44px;
    background: linear-gradient(135deg, #078b65, #11a77b);
    box-shadow: 0 7px 18px rgb(8 145 105 / 18%);
}
.orders-awaiting-courier {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 10px 13px;
    border: 1px solid #f0dfb5;
    border-radius: 11px;
    background: #fffaf0;
    color: #94640d;
    font-size: 12px;
    font-weight: 700;
}
.orders-fulfillment-summary {
    display: grid;
    gap: 0;
    border: 1px solid #e6eee9;
    border-radius: 13px;
    overflow: hidden;
}
.orders-fulfillment-summary-line {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    min-width: 0;
    padding: 13px 15px;
    background: #fff;
}
.orders-fulfillment-summary-line + .orders-fulfillment-summary-line { border-top: 1px solid #edf2ee; }
.orders-fulfillment-summary-line > div { display: grid; gap: 5px; min-width: 0; }
.orders-fulfillment-summary-line strong { color: #26382f; font-size: 12px; line-height: 1.4; }
.orders-fulfillment-summary-line small { color: #7b8981; font-size: 11px; line-height: 1.45; }
.orders-fulfillment-quantity {
    flex: 0 0 auto;
    padding: 6px 9px;
    border-radius: 8px;
    background: #eff8f3;
    color: #087c56;
    font-size: 11px;
    font-weight: 800;
    white-space: nowrap;
}
@media (max-width: 640px) {
    .orders-global-toast-stack {
        top: max(10px, env(safe-area-inset-top));
        right: 10px;
        width: calc(100vw - 20px);
    }
    .orders-detail-footer > div { flex-wrap: wrap; }
    .orders-detail-footer .orders-next-stage-button { flex: 1 1 100%; }
    .orders-fulfillment-summary-line { align-items: flex-start; }
}


/*
 * MADINA SCALE — AUTHORITATIVE ORDER MODAL STACK
 * All top-level overlays are teleported to document.body.
 * Do not add z-index values to these overlay containers elsewhere.
 */
.orders-overlay {
    position: fixed !important;
    z-index: 1000 !important;
    isolation: isolate;
}
.orders-overlay.orders-detail-overlay {
    z-index: 1000 !important;
}
.orders-overlay.orders-create-overlay {
    z-index: 1100 !important;
}
.orders-overlay.orders-confirm-overlay,
.orders-overlay.orders-cancel-overlay,
.orders-overlay.orders-input-overlay {
    z-index: 2000 !important;
}
.orders-global-toast-stack {
    position: fixed !important;
    z-index: 99999999999999999999 !important;
    isolation: isolate;
    pointer-events: none !important;
}
.orders-global-toast-stack .orders-global-toast {
    pointer-events: auto !important;
}

</style>
