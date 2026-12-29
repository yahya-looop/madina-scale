<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

interface Props {
    userName?: string;
    userEmail?: string;
    canCreate?: boolean;
    canUpdate?: boolean;
    canProcess?: boolean;
}
interface Location {
    id: number;
    name: string;
}
interface OrderItemOption {
    id: number;
    label: string;
    customer_id: number | null;
    customer_name: string;
    location_id: number;
    sales_order_id: number;
}
interface Technician {
    id: number;
    name: string;
}
interface PartOption {
    id: number;
    label: string;
}
interface CustomerOption {
    id: number;
    name: string;
    phone: string | null;
}
interface CrmSupportOption {
    id: number;
    ticket_number: string;
    sales_order_id: number;
    customer_id: number;
    subject: string;
    description: string;
    category: string;
    priority: string;
    status: string;
    location_id: number;
    order_number: string;
    warranty_id: number | null;
}
interface WarrantyOption {
    id: number;
    warranty_number: string;
    customer_id: number;
    location_id: number;
    serial_number: string | null;
    warranty_start: string;
    warranty_end: string;
    status: string;
    customer_name: string;
}
interface Warranty {
    id: number;
    customer_id: number;
    location_id: number;
    warranty_number: string;
    serial_number: string | null;
    warranty_start: string;
    warranty_end: string;
    status: string;
    display_status?: string;
    customer_name: string;
    customer_phone: string | null;
    location_name: string;
    order_number: string;
    product_name: string;
    variant_name: string | null;
    sku: string;
}
interface Ticket {
    id: number;
    assigned_to: number | null;
    ticket_number: string;
    status: string;
    priority: string;
    issue: string;
    diagnosis: string | null;
    resolution: string | null;
    customer_name: string;
    customer_phone: string | null;
    location_name: string;
    technician_name: string | null;
    warranty_number: string | null;
    serial_number?: string | null;
    crm_support_ticket_number?: string | null;
    received_at: string;
}
const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
    canCreate: false,
    canUpdate: false,
    canProcess: false,
});
const loading = ref(false),
    saving = ref(false),
    error = ref(''),
    success = ref('');
const tab = ref<'warranties' | 'tickets'>('warranties');
const warranties = ref<Warranty[]>([]),
    tickets = ref<Ticket[]>([]);
const summary = reactive({
    totalWarranties: 0,
    totalTickets: 0,
    activeRepairs: 0,
});
const locations = ref<Location[]>([]),
    orderItems = ref<OrderItemOption[]>([]),
    warrantyOptions = ref<WarrantyOption[]>([]),
    crmSupportTickets = ref<CrmSupportOption[]>([]),
    technicians = ref<Technician[]>([]),
    parts = ref<PartOption[]>([]),
    customers = ref<CustomerOption[]>([]);
const search = ref(''),
    locationId = ref('');
const warrantyStatus = ref('');
const ticketStatus = ref('');
const ticketPriority = ref('');
const warrantyPage = ref(1);
const ticketPage = ref(1);
const perPage = ref(25);
const warrantyMeta = reactive({ current_page: 1, last_page: 1, total: 0 });
const ticketMeta = reactive({ current_page: 1, last_page: 1, total: 0 });
const showWarranty = ref(false),
    showTicket = ref(false),
    editingTicket = ref<Ticket | null>(null),
    partsTicket = ref<Ticket | null>(null),
    viewingWarranty = ref<Warranty | null>(null),
    viewingTicket = ref<Ticket | null>(null);
const anyDialogOpen = computed(
    () => showWarranty.value || showTicket.value || !!editingTicket.value || !!partsTicket.value || !!viewingWarranty.value || !!viewingTicket.value,
);
let previousBodyOverflow = '';
watch(anyDialogOpen, (open) => {
    if (typeof document === 'undefined') return;
    if (open) {
        previousBodyOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
    } else {
        document.body.style.overflow = previousBodyOverflow;
    }
}, { flush: 'sync' });
onBeforeUnmount(() => {
    if (typeof document !== 'undefined') document.body.style.overflow = previousBodyOverflow;
});

const warrantyForm = reactive({
    sales_order_item_id: '',
    serial_number: '',
    warranty_months: '12',
    warranty_start: new Date().toISOString().slice(0, 10),
    notes: '',
});
const ticketForm = reactive({
    crm_support_ticket_id: '',
    warranty_id: '',
    customer_id: '',
    location_id: '',
    issue: '',
    priority: 'normal',
    assigned_to: '',
    received_at: new Date().toISOString().slice(0, 16),
});
const ticketEdit = reactive({
    status: 'open',
    priority: 'normal',
    assigned_to: '',
    diagnosis: '',
    resolution: '',
});
const partForm = reactive({ product_variant_id: '', quantity: '1', notes: '' });
const ticketTransitions: Record<string, string[]> = {
    open: ['diagnosing', 'waiting_parts', 'rejected'],
    diagnosing: ['waiting_parts', 'in_repair', 'resolved', 'rejected'],
    waiting_parts: ['diagnosing', 'in_repair', 'rejected'],
    in_repair: ['waiting_parts', 'resolved', 'rejected'],
    resolved: ['closed'],
    closed: [],
    rejected: [],
};
const editableTicketStatuses = computed(() => {
    const current = editingTicket.value?.status ?? 'open';
    return [current, ...(ticketTransitions[current] ?? [])];
});

