<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import Swal from 'sweetalert2';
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

const shippingToast = Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 4200, timerProgressBar: true, customClass: { popup: 'ms-swal-toast' } });
watch(error, (message) => { if (message) shippingToast.fire({ icon: 'error', title: 'Something went wrong', text: message }); });
watch(success, (message) => { if (message) shippingToast.fire({ icon: 'success', title: 'Completed', text: message }); });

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
                <div>
                    <div class="orders-breadcrumb">
                        <a href="/backend/dashboard">Workspace</a>
                        <Icon name="chevron-right" :size="13" />
                        <strong>Shipping &amp; Delivery</strong>
                    </div>
                    <div class="orders-title">
                        <span class="orders-title-icon shipping-title-icon">
                            <Icon name="truck" :size="24" />
                        </span>
                        <div>
                            <h1>Shipping &amp; Delivery</h1>
                            <p>Monitor courier shipments, delivery progress, exceptions and proof of status changes.</p>
                        </div>
                    </div>
                </div>
                <div class="shipping-header-actions">
                    <a href="/backend/shipping-delivery/cod-settlements" class="orders-secondary">
                        <Icon name="wallet" :size="16" /> COD Settlements
                    </a>
                    <a href="/backend/shipping-delivery/courier-providers" class="orders-secondary">
                        <Icon name="truck" :size="16" /> Courier Providers
                    </a>
                    <button class="orders-primary" type="button" @click="load">
                        <Icon name="refresh-cw" :size="16" /> Refresh
                    </button>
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
            <div class="orders-metrics shipping-metrics">
                <div
                    v-for="card in [
                        { label: 'Total shipments', key: 'total', icon: 'package' },
                        { label: 'Pending / booked', key: 'pending', icon: 'clock' },
                        { label: 'In transit', key: 'in_transit', icon: 'truck' },
                        { label: 'Delivered', key: 'delivered', icon: 'check-circle' },
                        { label: 'Delivery exceptions', key: 'exceptions', icon: 'alert-circle' },
                        { label: 'Returned / RTO', key: 'returned', icon: 'refresh' },
                    ]"
                    :key="card.key"
                    class="shipping-metric-card"
                >
                    <div class="shipping-metric-top">
                        <span>{{ card.label }}</span>
                        <span class="shipping-metric-icon"><Icon :name="card.icon" :size="19" /></span>
                    </div>
                    <strong>{{ summary[card.key] ?? 0 }}</strong>
                    <span class="metric-foot">Across your accessible locations</span>
                </div>
            </div>

            <section
                class="orders-panel shipping-register-panel"
            >
                <div
                    class="orders-panel-head"
                >
                    <div>
                        <h2 class="font-semibold text-slate-900">
                            Shipment register
                        </h2>
                        <p class="text-xs text-slate-500">
                            {{ shipments.length }} records on this page
                        </p>
                    </div>
                    <span v-if="loading" class="text-xs text-slate-500"
                        >Loading…</span
                    >
                </div>
                            <section
                class="orders-toolbar shipping-toolbar"
            >
                <div class="shipping-filter-grid">
                    <input
                        v-model="filters.q"
                        class="shipping-filter-control"
                        placeholder="Search order, tracking, customer…"
                    />
                    <select
                        v-model="filters.status"
                        class="shipping-filter-control"
                    >
                        <option value="">All statuses</option>
                        <option v-for="s in statuses" :key="s" :value="s">
                            {{ statusLabel(s) }}
                        </option>
                    </select>
                    <select
                        v-model="filters.provider"
                        class="shipping-filter-control"
                    >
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
                    </select>
                    <select
                        v-model="filters.location_id"
                        class="shipping-filter-control"
                    >
                        <option value="">All accessible locations</option>
                        <option
                            v-for="l in locations"
                            :key="l.id"
                            :value="String(l.id)"
                        >
                            {{ l.name }}
                        </option>
                    </select>
                </div>
            </section>
                <div class="orders-table-wrap shipping-table-wrap">
                    <table class="orders-table shipping-table min-w-[1050px] text-left text-sm">
                        <thead
                            class="bg-slate-50 text-xs tracking-wide text-slate-500 uppercase"
                        >
                            <tr>
                                <th class="px-5 py-3">Order / Customer</th>
                                <th class="px-4 py-3">Courier / Tracking</th>
                                <th class="px-4 py-3">Recipient</th>
                                <th class="px-4 py-3">COD</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="s in shipments"
                                :key="s.id"
                                class="hover:bg-slate-50/70"
                            >
                                <td class="px-5 py-4">
                                    <p class="font-semibold text-slate-900">
                                        {{ s.order?.order_number ?? '—' }}
                                    </p>
                                    <p class="text-xs text-slate-500">
                                        {{
                                            s.order?.customer_name ?? 'Customer'
                                        }}
                                    </p>
                                </td>
                                <td class="px-4 py-4">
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
                                <td class="px-4 py-4">
                                    <p>{{ s.recipient_name }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ s.recipient_phone }}
                                    </p>
                                </td>
                                <td class="px-4 py-4 font-medium">
                                    {{ money(s.cod_amount) }}
                                </td>
                                <td class="px-4 py-4">
                                    <span
                                        class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700"
                                        >{{ statusLabel(s.status) }}</span
                                    >
                                </td>
                                <td class="px-4 py-4 text-right">
                                    <div class="ms-modal-footer flex justify-end gap-2">
                                        <button
                                            class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold hover:bg-slate-50"
                                            @click="showEvents(s)"
                                        >
                                            History</button
                                        ><button
                                            v-if="canManageShipment(s) && s.provider === 'steadfast' && ['booked','in_transit','delivery_failed','partially_delivered'].includes(s.status)"
                                            class="rounded-lg border border-indigo-300 px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-50"
                                            @click="syncTracking(s)"
                                        >Refresh tracking</button><button
                                            v-if="canManageShipment(s)"
                                            class="rounded-lg bg-blue-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-800"
                                            @click="openStatus(s)"
                                        >Update</button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!loading && !shipments.length">
                                <td
                                    colspan="6"
                                    class="px-5 py-14 text-center text-slate-500"
                                >
                                    No shipments match the selected filters.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div
                    class="flex items-center justify-between border-t border-slate-100 px-5 py-3 text-sm"
                >
                    <span class="text-slate-500"
                        >Page {{ page }} of {{ lastPage }}</span
                    >
                    <div class="flex gap-2">
                        <button
                            :disabled="page <= 1"
                            class="rounded-lg border px-3 py-1.5 disabled:opacity-40"
                            @click="
                                page--;
                                load();
                            "
                        >
                            Previous</button
                        ><button
                            :disabled="page >= lastPage"
                            class="rounded-lg border px-3 py-1.5 disabled:opacity-40"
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
            class="ms-modal-overlay"
        >
            <div class="ms-modal ms-modal--form">
                <div class="ms-modal-header"><div><span class="ms-modal-eyebrow">SHIPMENT WORKFLOW</span><h2 class="text-lg font-bold">Update delivery status</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ selected.order?.order_number }} ·
                    {{ selected.provider.toUpperCase() }}
                </p></div><button type="button" class="ms-modal-close" aria-label="Close dialog" @click="statusModal = false"><Icon name="x" :size="18" /></button></div>
                <form class="ms-modal-body mt-5 space-y-4" @submit.prevent="saveStatus">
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
                    <div class="ms-modal-footer flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-xl border px-4 py-2"
                            @click="statusModal = false"
                        >
                            Cancel</button
                        ><button
                            :disabled="saving"
                            class="rounded-xl bg-blue-700 px-4 py-2 font-semibold text-white disabled:opacity-50"
                        >
                            {{ saving ? 'Saving…' : 'Save status' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <div
            v-if="eventModal && selected"
            class="ms-modal-overlay"
        >
            <div
                class="ms-modal ms-modal--detail"
            >
                <div class="ms-modal-header">
                    <div>
                        <span class="ms-modal-eyebrow">AUDIT TRAIL</span><h2 class="text-lg font-bold">Shipment history</h2>
                        <p class="text-sm text-slate-500">
                            {{ selected.order?.order_number }} ·
                            {{ selected.tracking_code || selected.provider }}
                        </p>
                    </div>
                    <button type="button" class="ms-modal-close" aria-label="Close dialog" @click="eventModal = false"><Icon name="x" :size="18" /></button>
                </div>
                <div class="ms-modal-body">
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
        </div>
    </ErpLayout>
</template>

<style scoped>

/* Shared Orders Management visual primitives, intentionally mirrored here. */
.orders-page {
    max-width: 1600px; margin: 0 auto; padding: clamp(18px, 2.2vw, 32px);
    color: var(--foreground, #172033); display: grid; gap: 20px;
}
.orders-hero {
    display:flex; align-items:flex-end; justify-content:space-between;
    gap:20px; flex-wrap:wrap;
}
.orders-breadcrumb {
    display:flex; align-items:center; gap:8px; margin-bottom:14px;
    color:var(--muted-foreground,#788397); font-size:12px;
}
.orders-breadcrumb a { color:inherit; text-decoration:none; }
.orders-title { display:flex; align-items:center; gap:14px; }
.orders-title-icon {
    width:50px; height:50px; flex:0 0 50px; display:grid; place-items:center;
    border:1px solid #d1fae5; border-radius:16px;
    background:linear-gradient(145deg,#f0fdf7,#e7f8ef); color:#059669;
}
.orders-title h1 {
    margin:0; color:var(--foreground,#172033);
    font-size:clamp(24px,2.2vw,32px); line-height:1.2;
    font-weight:750; letter-spacing:-.04em;
}
.orders-title p {
    margin:5px 0 0; color:var(--muted-foreground,#788397);
    font-size:13px; line-height:1.5;
}
.orders-primary,.orders-secondary {
    display:inline-flex; align-items:center; justify-content:center; gap:8px;
    min-height:42px; padding:0 15px; border:1px solid transparent;
    border-radius:11px; font-size:13px; font-weight:650; cursor:pointer;
    transition:.15s ease; white-space:nowrap;
}
.orders-primary {
    border-color:#059669; background:#059669; color:#fff;
    box-shadow:0 5px 14px #05966920;
}
.orders-primary:hover:not(:disabled) { border-color:#047857; background:#047857; transform:translateY(-1px); }
.orders-secondary {
    border-color:var(--border,#dfe5ef); background:var(--card,#fff);
    color:var(--foreground,#172033); text-decoration:none;
}
.orders-secondary:hover:not(:disabled) { background:var(--muted,#f8fafc); }
.orders-primary:disabled,.orders-secondary:disabled { opacity:.5; cursor:not-allowed; }
.orders-panel {
    overflow:hidden; border:1px solid var(--border,#e2e8f0);
    border-radius:18px; background:var(--card,#fff);
    box-shadow:0 8px 24px #10204006;
}
.orders-panel-head {
    display:flex; align-items:center; justify-content:space-between;
    gap:12px; padding:20px 22px; border-bottom:1px solid var(--border,#e8edf4);
}
.orders-panel-head h2 { margin:0; font-size:17px; font-weight:700; color:var(--foreground,#172033); }
.orders-panel-head p { margin:5px 0 0; color:var(--muted-foreground,#788397); font-size:13px; }
.orders-table-wrap { max-width:100%; overflow:auto; }
.orders-table { width:100%; border-collapse:collapse; white-space:nowrap; }
.orders-table th {
    padding:12px 16px; background:var(--muted,#f8fafc);
    color:var(--muted-foreground,#788397); text-align:left;
    font-size:10px; text-transform:uppercase; letter-spacing:.08em; font-weight:700;
}
.orders-table td { padding:14px 16px; border-top:1px solid var(--border,#edf0f5); font-size:12px; }
.orders-table tbody tr:hover { background:color-mix(in srgb,var(--muted,#f8fafc) 65%,transparent); }
@media(max-width:760px) {
    .orders-page { padding:16px; gap:16px; }
    .orders-hero { align-items:flex-start; flex-direction:column; }
    .orders-panel-head { align-items:flex-start; flex-direction:column; padding:16px; }
}

.shipping-page { gap: 20px; }
.shipping-hero { align-items: flex-end; }
.shipping-title-icon {
    width: 50px; height: 50px; flex: 0 0 50px;
    border: 1px solid #d1fae5; border-radius: 16px;
    background: linear-gradient(145deg,#f0fdf7,#e6f7ef);
    color: #059669;
}
.shipping-header-actions { display:flex; align-items:center; justify-content:flex-end; flex-wrap:wrap; gap:8px; }
.shipping-header-actions .orders-primary,
.shipping-header-actions .orders-secondary { text-decoration:none; }
.shipping-metrics { grid-template-columns: repeat(3,minmax(0,1fr)); }
.shipping-metric-card {
    display:grid; gap:8px; min-width:0; padding:18px 20px;
    border:1px solid var(--border,#e2e8f0); border-radius:16px;
    background:var(--card,#fff); box-shadow:0 2px 8px #10204005;
}
.shipping-metric-top { display:flex; align-items:center; justify-content:space-between; gap:10px; color:var(--muted-foreground,#788397); font-size:12px; }
.shipping-metric-icon { display:grid; place-items:center; width:40px; height:40px; border:1px solid #d1fae5; border-radius:13px; background:#effcf6; color:#059669; }
.shipping-metric-card > strong { margin:0; color:var(--foreground,#172033); font-size:27px; font-weight:750; letter-spacing:-.04em; }
.shipping-metric-card .metric-foot { color:var(--muted-foreground,#788397); font-size:11px; }
.shipping-toolbar { display:block; }
.shipping-filter-grid { display:grid; grid-template-columns:minmax(220px,1.6fr) repeat(3,minmax(145px,1fr)); gap:12px; width:100%; }
.shipping-filter-control {
    width:100%; min-width:0; height:42px; padding:0 12px;
    border:1px solid var(--border,#dfe5ef); border-radius:11px;
    background:var(--background,#fff); color:var(--foreground,#172033);
    font-size:13px; outline:none;
}
.shipping-filter-control:focus { border-color:#059669; box-shadow:0 0 0 3px #05966918; }
.shipping-table-wrap { overflow:auto; }
.shipping-table { width:100%; border-collapse:collapse; white-space:nowrap; }
.shipping-table th {
    padding:12px 16px; background:var(--muted,#f8fafc);
    color:var(--muted-foreground,#788397); text-align:left;
    font-size:10px; text-transform:uppercase; letter-spacing:.08em; font-weight:700;
}
.shipping-table td { padding:14px 16px; border-top:1px solid var(--border,#edf0f5); font-size:12px; vertical-align:middle; }
.shipping-table tbody tr:hover { background:color-mix(in srgb,var(--muted,#f8fafc) 65%,transparent); }
.shipping-table button:not(.orders-number) {
    display:inline-flex; align-items:center; justify-content:center;
    min-height:30px; padding:0 10px; border:1px solid var(--border,#dfe5ef);
    border-radius:8px; background:var(--card,#fff); color:var(--foreground,#344054);
    font-size:11px; font-weight:650; cursor:pointer;
}
@media(max-width:1050px) {
 .shipping-metrics { grid-template-columns:repeat(2,minmax(0,1fr)); }
 .shipping-filter-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
}
@media(max-width:760px) {
 .shipping-hero { align-items:flex-start; flex-direction:column; }
 .shipping-header-actions { justify-content:flex-start; width:100%; }
 .shipping-filter-grid { grid-template-columns:1fr; }
}

/* Shared MADINA Scale modal + SweetAlert2 notification system */
:global(.ms-modal-overlay) { position:fixed; inset:0; z-index:1000; display:flex; align-items:center; justify-content:center; overflow-y:auto; padding:clamp(12px,2.4vw,34px); background:rgb(9 18 32 / 62%); backdrop-filter:blur(10px) saturate(125%); }
:global(.ms-modal) { display:flex; flex-direction:column; width:min(760px,calc(100vw - 24px)); max-height:92dvh; overflow:hidden; border:1px solid #e2e8f0; border-radius:22px; background:#fff; color:#182230; box-shadow:0 36px 100px rgba(2,8,23,.28); }
:global(.ms-modal--detail) { width:min(920px,calc(100vw - 24px)); max-height:94dvh; }
:global(.ms-modal-header) { display:flex; align-items:center; justify-content:space-between; gap:16px; flex:none; padding:22px 26px; border-bottom:1px solid #e8edf3; background:linear-gradient(120deg,#f1fbf6 0%,#fff 58%); }
:global(.ms-modal-eyebrow) { display:block; margin-bottom:5px; color:#078765; font-size:9px; font-weight:800; letter-spacing:.14em; }
:global(.ms-modal-header h2) { margin:0; color:#182230; font-size:21px; font-weight:780; letter-spacing:-.035em; }
:global(.ms-modal-header p) { margin:5px 0 0; color:#667487; font-size:12px; }
:global(.ms-modal-close) { display:grid; width:40px; height:40px; flex:0 0 40px; place-items:center; border:1px solid #e2e8f0; border-radius:12px; background:#fff; color:#667487; transition:.18s ease; }
:global(.ms-modal-close:hover) { border-color:#a7e5ca; background:#effaf4; color:#078765; }
:global(.ms-modal-body) { min-height:0; overflow-y:auto; overflow-x:hidden; overscroll-behavior:contain; padding:24px 26px; scrollbar-gutter:stable; }
:global(.ms-modal-footer) { position:sticky; bottom:0; flex:none; padding:14px 24px; border-top:1px solid #e8edf3; background:rgba(255,255,255,.96); backdrop-filter:blur(12px); }
:global(.ms-modal input:not([type=checkbox]),.ms-modal select,.ms-modal textarea) { border:1px solid #dfe5ef; border-radius:10px; }
:global(.ms-modal input:focus,.ms-modal select:focus,.ms-modal textarea:focus) { outline:none; border-color:#078765; box-shadow:0 0 0 3px rgba(7,135,101,.12); }
:global(.ms-swal-toast) { border:1px solid #dce9e2!important; border-radius:15px!important; box-shadow:0 16px 44px rgba(15,35,25,.18)!important; font-family:inherit!important; }
:global(.swal2-container) { z-index:3000!important; }
@media(max-width:640px) { :global(.ms-modal-overlay){padding:10px;align-items:center} :global(.ms-modal), :global(.ms-modal--detail){width:100%;max-height:94dvh;border-radius:18px} :global(.ms-modal-header){padding:18px} :global(.ms-modal-body){padding:18px} :global(.ms-modal-footer){padding:12px 18px calc(12px + env(safe-area-inset-bottom))} }


/* Premium theme-aware modal refinement — visual layer only */
:global(.ms-modal-overlay) {
    background: color-mix(in srgb, var(--ms-overlay, #0b1728) 68%, transparent);
    backdrop-filter: blur(12px) saturate(135%);
    -webkit-backdrop-filter: blur(12px) saturate(135%);
}
:global(.ms-modal) {
    background: var(--ms-surface, #fff);
    color: var(--ms-text, #182230);
    border: 1px solid var(--ms-border, #e2e8f0);
    border-radius: 24px;
    box-shadow: 0 32px 90px rgba(2, 8, 23, .24), 0 8px 24px rgba(2, 8, 23, .10);
}
:global(.ms-modal-header) {
    background: linear-gradient(135deg,
        color-mix(in srgb, var(--ms-primary, #078765) 7%, var(--ms-surface, #fff)),
        var(--ms-surface, #fff) 68%);
    border-bottom: 1px solid var(--ms-border, #e8edf3);
}
:global(.ms-modal-eyebrow) {
    color: var(--ms-primary, #078765);
    letter-spacing: .16em;
}
:global(.ms-modal-header h2) { color: var(--ms-text, #182230); }
:global(.ms-modal-header p) { color: var(--ms-text-secondary, #667487); }
:global(.ms-modal-close) {
    border: 1px solid var(--ms-border, #e2e8f0);
    background: var(--ms-surface, #fff);
    color: var(--ms-text-secondary, #667487);
    transition: transform .18s ease, background .18s ease, border-color .18s ease, color .18s ease;
}
:global(.ms-modal-close:hover) {
    transform: translateY(-1px);
    border-color: color-mix(in srgb, var(--ms-primary, #078765) 35%, var(--ms-border, #e2e8f0));
    background: color-mix(in srgb, var(--ms-primary, #078765) 9%, var(--ms-surface, #fff));
    color: var(--ms-primary, #078765);
}
:global(.ms-modal-body) {
    color: var(--ms-text, #182230);
    background: var(--ms-surface, #fff);
}
:global(.ms-modal-footer) {
    border-top: 1px solid var(--ms-border, #e8edf3);
    background: color-mix(in srgb, var(--ms-surface, #fff) 94%, transparent);
}
:global(.ms-modal input:not([type=checkbox]):not([type=radio]),
.ms-modal select,
.ms-modal textarea) {
    min-height: 42px;
    border: 1px solid var(--ms-input-border, #dfe5ef) !important;
    border-radius: 11px !important;
    background: var(--ms-input-bg, var(--ms-surface, #fff)) !important;
    color: var(--ms-text, #182230) !important;
    box-shadow: inset 0 1px 1px rgba(15, 23, 42, .025);
    transition: border-color .16s ease, box-shadow .16s ease, background .16s ease;
}
:global(.ms-modal textarea) { min-height: 96px; }
:global(.ms-modal input::placeholder,.ms-modal textarea::placeholder) {
    color: var(--ms-text-tertiary, #98a3b3);
}
:global(.ms-modal input:focus,.ms-modal select:focus,.ms-modal textarea:focus) {
    outline: none !important;
    border-color: var(--ms-primary, #078765) !important;
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--ms-primary, #078765) 14%, transparent) !important;
}
:global(.ms-modal .orders-primary),
:global(.ms-modal-footer .bg-indigo-600) {
    border-radius: 11px;
    font-weight: 700;
    box-shadow: 0 5px 14px color-mix(in srgb, var(--ms-primary, #078765) 18%, transparent);
    transition: transform .16s ease, box-shadow .16s ease, filter .16s ease;
}
:global(.ms-modal .orders-primary:hover),
:global(.ms-modal-footer .bg-indigo-600:hover) {
    transform: translateY(-1px);
    filter: brightness(.97);
}
:global(.ms-modal .orders-secondary) {
    border-radius: 11px;
    border-color: var(--ms-border, #e2e8f0);
    background: var(--ms-surface, #fff);
    color: var(--ms-text-secondary, #667487);
}
:global(.ms-modal .orders-secondary:hover) {
    border-color: color-mix(in srgb, var(--ms-primary, #078765) 28%, var(--ms-border, #e2e8f0));
    background: color-mix(in srgb, var(--ms-primary, #078765) 7%, var(--ms-surface, #fff));
    color: var(--ms-primary, #078765);
}
:global(.ms-swal-dialog), :global(.ms-swal-toast) {
    color: var(--ms-text, #182230) !important;
    background: var(--ms-surface, #fff) !important;
    border: 1px solid var(--ms-border, #e2e8f0) !important;
    font-family: inherit !important;
}
:global(.ms-swal-dialog) {
    border-radius: 22px !important;
    box-shadow: 0 30px 90px rgba(2,8,23,.22) !important;
    padding: 1.5rem !important;
}
:global(.ms-swal-toast) {
    border-radius: 16px !important;
    box-shadow: 0 16px 44px rgba(15,35,25,.16) !important;
}
:global(.swal2-title), :global(.swal2-html-container) {
    color: var(--ms-text, #182230) !important;
}
:global(.swal2-input), :global(.swal2-textarea) {
    border: 1px solid var(--ms-input-border, #dfe5ef) !important;
    border-radius: 11px !important;
    background: var(--ms-input-bg, var(--ms-surface, #fff)) !important;
    color: var(--ms-text, #182230) !important;
    box-shadow: none !important;
}
:global(.swal2-input:focus), :global(.swal2-textarea:focus) {
    border-color: var(--ms-primary, #078765) !important;
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--ms-primary, #078765) 14%, transparent) !important;
}
:global(.dark .ms-modal) {
    background: var(--ms-surface, #17212b);
    color: var(--ms-text, #e7edf4);
    border-color: var(--ms-border, #334155);
    box-shadow: 0 32px 90px rgba(0,0,0,.48);
}
:global(.dark .ms-modal-header) {
    background: linear-gradient(135deg, color-mix(in srgb, var(--ms-primary, #10a77c) 12%, var(--ms-surface, #17212b)), var(--ms-surface, #17212b) 72%);
    border-color: var(--ms-border, #334155);
}
:global(.dark .ms-modal-header h2),
:global(.dark .ms-modal-body) { color: var(--ms-text, #e7edf4); }
:global(.dark .ms-modal-header p) { color: var(--ms-text-secondary, #aab7c6); }
:global(.dark .ms-modal-footer) {
    background: color-mix(in srgb, var(--ms-surface, #17212b) 94%, transparent);
    border-color: var(--ms-border, #334155);
}
:global(.dark .ms-modal-close) {
    background: var(--ms-surface, #17212b);
    border-color: var(--ms-border, #334155);
    color: var(--ms-text-secondary, #aab7c6);
}
:global(.dark .ms-modal input:not([type=checkbox]):not([type=radio]),
.dark .ms-modal select,.dark .ms-modal textarea) {
    background: var(--ms-input-bg, #111a24) !important;
    border-color: var(--ms-input-border, #3a4858) !important;
    color: var(--ms-text, #e7edf4) !important;
}
@media (prefers-reduced-motion: reduce) {
    :global(.ms-modal-close), :global(.ms-modal input), :global(.ms-modal select),
    :global(.ms-modal textarea), :global(.ms-modal button) { transition: none !important; }
}
@media (max-width: 640px) {
    :global(.ms-modal) { border-radius: 19px; }
    :global(.ms-modal-header) { gap: 12px; }
    :global(.ms-modal-header h2) { font-size: 18px; line-height: 1.35; }
    :global(.ms-modal-body) { padding: 18px; }
    :global(.ms-modal-footer) { display: flex; flex-wrap: wrap; gap: 8px; }
    :global(.ms-modal-footer > button) { min-height: 40px; }
}

</style>




/* MADINA Scale · premium modal system refinement */
:global(.ms-modal-overlay) {
  padding: clamp(14px, 3vw, 42px);
  background: rgba(12, 24, 36, .58);
  -webkit-backdrop-filter: blur(14px) saturate(118%);
  backdrop-filter: blur(14px) saturate(118%);
}
:global(.ms-modal),
:global(.ms-modal--large),
:global(.ms-modal--detail) {
  width: min(960px, calc(100vw - 28px));
  max-height: min(92dvh, 900px);
  border: 1px solid var(--ms-border, #e6ecef);
  border-radius: 24px;
  background: var(--ms-surface, #fff);
  color: var(--ms-text, #17232d);
  box-shadow: 0 28px 90px rgba(15, 31, 42, .22), 0 4px 16px rgba(15, 31, 42, .08);
}
:global(.ms-modal-header) {
  min-height: 104px;
  padding: 23px 28px;
  border-bottom: 1px solid var(--ms-border, #e8eef0);
  background: linear-gradient(115deg, var(--ms-modal-header-tint, #f2faf6), var(--ms-surface, #fff) 72%);
}
:global(.ms-modal-eyebrow) {
  margin-bottom: 7px;
  color: var(--ms-primary, #078765);
  font-size: 10px;
  letter-spacing: .16em;
}
:global(.ms-modal-header h2) {
  color: var(--ms-text, #17232d);
  font-size: clamp(19px, 2vw, 23px);
  line-height: 1.25;
  font-weight: 750;
  letter-spacing: -.025em;
}
:global(.ms-modal-header p) {
  margin-top: 6px;
  color: var(--ms-text-secondary, #71808b);
  font-size: 13px;
  line-height: 1.5;
}
:global(.ms-modal-close) {
  width: 42px;
  height: 42px;
  border: 1px solid var(--ms-border, #e5ebee);
  border-radius: 14px;
  background: var(--ms-surface-raised, #fff);
  color: var(--ms-text-secondary, #71808b);
  transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease;
}
:global(.ms-modal-close:hover) {
  transform: rotate(3deg);
  border-color: color-mix(in srgb, var(--ms-primary, #078765) 24%, var(--ms-border, #e5ebee));
  background: var(--ms-primary-soft, #eff8f3);
  color: var(--ms-primary, #078765);
}
:global(.ms-modal-body) {
  padding: clamp(18px, 2.5vw, 30px);
  background: var(--ms-surface, #fff);
  color: var(--ms-text, #17232d);
  scrollbar-color: var(--ms-scroll-thumb, #cbd7d8) transparent;
}
:global(.ms-modal-footer) {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 15px clamp(18px, 2.5vw, 28px);
  border-top: 1px solid var(--ms-border, #e8eef0);
  background: color-mix(in srgb, var(--ms-surface, #fff) 94%, transparent);
}
:global(.ms-modal-body .rounded-xl.border),
:global(.ms-modal-body .rounded-lg.border),
:global(.ms-modal-body .grid.rounded-lg.border),
:global(.ms-modal-body .grid.rounded-xl.border) {
  border: 1px solid var(--ms-card-border, #e5eceb) !important;
  border-radius: 15px !important;
  background: var(--ms-card-surface, #fbfdfc);
  box-shadow: 0 1px 2px rgba(19, 42, 34, .025);
}
:global(.ms-modal-body .rounded-xl.border:hover),
:global(.ms-modal-body .rounded-lg.border:hover) {
  border-color: var(--ms-card-border-hover, #d3e4dc) !important;
}
:global(.ms-modal-body label) {
  color: var(--ms-text, #273640);
  font-size: 12px;
  font-weight: 600;
  line-height: 1.45;
}
:global(.ms-modal input:not([type=checkbox]):not([type=radio]),
.ms-modal select,
.ms-modal textarea) {
  min-height: 42px;
  width: 100%;
  border: 1px solid var(--ms-input-border, #e0e8e8) !important;
  border-radius: 12px !important;
  background: var(--ms-input-bg, #fff) !important;
  color: var(--ms-text, #17232d) !important;
  padding: 9px 12px;
  font-size: 13px;
  box-shadow: inset 0 1px 1px rgba(15, 31, 42, .02);
  transition: border-color .16s ease, box-shadow .16s ease, background .16s ease;
}
:global(.ms-modal textarea) { min-height: 96px; }
:global(.ms-modal input::placeholder, .ms-modal textarea::placeholder) {
  color: var(--ms-placeholder, #9aa8ad);
}
:global(.ms-modal input:focus, .ms-modal select:focus, .ms-modal textarea:focus) {
  outline: none;
  border-color: var(--ms-primary, #078765) !important;
  box-shadow: 0 0 0 3px var(--ms-focus-ring, rgba(7, 135, 101, .12)) !important;
}
:global(.ms-modal input[type=checkbox], .ms-modal input[type=radio]) {
  accent-color: var(--ms-primary, #078765);
}
:global(.ms-modal button) {
  transition: background .16s ease, border-color .16s ease, color .16s ease, box-shadow .16s ease, transform .16s ease;
}
:global(.ms-modal .rounded-lg.border),
:global(.ms-modal-footer button.border) {
  border-color: var(--ms-border-strong, #dce5e4) !important;
  border-radius: 12px !important;
}
:global(.ms-modal-footer .bg-indigo-600),
:global(.ms-modal-footer .orders-primary) {
  border: 1px solid var(--ms-primary, #078765) !important;
  border-radius: 12px !important;
  background: var(--ms-primary, #078765) !important;
  box-shadow: 0 5px 14px rgba(7, 135, 101, .16);
}
:global(.ms-modal-footer .bg-indigo-600:hover),
:global(.ms-modal-footer .orders-primary:hover) {
  filter: brightness(.96);
  transform: translateY(-1px);
}
:global(.ms-modal .bg-indigo-600) {
  border-radius: 11px;
  background: var(--ms-primary, #078765);
}
:global(.ms-swal-dialog),
:global(.ms-swal-toast) {
  font-family: inherit !important;
  border: 1px solid var(--ms-border, #e4ebea) !important;
  background: var(--ms-surface, #fff) !important;
  color: var(--ms-text, #17232d) !important;
}
:global(.ms-swal-dialog) {
  width: min(440px, calc(100vw - 28px)) !important;
  padding: 26px 24px 22px !important;
  border-radius: 22px !important;
  box-shadow: 0 26px 80px rgba(15, 31, 42, .2) !important;
}
:global(.ms-swal-toast) {
  border-radius: 15px !important;
  box-shadow: 0 14px 42px rgba(15, 31, 42, .16) !important;
}
:global(.swal2-title) {
  color: var(--ms-text, #17232d) !important;
  font-size: 19px !important;
  font-weight: 750 !important;
}
:global(.swal2-html-container) {
  color: var(--ms-text-secondary, #71808b) !important;
  font-size: 13px !important;
}
:global(.swal2-input), :global(.swal2-textarea) {
  border: 1px solid var(--ms-input-border, #e0e8e8) !important;
  border-radius: 11px !important;
  background: var(--ms-input-bg, #fff) !important;
  color: var(--ms-text, #17232d) !important;
  box-shadow: none !important;
}
:global(.swal2-input:focus), :global(.swal2-textarea:focus) {
  border-color: var(--ms-primary, #078765) !important;
  box-shadow: 0 0 0 3px var(--ms-focus-ring, rgba(7, 135, 101, .12)) !important;
}
:global(.swal2-confirm) {
  border-radius: 11px !important;
  font-weight: 700 !important;
}
:global(.swal2-cancel) {
  border-radius: 11px !important;
}
:global(.swal2-container) { z-index: 3000 !important; }
:global(.dark .ms-modal),
:global(.dark .ms-modal-body) {
  --ms-surface: #111b24;
  --ms-surface-raised: #18242e;
  --ms-card-surface: #15212a;
  --ms-card-border: #2a3942;
  --ms-card-border-hover: #3a554b;
  --ms-border: #293841;
  --ms-border-strong: #34464e;
  --ms-input-bg: #17242d;
  --ms-input-border: #34464e;
  --ms-text: #e7eef1;
  --ms-text-secondary: #9aabb2;
  --ms-placeholder: #71848c;
  --ms-modal-header-tint: #142a25;
  --ms-primary-soft: #17382e;
  --ms-focus-ring: rgba(36, 190, 139, .18);
  --ms-scroll-thumb: #43565e;
  background: var(--ms-surface);
}
:global(.dark .ms-modal-header),
:global(.dark .ms-modal-footer) {
  background: #14212a;
  border-color: #293841;
}
:global(.dark .ms-modal-header h2),
:global(.dark .ms-modal-body),
:global(.dark .ms-modal-body label) { color: #e7eef1; }
:global(.dark .ms-modal-header p) { color: #9aabb2; }
:global(.dark .ms-modal-close) {
  background: #1a2932;
  border-color: #34464e;
  color: #a9b8bd;
}
:global(.dark .ms-modal-body .rounded-xl.border),
:global(.dark .ms-modal-body .rounded-lg.border) {
  background: #15212a;
  border-color: #2a3942 !important;
}
@media (max-width: 680px) {
  :global(.ms-modal-overlay) { align-items: center; padding: 8px; }
  :global(.ms-modal), :global(.ms-modal--large), :global(.ms-modal--detail) {
    width: 100%;
    max-height: 96dvh;
    border-radius: 19px;
  }
  :global(.ms-modal-header) { min-height: 88px; padding: 17px 18px; }
  :global(.ms-modal-close) { width: 38px; height: 38px; flex-basis: 38px; }
  :global(.ms-modal-body) { padding: 16px; }
  :global(.ms-modal-footer) { padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); }
}
@media (prefers-reduced-motion: reduce) {
  :global(.ms-modal *), :global(.ms-swal-dialog *) { transition: none !important; animation: none !important; }
}
