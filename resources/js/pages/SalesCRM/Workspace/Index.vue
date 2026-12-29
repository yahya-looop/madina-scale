<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import ProductGlobalToastStack from '@/components/products/ProductGlobalToastStack.vue';
import { useProductToasts } from '@/composables/useProductToasts';

type WorkspaceMode = 'feedback' | 'returns' | 'support';
type RecordRow = Record<string, any>;

const props = withDefaults(defineProps<{
    mode: WorkspaceMode;
    userName?: string;
    userEmail?: string;
    canCreate?: boolean;
    canUpdate?: boolean;
    canCreateService?: boolean;
}>(), {
    userName: '',
    userEmail: '',
    canCreate: false,
    canUpdate: false,
    canCreateService: false,
});

const pageMeta = computed(() => ({
    feedback: {
        title: 'Customer Feedback',
        subtitle: 'Monitor the post-delivery experience, capture product and service feedback, and schedule customer follow-ups.',
        endpoint: '/api/v1/backend/crm/feedback/orders',
        section: 'Post-delivery quality',
    },
    returns: {
        title: 'Returns & Cancellations',
        subtitle: 'Review returned and cancelled orders, refund amounts, reasons and the latest order outcomes.',
        endpoint: '/api/v1/backend/crm/returns-cancellations',
        section: 'Order outcomes',
    },
    support: {
        title: 'Customer Support',
        subtitle: 'Manage delivered-order issues, service requests and customer support through resolution.',
        endpoint: '/api/v1/backend/crm/support',
        section: 'Customer care',
    },
}[props.mode]));

const loading = ref(false);
const saving = ref(false);
const { toasts, notify: pushToast, dismissToast } = useProductToasts();
const search = ref('');
const status = ref('all');
const priority = ref('all');
const page = ref(1);
const lastPage = ref(1);
const total = ref(0);
const rows = ref<RecordRow[]>([]);
const stats = ref<Record<string, number>>({});
const members = ref<RecordRow[]>([]);
const orders = ref<RecordRow[]>([]);
const modal = ref(false);
const historyOpen = ref(false);
const selected = ref<RecordRow | null>(null);
const history = ref<RecordRow[]>([]);
const ticketDetail = ref<RecordRow | null>(null);
const formError = ref('');
let searchTimer: ReturnType<typeof setTimeout> | undefined;

const feedbackForm = reactive({
    rating: 5,
    outcome: 'answered',
    sentiment: 'positive',
    feedback: '',
    issue_notes: '',
    contacted_at: localDateTime(),
    next_follow_up_at: '',
});
const ticketForm = reactive({
    sales_order_id: '',
    subject: '',
    description: '',
    category: 'general',
    priority: 'normal',
    assigned_to: '',
});
const updateForm = reactive({
    status: 'open',
    priority: 'normal',
    assigned_to: '',
    note: '',
    resolution: '',
});

function localDateTime() {
    const date = new Date();
    date.setMinutes(date.getMinutes() - date.getTimezoneOffset());
    return date.toISOString().slice(0, 16);
}
function csrfHeaders() {
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
    };
}
async function parseError(response: Response) {
    try {
        const payload = await response.json();
        return payload.message || Object.values(payload.errors || {}).flat().join(' ') || 'Request failed.';
    } catch {
        return 'Request failed. Please try again.';
    }
}
function notify(message: string, isError = false) {
    pushToast(isError ? 'error' : 'success', message);
}
async function load() {
    loading.value = true;
    try {
        const query = new URLSearchParams({ search: search.value, page: String(page.value) });
        if (props.mode === 'support') {
            if (status.value !== 'all') query.set('status', status.value);
            if (priority.value !== 'all') query.set('priority', priority.value);
        }
        const response = await fetch(`${pageMeta.value.endpoint}?${query}`, {
            headers: csrfHeaders(),
            credentials: 'same-origin',
            cache: 'no-store',
        });
        if (!response.ok) throw new Error(await parseError(response));
        const payload = await response.json();
        const paginator = payload.data;
        rows.value = Array.isArray(paginator?.data) ? paginator.data : (Array.isArray(paginator) ? paginator : []);
        total.value = paginator?.total ?? rows.value.length;
        lastPage.value = paginator?.last_page ?? 1;
        stats.value = payload.stats || {};
        members.value = payload.members || [];
        orders.value = payload.orders || [];
    } catch (cause) {
        notify(cause instanceof Error ? cause.message : 'Could not load records.', true);
        rows.value = [];
    } finally {
        loading.value = false;
    }
}
watch([search, status, priority], () => {
    page.value = 1;
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(load, 250);
});
watch(page, load);
onMounted(load);
onBeforeUnmount(() => {
    if (searchTimer) clearTimeout(searchTimer);
});

const statCards = computed(() => props.mode === 'feedback'
    ? [
        { label: 'Delivered orders', value: stats.value.delivered ?? 0, icon: 'package-check', tone: 'blue', note: 'Eligible for follow-up' },
        { label: 'Calls today', value: stats.value.called ?? 0, icon: 'phone-call', tone: 'green', note: 'Customer touchpoints' },
        { label: 'Follow-ups due', value: stats.value.follow_up ?? 0, icon: 'calendar-clock', tone: 'amber', note: 'Need attention' },
    ]
    : props.mode === 'returns'
        ? [
            { label: 'Return records', value: stats.value.returns ?? 0, icon: 'package-x', tone: 'amber', note: 'Registered returns' },
            { label: 'Cancelled orders', value: stats.value.cancelled ?? 0, icon: 'ban', tone: 'rose', note: 'Cancelled transactions' },
        ]
        : [
            { label: 'Open / in progress', value: stats.value.open ?? 0, icon: 'headset', tone: 'blue', note: 'Active support cases' },
            { label: 'Waiting customer', value: stats.value.waiting ?? 0, icon: 'clock-3', tone: 'amber', note: 'Customer response pending' },
            { label: 'Resolved', value: stats.value.resolved ?? 0, icon: 'check-check', tone: 'green', note: 'Resolved cases' },
            { label: 'Urgent', value: stats.value.urgent ?? 0, icon: 'alert-triangle', tone: 'rose', note: 'Priority attention' },
        ]);