const selectedItem = computed(
    () =>
        orderItems.value.find(
            (x) => String(x.id) === warrantyForm.sales_order_item_id,
        ) ?? null,
);
const selectedItemLocationName = computed(
    () => locations.value.find((location) => location.id === selectedItem.value?.location_id)?.name ?? 'Assigned location',
);
const selectedWarranty = computed(
    () =>
        warrantyOptions.value.find((x) => String(x.id) === ticketForm.warranty_id) ??
        null,
);
const selectedCrmSupport = computed(
    () => crmSupportTickets.value.find((ticket) => String(ticket.id) === ticketForm.crm_support_ticket_id) ?? null,
);
watch(
    () => ticketForm.crm_support_ticket_id,
    () => {
        const support = selectedCrmSupport.value;
        if (!support) return;
        ticketForm.customer_id = String(support.customer_id);
        ticketForm.location_id = String(support.location_id);
        ticketForm.issue = `${support.subject}\n\n${support.description}`.trim();
        ticketForm.priority = support.priority;
        if (support.warranty_id) ticketForm.warranty_id = String(support.warranty_id);
    },
);
watch(
    () => ticketForm.warranty_id,
    () => {
        if (selectedWarranty.value) {
            ticketForm.customer_id = String(selectedWarranty.value.customer_id);
            ticketForm.location_id = String(selectedWarranty.value.location_id);
        }
    },
);
const moneyDate = (v: string) => (v ? new Date(v).toLocaleDateString() : '—');
const priorityBadgeClass = (priority: string) => ({
    low: 'warranty-badge warranty-badge-info',
    normal: 'warranty-badge warranty-badge-neutral',
    high: 'warranty-badge warranty-badge-warning',
    urgent: 'warranty-badge warranty-badge-danger',
}[priority] ?? 'warranty-badge warranty-badge-neutral');
const statusBadgeClass = (status: string) => ({
    open: 'warranty-badge warranty-badge-info',
    diagnosing: 'warranty-badge warranty-badge-violet',
    waiting_parts: 'warranty-badge warranty-badge-warning',
    in_repair: 'warranty-badge warranty-badge-primary',
    resolved: 'warranty-badge warranty-badge-success',
    closed: 'warranty-badge warranty-badge-neutral',
    rejected: 'warranty-badge warranty-badge-danger',
}[status] ?? 'warranty-badge warranty-badge-neutral');
const csrf = () =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((v) => v.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );
async function api<T>(url: string, options: RequestInit = {}): Promise<T> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': csrf(),
            ...options.headers,
        },
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const message = payload.errors
            ? Object.values(payload.errors).flat().join(' ')
            : payload.message;
        throw new Error(message || 'Request failed.');
    }
    return payload as T;
}
async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const q = new URLSearchParams();
        q.set('per_page', String(perPage.value));
        q.set('page', String(warrantyPage.value));
        q.set('tickets_page', String(ticketPage.value));
        if (search.value.trim()) q.set('search', search.value.trim());
        if (locationId.value) q.set('location_id', locationId.value);
        if (warrantyStatus.value) q.set('warranty_status', warrantyStatus.value);
        if (ticketStatus.value) q.set('ticket_status', ticketStatus.value);
        if (ticketPriority.value) q.set('ticket_priority', ticketPriority.value);

        const [recordsResult, optionsResult] = await Promise.allSettled([
            api<{
                warranties: { data: Warranty[]; meta?: { total?: number; current_page?: number; last_page?: number } };
                tickets: { data: Ticket[]; meta?: { total?: number; current_page?: number; last_page?: number } };
                summary?: {
                    total_warranties?: number;
                    total_tickets?: number;
                    in_repair?: number;
                };
            }>(`/api/v1/backend/warranty-service?${q}`),
            api<{
                locations: Location[];
                order_items: OrderItemOption[];
                warranties: WarrantyOption[];
                crm_support_tickets: CrmSupportOption[];
                technicians: Technician[];
                parts: PartOption[];
                customers: CustomerOption[];
            }>(`/api/v1/backend/warranty-service/options`),
        ]);

        if (recordsResult.status === 'rejected') {
            throw recordsResult.reason;
        }

        const records = recordsResult.value;
        warranties.value = records.warranties.data;
        tickets.value = records.tickets.data;
        Object.assign(warrantyMeta, {
            current_page: Number(records.warranties.meta?.current_page ?? warrantyPage.value),
            last_page: Number(records.warranties.meta?.last_page ?? 1),
            total: Number(records.warranties.meta?.total ?? records.warranties.data.length),
        });
        Object.assign(ticketMeta, {
            current_page: Number(records.tickets.meta?.current_page ?? ticketPage.value),
            last_page: Number(records.tickets.meta?.last_page ?? 1),
            total: Number(records.tickets.meta?.total ?? records.tickets.data.length),
        });
        summary.totalWarranties = Number(
            records.summary?.total_warranties ??
                records.warranties.meta?.total ??
                records.warranties.data.length,
        );
        summary.totalTickets = Number(
            records.summary?.total_tickets ??
                records.tickets.meta?.total ??
                records.tickets.data.length,
        );
        summary.activeRepairs = Number(records.summary?.in_repair ?? 0);

        if (optionsResult.status === 'fulfilled') {
            const options = optionsResult.value;
            locations.value = options.locations;
            orderItems.value = options.order_items;
            warrantyOptions.value = options.warranties ?? [];
            crmSupportTickets.value = options.crm_support_tickets ?? [];
            technicians.value = options.technicians;
            parts.value = options.parts;
            customers.value = options.customers;
        } else {
            error.value =
                optionsResult.reason instanceof Error
                    ? `Records loaded, but form options could not be loaded: ${optionsResult.reason.message}`
                    : 'Records loaded, but form options could not be loaded.';
        }
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to load warranty records.';
    } finally {
        loading.value = false;
    }
}
async function changePage(kind: 'warranties' | 'tickets', nextPage: number): Promise<void> {
    const meta = kind === 'warranties' ? warrantyMeta : ticketMeta;
    if (nextPage < 1 || nextPage > meta.last_page || loading.value) return;
    if (kind === 'warranties') warrantyPage.value = nextPage;
    else ticketPage.value = nextPage;
    await load();
}
function applyFilters(): void {
    warrantyPage.value = 1;
    ticketPage.value = 1;
    load();
}
function viewWarranty(warranty: Warranty): void {
    viewingWarranty.value = warranty;
}
function viewTicket(ticket: Ticket): void {
    viewingTicket.value = ticket;
}
function openWarranty(): void {
    Object.assign(warrantyForm, {
        sales_order_item_id: '',
        serial_number: '',
        warranty_months: '12',
        warranty_start: new Date().toISOString().slice(0, 10),
        notes: '',
    });
    showWarranty.value = true;
}
async function saveWarranty(): Promise<void> {
    if (!selectedItem.value) {
        error.value = 'Select a fulfilled sales order item.';
        return;
    }
    saving.value = true;
    error.value = '';
    try {
        await api('/api/v1/backend/warranty-service/warranties', {
            method: 'POST',
            body: JSON.stringify({
                ...warrantyForm,
                sales_order_item_id: Number(warrantyForm.sales_order_item_id),
                warranty_months: Number(warrantyForm.warranty_months),
                serial_number: warrantyForm.serial_number || null,
                notes: warrantyForm.notes || null,
            }),
        });
        showWarranty.value = false;
        success.value = 'Warranty registered successfully.';
        await load();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to register warranty.';
    } finally {
        saving.value = false;
    }
}
function openTicket(): void {
    Object.assign(ticketForm, {
        crm_support_ticket_id: '',
        warranty_id: '',
        customer_id: '',
        location_id: '',
        issue: '',
        priority: 'normal',
        assigned_to: '',
        received_at: new Date().toISOString().slice(0, 16),
    });
    showTicket.value = true;
    const supportTicketId = new URLSearchParams(window.location.search).get('support_ticket_id');
    if (supportTicketId) {
        ticketForm.crm_support_ticket_id = supportTicketId;
        window.history.replaceState({}, '', window.location.pathname);
    }
}
async function saveTicket(): Promise<void> {
    saving.value = true;
    error.value = '';
    try {
        await api('/api/v1/backend/warranty-service/tickets', {
            method: 'POST',
            body: JSON.stringify({
                ...ticketForm,
                crm_support_ticket_id: ticketForm.crm_support_ticket_id ? Number(ticketForm.crm_support_ticket_id) : null,
                warranty_id: ticketForm.warranty_id
                    ? Number(ticketForm.warranty_id)
                    : null,
                customer_id: Number(ticketForm.customer_id),
                location_id: Number(ticketForm.location_id),
                assigned_to: ticketForm.assigned_to
                    ? Number(ticketForm.assigned_to)
                    : null,
                received_at: new Date(ticketForm.received_at).toISOString(),
            }),
        });
        showTicket.value = false;
        success.value = 'Service ticket created.';
        tab.value = 'tickets';
        await load();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to create service ticket.';
    } finally {
        saving.value = false;
    }
}
function editTicket(ticket: Ticket): void {
    editingTicket.value = ticket;
    Object.assign(ticketEdit, {
        status: ticket.status,
        priority: ticket.priority,
        assigned_to: ticket.assigned_to ? String(ticket.assigned_to) : '',
        diagnosis: ticket.diagnosis ?? '',
        resolution: ticket.resolution ?? '',
    });
}
function openParts(ticket: Ticket): void {
    partsTicket.value = ticket;
    Object.assign(partForm, {
        product_variant_id: '',
        quantity: '1',
        notes: '',
    });
}
async function issuePart(): Promise<void> {
    if (!partsTicket.value) return;
    saving.value = true;
    error.value = '';
    try {
        await api(
            `/api/v1/backend/warranty-service/tickets/${partsTicket.value.id}/parts`,
            {
                method: 'POST',
                body: JSON.stringify({
                    product_variant_id: Number(partForm.product_variant_id),
                    quantity: partForm.quantity,
                    notes: partForm.notes || null,
                    idempotency_key: crypto.randomUUID(),
                }),
            },
        );
        partsTicket.value = null;
        success.value = 'Spare part issued and inventory movement recorded.';
        await load();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to issue spare part.';
    } finally {
        saving.value = false;
    }
}
async function updateTicket(): Promise<void> {
    if (!editingTicket.value) return;
    saving.value = true;
    error.value = '';
    try {
        await api(
            `/api/v1/backend/warranty-service/tickets/${editingTicket.value.id}`,
            {
                method: 'PUT',
                body: JSON.stringify({
                    ...ticketEdit,
                    assigned_to: ticketEdit.assigned_to
                        ? Number(ticketEdit.assigned_to)
                        : null,
                }),
            },
        );
        editingTicket.value = null;
        success.value = 'Service ticket updated.';
        await load();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to update ticket.';
    } finally {
        saving.value = false;
    }
}
onMounted(async () => {
    await load();
    if (new URLSearchParams(window.location.search).has('support_ticket_id') && props.canCreate) {
        openTicket();
    }
});
</script>

