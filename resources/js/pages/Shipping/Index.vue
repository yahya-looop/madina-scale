<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

interface Props {
    userName?: string;
    userEmail?: string;
    canUpdate?: boolean;
}
interface Shipment {
    id: number;
    provider: string;
    tracking_code?: string | null;
    provider_shipment_id?: string | null;
    status: string;
    last_error?: string | null;
    recipient_name: string;
    recipient_phone: string;
    recipient_address: string;
    cod_amount: string;
    booked_at?: string | null;
    delivered_at?: string | null;
    order?: {
        id: number;
        location_id: number;
        order_number: string;
        customer_name: string;
        customer_phone: string;
        grand_total: string;
        status: string;
    };
    creator?: { name: string };
}
interface Location {
    id: number;
    name: string;
    code?: string | null;
    access_level: string;
}
interface Event {
    id: number;
    previous_status?: string;
    received_status: string;
    outcome: string;
    payload?: Record<string, unknown>;
    received_at: string;
    provider: string;
}
const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
    canUpdate: false,
});
const shipments = ref<Shipment[]>([]);
const locations = ref<Location[]>([]);
const summary = ref<Record<string, number>>({});
const loading = ref(false);
const error = ref('');
const success = ref('');
const page = ref(1);
const lastPage = ref(1);
const filters = reactive({ q: '', status: '', provider: '', location_id: '' });
const statusModal = ref(false);
const selected = ref<Shipment | null>(null);
const events = ref<Event[]>([]);
const eventModal = ref(false);
const saving = ref(false);
const statusForm = reactive({ status: '', reason: '' });
const statuses = [
    'queued',
    'booking',
    'booked',
    'in_transit',
    'partially_delivered',
    'delivered',
    'delivery_failed',
    'returned',
    'cancelled',
    'failed',
];
const allowedTransitions: Record<string, string[]> = {
    queued: ['booked', 'delivery_failed', 'cancelled'],
    booking: ['booked', 'delivery_failed', 'cancelled'],
    booked: [
        'in_transit',
        'partially_delivered',
        'delivered',
        'delivery_failed',
        'returned',
        'cancelled',
    ],
    in_transit: [
        'partially_delivered',
        'delivered',
        'delivery_failed',
        'returned',
        'cancelled',
    ],
    delivery_failed: [
        'in_transit',
        'partially_delivered',
        'delivered',
        'returned',
        'cancelled',
    ],
    partially_delivered: ['delivered', 'returned'],
    delivered: ['returned'],
    failed: ['booked', 'delivery_failed', 'cancelled'],
    returned: [],
    cancelled: [],
};
const nextStatuses = computed(
    () => allowedTransitions[selected.value?.status ?? ''] ?? [],
);
const canManageShipment = (shipment: Shipment) =>
    props.canUpdate &&
    locations.value.some(
        (location) =>
            location.id === shipment.order?.location_id &&
            location.access_level === 'manage',
    );
const statusLabel = (s: string) =>
    s.replaceAll('_', ' ').replace(/\b\w/g, (c) => c.toUpperCase());
const money = (v?: string | number) =>
    new Intl.NumberFormat('en-BD', {
        style: 'currency',
        currency: 'BDT',
        maximumFractionDigits: 2,
    }).format(Number(v ?? 0));
const csrf = () =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((v) => v.startsWith('XSRF-TOKEN='))
            ?.split('=')
            .slice(1)
            .join('=') ?? '',
    );