const hasFilters = computed(() => search.value.trim() !== '' || status.value !== 'all' || priority.value !== 'all');

function money(value: unknown) {
    return new Intl.NumberFormat('en-BD', { style: 'currency', currency: 'BDT', maximumFractionDigits: 0 }).format(Number(value || 0));
}
function date(value: unknown) {
    return value ? new Date(String(value)).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) : '—';
}
function stamp(value: unknown) {
    return value ? new Date(String(value)).toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—';
}
function statusLabel(value: unknown) {
    return String(value || '—').replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}
function openFeedback(order: RecordRow) {
    selected.value = order;
    formError.value = '';
    Object.assign(feedbackForm, {
        rating: 5,
        outcome: 'answered',
        sentiment: 'positive',
        feedback: '',
        issue_notes: '',
        contacted_at: localDateTime(),
        next_follow_up_at: '',
    });
    modal.value = true;
}
async function saveFeedback() {
    if (!selected.value || saving.value) return;
    saving.value = true;
    formError.value = '';
    try {
        const response = await fetch(`/api/v1/backend/crm/feedback/orders/${selected.value.id}`, {
            method: 'POST',
            headers: csrfHeaders(),
            credentials: 'same-origin',
            body: JSON.stringify({ ...feedbackForm, rating: feedbackForm.rating || null, next_follow_up_at: feedbackForm.next_follow_up_at || null }),
        });
        if (!response.ok) throw new Error(await parseError(response));
        modal.value = false;
        notify('Customer feedback saved.');
        await load();
    } catch (cause) {
        formError.value = cause instanceof Error ? cause.message : 'Could not save feedback.';
    } finally {
        saving.value = false;
    }
}
async function openHistory(order: RecordRow) {
    selected.value = order;
    history.value = [];
    historyOpen.value = true;
    try {
        const response = await fetch(`/api/v1/backend/crm/feedback/orders/${order.id}`, {
            headers: csrfHeaders(),
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error(await parseError(response));
        history.value = (await response.json()).data || [];
    } catch (cause) {
        notify(cause instanceof Error ? cause.message : 'Could not load feedback history.', true);
    }
}
function openTicket(order?: RecordRow) {
    selected.value = order || null;
    formError.value = '';
    Object.assign(ticketForm, {
        sales_order_id: order?.id ? String(order.id) : '',
        subject: '',
        description: '',
        category: 'general',
        priority: 'normal',
        assigned_to: '',
    });
    modal.value = true;
}
async function saveTicket() {
    if (saving.value) return;
    saving.value = true;
    formError.value = '';
    try {
        const response = await fetch('/api/v1/backend/crm/support', {
            method: 'POST',
            headers: csrfHeaders(),
            credentials: 'same-origin',
            body: JSON.stringify({ ...ticketForm, assigned_to: ticketForm.assigned_to || null }),
        });
        if (!response.ok) throw new Error(await parseError(response));
        modal.value = false;
        notify('Support ticket created.');
        await load();
    } catch (cause) {
        formError.value = cause instanceof Error ? cause.message : 'Could not create ticket.';
    } finally {
        saving.value = false;
    }
}
async function openTicketUpdate(ticket: RecordRow) {
    selected.value = ticket;
    formError.value = '';
    ticketDetail.value = null;
    Object.assign(updateForm, {
        status: ticket.status,
        priority: ticket.priority,
        assigned_to: ticket.assigned_to ? String(ticket.assigned_to) : '',
        note: '',
        resolution: ticket.resolution || '',
    });
    modal.value = true;
    try {
        const response = await fetch(`/api/v1/backend/crm/support/${ticket.id}`, {
            headers: csrfHeaders(),
            credentials: 'same-origin',
        });
        if (!response.ok) throw new Error(await parseError(response));
        ticketDetail.value = (await response.json()).data;
    } catch (cause) {
        formError.value = cause instanceof Error ? cause.message : 'Could not load ticket details.';
    }
}
async function saveTicketUpdate() {
    if (!selected.value || saving.value) return;
    saving.value = true;
    formError.value = '';
    try {
        const response = await fetch(`/api/v1/backend/crm/support/${selected.value.id}`, {
            method: 'PATCH',
            headers: csrfHeaders(),
            credentials: 'same-origin',
            body: JSON.stringify({ ...updateForm, assigned_to: updateForm.assigned_to || null }),
        });
        if (!response.ok) throw new Error(await parseError(response));
        modal.value = false;
        notify('Support ticket updated.');
        await load();
    } catch (cause) {
        formError.value = cause instanceof Error ? cause.message : 'Could not update ticket.';
    } finally {
        saving.value = false;
    }
}
function clearFilters() {
    search.value = '';
    status.value = 'all';
    priority.value = 'all';
    page.value = 1;
    load();
}
</script>

<template>
    <Head :title="`Sales CRM · ${pageMeta.title}`" />
    <ErpLayout :user-name="userName" :user-email="userEmail">
        <main class="crm-workspace">
            <header class="workspace-heading">
                <div>
                    <div class="workspace-breadcrumb">
                        Sales <Icon name="chevron-right" :size="13" />
                        <span>Sales CRM</span>
                        <Icon name="chevron-right" :size="13" />
                        <strong>{{ pageMeta.title }}</strong>
                    </div>
                    <div class="workspace-title-row">
                        <span class="workspace-hero-icon">
                            <Icon :name="mode === 'feedback' ? 'message-square-heart' : mode === 'returns' ? 'package-x' : 'headset'" :size="23" />
                        </span>
                        <div>
                            <span class="workspace-kicker">{{ pageMeta.section }}</span>
                            <h1>{{ pageMeta.title }}</h1>
                            <p>{{ pageMeta.subtitle }}</p>
                        </div>
                    </div>
                </div>
                <div class="heading-actions">
                    <a v-if="mode === 'returns'" class="secondary-action" href="/backend/sales-returns">
                        <Icon name="external-link" :size="16" /> Manage sales returns
                    </a>
                    <button v-if="mode === 'support' && canCreate" class="primary-action" @click="openTicket()">
                        <Icon name="plus" :size="17" /> New support ticket
                    </button>
                    <button class="secondary-action" :disabled="loading" @click="load">
                        <Icon name="refresh-cw" :size="15" /> Refresh
                    </button>
                </div>
            </header>

            <section class="workspace-stats">
                <article v-for="card in statCards" :key="card.label" class="stat-card">
                    <span class="stat-icon" :class="`tone-${card.tone}`"><Icon :name="card.icon" :size="19" /></span>
                    <div class="stat-copy">
                        <span>{{ card.label }}</span>
                        <strong>{{ Number(card.value).toLocaleString() }}</strong>
                        <small>{{ card.note }}</small>
                    </div>
                </article>
            </section>

            <section class="workspace-panel">
                <div class="panel-heading">
                    <div>
                        <span class="panel-eyebrow">WORK QUEUE</span>
                        <h2>{{ mode === 'feedback' ? 'Delivered order follow-up' : mode === 'returns' ? 'Returns & cancellation register' : 'Support case management' }}</h2>
                        <p>{{ total.toLocaleString() }} records · Updated from live order data</p>
                    </div>
                    <div class="panel-tools">
                        <label class="search-field">
                            <Icon name="search" :size="17" />
                            <input v-model="search" :placeholder="mode === 'support' ? 'Search ticket, order or customer…' : 'Search order or customer…'" />
                            <button v-if="search" type="button" aria-label="Clear search" @click="search = ''"><Icon name="x" :size="14" /></button>
                        </label>
                        <select v-if="mode === 'support'" v-model="status" aria-label="Filter by status">
                            <option value="all">All statuses</option>
                            <option value="open">Open</option>
                            <option value="in_progress">In progress</option>
                            <option value="waiting_customer">Waiting customer</option>
                            <option value="resolved">Resolved</option>
                            <option value="closed">Closed</option>
                        </select>
                        <select v-if="mode === 'support'" v-model="priority" aria-label="Filter by priority">
                            <option value="all">All priorities</option>
                            <option value="urgent">Urgent</option>
                            <option value="high">High</option>
                            <option value="normal">Normal</option>
                            <option value="low">Low</option>
                        </select>
                        <button v-if="hasFilters" class="clear-action" @click="clearFilters"><Icon name="x" :size="14" /> Clear</button>
                    </div>
                </div>

                <div class="table-container">
                    <table v-if="mode === 'feedback'">
                        <thead><tr><th>ORDER</th><th>CUSTOMER</th><th>DELIVERED</th><th>FEEDBACK ACTIVITY</th><th>LAST CONTACT</th><th class="align-right">ACTIONS</th></tr></thead>
                        <tbody>
                            <tr v-for="record in rows" :key="record.id">
                                <td><strong class="primary-cell">{{ record.order_number }}</strong><small>{{ money(record.grand_total) }}</small></td>
                                <td><strong>{{ record.customer?.name || record.customer_name || 'Guest customer' }}</strong><small>{{ record.customer?.phone || record.customer_phone || 'No phone number' }}</small></td>
                                <td>{{ date(record.updated_at) }}</td>
                                <td><span class="activity-pill"><Icon name="phone-call" :size="13" /> {{ record.crm_feedback_count || 0 }} calls</span></td>
                                <td>{{ stamp(record.crm_feedback_max_contacted_at) }}</td>
                                <td class="align-right action-cell">
                                    <button class="row-action" @click="openHistory(record)"><Icon name="history" :size="15" /> History</button>
                                    <button v-if="canCreate" class="primary-action small-action" @click="openFeedback(record)"><Icon name="phone" :size="14" /> Log feedback</button>
                                </td>
                            </tr>
                            <tr v-if="!loading && !rows.length"><td colspan="6" class="empty-cell"><Icon name="package-search" :size="25" /><strong>No delivered orders found</strong><span>Delivered orders will appear here for quality follow-up.</span></td></tr>
                        </tbody>
                    </table>

                    <table v-else-if="mode === 'returns'">
                        <thead><tr><th>REFERENCE</th><th>ORDER</th><th>CUSTOMER</th><th>TYPE</th><th>REASON</th><th>AMOUNT</th><th>DATE</th><th>STATUS</th></tr></thead>
                        <tbody>
                            <tr v-for="record in rows" :key="`${record.record_type}-${record.id}`">
                                <td><strong class="primary-cell">{{ record.reference }}</strong></td>
                                <td>{{ record.order_number }}</td>
                                <td><strong>{{ record.customer_name }}</strong><small>{{ record.customer_phone || '—' }}</small></td>
                                <td><span class="status-tag" :class="record.record_type">{{ statusLabel(record.record_type) }}</span></td>
                                <td class="reason-cell">{{ record.reason || '—' }}</td>
                                <td class="amount-cell">{{ money(record.amount) }}</td>
                                <td>{{ date(record.event_date) }}</td>
                                <td><span class="status-tag" :class="record.status">{{ statusLabel(record.status) }}</span></td>
                            </tr>
                            <tr v-if="!loading && !rows.length"><td colspan="8" class="empty-cell"><Icon name="package-search" :size="25" /><strong>No return or cancellation records</strong><span>New records will appear here when orders are returned or cancelled.</span></td></tr>
                        </tbody>
                    </table>

                    <table v-else>
                        <thead><tr><th>TICKET</th><th>ORDER / CUSTOMER</th><th>SUBJECT</th><th>PRIORITY</th><th>ASSIGNED TO</th><th>STATUS</th><th>SERVICE TICKET</th><th class="align-right">ACTION</th></tr></thead>
                        <tbody>
                            <tr v-for="record in rows" :key="record.id">
                                <td><strong class="primary-cell">{{ record.ticket_number }}</strong><small>{{ date(record.created_at) }}</small></td>
                                <td><strong>{{ record.order?.order_number || '—' }}</strong><small>{{ record.customer?.name || 'Customer' }}</small></td>
                                <td class="reason-cell">{{ record.subject }}</td>
                                <td><span class="status-tag" :class="record.priority">{{ statusLabel(record.priority) }}</span></td>
                                <td>{{ record.assignee?.name || 'Unassigned' }}</td>
                                <td><span class="status-tag" :class="record.status">{{ statusLabel(record.status) }}</span></td>
                                <td>
                                    <a v-if="record.service_ticket" class="linked-service-ticket" href="/backend/warranty-service">
                                        {{ record.service_ticket.ticket_number }} · {{ statusLabel(record.service_ticket.status) }}
                                    </a>
                                    <a v-else-if="canCreateService && ['warranty', 'service'].includes(record.category)" class="linked-service-ticket linked-service-ticket-create" :href="`/backend/warranty-service?support_ticket_id=${record.id}`">
                                        <Icon name="wrench" :size="13" /> Create service ticket
                                    </a>
                                    <span v-else class="muted-cell">Not linked</span>
                                </td>
                                <td class="align-right"><button v-if="canUpdate" class="row-action" @click="openTicketUpdate(record)"><Icon name="sliders-horizontal" :size="15" /> Manage</button><span v-else class="muted-cell">View only</span></td>
                            </tr>
                            <tr v-if="!loading && !rows.length"><td colspan="8" class="empty-cell"><Icon name="messages-square" :size="25" /><strong>No support tickets found</strong><span>Create a ticket when a delivered order needs customer care.</span></td></tr>
                        </tbody>
                    </table>
                    <div v-if="loading" class="table-loading"><span class="spinner"></span> Loading records…</div>
                </div>

                <footer class="panel-footer">
                    <span>Page {{ page }} of {{ lastPage }} <i>·</i> {{ total.toLocaleString() }} records</span>
                    <div><button :disabled="page <= 1 || loading" @click="page--"><Icon name="chevron-left" :size="15" /> Previous</button><button :disabled="page >= lastPage || loading" @click="page++">Next <Icon name="chevron-right" :size="15" /></button></div>
                </footer>
            </section>
        </main>

        <Teleport to="body"><div v-if="modal" class="modal-backdrop" @click.self="modal = false" @keydown.esc="modal = false">
            <section class="crm-modal" role="dialog" aria-modal="true" :aria-label="mode === 'feedback' ? 'Record customer feedback' : selected ? 'Manage support ticket' : 'Create support ticket'">
                <header class="modal-header">
                    <div>
                        <span class="modal-kicker">{{ mode === 'feedback' ? 'POST-DELIVERY QUALITY' : selected ? 'SUPPORT CASE MANAGEMENT' : 'CUSTOMER CARE' }}</span>
                        <h2>{{ mode === 'feedback' ? 'Record customer feedback' : selected ? 'Manage support ticket' : 'Create support ticket' }}</h2>
                        <p v-if="selected">{{ selected.order_number || selected.ticket_number }} <span v-if="selected.customer?.name || selected.customer_name">· {{ selected.customer?.name || selected.customer_name }}</span></p>
                    </div>
                    <button class="close-action" aria-label="Close dialog" @click="modal = false"><Icon name="x" :size="19" /></button>
                </header>

                <form v-if="mode === 'feedback'" @submit.prevent="saveFeedback">
                    <div class="modal-body form-grid">
                        <label>Call outcome<select v-model="feedbackForm.outcome"><option value="answered">Answered</option><option value="no_answer">No answer</option><option value="busy">Busy</option><option value="wrong_number">Wrong number</option><option value="callback">Callback requested</option></select></label>
                        <label>Customer sentiment<select v-model="feedbackForm.sentiment"><option value="positive">Positive</option><option value="neutral">Neutral</option><option value="negative">Negative</option></select></label>
                        <label>Product / service rating<select v-model.number="feedbackForm.rating"><option :value="5">5 — Excellent</option><option :value="4">4 — Good</option><option :value="3">3 — Average</option><option :value="2">2 — Poor</option><option :value="1">1 — Very poor</option></select></label>
                        <label>Contacted at<input v-model="feedbackForm.contacted_at" type="datetime-local" required /></label>
                        <label class="full-field">Customer feedback<textarea v-model="feedbackForm.feedback" rows="3" placeholder="What did the customer say about the product or service?" /></label>
                        <label class="full-field">Issue / improvement notes<textarea v-model="feedbackForm.issue_notes" rows="2" placeholder="Record any quality issue or action needed." /></label>
                        <label class="full-field">Next follow-up (optional)<input v-model="feedbackForm.next_follow_up_at" type="datetime-local" /></label>
                    </div>
                    <p v-if="formError" class="form-error"><Icon name="alert-circle" :size="15" /> {{ formError }}</p>
                    <footer class="modal-footer"><button type="button" class="secondary-action" @click="modal = false">Cancel</button><button class="primary-action" :disabled="saving"><Icon name="check" :size="15" /> {{ saving ? 'Saving…' : 'Save feedback' }}</button></footer>
                </form>

                <form v-else-if="mode === 'support' && !selected" @submit.prevent="saveTicket">
                    <div class="modal-body form-grid">
                        <label class="full-field">Delivered sales order<select v-model="ticketForm.sales_order_id" required><option value="">Select a delivered order</option><option v-for="order in orders" :key="order.id" :value="String(order.id)">{{ order.order_number }} · {{ order.customer_name }} · {{ statusLabel(order.status) }}</option></select></label>
                        <label class="full-field">Subject<input v-model="ticketForm.subject" required maxlength="180" placeholder="Briefly describe the customer issue" /></label>
                        <label>Request category<select v-model="ticketForm.category"><option value="general">General</option><option value="product">Product quality</option><option value="delivery">Delivery</option><option value="payment">Payment / refund</option><option value="warranty">Warranty</option><option value="service">Service</option></select></label>
                        <label>Priority<select v-model="ticketForm.priority"><option value="low">Low</option><option value="normal">Normal</option><option value="high">High</option><option value="urgent">Urgent</option></select></label>
                        <label class="full-field">Description<textarea v-model="ticketForm.description" rows="4" required placeholder="Describe the request, issue and customer expectation." /></label>
                        <label class="full-field">Assign to<select v-model="ticketForm.assigned_to"><option value="">Unassigned</option><option v-for="member in members" :key="member.id" :value="String(member.id)">{{ member.name }}</option></select></label>
                    </div>
                    <p v-if="formError" class="form-error"><Icon name="alert-circle" :size="15" /> {{ formError }}</p>
                    <footer class="modal-footer"><button type="button" class="secondary-action" @click="modal = false">Cancel</button><button class="primary-action" :disabled="saving"><Icon name="plus" :size="15" /> {{ saving ? 'Creating…' : 'Create ticket' }}</button></footer>
                </form>

                <form v-else @submit.prevent="saveTicketUpdate">
                    <div class="modal-body">
                        <div class="ticket-summary" v-if="selected">
                            <div><span>Ticket</span><strong>{{ selected.ticket_number }}</strong></div>
                            <div><span>Order</span><strong>{{ selected.order?.order_number || '—' }}</strong></div>
                            <div><span>Customer</span><strong>{{ selected.customer?.name || '—' }}</strong></div>
                            <div v-if="selected.service_ticket"><span>Linked service ticket</span><strong>{{ selected.service_ticket.ticket_number }} · {{ statusLabel(selected.service_ticket.status) }}</strong></div>
                            <div v-else-if="canCreateService && ['warranty', 'service'].includes(selected.category)"><span>After-sales workflow</span><a class="linked-service-ticket linked-service-ticket-create" :href="`/backend/warranty-service?support_ticket_id=${selected.id}`"><Icon name="wrench" :size="13" /> Create service ticket</a></div>
                        </div>
                        <div class="form-grid">
                            <label>Status<select v-model="updateForm.status"><option value="open">Open</option><option value="in_progress">In progress</option><option value="waiting_customer">Waiting customer</option><option value="resolved">Resolved</option><option value="closed">Closed</option></select></label>
                            <label>Priority<select v-model="updateForm.priority"><option value="low">Low</option><option value="normal">Normal</option><option value="high">High</option><option value="urgent">Urgent</option></select></label>
                            <label class="full-field">Assigned to<select v-model="updateForm.assigned_to"><option value="">Unassigned</option><option v-for="member in members" :key="member.id" :value="String(member.id)">{{ member.name }}</option></select></label>
                            <label class="full-field">Resolution notes<textarea v-model="updateForm.resolution" rows="3" placeholder="Summarise the resolution or next step." /></label>
                            <label class="full-field">Internal update note<textarea v-model="updateForm.note" rows="2" placeholder="Add an internal note to the ticket timeline." /></label>
                        </div>
                        <div v-if="ticketDetail?.updates?.length" class="ticket-timeline">
                            <h3>Recent activity</h3>
                            <article v-for="update in ticketDetail.updates" :key="update.id">
                                <span class="timeline-dot"></span>
                                <div><strong>{{ statusLabel(update.event) }}</strong><small>{{ update.user?.name || 'Staff' }} · {{ stamp(update.created_at) }}</small><p v-if="update.note">{{ update.note }}</p></div>
                            </article>
                        </div>
                    </div>
                    <p v-if="formError" class="form-error"><Icon name="alert-circle" :size="15" /> {{ formError }}</p>
                    <footer class="modal-footer"><button type="button" class="secondary-action" @click="modal = false">Cancel</button><button class="primary-action" :disabled="saving"><Icon name="check" :size="15" /> {{ saving ? 'Updating…' : 'Save changes' }}</button></footer>
                </form>
            </section>
        </div></Teleport>

        <Teleport to="body"><div v-if="historyOpen" class="modal-backdrop history-backdrop" @click.self="historyOpen = false">
            <section class="crm-modal history-modal" role="dialog" aria-modal="true" aria-label="Customer feedback history">
                <header class="modal-header">
                    <div><span class="modal-kicker">CUSTOMER EXPERIENCE TIMELINE</span><h2>{{ selected?.order_number }} · Feedback history</h2><p>{{ selected?.customer?.name || selected?.customer_name || 'Customer' }}</p></div>
                    <button class="close-action" aria-label="Close history" @click="historyOpen = false"><Icon name="x" :size="19" /></button>
                </header>
                <div class="history-content">
                    <div v-if="!history.length" class="history-empty"><Icon name="messages-square" :size="25" /><strong>No feedback recorded yet</strong><span>Use Log feedback to record the first customer follow-up.</span></div>
                    <article v-for="item in history" :key="item.id" class="history-entry">
                        <div class="history-entry-top"><div><strong>{{ statusLabel(item.outcome) }} · {{ statusLabel(item.sentiment) }}</strong><small>{{ stamp(item.contacted_at) }} · {{ item.caller?.name || 'Staff' }}</small></div><span class="rating-chip">{{ item.rating ? `${item.rating}/5` : 'No rating' }}</span></div>
                        <p>{{ item.feedback || 'No feedback note.' }}</p>
                        <small v-if="item.issue_notes" class="issue-note">Issue: {{ item.issue_notes }}</small>
                        <small v-if="item.next_follow_up_at" class="followup-note"><Icon name="calendar-clock" :size="13" /> Next follow-up: {{ stamp(item.next_follow_up_at) }}</small>
                    </article>
                </div>
            </section>
        </div></Teleport>

        <ProductGlobalToastStack :items="toasts" @dismiss="dismissToast" />
    </ErpLayout>
</template>

<style scoped>
.crm-workspace{max-width:1660px;margin:0 auto;padding:26px 28px 42px;color:#172033}.workspace-heading{display:flex;align-items:flex-end;justify-content:space-between;gap:22px;margin-bottom:25px}.workspace-breadcrumb{display:flex;align-items:center;gap:7px;margin-bottom:15px;color:#8a95a5;font-size:11px}.workspace-breadcrumb span{color:#64748b}.workspace-breadcrumb strong{color:#334155;font-weight:750}.workspace-title-row{display:flex;align-items:center;gap:14px}.workspace-hero-icon{width:48px;height:48px;display:grid;place-items:center;flex:0 0 48px;border:1px solid #dce8ff;border-radius:15px;background:linear-gradient(145deg,#f1f6ff,#e8f0ff);color:#315bd6}.workspace-kicker,.panel-eyebrow,.modal-kicker{display:block;color:#64748b;font-size:9px;font-weight:850;letter-spacing:.13em;text-transform:uppercase}.workspace-title-row h1{margin:4px 0 4px;color:#142238;font-size:27px;line-height:1.2;letter-spacing:-.8px;font-weight:820}.workspace-title-row p{margin:0;color:#738094;font-size:12px;line-height:1.6;max-width:760px}.heading-actions{display:flex;align-items:center;gap:9px;flex-wrap:wrap}.primary-action,.secondary-action,.row-action,.clear-action{min-height:38px;display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:0 13px;border-radius:9px;font-size:11px;font-weight:750;cursor:pointer;white-space:nowrap;transition:background .16s,border-color .16s,transform .16s}.primary-action{border:1px solid #2853c7;background:linear-gradient(135deg,#3868df,#2e56c8);color:#fff;box-shadow:0 3px 9px #315bd626}.primary-action:hover{background:#244bb8;transform:translateY(-1px)}.primary-action:disabled,.secondary-action:disabled{opacity:.55;cursor:not-allowed;transform:none}.secondary-action{border:1px solid #dce3ec;background:#fff;color:#46556b}.secondary-action:hover,.row-action:hover{background:#f5f8fc;border-color:#cbd6e4}.small-action{min-height:31px;padding:0 10px;font-size:10px}.workspace-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px;margin-bottom:20px}.stat-card{display:flex;align-items:center;gap:13px;min-width:0;padding:16px 17px;border:1px solid #e6ebf2;border-radius:13px;background:#fff;box-shadow:0 3px 12px #15233b07}.stat-icon{width:40px;height:40px;display:grid;place-items:center;flex:0 0 40px;border-radius:12px}.tone-blue{background:#eef3ff;color:#4168d4}.tone-green{background:#eaf8f0;color:#19865b}.tone-amber{background:#fff7e8;color:#b7791f}.tone-rose{background:#fff0f1;color:#c04455}.stat-copy{min-width:0}.stat-copy span,.stat-copy strong,.stat-copy small{display:block}.stat-copy span{color:#758196;font-size:10px;font-weight:650}.stat-copy strong{margin:3px 0;color:#17253a;font-size:23px;line-height:1.1;font-weight:820;font-variant-numeric:tabular-nums}.stat-copy small{color:#9aa3b1;font-size:9px}.workspace-panel{overflow:hidden;border:1px solid #e4eaf1;border-radius:15px;background:#fff;box-shadow:0 6px 22px #15233b08}.panel-heading{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:20px 21px;border-bottom:1px solid #edf0f4}.panel-heading h2{margin:5px 0 4px;color:#1b293d;font-size:15px;font-weight:800;letter-spacing:-.2px}.panel-heading p{margin:0;color:#8a95a5;font-size:10px}.panel-tools{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.search-field{height:37px;width:275px;display:flex;align-items:center;gap:8px;padding:0 10px;border:1px solid #dfe5ed;border-radius:9px;color:#8994a4;background:#fff}.search-field:focus-within{border-color:#8aa8ed;box-shadow:0 0 0 3px #315bd614}.search-field input{width:100%;min-width:0;border:0;outline:0;color:#263449;font-size:11px;background:transparent}.search-field button{width:23px;height:23px;display:grid;place-items:center;border:0;border-radius:6px;color:#7b8797;background:#f2f5f8;cursor:pointer}.panel-tools select{height:37px;min-width:125px;padding:0 10px;border:1px solid #dfe5ed;border-radius:9px;background:#fff;color:#475569;font-size:10px;outline:0}.clear-action{min-height:35px;padding:0 10px;border:1px solid #e3e8ef;background:#f8fafc;color:#64748b}.table-container{position:relative;min-height:210px;overflow-x:auto}table{width:100%;min-width:920px;border-collapse:separate;border-spacing:0;text-align:left}thead th{padding:13px 15px;border-bottom:1px solid #e9edf3;background:#fafbfd;color:#8993a2;font-size:9px;font-weight:850;letter-spacing:.09em;white-space:nowrap}tbody td{padding:14px 15px;border-bottom:1px solid #f0f2f5;color:#526075;font-size:11px;vertical-align:middle}tbody tr:last-child td{border-bottom:0}tbody tr:hover td{background:#fbfcfe}td strong,td small{display:block}td strong{color:#263449;font-size:11px;font-weight:750}td .primary-cell{color:#315bd6}td small{margin-top:4px;color:#909aaa;font-size:9px}.align-right{text-align:right}.action-cell{white-space:nowrap}.row-action{min-height:31px;padding:0 9px;margin-right:5px;border:1px solid #e2e8f0;background:#fff;color:#506078;font-size:10px}.activity-pill{display:inline-flex;align-items:center;gap:6px;padding:6px 9px;border:1px solid #dce8ff;border-radius:30px;background:#f2f6ff;color:#4266c5;font-size:10px;font-weight:750}.status-tag{display:inline-flex;padding:5px 9px;border-radius:30px;background:#f0f3f7;color:#607086;font-size:9px;font-weight:800;white-space:nowrap}.status-tag.return,.status-tag.high,.status-tag.waiting_customer{background:#fff6e8;color:#a66b13}.status-tag.cancellation,.status-tag.urgent,.status-tag.negative{background:#fff0f1;color:#bf4352}.status-tag.positive,.status-tag.resolved,.status-tag.delivered,.status-tag.closed{background:#eaf8f0;color:#218257}.status-tag.open,.status-tag.in_progress{background:#eef3ff;color:#4164c3}.reason-cell{max-width:250px;line-height:1.5}.amount-cell{font-weight:750;color:#263449;font-variant-numeric:tabular-nums}.muted-cell{color:#a0a8b4;font-size:10px}.empty-cell{height:180px!important;text-align:center;color:#8994a4!important}.empty-cell>*{display:block;margin:0 auto 8px}.empty-cell svg{color:#a3afbf}.empty-cell strong{color:#506078;font-size:12px}.empty-cell span{font-size:10px;color:#929cab}.table-loading{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;gap:9px;background:#ffffffd9;color:#69778b;font-size:11px}.spinner{width:16px;height:16px;border:2px solid #dce5f0;border-top-color:#315bd6;border-radius:50%;animation:spin .7s linear infinite}@keyframes spin{to{transform:rotate(360deg)}}.panel-footer{display:flex;align-items:center;justify-content:space-between;padding:13px 18px;border-top:1px solid #edf0f4;color:#8a95a5;font-size:10px}.panel-footer i{padding:0 4px;color:#c0c7d1}.panel-footer div{display:flex;gap:7px}.panel-footer button{height:31px;display:inline-flex;align-items:center;gap:5px;padding:0 10px;border:1px solid #e1e7ef;border-radius:8px;background:#fff;color:#526075;font-size:10px;font-weight:700;cursor:pointer}.panel-footer button:disabled{opacity:.4;cursor:not-allowed}.modal-backdrop{position:fixed;inset:0;z-index:1000;display:grid;place-items:center;padding:20px;background:#111c2f80;backdrop-filter:blur(5px)}.crm-modal{width:min(680px,100%);max-height:min(91vh,900px);overflow:auto;border:1px solid #e2e8f0;border-radius:17px;background:#fff;box-shadow:0 28px 90px #10182840;color:#172033}.modal-header{position:sticky;top:0;z-index:3;display:flex;align-items:flex-start;justify-content:space-between;gap:18px;padding:21px 24px 17px;border-bottom:1px solid #edf0f4;background:#ffffffed;backdrop-filter:blur(12px)}.modal-header h2{margin:6px 0 4px;color:#18263b;font-size:19px;font-weight:820;letter-spacing:-.4px}.modal-header p{margin:0;color:#8590a0;font-size:10px}.close-action{width:34px;height:34px;display:grid;place-items:center;border:1px solid #e3e8ef;border-radius:9px;background:#fff;color:#66758a;cursor:pointer}.close-action:hover{background:#f5f7fa}.modal-body{padding:21px 24px}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.form-grid label{display:flex;flex-direction:column;gap:6px;color:#536176;font-size:10px;font-weight:750}.form-grid input,.form-grid select,.form-grid textarea{width:100%;min-width:0;padding:10px 11px;border:1px solid #dfe5ed;border-radius:9px;outline:0;background:#fff;color:#263449;font:inherit;font-size:11px;font-weight:500}.form-grid input,.form-grid select{min-height:39px}.form-grid textarea{resize:vertical;line-height:1.55}.form-grid input:focus,.form-grid select:focus,.form-grid textarea:focus{border-color:#86a4eb;box-shadow:0 0 0 3px #315bd614}.full-field{grid-column:1/-1}.modal-footer{position:sticky;bottom:0;display:flex;justify-content:flex-end;gap:9px;padding:14px 24px;border-top:1px solid #edf0f4;background:#ffffffed;backdrop-filter:blur(12px)}.form-error{display:flex;align-items:flex-start;gap:7px;margin:0 24px 12px;padding:10px 12px;border:1px solid #f3d0d0;border-radius:9px;background:#fff6f6;color:#b33b43;font-size:10px;line-height:1.5}.form-error svg{flex:0 0 auto;margin-top:1px}.ticket-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px;margin-bottom:18px}.ticket-summary div{padding:11px;border:1px solid #e8edf3;border-radius:10px;background:#fafbfd}.ticket-summary span,.ticket-summary strong{display:block}.ticket-summary span{margin-bottom:5px;color:#8a95a5;font-size:9px}.ticket-summary strong{color:#263449;font-size:11px}.ticket-timeline{margin-top:21px;padding-top:17px;border-top:1px solid #edf0f4}.ticket-timeline h3{margin:0 0 12px;color:#344258;font-size:11px;font-weight:800}.ticket-timeline article{position:relative;display:flex;gap:10px;padding:0 0 13px 2px}.timeline-dot{width:8px;height:8px;flex:0 0 8px;margin-top:4px;border:2px solid #91a9e8;border-radius:50%;background:#fff}.ticket-timeline article strong,.ticket-timeline article small{display:block}.ticket-timeline article strong{color:#40516a;font-size:10px}.ticket-timeline article small{margin-top:3px;color:#929cab;font-size:9px}.ticket-timeline article p{margin:6px 0 0;color:#657287;font-size:10px;line-height:1.5}.history-modal{width:min(620px,100%)}.history-content{padding:8px 24px 22px}.history-entry{padding:15px 0;border-bottom:1px solid #edf0f4}.history-entry:last-child{border-bottom:0}.history-entry-top{display:flex;justify-content:space-between;gap:12px}.history-entry-top strong,.history-entry-top small{display:block}.history-entry-top strong{color:#2c3b51;font-size:11px}.history-entry-top small{margin-top:5px;color:#8b96a6;font-size:9px}.rating-chip{height:max-content;padding:5px 9px;border-radius:30px;background:#fff7e8;color:#a87520;font-size:9px;font-weight:800}.history-entry p{margin:11px 0;color:#59677b;font-size:11px;line-height:1.6}.issue-note,.followup-note{display:block;margin-top:6px;color:#78869a;font-size:9px;line-height:1.5}.followup-note{display:flex;align-items:center;gap:5px;color:#4266c5}.history-empty{padding:40px 10px;text-align:center;color:#96a0ae}.history-empty>*{display:block;margin:0 auto 8px}.history-empty strong{color:#536176;font-size:12px}.history-empty span{font-size:10px}.workspace-toast{position:fixed;z-index:99999999999999999999;top:22px;right:22px;width:min(430px,calc(100vw - 28px));display:flex;align-items:center;gap:10px;padding:13px 14px;border:1px solid #ccebdc;border-radius:11px;background:#f0fbf5;color:#176b4b;box-shadow:0 14px 40px #1018282b;font-size:11px;font-weight:700}.workspace-toast.is-error{border-color:#f1cccc;background:#fff5f5;color:#a83232}.workspace-toast span{flex:1}.workspace-toast button{width:25px;height:25px;display:grid;place-items:center;border:0;border-radius:7px;background:#0000000a;color:inherit;cursor:pointer}.toast-slide-enter-active,.toast-slide-leave-active{transition:opacity .18s,transform .18s}.toast-slide-enter-from,.toast-slide-leave-to{opacity:0;transform:translateY(-8px)}@media(max-width:1050px){.workspace-heading{align-items:flex-start;flex-direction:column}.workspace-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.panel-heading{align-items:flex-start;flex-direction:column}.panel-tools{width:100%}.search-field{flex:1;width:auto;min-width:220px}}@media(max-width:650px){.crm-workspace{padding:18px 12px 30px}.workspace-title-row h1{font-size:23px}.workspace-title-row p{font-size:11px}.heading-actions{width:100%}.heading-actions>*{flex:1}.workspace-stats{gap:8px}.stat-card{gap:9px;padding:12px}.stat-icon{width:34px;height:34px;flex-basis:34px}.stat-copy strong{font-size:19px}.stat-copy small{font-size:8px}.panel-heading{padding:16px 14px}.panel-tools select{flex:1;min-width:0}.search-field{min-width:100%}.panel-footer{padding:12px}.modal-backdrop{padding:10px}.crm-modal{max-height:94vh;border-radius:14px}.modal-header{padding:17px 16px 14px}.modal-body{padding:16px}.modal-footer{padding:12px 16px}.form-grid{grid-template-columns:1fr}.full-field{grid-column:auto}.ticket-summary{grid-template-columns:1fr}.history-content{padding-inline:16px}.workspace-toast{top:12px;right:12px}}

/* Sales CRM workspace dialogs aligned with Sales Order / Inventory modal system */
.modal-backdrop {
    position: fixed !important;
    z-index: 1000 !important;
    inset: 0 !important;
    display: grid !important;
    place-items: center !important;
    padding: clamp(14px, 2.4vw, 34px) !important;
    background: rgb(9 18 32 / 62%) !important;
    -webkit-backdrop-filter: blur(10px) saturate(125%) !important;
    backdrop-filter: blur(10px) saturate(125%) !important;
}
.crm-modal {
    display: flex !important;
    flex-direction: column !important;
    width: min(860px, 100%) !important;
    max-height: min(92dvh, 980px) !important;
    min-height: 0 !important;
    overflow: hidden !important;
    border: 1px solid rgb(226 232 240 / 88%) !important;
    border-radius: 22px !important;
    background: #fff !important;
    box-shadow: 0 36px 100px rgb(2 8 23 / 28%), 0 8px 24px rgb(2 8 23 / 10%) !important;
}
.modal-header {
    position: sticky !important;
    top: 0;
    z-index: 5 !important;
    padding: 22px 24px !important;
    border-bottom: 1px solid #e8edf4 !important;
    background: linear-gradient(125deg, #f7f9ff, #fff 68%) !important;
}
.modal-header h2 { font-size: 22px !important; letter-spacing: -.035em !important; }
.modal-body {
    flex: 1 1 auto;
    min-height: 0;
    overflow: auto;
    padding: 22px 24px !important;
}
.modal-footer {
    position: sticky !important;
    bottom: 0;
    z-index: 5;
    padding: 14px 24px !important;
    border-top: 1px solid #e8edf4 !important;
    background: rgb(255 255 255 / 96%) !important;
    backdrop-filter: blur(12px);
}
.close-action {
    width: 36px !important;
    height: 36px !important;
    border-radius: 10px !important;
}
.workspace-toast { display: none !important; }
@media (max-width: 700px) {
    .modal-backdrop { align-items: end !important; padding: 8px !important; }
    .crm-modal {
        width: 100% !important;
        max-height: 94dvh !important;
        border-radius: 18px 18px 12px 12px !important;
    }
    .modal-header { padding: 17px 16px !important; }
    .modal-body { padding: 16px !important; }
    .modal-footer { padding: 12px 16px calc(12px + env(safe-area-inset-bottom)) !important; }
}
</style>