<template>
    <Head title="Warranty & Service" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <div class="warranty-page order-master-page">
            <div
                class="warranty-hero"
            >
                <div class="warranty-heading-block">
                    <nav class="warranty-breadcrumb" aria-label="Breadcrumb">
                        <span>Workspace</span><span aria-hidden="true">›</span
                        ><span>Warranty & Service</span>
                    </nav>
                    <div class="warranty-title-line">
                        <span class="warranty-title-icon"
                            ><Icon name="service" :size="20"
                        /></span>
                        <div>
                            <p
                                class="text-xs font-semibold tracking-[0.2em] text-emerald-600 uppercase"
                            >
                                AFTER-SALES OPERATIONS
                            </p>
                            <h1>Warranty & Service</h1>
                            <p class="text-sm text-slate-500">
                                Register product warranties and manage
                                repair/service tickets.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="warranty-header-actions">
                    <button
                        v-if="props.canCreate"
                        class="warranty-action warranty-action-secondary"
                        @click="openWarranty"
                    >
                        <Icon name="shield-check" :size="16" />
                        Register warranty</button
                    ><button
                        v-if="props.canCreate"
                        class="warranty-action warranty-action-primary"
                        @click="openTicket"
                    >
                        <Icon name="plus" :size="17" />
                        Create service ticket
                    </button>
                </div>
            </div>
            <div
                v-if="error"
                class="warranty-alert warranty-alert-error"
                role="alert"
            >
                <Icon name="alert-circle" :size="18" />
                <span>{{ error }}</span>
                <button type="button" class="warranty-alert-dismiss" aria-label="Dismiss error" @click="error = ''"><Icon name="x" :size="15" /></button>
            </div>
            <div
                v-if="success"
                class="warranty-alert warranty-alert-success"
                role="status"
            >
                <Icon name="check-circle" :size="18" />
                <span>{{ success }}</span>
                <button type="button" class="warranty-alert-dismiss" aria-label="Dismiss success message" @click="success = ''"><Icon name="x" :size="15" /></button>
            </div>
            <div class="warranty-metrics-grid">
                <article class="warranty-metric-card">
                    <div class="warranty-metric-top">
                        <span>Warranty records</span>
                        <span class="warranty-metric-icon icon-blue"><Icon name="shield-check" :size="19" /></span>
                    </div>
                    <strong>{{ summary.totalWarranties }}</strong>
                    <small>Registered product coverage</small>
                </article>
                <article class="warranty-metric-card">
                    <div class="warranty-metric-top">
                        <span>Service tickets</span>
                        <span class="warranty-metric-icon icon-green"><Icon name="clipboard-list" :size="19" /></span>
                    </div>
                    <strong>{{ summary.totalTickets }}</strong>
                    <small>Customer service requests</small>
                </article>
                <article class="warranty-metric-card">
                    <div class="warranty-metric-top">
                        <span>Active repairs</span>
                        <span class="warranty-metric-icon icon-amber"><Icon name="tool" :size="19" /></span>
                    </div>
                    <strong>{{ summary.activeRepairs }}</strong>
                    <small>Currently in service workflow</small>
                </article>
            </div>
            <section class="warranty-register-panel">
                <div
                    class="warranty-register-toolbar"
                >
                    <div class="warranty-tabs">
                        <button
                            class="warranty-tab"
                            :class="
                                tab === 'warranties'
                                    ? 'bg-emerald-600 text-white'
                                    : 'bg-slate-100 text-slate-600'
                            "
                            @click="tab = 'warranties'; warrantyPage = 1; load()"
                        >
                            <Icon name="shield-check" :size="16" />
                            Warranties</button
                        ><button
                            class="warranty-tab"
                            :class="
                                tab === 'tickets'
                                    ? 'bg-emerald-600 text-white'
                                    : 'bg-slate-100 text-slate-600'
                            "
                            @click="tab = 'tickets'; ticketPage = 1; load()"
                        >
                            <Icon name="clipboard-list" :size="16" />
                            Service tickets
                        </button>
                    </div>
                    <div class="warranty-filter-controls">
                        <input
                            v-model="search"
                            placeholder="Search serial, customer, ticket..."
                            class="warranty-filter-control warranty-search-control"
                            @keyup.enter="applyFilters"
                        /><select
                            v-model="locationId"
                            class="warranty-filter-control"
                            @change="applyFilters"
                        >
                            <option value="">All accessible locations</option>
                            <option
                                v-for="loc in locations"
                                :key="loc.id"
                                :value="String(loc.id)"
                            >
                                {{ loc.name }}
                            </option></select
                        ><select
                            v-if="tab === 'warranties'"
                            v-model="warrantyStatus"
                            class="warranty-filter-control"
                            aria-label="Filter warranties by status"
                            @change="applyFilters"
                        >
                            <option value="">All warranty statuses</option>
                            <option value="active">Active</option>
                            <option value="expired">Expired</option>
                            <option value="inactive">Inactive</option>
                            <option value="void">Void</option>
                        </select><template v-else>
                            <select v-model="ticketStatus" class="warranty-filter-control" aria-label="Filter tickets by status" @change="applyFilters">
                                <option value="">All ticket statuses</option>
                                <option value="open">Open</option>
                                <option value="diagnosing">Diagnosing</option>
                                <option value="waiting_parts">Waiting parts</option>
                                <option value="in_repair">In repair</option>
                                <option value="resolved">Resolved</option>
                                <option value="closed">Closed</option>
                                <option value="rejected">Rejected</option>
                            </select>
                            <select v-model="ticketPriority" class="warranty-filter-control" aria-label="Filter tickets by priority" @change="applyFilters">
                                <option value="">All priorities</option>
                                <option value="low">Low priority</option>
                                <option value="normal">Normal priority</option>
                                <option value="high">High priority</option>
                                <option value="urgent">Urgent priority</option>
                            </select>
                        </template><button
                            class="warranty-action warranty-refresh-action"
                            @click="load"
                        >
                            <Icon name="refresh-cw" :size="15" />
                            Refresh
                        </button>
                    </div>
                </div>
                <div
                    v-if="loading"
                    class="p-10 text-center text-sm text-slate-500"
                >
                    Loading records…
                </div>
                <div v-else-if="tab === 'warranties'" class="warranty-table-scroll">
                    <table class="warranty-table">
                        <thead
                            class="warranty-table-head"
                        >
                            <tr>
                                <th class="px-4 py-3">Warranty</th>
                                <th class="px-4 py-3">Product / Serial</th>
                                <th class="px-4 py-3">Customer</th>
                                <th class="px-4 py-3">Location</th>
                                <th class="px-4 py-3">Coverage</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Action</th>
                            </tr>
                        </thead>
                        <tbody class="warranty-table-body">
                            <tr v-for="w in warranties" :key="w.id">
                                <td class="px-4 py-3 font-semibold">
                                    {{ w.warranty_number }}
                                    <p
                                        class="text-xs font-normal text-slate-500"
                                    >
                                        {{ w.order_number }}
                                    </p>
                                </td>
                                <td class="px-4 py-3">
                                    {{ w.product_name }} {{ w.variant_name }}
                                    <p class="text-xs text-slate-500">
                                        {{
                                            w.serial_number ||
                                            'Serial not recorded'
                                        }}
                                        · {{ w.sku }}
                                    </p>
                                </td>
                                <td class="px-4 py-3">
                                    {{ w.customer_name }}
                                    <p class="text-xs text-slate-500">
                                        {{ w.customer_phone }}
                                    </p>
                                </td>
                                <td class="px-4 py-3">{{ w.location_name }}</td>
                                <td class="px-4 py-3">
                                    {{ moneyDate(w.warranty_start) }} –
                                    {{ moneyDate(w.warranty_end) }}
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="rounded-full bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-700"
                                        >{{
                                            w.display_status || w.status
                                        }}</span
                                    >
                                </td>
                                <td class="px-4 py-3">
                                    <button type="button" class="warranty-row-action" @click="viewWarranty(w)">View details</button>
                                </td>
                            </tr>
                            <tr v-if="!warranties.length">
                                <td
                                    colspan="7"
                                    class="p-10 text-center text-slate-500"
                                >
                                    No warranty records found.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="warranty-table-scroll">
                    <table class="warranty-table">
                        <thead
                            class="warranty-table-head"
                        >
                            <tr>
                                <th class="px-4 py-3">Ticket</th>
                                <th class="px-4 py-3">Customer / Warranty</th>
                                <th class="px-4 py-3">Issue</th>
                                <th class="px-4 py-3">Technician</th>
                                <th class="px-4 py-3">Priority</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Action</th>
                            </tr>
                        </thead>
                        <tbody class="warranty-table-body">
                            <tr v-for="t in tickets" :key="t.id">
                                <td class="px-4 py-3 font-semibold">
                                    {{ t.ticket_number }}
                                    <p
                                        class="text-xs font-normal text-slate-500"
                                    >
                                        {{ moneyDate(t.received_at) }}
                                    </p>
                                </td>
                                <td class="px-4 py-3">
                                    {{ t.customer_name }}
                                    <p class="text-xs text-slate-500">
                                        {{
                                            t.warranty_number ||
                                            'No warranty linked'
                                        }}{{ t.serial_number ? ` · S/N ${t.serial_number}` : '' }}{{ t.crm_support_ticket_number ? ` · CRM ${t.crm_support_ticket_number}` : '' }}
                                    </p>
                                </td>
                                <td class="max-w-sm px-4 py-3">
                                    <span class="warranty-issue-badge" :title="t.issue">{{ t.issue }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    {{ t.technician_name || 'Unassigned' }}
                                </td>
                                <td class="px-4 py-3">
                                    <span :class="priorityBadgeClass(t.priority)">{{ t.priority }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span :class="statusBadgeClass(t.status)">{{ t.status.replaceAll('_', ' ') }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex gap-1">
                                        <button
                                            type="button"
                                            class="warranty-row-action"
                                            :aria-label="`View ${t.ticket_number}`"
                                            title="View ticket"
                                            @click="viewTicket(t)"
                                        >
                                            <Icon name="eye" :size="16" />
                                        </button>
                                        <button
                                            v-if="props.canUpdate || props.canProcess"
                                            type="button"
                                            class="warranty-row-action"
                                            :aria-label="`Manage ${t.ticket_number}`"
                                            title="Manage ticket"
                                            @click="editTicket(t)"
                                        >
                                            <Icon name="pencil" :size="16" />
                                        </button><button
                                            v-if="
                                                props.canProcess &&
                                                ![
                                                    'resolved',
                                                    'closed',
                                                    'rejected',
                                                ].includes(t.status)
                                            "
                                            type="button"
                                            class="warranty-row-action"
                                            :aria-label="`Issue parts for ${t.ticket_number}`"
                                            title="Issue spare parts"
                                            @click="openParts(t)"
                                        >
                                            <Icon name="package-plus" :size="16" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!tickets.length">
                                <td
                                    colspan="7"
                                    class="p-10 text-center text-slate-500"
                                >
                                    No service tickets found.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <footer class="warranty-pagination">
                    <span>
                        Showing {{ tab === 'warranties' ? (warranties.length ? ((warrantyMeta.current_page - 1) * perPage + 1) : 0) : (tickets.length ? ((ticketMeta.current_page - 1) * perPage + 1) : 0) }}
                        – {{ tab === 'warranties' ? Math.min(warrantyMeta.current_page * perPage, warrantyMeta.total) : Math.min(ticketMeta.current_page * perPage, ticketMeta.total) }}
                        of {{ tab === 'warranties' ? warrantyMeta.total : ticketMeta.total }}
                    </span>
                    <div class="warranty-pagination-actions">
                        <button type="button" :disabled="loading || (tab === 'warranties' ? warrantyMeta.current_page <= 1 : ticketMeta.current_page <= 1)" @click="changePage(tab, (tab === 'warranties' ? warrantyMeta.current_page : ticketMeta.current_page) - 1)">Previous</button>
                        <strong>Page {{ tab === 'warranties' ? warrantyMeta.current_page : ticketMeta.current_page }} of {{ tab === 'warranties' ? warrantyMeta.last_page : ticketMeta.last_page }}</strong>
                        <button type="button" :disabled="loading || (tab === 'warranties' ? warrantyMeta.current_page >= warrantyMeta.last_page : ticketMeta.current_page >= ticketMeta.last_page)" @click="changePage(tab, (tab === 'warranties' ? warrantyMeta.current_page : ticketMeta.current_page) + 1)">Next</button>
                    </div>
                </footer>
            </section>
            <Teleport to="body">
                <div v-if="viewingWarranty" class="warranty-modal-overlay" role="presentation" tabindex="-1" @click.self="viewingWarranty = null" @keydown.esc="viewingWarranty = null">
                    <section class="warranty-detail-dialog" role="dialog" aria-modal="true" aria-labelledby="warranty-detail-title">
                        <header class="warranty-detail-head">
                            <div>
                                <span class="warranty-detail-eyebrow">WARRANTY RECORD</span>
                                <h2 id="warranty-detail-title">{{ viewingWarranty.warranty_number }}</h2>
                                <p>{{ viewingWarranty.product_name }} {{ viewingWarranty.variant_name || '' }} · {{ viewingWarranty.order_number }}</p>
                            </div>
                            <button type="button" class="warranty-modal-close" aria-label="Close warranty details" @click="viewingWarranty = null"><Icon name="x" :size="18" /></button>
                        </header>
                        <div class="warranty-detail-grid">
                            <div><span>Customer</span><strong>{{ viewingWarranty.customer_name }}</strong><small>{{ viewingWarranty.customer_phone || 'No phone recorded' }}</small></div>
                            <div><span>Location</span><strong>{{ viewingWarranty.location_name }}</strong></div>
                            <div><span>Serial number</span><strong>{{ viewingWarranty.serial_number || 'Not recorded' }}</strong></div>
                            <div><span>SKU</span><strong>{{ viewingWarranty.sku }}</strong></div>
                            <div><span>Coverage starts</span><strong>{{ moneyDate(viewingWarranty.warranty_start) }}</strong></div>
                            <div><span>Coverage ends</span><strong>{{ moneyDate(viewingWarranty.warranty_end) }}</strong></div>
                            <div><span>Current status</span><strong>{{ viewingWarranty.display_status || viewingWarranty.status }}</strong></div>
                        </div>
                        <footer class="warranty-detail-footer"><button type="button" class="warranty-action warranty-action-secondary" @click="viewingWarranty = null">Close</button></footer>
                    </section>
                </div>
            </Teleport>
            <Teleport to="body">
                <div v-if="viewingTicket" class="warranty-modal-overlay" role="presentation" tabindex="-1" @click.self="viewingTicket = null" @keydown.esc="viewingTicket = null">
                    <section class="warranty-detail-dialog" role="dialog" aria-modal="true" aria-labelledby="ticket-detail-title">
                        <header class="warranty-detail-head">
                            <div>
                                <span class="warranty-detail-eyebrow">SERVICE REQUEST</span>
                                <h2 id="ticket-detail-title">{{ viewingTicket.ticket_number }}</h2>
                                <p>{{ viewingTicket.customer_name }} · {{ viewingTicket.location_name }}</p>
                            </div>
                            <button type="button" class="warranty-modal-close" aria-label="Close ticket details" @click="viewingTicket = null"><Icon name="x" :size="18" /></button>
                        </header>
                        <div class="warranty-detail-grid">
                            <div><span>Warranty</span><strong>{{ viewingTicket.warranty_number || 'No warranty linked' }}</strong><small>{{ viewingTicket.serial_number || 'Serial not recorded' }}</small></div>
                            <div><span>Technician</span><strong>{{ viewingTicket.technician_name || 'Unassigned' }}</strong></div>
                            <div><span>Received at</span><strong>{{ moneyDate(viewingTicket.received_at) }}</strong></div>
                            <div><span>Priority</span><strong class="capitalize">{{ viewingTicket.priority }}</strong></div>
                            <div><span>Status</span><strong class="capitalize">{{ viewingTicket.status.replaceAll('_', ' ') }}</strong></div>
                            <div class="warranty-detail-wide"><span>Issue description</span><p>{{ viewingTicket.issue }}</p></div>
                            <div class="warranty-detail-wide"><span>Diagnosis</span><p>{{ viewingTicket.diagnosis || 'Not recorded yet' }}</p></div>
                            <div class="warranty-detail-wide"><span>Resolution</span><p>{{ viewingTicket.resolution || 'Not resolved yet' }}</p></div>
                        </div>
                        <footer class="warranty-detail-footer"><button type="button" class="warranty-action warranty-action-secondary" @click="viewingTicket = null">Close</button></footer>
                    </section>
                </div>
            </Teleport>
            <Teleport to="body">
                <div
                    v-if="showWarranty"
                    class="warranty-modal-overlay"
                    role="presentation"
                    tabindex="-1"
                    @click.self="showWarranty = false"
                    @keydown.esc="showWarranty = false"
                >
                <form
                    class="warranty-modal-form warranty-modal-wide"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="warranty-register-title"
                    @submit.prevent="saveWarranty"
                >
                    <button type="button" class="warranty-modal-close" aria-label="Close warranty registration" @click="showWarranty = false"><Icon name="x" :size="18" /></button>
                    <div>
                        <h2 id="warranty-register-title" class="text-xl font-bold">
                            Register product warranty
                        </h2>
                        <p class="text-sm text-slate-500">
                            Only delivered, fulfilled or completed sales order items are
                            eligible.
                        </p>
                    </div>
                    <div class="warranty-modal-body">
                    <label class="block text-sm font-medium"
                        >Sales order item<select
                            v-model="warrantyForm.sales_order_item_id"
                            required
                            class="mt-1 w-full rounded-lg border p-2"
                        >
                            <option value="">Select item</option>
                            <option
                                v-for="item in orderItems"
                                :key="item.id"
                                :value="String(item.id)"
                            >
                                {{ item.label }}
                            </option>
                        </select></label
                    >
                    <div v-if="selectedItem" class="warranty-linked-coverage">
                        <span class="warranty-linked-icon"><Icon name="package-check" :size="16" /></span>
                        <div>
                            <strong>{{ selectedItem.order_number }} · {{ selectedItem.customer_name }}</strong>
                            <p>{{ selectedItemLocationName }} · Eligible units {{ selectedItem.quantity }}</p>
                        </div>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block text-sm"
                            >Serial number<input
                                v-model="warrantyForm.serial_number"
                                class="mt-1 w-full rounded-lg border p-2"
                                maxlength="120" /></label
                        ><label class="block text-sm"
                            >Warranty months<input
                                v-model="warrantyForm.warranty_months"
                                type="number"
                                min="1"
                                max="120"
                                required
                                class="mt-1 w-full rounded-lg border p-2" /></label
                        ><label class="block text-sm"
                            >Start date<input
                                v-model="warrantyForm.warranty_start"
                                type="date"
                                required
                                class="mt-1 w-full rounded-lg border p-2"
                        /></label>
                    </div>
                    <label class="block text-sm"
                        >Notes<textarea
                            v-model="warrantyForm.notes"
                            rows="2"
                            class="mt-1 w-full rounded-lg border p-2"
                        ></textarea>
                    </label>
                    </div>
                    <div class="warranty-modal-footer">
                        <button
                            type="button"
                            class="warranty-modal-cancel"
                            @click="showWarranty = false"
                        >
                            <Icon name="x" :size="16" /> Cancel</button
                        ><button
                            type="submit"
                            :disabled="saving"
                            class="warranty-modal-submit"
                        >
                            <Icon name="shield-check" :size="16" /> {{ saving ? 'Saving…' : 'Save warranty' }}
                        </button>
                    </div>
                </form>
                </div>
            </Teleport>
            <Teleport to="body">
                <div
                    v-if="showTicket"
                    class="warranty-modal-overlay"
                    role="presentation"
                    tabindex="-1"
                    @click.self="showTicket = false"
                    @keydown.esc="showTicket = false"
                >
                <form
                    class="warranty-modal-form warranty-modal-wide"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="warranty-ticket-title"
                    @submit.prevent="saveTicket"
                >
                    <button type="button" class="warranty-modal-close" aria-label="Close service ticket" @click="showTicket = false"><Icon name="x" :size="18" /></button>
                    <div>
                        <h2 id="warranty-ticket-title" class="text-xl font-bold">Create service ticket</h2>
                        <p class="text-sm text-slate-500">Record the customer issue, service location and technician assignment.</p>
                    </div>
                    <div class="warranty-modal-body">
                    <label v-if="crmSupportTickets.length" class="block text-sm"
                        >Sales CRM support request (optional)<select
                            v-model="ticketForm.crm_support_ticket_id"
                            class="mt-1 w-full rounded-lg border p-2"
                        >
                            <option value="">Create standalone service ticket</option>
                            <option v-for="support in crmSupportTickets" :key="support.id" :value="String(support.id)">
                                {{ support.ticket_number }} — {{ support.subject }} · {{ support.order_number }}
                            </option>
                        </select></label
                    >
                    <div v-if="selectedCrmSupport" class="warranty-linked-coverage">
                        <span class="warranty-linked-icon"><Icon name="headset" :size="16" /></span>
                        <div>
                            <strong>{{ selectedCrmSupport.ticket_number }} · {{ selectedCrmSupport.category }}</strong>
                            <p>Sales CRM support request will be linked to this service ticket.</p>
                        </div>
                        <span class="warranty-linked-status">{{ selectedCrmSupport.status }}</span>
                    </div>
                    <label class="block text-sm"
                        >Warranty (optional)<select
                            v-model="ticketForm.warranty_id"
                            class="mt-1 w-full rounded-lg border p-2"
                        >
                            <option value="">No warranty linked</option>
                            <option
                                v-for="w in warrantyOptions"
                                :key="w.id"
                                :value="String(w.id)"
                            >
                                {{ w.warranty_number }} — {{ w.customer_name }}{{ w.serial_number ? ` · S/N ${w.serial_number}` : '' }}
                            </option>
                        </select></label
                    >
                    <div v-if="selectedWarranty" class="warranty-linked-coverage">
                        <span class="warranty-linked-icon"><Icon name="shield-check" :size="16" /></span>
                        <div>
                            <strong>{{ selectedWarranty.warranty_number }}</strong>
                            <p>{{ selectedWarranty.customer_name }} · Coverage {{ moneyDate(selectedWarranty.warranty_start) }} – {{ moneyDate(selectedWarranty.warranty_end) }}</p>
                        </div>
                        <span class="warranty-linked-status">{{ selectedWarranty.status }}</span>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block text-sm"
                            >Customer<select
                                v-model="ticketForm.customer_id"
                                required
                                class="mt-1 w-full rounded-lg border p-2"
                            >
                                <option value="">Select customer</option>
                                <option
                                    v-for="customer in customers"
                                    :key="customer.id"
                                    :value="String(customer.id)"
                                >
                                    {{ customer.name }} ·
                                    {{ customer.phone || 'No phone' }}
                                </option>
                            </select></label
                        ><label class="block text-sm"
                            >Location<select
                                v-model="ticketForm.location_id"
                                required
                                class="mt-1 w-full rounded-lg border p-2"
                            >
                                <option value="">Select location</option>
                                <option
                                    v-for="loc in locations"
                                    :key="loc.id"
                                    :value="String(loc.id)"
                                >
                                    {{ loc.name }}
                                </option>
                            </select></label
                        ><label class="block text-sm"
                            >Priority<select
                                v-model="ticketForm.priority"
                                class="mt-1 w-full rounded-lg border p-2"
                            >
                                <option value="low">Low</option>
                                <option value="normal">Normal</option>
                                <option value="high">High</option>
                                <option value="urgent">Urgent</option>
                            </select></label
                        ><label class="block text-sm"
                            >Assign technician<select
                                v-model="ticketForm.assigned_to"
                                class="mt-1 w-full rounded-lg border p-2"
                            >
                                <option value="">Unassigned</option>
                                <option
                                    v-for="tech in technicians"
                                    :key="tech.id"
                                    :value="String(tech.id)"
                                >
                                    {{ tech.name }}
                                </option>
                            </select></label
                        >
                    </div>
                    <label class="block text-sm"
                        >Received at<input
                            v-model="ticketForm.received_at"
                            type="datetime-local"
                            required
                            class="mt-1 w-full rounded-lg border p-2" /></label
                    ><label class="block text-sm"
                        >Issue description<textarea
                            v-model="ticketForm.issue"
                            required
                            minlength="5"
                            rows="3"
                            class="mt-1 w-full rounded-lg border p-2"
                        ></textarea>
                    </label>
                    </div>
                    <div class="warranty-modal-footer">
                        <button
                            type="button"
                            class="warranty-modal-cancel"
                            @click="showTicket = false"
                        >
                            <Icon name="x" :size="16" /> Cancel</button
                        ><button
                            type="submit"
                            :disabled="saving"
                            class="warranty-modal-submit"
                        >
                            <Icon name="ticket-plus" :size="16" /> {{ saving ? 'Creating…' : 'Create ticket' }}
                        </button>
                    </div>
                </form>
                </div>
            </Teleport>
            <Teleport to="body">
                <div
                    v-if="partsTicket"
                    class="warranty-modal-overlay"
                    role="presentation"
                    tabindex="-1"
                    @click.self="partsTicket = null"
                    @keydown.esc="partsTicket = null"
                >
                <form
                    class="warranty-modal-form warranty-modal-compact"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="warranty-parts-title"
                    @submit.prevent="issuePart"
                >
                    <button type="button" class="warranty-modal-close" aria-label="Close spare part form" @click="partsTicket = null"><Icon name="x" :size="18" /></button>
                    <h2 id="warranty-parts-title" class="text-xl font-bold">
                        Issue spare part — {{ partsTicket.ticket_number }}
                    </h2>
                    <p class="text-sm text-slate-500">
                        The selected part will be issued from this ticket's
                        location inventory.
                    </p>
                    <label class="block text-sm"
                        >Product / variant<select
                            v-model="partForm.product_variant_id"
                            required
                            class="mt-1 w-full rounded-lg border p-2"
                        >
                            <option value="">Select part</option>
                            <option
                                v-for="part in parts"
                                :key="part.id"
                                :value="String(part.id)"
                            >
                                {{ part.label }}
                            </option>
                        </select></label
                    ><label class="block text-sm"
                        >Quantity<input
                            v-model="partForm.quantity"
                            type="number"
                            min="0.0001"
                            step="0.0001"
                            required
                            class="mt-1 w-full rounded-lg border p-2" /></label
                    ><label class="block text-sm"
                        >Notes<textarea
                            v-model="partForm.notes"
                            rows="2"
                            class="mt-1 w-full rounded-lg border p-2"
                        ></textarea>
                    </label>
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-lg border px-4 py-2"
                            @click="partsTicket = null"
                        >
                            Cancel</button
                        ><button
                            :disabled="saving"
                            class="rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white"
                        >
                            Issue part
                        </button>
                    </div>
                </form>
                </div>
            </Teleport>
            <Teleport to="body">
                <div
                    v-if="editingTicket"
                    class="warranty-modal-overlay"
                    role="presentation"
                    tabindex="-1"
                    @click.self="editingTicket = null"
                    @keydown.esc="editingTicket = null"
                >
                <form
                    class="warranty-modal-form warranty-modal-wide"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="warranty-manage-title"
                    @submit.prevent="updateTicket"
                >
                    <button type="button" class="warranty-modal-close" aria-label="Close ticket management" @click="editingTicket = null"><Icon name="x" :size="18" /></button>
                    <h2 id="warranty-manage-title" class="text-xl font-bold">
                        Manage {{ editingTicket.ticket_number }}
                    </h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block text-sm"
                            >Status<select
                                v-model="ticketEdit.status"
                                class="mt-1 w-full rounded-lg border p-2"
                            >
                                <option
                                    v-for="s in editableTicketStatuses"
                                    :key="s"
                                    :value="s"
                                >
                                    {{ s.replaceAll('_', ' ') }}
                                </option>
                            </select></label
                        ><label class="block text-sm"
                            >Priority<select
                                v-model="ticketEdit.priority"
                                class="mt-1 w-full rounded-lg border p-2"
                            >
                                <option
                                    v-for="s in [
                                        'low',
                                        'normal',
                                        'high',
                                        'urgent',
                                    ]"
                                    :key="s"
                                    :value="s"
                                >
                                    {{ s }}
                                </option>
                            </select></label
                        ><label class="block text-sm"
                            >Technician<select
                                v-model="ticketEdit.assigned_to"
                                class="mt-1 w-full rounded-lg border p-2"
                            >
                                <option value="">
                                    Keep current / unassigned
                                </option>
                                <option
                                    v-for="tech in technicians"
                                    :key="tech.id"
                                    :value="String(tech.id)"
                                >
                                    {{ tech.name }}
                                </option>
                            </select></label
                        >
                    </div>
                    <label class="block text-sm"
                        >Diagnosis<textarea
                            v-model="ticketEdit.diagnosis"
                            rows="2"
                            class="mt-1 w-full rounded-lg border p-2"
                        ></textarea></label
                    ><label class="block text-sm"
                        >Resolution (required to resolve/close)<textarea
                            v-model="ticketEdit.resolution"
                            rows="2"
                            class="mt-1 w-full rounded-lg border p-2"
                        ></textarea>
                    </label>
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-lg border px-4 py-2"
                            @click="editingTicket = null"
                        >
                            Cancel</button
                        ><button
                            :disabled="saving"
                            class="rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white"
                        >
                            Save changes
                        </button>
                    </div>
                </form>
                </div>
            </Teleport>
        </div>
    </ErpLayout>
</template>


<style scoped>
.warranty-page {
    width: 100%;
    max-width: 1600px;
    margin: 0 auto;
    padding: clamp(18px, 2.2vw, 32px);
    display: grid;
    gap: 20px;
    color: var(--foreground, #172033);
}
.warranty-hero {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
}
.warranty-heading-block {
    flex: 1 1 520px;
    min-width: 0;
}
.warranty-breadcrumb {
    display: flex;
    align-items: center;
    gap: 9px;
    margin: 0 0 14px;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
    font-weight: 600;
}
.warranty-breadcrumb span:last-child {
    color: var(--foreground, #344054);
}
.warranty-title-line {
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
}
.warranty-title-icon {
    display: grid;
    place-items: center;
    width: 54px;
    height: 54px;
    flex: 0 0 54px;
    border: 1px solid #ccefe1;
    border-radius: 17px;
    background: linear-gradient(145deg, #effcf6, #e2f6ed);
    color: #059669;
}
.warranty-title-line > div { min-width: 0; }
.warranty-title-line > div > p:first-child {
    margin: 0 0 3px;
    color: #059669;
    font-size: 11px;
    font-weight: 750;
    letter-spacing: .19em;
}
.warranty-title-line h1 {
    margin: 0;
    color: var(--foreground, #172033);
    font-size: clamp(25px, 2.2vw, 32px);
    line-height: 1.2;
    font-weight: 760;
    letter-spacing: -.04em;
}
.warranty-title-line > div > p:last-child {
    margin: 6px 0 0;
    color: var(--muted-foreground, #788397);
    font-size: 13px;
    line-height: 1.55;
}
.warranty-header-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px;
}
.warranty-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 43px;
    padding: 0 16px;
    border: 1px solid transparent;
    border-radius: 11px;
    font-size: 13px;
    font-weight: 650;
    white-space: nowrap;
    cursor: pointer;
    transition: background .16s ease, border-color .16s ease, transform .16s ease, box-shadow .16s ease;
}
.warranty-action:focus-visible,
.warranty-tab:focus-visible,
.warranty-filter-control:focus-visible {
    outline: 3px solid #10b98135;
    outline-offset: 2px;
}
.warranty-action-primary {
    color: #fff;
    background: #059669;
    border-color: #059669;
    box-shadow: 0 5px 14px #05966920;
}
.warranty-action-primary:hover {
    background: #047857;
    border-color: #047857;
    transform: translateY(-1px);
}
.warranty-action-secondary,
.warranty-refresh-action {
    color: var(--foreground, #344054);
    background: var(--card, #fff);
    border-color: var(--border, #dfe5ef);
}
.warranty-action-secondary {
    color: #047857;
    border-color: #b7ead6;
    background: #f7fdf9;
}
.warranty-action-secondary:hover,
.warranty-refresh-action:hover {
    background: var(--muted, #f8fafc);
    border-color: #a7d9c5;
}
.warranty-alert {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 13px 15px;
    border-radius: 13px;
    font-size: 13px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}
.warranty-alert-error {
    color: #be123c;
    border: 1px solid #fecdd3;
    background: #fff1f2;
}
.warranty-alert-success {
    color: #047857;
    border: 1px solid #a7f3d0;
    background: #ecfdf5;
}
.warranty-alert-dismiss {
    display: grid; place-items: center; flex: 0 0 28px; width: 28px; height: 28px;
    margin: -4px -5px -4px auto; border: 1px solid currentColor; border-radius: 8px;
    background: transparent; opacity: .65; cursor: pointer;
}
.warranty-alert-dismiss:hover { opacity: 1; background: rgba(255,255,255,.55); }
.warranty-metrics-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}
.warranty-metric-card {
    min-width: 0;
    padding: 19px 20px;
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 17px;
    background: var(--card, #fff);
    box-shadow: 0 6px 20px #10204005;
    transition: transform .16s ease, box-shadow .16s ease;
}
.warranty-metric-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 12px 28px #1020400c;
}
.warranty-metric-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.warranty-metric-top > span:first-child {
    color: var(--muted-foreground, #788397);
    font-size: 12px;
    font-weight: 650;
}
.warranty-metric-icon {
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    flex: 0 0 40px;
    border-radius: 13px;
}
.warranty-metric-icon.icon-blue {
    color: #2563eb; background: #eff6ff; border: 1px solid #dbeafe;
}
.warranty-metric-icon.icon-green {
    color: #059669; background: #ecfdf5; border: 1px solid #d1fae5;
}
.warranty-metric-icon.icon-amber {
    color: #b7791f; background: #fffbeb; border: 1px solid #fef3c7;
}
.warranty-metric-card > strong {
    display: block;
    margin-top: 12px;
    color: var(--foreground, #172033);
    font-size: 29px;
    line-height: 1.15;
    font-weight: 760;
    letter-spacing: -.035em;
    font-variant-numeric: tabular-nums;
}
.warranty-metric-card > small {
    display: block;
    margin-top: 7px;
    color: var(--muted-foreground, #98a2b3);
    font-size: 11px;
}
.warranty-register-panel {
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 18px;
    background: var(--card, #fff);
    box-shadow: 0 8px 24px #10204006;
}
.warranty-register-toolbar {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    gap: 12px;
    padding: 17px 20px;
    border-bottom: 1px solid var(--border, #e8edf4);
    background: var(--card, #fff);
}
.warranty-tabs {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
}
.warranty-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 40px;
    padding: 0 14px;
    border: 1px solid transparent;
    border-radius: 10px;
    color: var(--muted-foreground, #667085);
    background: var(--muted, #f5f7fa);
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: .15s ease;
}
.warranty-tab.bg-emerald-600 {
    color: #fff;
    background: #059669;
    border-color: #059669;
    box-shadow: 0 4px 10px #05966920;
}
.warranty-tab:not(.bg-emerald-600):hover {
    color: var(--foreground, #344054);
    background: #eef2f6;
}
.warranty-filter-controls {
    display: grid;
    grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1fr) auto;
    align-items: center;
    gap: 9px;
    width: 100%;
    min-width: 0;
}
.warranty-filter-control {
    width: 100%;
    min-width: 0;
    min-height: 41px;
    padding: 9px 12px;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 10px;
    color: var(--foreground, #344054);
    background: var(--background, #fff);
    font-size: 12px;
    outline: none;
    transition: border-color .15s ease, box-shadow .15s ease;
}
.warranty-filter-control::placeholder {
    color: #98a2b3;
}
.warranty-filter-control:focus {
    border-color: #34b58a;
    box-shadow: 0 0 0 3px #05966916;
}
.warranty-refresh-action {
    min-height: 41px;
    padding-inline: 13px;
}
.warranty-table-scroll {
    width: 100%;
    max-width: 100%;
    overflow-x: auto;
    overscroll-behavior-x: contain;
}
.warranty-table {
    width: 100%;
    min-width: 920px;
    border-collapse: separate;
    border-spacing: 0;
    text-align: left;
    font-size: 12px;
}
.warranty-table-head {
    color: var(--muted-foreground, #788397);
    background: var(--muted, #f5f7fa);
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .065em;
    text-transform: uppercase;
}
.warranty-table th {
    padding: 13px 16px;
    white-space: nowrap;
}
.warranty-table-body tr {
    background: var(--card, #fff);
    transition: background .14s ease;
}
.warranty-table-body tr:hover {
    background: color-mix(in srgb, var(--muted, #f8fafc) 65%, transparent);
}
.warranty-table-body td {
    padding: 14px 16px;
    border-top: 1px solid var(--border, #edf0f5);
    color: var(--foreground, #344054);
    vertical-align: middle;
}
.warranty-table-body td p {
    margin-top: 4px;
    color: var(--muted-foreground, #8792a2);
    font-size: 11px;
}
.warranty-table-body td .rounded-full {
    display: inline-flex;
    align-items: center;
    white-space: nowrap;
}
.warranty-table-body button {
    min-height: 32px;
    padding: 0 10px;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 8px;
    color: var(--foreground, #344054);
    background: var(--card, #fff);
    font-size: 11px;
    font-weight: 650;
    transition: .15s ease;
}
.warranty-table-body button:hover {
    border-color: #a7d9c5;
    color: #047857;
    background: #f3fbf7;
}
.warranty-page .warranty-modal-form {
    max-height: calc(100dvh - 32px);
    overflow-y: auto;
    border: 1px solid var(--border, #e5eaf1);
    border-radius: 18px;
    background: var(--card, #fff);
    color: var(--foreground, #172033);
}
.warranty-modal-form input,
.warranty-modal-form select,
.warranty-modal-form textarea {
    width: 100%;
    min-height: 41px;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 10px;
    background: var(--background, #fff);
    color: var(--foreground, #172033);
}
.warranty-modal-form button {
    min-height: 39px;
    border-radius: 9px;
}
.warranty-linked-coverage {
    display: flex; align-items: center; gap: 11px;
    margin: 0 28px; padding: 12px 14px;
    border: 1px solid #cfe9dc; border-radius: 12px;
    background: #f3fbf6; color: #244b3b;
}
.warranty-linked-icon {
    display: grid; place-items: center; flex: 0 0 34px; width: 34px; height: 34px;
    border-radius: 10px; background: #e2f5e9; color: #078765;
}
.warranty-linked-coverage strong { display: block; font-size: 12px; }
.warranty-linked-coverage p { margin-top: 3px; color: #6d8177; font-size: 11px; }
.warranty-linked-status {
    margin-left: auto; padding: 4px 8px; border-radius: 999px;
    background: #e1f5e8; color: #08784f; font-size: 10px; font-weight: 750;
    text-transform: uppercase;
}
.dark .warranty-linked-coverage { border-color: #315345; background: #142a22; color: #d7f5e4; }
.dark .warranty-linked-coverage p { color: #9ab7a8; }
.dark .warranty-linked-icon { background: #1e3c30; color: #76d5a4; }
.dark .warranty-linked-status { background: #214634; color: #a6edc4; }
.warranty-pagination {
    display: flex; align-items: center; justify-content: space-between;
    gap: 14px; flex-wrap: wrap; padding: 14px 18px;
    border-top: 1px solid var(--border, #e8edf4);
    color: var(--muted-foreground, #788397); font-size: 12px;
}
.warranty-pagination-actions { display: flex; align-items: center; gap: 10px; }
.warranty-pagination-actions button {
    min-height: 35px; padding: 0 12px; border: 1px solid var(--border, #dfe5ef);
    border-radius: 9px; background: var(--card, #fff); color: var(--foreground, #344054);
    font-size: 12px; font-weight: 650;
}
.warranty-pagination-actions button:disabled { opacity: .45; cursor: not-allowed; }
.warranty-pagination-actions strong { color: var(--foreground, #344054); font-variant-numeric: tabular-nums; }
@media (max-width: 1100px) {
    .warranty-page { padding: 20px; }
    .warranty-filter-controls {
        grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr) minmax(0, 1fr);
    }
    .warranty-refresh-action { justify-self: start; }
}
@media (max-width: 760px) {
    .warranty-page { padding: 16px; gap: 16px; }
    .warranty-hero {
        align-items: flex-start;
        flex-direction: column;
    }
    .warranty-header-actions { width: 100%; }
    .warranty-header-actions .warranty-action { flex: 1 1 auto; }
    .warranty-metrics-grid { grid-template-columns: 1fr; gap: 10px; }
    .warranty-metric-card { padding: 16px; }
    .warranty-register-toolbar { padding: 15px; }
    .warranty-filter-controls {
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    }
    .warranty-search-control { grid-column: 1 / -1; }
    .warranty-refresh-action { width: 100%; grid-column: 1 / -1; }
}
@media (max-width: 460px) {
    .warranty-title-line { align-items: flex-start; gap: 10px; }
    .warranty-title-icon { width: 45px; height: 45px; flex-basis: 45px; }
    .warranty-title-line h1 { font-size: 24px; }
    .warranty-title-line > div > p:last-child { font-size: 12px; }
    .warranty-header-actions { flex-direction: column; align-items: stretch; }
    .warranty-header-actions .warranty-action { width: 100%; }
    .warranty-filter-controls { grid-template-columns: 1fr; }
    .warranty-search-control { grid-column: auto; }
    .warranty-refresh-action { grid-column: auto; }
    .warranty-tabs { display: grid; grid-template-columns: 1fr 1fr; width: 100%; }
    .warranty-tab { padding-inline: 8px; }
    .warranty-alert { font-size: 12px; }
}

.warranty-row-action {
    min-height: 32px; padding: 0 11px; border: 1px solid var(--border, #dfe5ef);
    border-radius: 9px; background: var(--card, #fff); color: #08785b;
    font-size: 11px; font-weight: 700; white-space: nowrap;
}
.warranty-row-action:hover { border-color: #a7d9c5; background: #effaf4; }
.warranty-detail-dialog {
    position: relative; width: min(100%, 760px); max-height: 90dvh; overflow: auto;
    border: 1px solid #e3eae7; border-radius: 22px; background: #fff; color: #17232d;
    box-shadow: 0 30px 90px rgba(4,15,25,.30); animation: warranty-dialog-in .2s ease-out;
}
.warranty-detail-head {
    position: sticky; top: 0; z-index: 2; display: flex; justify-content: space-between;
    gap: 20px; padding: 25px 76px 20px 27px; border-bottom: 1px solid #e7eeea;
    background: linear-gradient(112deg,#effaf4,#fff 76%);
}
.warranty-detail-eyebrow { color: #078765; font-size: 10px; font-weight: 800; letter-spacing: .16em; }
.warranty-detail-head h2 { margin-top: 5px; color: #17232d; font-size: 21px; font-weight: 760; }
.warranty-detail-head p { margin-top: 5px; color: #71808b; font-size: 12px; }
.warranty-detail-grid { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 12px; padding: 23px 27px; }
.warranty-detail-grid > div { min-width: 0; padding: 13px 14px; border: 1px solid #e8eeeb; border-radius: 12px; background: #fbfdfc; }
.warranty-detail-grid span { display: block; color: #82908a; font-size: 10px; font-weight: 750; letter-spacing: .06em; text-transform: uppercase; }
.warranty-detail-grid strong { display: block; margin-top: 5px; color: #25352e; font-size: 13px; overflow-wrap: anywhere; }
.warranty-detail-grid small { display: block; margin-top: 3px; color: #82908a; font-size: 11px; }
.warranty-detail-grid p { margin-top: 6px; color: #52645b; font-size: 12px; line-height: 1.6; white-space: pre-wrap; }
.warranty-detail-wide { grid-column: 1 / -1; }
.warranty-detail-footer { display: flex; justify-content: flex-end; padding: 14px 25px; border-top: 1px solid #e7eeea; background: #fff; }
.dark .warranty-detail-dialog { border-color: #2a3942; background: #111b24; color: #e7eef1; }
.dark .warranty-detail-head { border-color: #2a3942; background: linear-gradient(112deg,#142a25,#111b24 76%); }
.dark .warranty-detail-head h2 { color: #e7eef1; }
.dark .warranty-detail-head p { color: #9aabb2; }
.dark .warranty-detail-grid > div { border-color: #34464e; background: #17242d; }
.dark .warranty-detail-grid strong { color: #e7eef1; }
.dark .warranty-detail-grid p { color: #b4c5c2; }
.dark .warranty-detail-footer { border-color: #2a3942; background: #111b24; }
@media (max-width:680px) {
    .warranty-detail-dialog { width: 100%; max-height: 94dvh; border-radius: 18px; }
    .warranty-detail-head { padding: 21px 62px 17px 18px; }
    .warranty-detail-grid { grid-template-columns: 1fr; padding: 17px; }
    .warranty-detail-wide { grid-column: auto; }
}
/* Premium Warranty & Service dialog system — aligned with Sales / Inventory / Customers */
.warranty-modal-overlay {
    position: fixed; inset: 0; z-index: 1200;
    display: flex; align-items: center; justify-content: center;
    padding: clamp(12px, 2.4vw, 32px); overflow-y: auto;
    overscroll-behavior: contain; background: rgba(8, 17, 29, .68);
    -webkit-backdrop-filter: blur(11px) saturate(112%);
    backdrop-filter: blur(11px) saturate(112%);
    animation: warranty-overlay-in .16s ease-out;
}
.warranty-modal-form {
    position: relative; display: grid; grid-template-rows: auto minmax(0, 1fr) auto;
    gap: 0; width: min(100%, 860px); max-height: min(92dvh, 900px); min-height: 0;
    margin: auto; padding: 0; overflow: hidden; overscroll-behavior: contain;
    border: 1px solid #e3eae7; border-radius: 23px;
    background: #fff !important; color: #17232d !important;
    box-shadow: 0 30px 90px rgba(4,15,25,.30), 0 5px 18px rgba(4,15,25,.11);
    scrollbar-width: thin; scrollbar-color: #cbd8d3 transparent;
    animation: warranty-dialog-in .2s cubic-bezier(.2,.75,.25,1);
}
.warranty-modal-wide { width: min(100%, 900px); }
.warranty-modal-compact { width: min(100%, 700px); }
.warranty-modal-form > div:first-of-type,
.warranty-modal-form > h2:first-of-type {
    position: relative; top: auto; z-index: 3; flex: 0 0 auto;
    padding: 27px 76px 20px 29px; margin: 0;
    border-bottom: 1px solid #e7eeea;
    background: linear-gradient(112deg, #effaf4 0%, #fff 76%);
    color: #17232d;
}
.warranty-modal-form > div:first-of-type h2,
.warranty-modal-form > h2:first-of-type {
    color: #17232d; font-size: clamp(19px,2vw,23px);
    line-height: 1.28; font-weight: 760; letter-spacing: -.025em;
}
.warranty-modal-form > div:first-of-type p { margin-top: 6px; color: #71808b; font-size: 13px; line-height: 1.55; }
.warranty-modal-body {
    min-height: 0; overflow-y: auto; overflow-x: hidden;
    overscroll-behavior: contain; scrollbar-gutter: stable;
    padding: 22px 29px 25px;
    display: flex; flex-direction: column; gap: 17px;
    scrollbar-width: thin; scrollbar-color: #c5d5ce transparent;
}
.warranty-modal-body > * { min-width: 0; margin-inline: 0 !important; }
.warranty-modal-body::-webkit-scrollbar { width: 7px; }
.warranty-modal-body::-webkit-scrollbar-track { background: transparent; }
.warranty-modal-body::-webkit-scrollbar-thumb { border: 2px solid transparent; border-radius: 999px; background: #c5d5ce; background-clip: padding-box; }
.warranty-modal-body::-webkit-scrollbar-thumb:hover { background: #8da99b; background-clip: padding-box; }
.warranty-modal-footer {
    position: relative; bottom: auto; z-index: 3; display: flex;
    justify-content: flex-end; gap: 10px; flex: 0 0 auto;
    margin: 0 !important; padding: 15px 25px;
    border-top: 1px solid #e7eeea; background: #fff !important;
    box-shadow: 0 -8px 18px rgba(15,31,42,.035);
}
.warranty-modal-close {
    position: absolute; top: 19px; right: 20px; z-index: 5;
    display: grid; place-items: center; width: 43px; height: 43px;
    padding: 0; border: 1px solid #e1e8e5 !important;
    border-radius: 13px !important; background: #fff !important;
    color: #66747d !important; cursor: pointer;
    transition: background .16s ease,border-color .16s ease,color .16s ease,transform .16s ease;
}
.warranty-modal-close:hover { border-color: #b9dfcf !important; background: #effaf4 !important; color: #078765 !important; transform: translateY(-1px); }
.warranty-modal-close:focus-visible { outline: 3px solid rgba(7,135,101,.18); outline-offset: 2px; }
.warranty-modal-form input,.warranty-modal-form select,.warranty-modal-form textarea {
    width: 100%; min-height: 44px; padding: 10px 13px;
    border: 1px solid #e0e8e5 !important; border-radius: 11px !important;
    background: #fff !important; color: #17232d !important; font-size: 13px;
    box-shadow: inset 0 1px 1px rgba(15,31,42,.02);
    transition: border-color .16s ease,box-shadow .16s ease;
}
.warranty-modal-form textarea { min-height: 90px; resize: vertical; }
.warranty-modal-form input:focus,.warranty-modal-form select:focus,.warranty-modal-form textarea:focus {
    outline: none; border-color: #07966e !important; box-shadow: 0 0 0 3px rgba(7,150,110,.12) !important;
}
.warranty-modal-form label { color: #34434b; font-size: 12px; font-weight: 650; line-height: 1.5; }
.warranty-modal-form button:not(.warranty-modal-close) { min-height: 42px; padding: 0 16px; border-radius: 11px !important; font-size: 12px; font-weight: 700; }
.warranty-modal-form button:disabled { cursor: not-allowed; opacity: .58; }
.dark .warranty-modal-form { border-color: #2a3942; background: #111b24 !important; color: #e7eef1 !important; }
.dark .warranty-modal-form > div:first-of-type,.dark .warranty-modal-form > h2:first-of-type { border-color: #2a3942; background: linear-gradient(112deg,#142a25,#111b24 76%); color: #e7eef1; }
.dark .warranty-modal-form > div:first-of-type h2,.dark .warranty-modal-form > h2:first-of-type { color: #e7eef1; }
.dark .warranty-modal-form > div:first-of-type p { color: #9aabb2; }
.dark .warranty-modal-form label { color: #d4e0e3; }
.dark .warranty-modal-form input,.dark .warranty-modal-form select,.dark .warranty-modal-form textarea { border-color: #34464e !important; background: #17242d !important; color: #e7eef1 !important; }
.dark .warranty-modal-close { border-color: #34464e !important; background: #1a2932 !important; color: #a9b8bd !important; }
.dark .warranty-modal-footer { border-color: #2a3942; background: #111b24 !important; }
 .warranty-badge { display:inline-flex; align-items:center; justify-content:center; max-width:100%; border:1px solid transparent; border-radius:999px; padding:5px 10px; font-size:11px; font-weight:750; line-height:1.2; text-transform:capitalize; white-space:nowrap; }
.warranty-badge-info { color:#075985; background:#e0f2fe; border-color:#bae6fd; }
.warranty-badge-neutral { color:#475569; background:#f1f5f9; border-color:#e2e8f0; }
.warranty-badge-warning { color:#92400e; background:#fef3c7; border-color:#fde68a; }
.warranty-badge-danger { color:#b91c1c; background:#fee2e2; border-color:#fecaca; }
.warranty-badge-violet { color:#6d28d9; background:#ede9fe; border-color:#ddd6fe; }
.warranty-badge-primary { color:#1d4ed8; background:#dbeafe; border-color:#bfdbfe; }
.warranty-badge-success { color:#047857; background:#d1fae5; border-color:#a7f3d0; }
.warranty-issue-badge { display:inline-block; max-width:230px; overflow:hidden; padding:5px 9px; border:1px solid #dbeafe; border-radius:8px; background:#eff6ff; color:#1e40af; font-size:11px; font-weight:650; text-overflow:ellipsis; white-space:nowrap; vertical-align:middle; }
.warranty-modal-cancel,.warranty-modal-submit { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-width:116px; min-height:44px; padding:0 17px !important; border-radius:11px !important; font-size:12px; font-weight:750; transition:background .16s ease,border-color .16s ease,transform .16s ease; }
.warranty-modal-cancel { border:1px solid #d5dedb !important; background:#fff !important; color:#475569 !important; }
.warranty-modal-cancel:hover { border-color:#aabbb4 !important; background:#f8faf9 !important; }
.warranty-modal-submit { border:1px solid #078765 !important; background:#07966e !important; color:#fff !important; box-shadow:0 5px 12px rgba(7,150,110,.16); }
.warranty-modal-submit:hover:not(:disabled) { background:#067b5b !important; transform:translateY(-1px); }
.warranty-row-action { display:inline-flex; align-items:center; justify-content:center; width:36px; height:36px; padding:0 !important; border:1px solid #e2e8f0 !important; border-radius:10px !important; background:#fff !important; color:#475569 !important; cursor:pointer; }
.warranty-row-action:hover { border-color:#a7d9c5 !important; background:#effaf4 !important; color:#078765 !important; }
.dark .warranty-badge-info { color:#7dd3fc; background:#082f49; border-color:#075985; }
.dark .warranty-badge-neutral { color:#cbd5e1; background:#1e293b; border-color:#334155; }
.dark .warranty-badge-warning { color:#fcd34d; background:#451a03; border-color:#92400e; }
.dark .warranty-badge-danger { color:#fca5a5; background:#450a0a; border-color:#991b1b; }
.dark .warranty-badge-violet { color:#c4b5fd; background:#2e1065; border-color:#6d28d9; }
.dark .warranty-badge-primary { color:#93c5fd; background:#172554; border-color:#1d4ed8; }
.dark .warranty-badge-success { color:#6ee7b7; background:#022c22; border-color:#047857; }
.dark .warranty-issue-badge { color:#bfdbfe; background:#172554; border-color:#1d4ed8; }
.dark .warranty-modal-cancel,.dark .warranty-row-action { border-color:#34464e !important; background:#17242d !important; color:#d4e0e3 !important; }
.dark .warranty-modal-submit { border-color:#078765 !important; background:#07966e !important; color:#fff !important; }
@keyframes warranty-overlay-in { from { opacity: 0; } to { opacity: 1; } }
@keyframes warranty-dialog-in { from { opacity: 0; transform: translateY(8px) scale(.99); } to { opacity: 1; transform: translateY(0) scale(1); } }
@media (max-width:680px) {
    .warranty-modal-overlay { align-items: flex-end; padding: 8px; }
    .warranty-modal-form,.warranty-modal-wide,.warranty-modal-compact { width: 100%; max-height: 94dvh; border-radius: 19px; gap: 14px; }
    .warranty-modal-form > div:first-of-type,.warranty-modal-form > h2:first-of-type { padding: 22px 66px 17px 18px; }
    .warranty-modal-close { top: 14px; right: 14px; width: 39px; height: 39px; }
    .warranty-modal-body { padding: 17px 18px 20px; gap: 14px; }
    .warranty-modal-footer { padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); }
}
@media (prefers-reduced-motion:reduce) { .warranty-modal-overlay,.warranty-modal-form { animation:none; } }

</style>