async function api<T>(url: string, options: RequestInit = {}): Promise<T> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.body
                ? { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': csrf() }
                : {}),
            ...options.headers,
        },
    });
    const body = await response.json().catch(() => ({}));
    if (!response.ok)
        throw new Error(
            body.message ||
                Object.values(body.errors ?? {})
                    .flat()
                    .join(' ') ||
                `Request failed (${response.status})`,
        );
    return body as T;
}
const query = computed(() => {
    const p = new URLSearchParams({ page: String(page.value), per_page: '25' });
    Object.entries(filters).forEach(([k, v]) => {
        if (v) p.set(k, v);
    });
    return p.toString();
});
async function load() {
    loading.value = true;
    error.value = '';
    try {
        const r = await api<{
            data: { data: Shipment[]; current_page: number; last_page: number };
            summary: Record<string, number>;
            locations: Location[];
        }>(`/api/v1/backend/shipping/overview?${query.value}`);
        shipments.value = r.data.data;
        page.value = r.data.current_page;
        lastPage.value = r.data.last_page;
        summary.value = r.summary;
        locations.value = r.locations;
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to load delivery records.';
    } finally {
        loading.value = false;
    }
}
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(
    () => ({ ...filters }),
    () => {
        page.value = 1;
        if (searchTimer) clearTimeout(searchTimer);
        searchTimer = setTimeout(load, 250);
    },
);
function openStatus(s: Shipment) {
    selected.value = s;
    statusForm.status = s.status;
    statusForm.reason = '';
    statusModal.value = true;
}
async function saveStatus() {
    if (!selected.value) return;
    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        await api(
            `/api/v1/backend/shipping/shipments/${selected.value.id}/status`,
            { method: 'PATCH', body: JSON.stringify(statusForm) },
        );
        statusModal.value = false;
        success.value =
            'Delivery status updated and added to shipment history.';
        await load();
    } catch (e) {
        error.value =
            e instanceof Error
                ? e.message
                : 'Unable to update delivery status.';
    } finally {
        saving.value = false;
    }
}
async function syncTracking(s: Shipment) {
    error.value = ''; success.value = '';
    try {
        const response = await api<{ message: string }>(`/api/v1/backend/shipping/shipments/${s.id}/sync-tracking`, { method: 'POST', body: JSON.stringify({}) });
        success.value = response.message;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to refresh courier tracking.';
    }
}
async function showEvents(s: Shipment) {
    selected.value = s;
    try {
        const r = await api<{ data: Event[] }>(
            `/api/v1/backend/shipping/shipments/${s.id}/events`,
        );
        events.value = r.data;
        eventModal.value = true;
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to load shipment history.';
    }
}
onMounted(load);
</script>

