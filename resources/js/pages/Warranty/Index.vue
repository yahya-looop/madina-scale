<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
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
    technicians = ref<Technician[]>([]),
    parts = ref<PartOption[]>([]),
    customers = ref<CustomerOption[]>([]);
const search = ref(''),
    locationId = ref('');
const showWarranty = ref(false),
    showTicket = ref(false),
    editingTicket = ref<Ticket | null>(null),
    partsTicket = ref<Ticket | null>(null);
const warrantyForm = reactive({
    sales_order_item_id: '',
    serial_number: '',
    warranty_months: '12',
    warranty_start: new Date().toISOString().slice(0, 10),
    notes: '',
});
const ticketForm = reactive({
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
const selectedItem = computed(
    () =>
        orderItems.value.find(
            (x) => String(x.id) === warrantyForm.sales_order_item_id,
        ) ?? null,
);
const selectedWarranty = computed(
    () =>
        warranties.value.find((x) => String(x.id) === ticketForm.warranty_id) ??
        null,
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
        q.set('per_page', '100');
        if (search.value.trim()) q.set('search', search.value.trim());
        if (locationId.value) q.set('location_id', locationId.value);

        const [recordsResult, optionsResult] = await Promise.allSettled([
            api<{
                warranties: { data: Warranty[]; meta?: { total?: number } };
                tickets: { data: Ticket[]; meta?: { total?: number } };
                summary?: {
                    total_warranties?: number;
                    total_tickets?: number;
                    in_repair?: number;
                };
            }>(`/api/v1/backend/warranty-service?${q}`),
            api<{
                locations: Location[];
                order_items: OrderItemOption[];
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
        warranty_id: '',
        customer_id: '',
        location_id: '',
        issue: '',
        priority: 'normal',
        assigned_to: '',
        received_at: new Date().toISOString().slice(0, 16),
    });
    showTicket.value = true;
}
async function saveTicket(): Promise<void> {
    saving.value = true;
    error.value = '';
    try {
        await api('/api/v1/backend/warranty-service/tickets', {
            method: 'POST',
            body: JSON.stringify({
                ...ticketForm,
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
onMounted(load);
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
            >
                <Icon name="alert-circle" :size="18" />
                <span>{{ error }}</span>
            </div>
            <div
                v-if="success"
                class="warranty-alert warranty-alert-success"
            >
                <Icon name="check-circle" :size="18" />
                <span>{{ success }}</span>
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
                            @click="tab = 'warranties'"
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
                            @click="tab = 'tickets'"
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
                            @keyup.enter="load"
                        /><select
                            v-model="locationId"
                            class="warranty-filter-control"
                            @change="load"
                        >
                            <option value="">All accessible locations</option>
                            <option
                                v-for="loc in locations"
                                :key="loc.id"
                                :value="String(loc.id)"
                            >
                                {{ loc.name }}
                            </option></select
                        ><button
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
                            </tr>
                            <tr v-if="!warranties.length">
                                <td
                                    colspan="6"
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
                                        }}
                                    </p>
                                </td>
                                <td class="max-w-sm px-4 py-3">
                                    {{ t.issue }}
                                </td>
                                <td class="px-4 py-3">
                                    {{ t.technician_name || 'Unassigned' }}
                                </td>
                                <td class="px-4 py-3 capitalize">
                                    {{ t.priority }}
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        class="rounded-full bg-slate-100 px-2 py-1 text-xs"
                                        >{{
                                            t.status.replaceAll('_', ' ')
                                        }}</span
                                    >
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex gap-1">
                                        <button
                                            v-if="
                                                props.canUpdate ||
                                                props.canProcess
                                            "
                                            class="rounded-lg border px-3 py-1.5 text-xs font-semibold"
                                            @click="editTicket(t)"
                                        >
                                            Manage</button
                                        ><button
                                            v-if="
                                                props.canProcess &&
                                                ![
                                                    'resolved',
                                                    'closed',
                                                    'rejected',
                                                ].includes(t.status)
                                            "
                                            class="rounded-lg border px-3 py-1.5 text-xs font-semibold"
                                            @click="openParts(t)"
                                        >
                                            Parts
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
            </section>
            <div
                v-if="showWarranty"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4"
            >
                <form
                    class="warranty-modal-form w-full max-w-xl space-y-4 rounded-2xl bg-white p-6 shadow-xl"
                    @submit.prevent="saveWarranty"
                >
                    <div>
                        <h2 class="text-xl font-bold">
                            Register product warranty
                        </h2>
                        <p class="text-sm text-slate-500">
                            Only fulfilled/completed sales order items are
                            eligible.
                        </p>
                    </div>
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
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-lg border px-4 py-2"
                            @click="showWarranty = false"
                        >
                            Cancel</button
                        ><button
                            :disabled="saving"
                            class="rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white"
                        >
                            Save warranty
                        </button>
                    </div>
                </form>
            </div>
            <div
                v-if="showTicket"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4"
            >
                <form
                    class="warranty-modal-form w-full max-w-xl space-y-4 rounded-2xl bg-white p-6 shadow-xl"
                    @submit.prevent="saveTicket"
                >
                    <h2 class="text-xl font-bold">Create service ticket</h2>
                    <label class="block text-sm"
                        >Warranty (optional)<select
                            v-model="ticketForm.warranty_id"
                            class="mt-1 w-full rounded-lg border p-2"
                        >
                            <option value="">No warranty linked</option>
                            <option
                                v-for="w in warranties"
                                :key="w.id"
                                :value="String(w.id)"
                            >
                                {{ w.warranty_number }} — {{ w.customer_name }}
                            </option>
                        </select></label
                    >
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
                    <div class="flex justify-end gap-2">
                        <button
                            type="button"
                            class="rounded-lg border px-4 py-2"
                            @click="showTicket = false"
                        >
                            Cancel</button
                        ><button
                            :disabled="saving"
                            class="rounded-lg bg-emerald-600 px-4 py-2 font-semibold text-white"
                        >
                            Create ticket
                        </button>
                    </div>
                </form>
            </div>
            <div
                v-if="partsTicket"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4"
            >
                <form
                    class="warranty-modal-form w-full max-w-lg space-y-4 rounded-2xl bg-white p-6 shadow-xl"
                    @submit.prevent="issuePart"
                >
                    <h2 class="text-xl font-bold">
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
            <div
                v-if="editingTicket"
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4"
            >
                <form
                    class="warranty-modal-form w-full max-w-xl space-y-4 rounded-2xl bg-white p-6 shadow-xl"
                    @submit.prevent="updateTicket"
                >
                    <h2 class="text-xl font-bold">
                        Manage {{ editingTicket.ticket_number }}
                    </h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block text-sm"
                            >Status<select
                                v-model="ticketEdit.status"
                                class="mt-1 w-full rounded-lg border p-2"
                            >
                                <option
                                    v-for="s in [
                                        'open',
                                        'diagnosing',
                                        'waiting_parts',
                                        'in_repair',
                                        'resolved',
                                        'closed',
                                        'rejected',
                                    ]"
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
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    flex-wrap: wrap;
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
    grid-template-columns: minmax(220px, 1.4fr) minmax(180px, 1fr) auto;
    align-items: center;
    gap: 9px;
    min-width: min(100%, 590px);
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
@media (max-width: 1100px) {
    .warranty-page { padding: 20px; }
    .warranty-register-toolbar { align-items: stretch; }
    .warranty-filter-controls { min-width: 100%; }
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
    .warranty-refresh-action { width: 100%; }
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
    .warranty-tabs { display: grid; grid-template-columns: 1fr 1fr; width: 100%; }
    .warranty-tab { padding-inline: 8px; }
    .warranty-alert { font-size: 12px; }
}
</style>