<template>
    <Head title="Shipping & Delivery" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <section class="orders-page shipping-page order-master-page">
            <header class="orders-hero shipping-hero">
                <div class="erp-page-heading">
                    <div class="orders-breadcrumb">
                        <a href="/backend/dashboard">Workspace</a>
                        <Icon name="chevron-right" :size="13" />
                        <strong>Shipping &amp; Delivery</strong>
                    </div>
                    <div class="orders-title">
                        <span class="orders-title-icon"><Icon name="truck" :size="24" /></span>
                        <div>
                            <h1>Shipping &amp; Delivery</h1>
                            <p>Monitor courier shipments, delivery progress, exceptions and proof of status changes.</p>
                        </div>
                    </div>
                </div>
                <div class="shipping-header-actions">
                    <a href="/backend/shipping-delivery/cod-settlements" class="orders-secondary"><Icon name="wallet" :size="16" /> COD Settlements</a>
                    <a href="/backend/shipping-delivery/courier-providers" class="orders-secondary"><Icon name="truck" :size="16" /> Courier Providers</a>
                    <button class="orders-primary" @click="load"><Icon name="refresh-cw" :size="16" /> Refresh</button>
                </div>
            </header>
            <div
                v-if="error"
                class="rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700"
            >
                {{ error }}
            </div>
            <div
                v-if="success"
                class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700"
            >
                {{ success }}
            </div>
            <section class="orders-metrics shipping-metrics" aria-label="Shipment performance overview">
                <article
                    v-for="card in [
                        { label: 'Total shipments', key: 'total', icon: 'package' },
                        { label: 'Pending / booked', key: 'pending', icon: 'clock' },
                        { label: 'In transit', key: 'in_transit', icon: 'truck' },
                        { label: 'Delivered', key: 'delivered', icon: 'check-circle' },
                        { label: 'Delivery exceptions', key: 'exceptions', icon: 'alert-circle' },
                        { label: 'Returned / RTO', key: 'returned', icon: 'refresh-cw' },
                    ]"
                    :key="card.key"
                    class="orders-metric-card shipping-metric-card"
                >
                    <div class="metric-card-top">
                        <span class="metric-label">{{ card.label }}</span>
                        <span class="metric-icon"><Icon :name="card.icon" :size="19" /></span>
                    </div>
                    <strong>{{ summary[card.key] ?? 0 }}</strong>
                    <span class="metric-foot">Across accessible locations</span>
                </article>
            </section>
            <section class="orders-panel shipping-register-panel">
                <div class="orders-panel-head">
                    <div>
                        <h2>Shipment register</h2>
                        <p>Search by order, tracking number or customer; filter by status, courier and location.</p>
                    </div>
                    <span class="orders-count">{{ shipments.length }} records on this page</span>
                </div>
                <div class="orders-toolbar shipping-toolbar">
                    <label class="orders-search shipping-search">
                        <Icon name="search" :size="18" />
                        <input v-model="filters.q" type="search" placeholder="Search order, tracking, customer…" />
                    </label>
                    <label class="orders-filter"><span>Status</span><select v-model="filters.status">
                        <option value="">All statuses</option>
                        <option v-for="s in statuses" :key="s" :value="s">
                            {{ statusLabel(s) }}
                        </option>
                    </select></label>
                    <label class="orders-filter"><span>Courier</span><select v-model="filters.provider">
                        <option value="">All couriers</option>
                        <option
                            v-for="p in [
                                'steadfast',
                                'redx',
                                'pathao',
                                'carrybee',
                                'custom',
                                'manual',
                            ]"
                            :key="p"
                            :value="p"
                        >
                            {{ p.toUpperCase() }}
                        </option>
                    </select></label>
                    <label class="orders-filter"><span>Location</span><select v-model="filters.location_id">
                        <option value="">All accessible locations</option>
                        <option
                            v-for="l in locations"
                            :key="l.id"
                            :value="String(l.id)"
                        >
                            {{ l.name }}
                        </option>
                    </select></label>
                </div>
                <div class="orders-table-wrap">
                    <table class="orders-table shipping-table">
                        <thead>
                            <tr>
                                <th>Order / Customer</th>
                                <th>Courier / Tracking</th>
                                <th>Recipient</th>
                                <th>COD</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="s in shipments"
                                :key="s.id"
                                class="shipping-table-row"
                            >
                                <td>
                                    <p class="font-semibold text-slate-900">
                                        {{ s.order?.order_number ?? '—' }}
                                    </p>
                                    <p class="text-xs text-slate-500">
                                        {{
                                            s.order?.customer_name ?? 'Customer'
                                        }}
                                    </p>
                                </td>
                                <td>
                                    <p class="font-medium text-slate-800">
                                        {{ s.provider.toUpperCase() }}
                                    </p>
                                    <p class="text-xs text-slate-500">
                                        {{
                                            s.tracking_code ||
                                            s.provider_shipment_id ||
                                            'Tracking pending'
                                        }}
                                    </p>
                                    <p v-if="s.last_error" class="mt-1 max-w-[240px] text-xs text-rose-600">{{ s.last_error }}</p>
                                </td>
                                <td>
                                    <p>{{ s.recipient_name }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ s.recipient_phone }}
                                    </p>
                                </td>
                                <td>
                                    {{ money(s.cod_amount) }}
                                </td>
                                <td>
                                    <span
                                        class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700"
                                        >{{ statusLabel(s.status) }}</span
                                    >
                                </td>
                                <td>
                                    <div class="orders-row-actions">
                                        <button
                                            title="Shipment history" aria-label="Shipment history"
                                            @click="showEvents(s)"
                                        >
                                            <Icon name="history" :size="16" />
                                        </button
                                        ><button
                                            v-if="canManageShipment(s) && s.provider === 'steadfast' && ['booked','in_transit','delivery_failed','partially_delivered'].includes(s.status)"
                                            title="Refresh tracking" aria-label="Refresh tracking"
                                            @click="syncTracking(s)"
                                        >
                                            <Icon name="refresh-cw" :size="16" />
                                        </button>
                                        <button
                                            v-if="canManageShipment(s)"
                                            class="shipping-action-primary" title="Update delivery status" aria-label="Update delivery status"
                                            @click="openStatus(s)"
                                        >
                                            <Icon name="pencil" :size="16" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!loading && !shipments.length">
                                <td
                                    colspan="6"
                                    class="orders-empty"
                                >
                                    No shipments match the selected filters.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="orders-table-footer">
                    <span class="text-slate-500"
                        >Page {{ page }} of {{ lastPage }}</span
                    >
                    <div class="flex gap-2">
                        <button
                            :disabled="page <= 1"
                            class="orders-secondary shipping-pagination-button"
                            @click="
                                page--;
                                load();
                            "
                        >
                            Previous</button
                        ><button
                            :disabled="page >= lastPage"
                            class="orders-secondary shipping-pagination-button"
                            @click="
                                page++;
                                load();
                            "
                        >
                            Next
                        </button>
                    </div>
                </div>
            </section>
            <p class="text-xs leading-5 text-slate-500">
                Manual updates are limited to locations where your access level
                is Manage. Courier COD amounts are operational collection
                amounts, not recognized revenue. Reconcile courier remittances
                against bank/cash receipts before posting finance entries.
            </p>
        </section>
        <div
            v-if="statusModal && selected"
            class="orders-overlay fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/50 p-4"
        >
            <div class="orders-dialog shipping-dialog">
                <h2 class="shipping-dialog-title">Update delivery status</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ selected.order?.order_number }} ·
                    {{ selected.provider.toUpperCase() }}
                </p>
                <form class="mt-5 space-y-4" @submit.prevent="saveStatus">
                    <label class="block text-sm font-medium"
                        >New status<select
                            v-model="statusForm.status"
                            required
                            class="mt-1.5 w-full rounded-xl border-slate-300"
                        >
                            <option
                                v-for="s in nextStatuses"
                                :key="s"
                                :value="s"
                            >
                                {{ statusLabel(s) }}
                            </option></select
                        ><span
                            v-if="!nextStatuses.length"
                            class="mt-1 block text-xs text-slate-500"
                            >This shipment is in a terminal state; no manual
                            transition is available.</span
                        ></label
                    ><label class="block text-sm font-medium"
                        >Reason / operational note<textarea
                            v-model="statusForm.reason"
                            required
                            minlength="5"
                            maxlength="1000"
                            rows="3"
                            class="mt-1.5 w-full rounded-xl border-slate-300"
                            placeholder="Record why this status is being changed…"
                        />
                    </label>
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            class="orders-secondary"
                            @click="statusModal = false"
                        >
                            Cancel</button
                        ><button
                            :disabled="saving"
                            class="orders-primary"
                        >
                            {{ saving ? 'Saving…' : 'Save status' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <div
            v-if="eventModal && selected"
            class="orders-overlay fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/50 p-4"
        >
            <div
                class="orders-dialog shipping-dialog shipping-history-dialog"
            >
                <div class="flex justify-between">
                    <div>
                        <h2 class="shipping-dialog-title">Shipment history</h2>
                        <p class="text-sm text-slate-500">
                            {{ selected.order?.order_number }} ·
                            {{ selected.tracking_code || selected.provider }}
                        </p>
                    </div>
                    <button class="text-slate-500" @click="eventModal = false">
                        ✕
                    </button>
                </div>
                <div
                    v-if="!events.length"
                    class="py-10 text-center text-slate-500"
                >
                    No status events recorded.
                </div>
                <ol v-else class="mt-5 space-y-4">
                    <li
                        v-for="ev in events"
                        :key="ev.id"
                        class="border-l-2 border-blue-200 pl-4"
                    >
                        <p class="font-semibold">
                            {{ statusLabel(ev.previous_status || 'created') }} →
                            {{ statusLabel(ev.received_status) }}
                        </p>
                        <p class="text-xs text-slate-500">
                            {{ new Date(ev.received_at).toLocaleString() }} ·
                            {{ ev.provider }} · {{ ev.outcome }}
                        </p>
                        <p
                            v-if="ev.payload?.reason"
                            class="mt-1 text-sm text-slate-700"
                        >
                            {{ ev.payload.reason }}
                        </p>
                    </li>
                </ol>
            </div>
        </div>
    </ErpLayout>
</template>

<style scoped>
.shipping-page { display:flex; flex-direction:column; gap:18px; min-width:0; }
.shipping-hero { align-items:flex-end; justify-content:space-between; gap:20px; margin:0 0 0 !important; }
.shipping-header-actions { display:flex; align-items:center; justify-content:flex-end; flex-wrap:wrap; gap:8px; }
.shipping-header-actions :deep(.orders-primary),
.shipping-header-actions :deep(.orders-secondary) { min-height:42px; padding:0 15px; border-radius:10px; font-size:12px; font-weight:650; }
.shipping-page .orders-primary,
.shipping-page .orders-secondary { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:42px; padding:0 15px; border:1px solid var(--ms-border); border-radius:10px; font-size:12px; font-weight:650; text-decoration:none; white-space:nowrap; }
.shipping-page .orders-primary { border-color:var(--ms-primary); background:var(--ms-primary); color:#fff; }
.shipping-page .orders-secondary { background:var(--ms-surface); color:var(--ms-text-primary); }
.shipping-metrics { grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; }
.shipping-metric-card { min-height:112px; padding:13px 15px; }
.shipping-metric-card .metric-card-top { display:flex; align-items:center; justify-content:space-between; gap:8px; }
.shipping-metric-card .metric-label { color:var(--ms-text-secondary); font-size:11px; font-weight:600; }
.shipping-metric-card .metric-icon { display:grid; place-items:center; width:34px; height:34px; border:1px solid color-mix(in srgb,var(--ms-primary) 14%,var(--ms-border)); border-radius:10px; background:var(--ms-primary-soft); color:var(--ms-primary); }
.shipping-metric-card > strong { display:block; margin-top:10px; color:var(--ms-text-primary); font-size:22px; line-height:1.2; font-weight:750; font-variant-numeric:tabular-nums; }
.shipping-metric-card .metric-foot { display:block; margin-top:5px; color:var(--ms-text-muted); font-size:10px; }
.shipping-register-panel { overflow:hidden; }
.shipping-register-panel .orders-panel-head { padding:19px 20px; }
.shipping-toolbar { display:grid; grid-template-columns:minmax(220px,1.7fr) repeat(3,minmax(135px,1fr)); align-items:center; gap:10px; padding:14px 20px; border-bottom:1px solid var(--ms-border); }
.shipping-search { display:flex; align-items:center; gap:9px; min-width:0; min-height:42px; padding:0 12px; border:1px solid var(--ms-border); border-radius:10px; background:var(--ms-surface); color:var(--ms-text-muted); }
.shipping-search input { width:100%; min-width:0; min-height:40px; border:0 !important; outline:0; background:transparent !important; box-shadow:none !important; color:var(--ms-text-primary); font-size:12px; }
.shipping-toolbar .orders-filter { display:flex; align-items:center; gap:7px; min-width:0; color:var(--ms-text-secondary); font-size:11px; }
.shipping-toolbar .orders-filter span { white-space:nowrap; }
.shipping-toolbar .orders-filter select { width:100%; min-width:0; min-height:42px; padding:0 10px; border:1px solid var(--ms-border); border-radius:10px; background:var(--ms-surface); color:var(--ms-text-primary); font-size:12px; }
.shipping-table { min-width:980px; }
.shipping-table th { padding:12px 15px; text-align:left; }
.shipping-table td { padding:13px 15px; color:var(--ms-text-primary); font-size:12px; vertical-align:middle; }
.shipping-table td p { margin:0; }
.shipping-table td p + p { margin-top:4px; }
.shipping-table td small { display:block; margin-top:4px; color:var(--ms-text-muted); font-size:10px; }
.shipping-table tbody tr { border-top:1px solid var(--ms-border); }
.shipping-table .orders-row-actions { display:flex; justify-content:flex-end; gap:5px; }
.shipping-table .orders-row-actions button { display:grid; place-items:center; width:32px; height:32px; padding:0; border:1px solid var(--ms-border); border-radius:8px; background:var(--ms-surface); color:var(--ms-text-secondary); }
.shipping-table .orders-row-actions button:hover { border-color:var(--ms-primary); background:var(--ms-primary-soft); color:var(--ms-primary); }
.shipping-table .orders-row-actions button.shipping-action-primary { border-color:var(--ms-primary); background:var(--ms-primary); color:#fff; }
.shipping-table .orders-empty { height:125px; text-align:center; color:var(--ms-text-secondary); }
.shipping-table-footer { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:12px 20px; border-top:1px solid var(--ms-border); font-size:12px; }
.shipping-page .orders-table-footer { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:12px 20px; border-top:1px solid var(--ms-border); font-size:12px; }
.shipping-pagination-button { min-height:34px !important; padding:0 12px !important; }
.shipping-dialog { width:min(100%,540px); max-height:calc(100dvh - 36px); overflow:auto; padding:22px; background:var(--ms-surface); color:var(--ms-text-primary); }
.shipping-dialog-title { margin:0; color:var(--ms-text-primary); font-size:18px; font-weight:700; }
.shipping-dialog label { color:var(--ms-text-secondary); }
.shipping-history-dialog { width:min(100%,720px); }
.shipping-page .orders-overlay { backdrop-filter:blur(4px); }
@media(max-width:1100px) { .shipping-metrics { grid-template-columns:repeat(3,minmax(0,1fr)); } .shipping-toolbar { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media(max-width:760px) { .shipping-hero { align-items:flex-start; flex-direction:column; } .shipping-header-actions { justify-content:flex-start; } .shipping-metrics { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media(max-width:560px) { .shipping-page { gap:14px; } .shipping-header-actions { width:100%; } .shipping-header-actions > * { flex:1 1 auto; } .shipping-metrics,.shipping-toolbar { grid-template-columns:1fr; } .shipping-register-panel .orders-panel-head { align-items:flex-start; flex-direction:column; } .shipping-dialog { padding:16px; } }
</style>