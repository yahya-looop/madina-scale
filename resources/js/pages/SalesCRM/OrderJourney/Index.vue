<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import ProductGlobalToastStack from '@/components/products/ProductGlobalToastStack.vue';
import { useProductToasts } from '@/composables/useProductToasts';

type Row = Record<string, any>;
const props = withDefaults(defineProps<{ userName?: string; userEmail?: string }>(), { userName: '', userEmail: '' });
const { toasts, notify: pushToast, dismissToast } = useProductToasts();
const loading = ref(false);
const search = ref('');
const status = ref('all');
const channel = ref('all');
const page = ref(1);
const lastPage = ref(1);
const total = ref(0);
const rows = ref<Row[]>([]);
const stats = ref<Row>({});
const selected = ref<Row | null>(null);
const detail = ref<Row | null>(null);
const detailLoading = ref(false);
let debounce: ReturnType<typeof setTimeout> | undefined;

const statuses = [
    { value: 'all', label: 'All order statuses' },
    { value: 'pending', label: 'Pending' }, { value: 'confirmed', label: 'Confirmed' },
    { value: 'processing', label: 'Processing' }, { value: 'partially_fulfilled', label: 'Partially fulfilled' },
    { value: 'fulfilled', label: 'Fulfilled' }, { value: 'shipped', label: 'Shipped' },
    { value: 'in_transit', label: 'In transit' }, { value: 'at_courier', label: 'At courier' },
    { value: 'partially_delivered', label: 'Partially delivered' }, { value: 'delivered', label: 'Delivered' },
    { value: 'delivery_failed', label: 'Delivery failed' }, { value: 'returned', label: 'Returned' },
    { value: 'cancelled', label: 'Cancelled' },
];
const channels = [
    { value: 'all', label: 'All channels' }, { value: 'backoffice', label: 'Backoffice' },
    { value: 'storefront', label: 'Storefront' }, { value: 'mobile_app', label: 'Mobile app' },
];
const statusMeta: Record<string, { label: string; icon: string; tone: string }> = {
    pending: { label: 'Pending', icon: 'clock-3', tone: 'amber' },
    confirmed: { label: 'Confirmed', icon: 'badge-check', tone: 'blue' },
    processing: { label: 'Processing', icon: 'settings-2', tone: 'blue' },
    partially_fulfilled: { label: 'Partially fulfilled', icon: 'package', tone: 'blue' },
    fulfilled: { label: 'Fulfilled', icon: 'package-check', tone: 'blue' },
    shipped: { label: 'Shipped', icon: 'truck', tone: 'indigo' },
    in_transit: { label: 'In transit', icon: 'route', tone: 'indigo' },
    at_courier: { label: 'At courier', icon: 'warehouse', tone: 'indigo' },
    partially_delivered: { label: 'Partially delivered', icon: 'package-check', tone: 'teal' },
    delivered: { label: 'Delivered', icon: 'circle-check', tone: 'green' },
    delivery_failed: { label: 'Delivery failed', icon: 'alert-triangle', tone: 'rose' },
    returned: { label: 'Returned', icon: 'package-x', tone: 'rose' },
    cancelled: { label: 'Cancelled', icon: 'ban', tone: 'rose' },
};
const cards = computed(() => [
    { label: 'Total orders', value: stats.value.total ?? total.value, icon: 'shopping-bag', tone: 'slate', note: 'Orders in your access scope' },
    { label: 'Active journey', value: stats.value.active ?? 0, icon: 'route', tone: 'blue', note: 'Currently moving through fulfilment' },
    { label: 'Delivered', value: stats.value.delivered ?? 0, icon: 'package-check', tone: 'green', note: 'Successfully completed' },
    { label: 'Needs attention', value: Number(stats.value.pending ?? 0) + Number(stats.value.delivery_failed ?? 0), icon: 'alert-circle', tone: 'amber', note: 'Pending or delivery exceptions' },
]);
const hasFilters = computed(() => search.value.trim() !== '' || status.value !== 'all' || channel.value !== 'all');

function headers() {
    return { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
}
async function errorMessage(response: Response) {
    try { const body = await response.json(); return body.message || 'Unable to complete the request.'; }
    catch { return 'Unable to complete the request.'; }
}
function notify(message: string, kind: 'success' | 'error' = 'success') {
    pushToast(kind, message);
}
function label(value: unknown) { return String(value || '—').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase()); }
function money(value: unknown, currency = 'BDT') {
    return new Intl.NumberFormat('en-BD', { style: 'currency', currency, maximumFractionDigits: 0 }).format(Number(value || 0));
}
function date(value: unknown) {
    return value ? new Date(String(value)).toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—';
}
function meta(value: unknown) { return statusMeta[String(value)] || { label: label(value), icon: 'circle-dot', tone: 'slate' }; }
async function load() {
    loading.value = true;
    try {
        const query = new URLSearchParams({ page: String(page.value), per_page: '15', search: search.value });
        if (status.value !== 'all') query.set('status', status.value);
        if (channel.value !== 'all') query.set('channel', channel.value);
        const response = await fetch(`/api/v1/backend/orders?${query}`, { headers: headers(), credentials: 'same-origin', cache: 'no-store' });
        if (!response.ok) throw new Error(await errorMessage(response));
        const payload = await response.json();
        rows.value = payload.data || [];
        total.value = payload.total || 0;
        lastPage.value = payload.last_page || 1;
        stats.value = payload.stats || {};
    } catch (error) {
        notify(error instanceof Error ? error.message : 'Could not load order journey.', 'error');
        rows.value = [];
    } finally { loading.value = false; }
}
watch([search, status, channel], () => {
    page.value = 1;
    if (debounce) clearTimeout(debounce);
    debounce = setTimeout(load, 260);
});
watch(page, load);
onMounted(load);

async function openDetail(order: Row) {
    selected.value = order;
    detail.value = null;
    detailLoading.value = true;
    try {
        const response = await fetch(`/api/v1/backend/orders/${order.id}`, { headers: headers(), credentials: 'same-origin', cache: 'no-store' });
        if (!response.ok) throw new Error(await errorMessage(response));
        detail.value = (await response.json()).data;
    } catch (error) {
        notify(error instanceof Error ? error.message : 'Could not load order details.', 'error');
        selected.value = null;
    } finally { detailLoading.value = false; }
}
function closeDetail() { selected.value = null; detail.value = null; }
function clearFilters() { search.value = ''; status.value = 'all'; channel.value = 'all'; page.value = 1; load(); }
</script>

<template>
    <Head title="Sales CRM · Order Journey Monitor" />
    <ErpLayout :user-name="userName" :user-email="userEmail">
        <main class="journey-page">
            <header class="journey-heading">
                <div>
                    <nav class="journey-breadcrumb" aria-label="Breadcrumb">
                        <span>Sales</span><Icon name="chevron-right" :size="13" /><span>Sales CRM</span><Icon name="chevron-right" :size="13" /><strong>Order Journey Monitor</strong>
                    </nav>
                    <div class="journey-title">
                        <span class="journey-title-icon"><Icon name="route" :size="24" /></span>
                        <div><span class="journey-kicker">Order lifecycle intelligence</span><h1>Order Journey Monitor</h1><p>Track every placed order from confirmation to delivery, then continue into feedback and after-sales care.</p></div>
                    </div>
                </div>
                <button class="journey-refresh" :disabled="loading" @click="load"><Icon name="refresh-cw" :size="16" /> Refresh</button>
            </header>

            <section class="journey-stats" aria-label="Order journey overview">
                <article v-for="card in cards" :key="card.label" class="journey-stat">
                    <span class="journey-stat-icon" :class="`tone-${card.tone}`"><Icon :name="card.icon" :size="19" /></span>
                    <div><span>{{ card.label }}</span><strong>{{ card.value.toLocaleString() }}</strong><small>{{ card.note }}</small></div>
                </article>
            </section>

            <section class="journey-panel" aria-labelledby="journey-list-title">
                <header class="journey-panel-head">
                    <div><div class="journey-panel-title"><span class="journey-panel-mark"><Icon name="list-filter" :size="17" /></span><h2 id="journey-list-title">Order register</h2></div><p>Search orders, inspect delivery milestones and identify exceptions that need attention.</p></div>
                    <span class="journey-count">{{ total.toLocaleString() }} matching orders</span>
                </header>
                <div class="journey-toolbar">
                    <label class="journey-search"><Icon name="search" :size="18" /><input v-model="search" type="search" placeholder="Search order number, customer name or phone..." aria-label="Search orders" /><kbd>⌕</kbd></label>
                    <label class="journey-select"><span class="sr-only">Filter by order status</span><Icon name="sliders-horizontal" :size="16" /><select v-model="status"><option v-for="option in statuses" :key="option.value" :value="option.value">{{ option.label }}</option></select></label>
                    <label class="journey-select"><span class="sr-only">Filter by order channel</span><Icon name="store" :size="16" /><select v-model="channel"><option v-for="option in channels" :key="option.value" :value="option.value">{{ option.label }}</option></select></label>
                    <button class="journey-clear" :disabled="!hasFilters" @click="clearFilters"><Icon name="x" :size="15" /> Clear</button>
                </div>

                <div class="journey-table-wrap">
                    <table class="journey-table">
                        <thead><tr><th scope="col">Order / Customer</th><th scope="col">Placed</th><th scope="col">Channel</th><th scope="col">Order value</th><th scope="col">Journey status</th><th scope="col">Delivery / Exception</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            <tr v-if="loading"><td colspan="7" class="journey-state"><Icon name="loader-circle" :size="20" /> Loading order journeys…</td></tr>
                            <tr v-else-if="!rows.length"><td colspan="7" class="journey-state"><Icon name="package-search" :size="25" /><strong>No orders found</strong><span>Try changing your search or filters.</span></td></tr>
                            <template v-else>
                            <tr v-for="order in rows" :key="order.id">
                                <td><div class="journey-order"><strong>{{ order.order_number }}</strong><span>{{ order.customer_name || order.customer?.name || 'Unknown customer' }}</span><small><Icon name="phone" :size="12" /> {{ order.customer_phone || order.customer?.phone || 'No phone' }}</small></div></td>
                                <td><span class="journey-date">{{ date(order.created_at) }}</span></td>
                                <td><span class="journey-channel"><Icon :name="order.channel === 'storefront' ? 'globe' : order.channel === 'mobile_app' ? 'smartphone' : 'building-2'" :size="13" /> {{ label(order.channel) }}</span></td>
                                <td><strong class="journey-money">{{ money(order.grand_total, order.currency || 'BDT') }}</strong></td>
                                <td><span class="journey-status" :class="`status-${meta(order.status).tone}`"><Icon :name="meta(order.status).icon" :size="14" />{{ meta(order.status).label }}</span></td>
                                <td><div v-if="order.status === 'cancelled' || order.status === 'delivery_failed' || order.status === 'returned'" class="journey-exception"><strong>{{ order.status === 'cancelled' ? 'Cancellation reason' : order.status === 'returned' ? 'Return outcome' : 'Delivery exception' }}</strong><span>{{ order.cancellation_reason || order.delivery_exception_reason || order.return_reason || 'Reason not recorded' }}</span></div><span v-else-if="order.status === 'delivered'" class="journey-delivered"><Icon name="check-circle-2" :size="14" /> Successfully delivered</span><span v-else class="journey-muted">Awaiting next milestone</span></td>
                                <td><button class="journey-view" :aria-label="`View order ${order.order_number}`" @click="openDetail(order)"><Icon name="eye" :size="16" /> <span>View</span></button></td>
                            </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <footer class="journey-pagination">
                    <span>{{ total }} orders · Page {{ page }} of {{ lastPage }}</span>
                    <div><button :disabled="page <= 1 || loading" @click="page--"><Icon name="chevron-left" :size="15" /> Previous</button><button :disabled="page >= lastPage || loading" @click="page++">Next <Icon name="chevron-right" :size="15" /></button></div>
                </footer>
            </section>

            <section class="journey-shortcuts" aria-label="Customer care workspaces">
                <a href="/backend/sales-crm/feedback"><Icon name="message-square-heart" :size="19" /><span><strong>Delivered Orders & Feedback</strong><small>Capture customer ratings and follow-ups</small></span><Icon name="arrow-up-right" :size="16" /></a>
                <a href="/backend/sales-crm/returns-cancellations"><Icon name="package-x" :size="19" /><span><strong>Returns & Cancellations</strong><small>Review cancellation reasons and return cases</small></span><Icon name="arrow-up-right" :size="16" /></a>
                <a href="/backend/sales-crm/support"><Icon name="headset" :size="19" /><span><strong>Customer Support</strong><small>Manage warranty, exchange and refund claims</small></span><Icon name="arrow-up-right" :size="16" /></a>
            </section>

            <Teleport to="body">
                <div v-if="selected" class="journey-backdrop" role="presentation" @click.self="closeDetail">
                    <section class="journey-dialog" role="dialog" aria-modal="true" :aria-label="`Order details ${selected.order_number}`">
                        <header class="journey-dialog-head">
                            <div><span class="journey-kicker">ORDER JOURNEY · {{ selected.order_number }}</span><h2>{{ selected.customer_name || selected.customer?.name }}</h2><p>{{ selected.customer_phone || selected.customer?.phone }}</p></div>
                            <button class="journey-close" aria-label="Close order details" @click="closeDetail"><Icon name="x" :size="19" /></button>
                        </header>
                        <div class="journey-dialog-body">
                            <div v-if="detailLoading" class="journey-state"><Icon name="loader-circle" :size="22" /> Loading order details…</div>
                            <template v-else-if="detail">
                                <div class="journey-detail-banner">
                                    <div><span class="journey-kicker">CURRENT ORDER STATUS</span><div class="journey-status large" :class="`status-${meta(detail.status).tone}`"><Icon :name="meta(detail.status).icon" :size="16" />{{ meta(detail.status).label }}</div></div>
                                    <div class="journey-detail-total"><small>Order total</small><strong>{{ money(detail.grand_total, detail.currency || 'BDT') }}</strong></div>
                                </div>
                                <section class="journey-detail-section"><h3><Icon name="package" :size="17" /> Order items</h3><div v-for="item in detail.items || []" :key="item.id" class="journey-item"><span><strong>{{ item.product_name }}</strong><small>{{ item.variant_name || item.sku || '—' }}</small></span><b>× {{ Number(item.quantity) }}</b><strong>{{ money(item.line_total, detail.currency || 'BDT') }}</strong></div></section>
                                <section class="journey-detail-section"><h3><Icon name="truck" :size="17" /> Delivery & courier</h3><div class="journey-info-grid"><div><small>Courier</small><strong>{{ detail.assigned_courier_code || detail.shipments?.[0]?.provider || 'Not assigned' }}</strong></div><div><small>Tracking code</small><strong>{{ detail.shipments?.[0]?.tracking_code || 'Not available' }}</strong></div><div><small>Delivery zone</small><strong>{{ detail.delivery_zone || '—' }}</strong></div><div><small>Delivery charge</small><strong>{{ money(detail.delivery_charge, detail.currency || 'BDT') }}</strong></div></div><p v-if="detail.delivery_address" class="journey-address"><Icon name="map-pin" :size="15" /> {{ detail.delivery_address }}</p></section>
                                <section v-if="detail.status === 'cancelled' || detail.status === 'delivery_failed' || detail.status === 'returned'" class="journey-detail-section exception-box"><h3><Icon name="alert-triangle" :size="17" /> {{ detail.status === 'cancelled' ? 'Cancellation details' : 'Delivery / return exception' }}</h3><p>{{ detail.cancellation_reason || detail.statusHistory?.[0]?.reason || 'No reason was recorded for this event.' }}</p><small>Event date: {{ date(detail.cancelled_at || detail.updated_at) }}</small></section>
                                <section class="journey-detail-section"><h3><Icon name="activity" :size="17" /> Order timeline</h3><ol class="journey-timeline"><li v-for="event in [...(detail.statusHistory || [])].reverse()" :key="event.id"><span class="journey-timeline-dot"><Icon name="circle-check" :size="13" /></span><div><strong>{{ label(event.to_status) }}</strong><p>{{ event.reason || 'Order status updated.' }}</p><small>{{ date(event.created_at) }} · {{ event.actor?.name || 'System' }}</small></div></li><li><span class="journey-timeline-dot"><Icon name="shopping-cart" :size="13" /></span><div><strong>Order placed</strong><p>Order was successfully created in the system.</p><small>{{ date(detail.created_at) }}</small></div></li></ol></section>
                                <section class="journey-detail-section"><h3><Icon name="heart-handshake" :size="17" /> Customer care actions</h3><div class="journey-care-actions"><a v-if="detail.status === 'delivered'" href="/backend/sales-crm/feedback"><Icon name="message-square-heart" :size="16" /> Record customer feedback</a><a href="/backend/sales-crm/returns-cancellations"><Icon name="package-x" :size="16" /> Review returns & cancellations</a><a v-if="detail.status === 'delivered'" href="/backend/sales-crm/support"><Icon name="headset" :size="16" /> Create warranty / support case</a></div></section>
                            </template>
                        </div>
                        <footer class="journey-dialog-foot"><button class="journey-refresh" @click="closeDetail">Close</button><a v-if="detail" class="journey-primary-link" href="/backend/orders"><Icon name="external-link" :size="15" /> Open in Order Management</a></footer>
                    </section>
                </div>
            </Teleport>
            <ProductGlobalToastStack :items="toasts" @dismiss="dismissToast" />
        </main>
    </ErpLayout>
</template>

<style scoped>
.journey-page{display:flex;flex-direction:column;gap:22px;padding:26px 30px 40px;background:#f5f7fb;min-height:100%;color:#172335}
.journey-heading{display:flex;justify-content:space-between;align-items:flex-end;gap:20px}.journey-breadcrumb{display:flex;align-items:center;gap:8px;color:#8a96a8;font-size:11px;margin-bottom:18px}.journey-breadcrumb strong{color:#344256;font-weight:700}
.journey-title{display:flex;align-items:center;gap:14px}.journey-title-icon{display:grid;place-items:center;width:52px;height:52px;border:1px solid #dce8fb;border-radius:15px;background:linear-gradient(145deg,#eff6ff,#fff);color:#3768b5}.journey-kicker{display:block;color:#168b6c;font-size:9px;font-weight:850;letter-spacing:.13em;text-transform:uppercase}.journey-title h1{margin:4px 0 3px;font-size:25px;letter-spacing:-.04em;font-weight:780}.journey-title p,.journey-panel-head p{margin:0;color:#7c8798;font-size:12px}
.journey-refresh,.journey-clear,.journey-pagination button{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:40px;padding:0 14px;border:1px solid #e0e6ee;border-radius:11px;background:#fff;color:#39475a;font-size:12px;font-weight:700;cursor:pointer}.journey-refresh:disabled,.journey-pagination button:disabled{opacity:.45;cursor:not-allowed}
.journey-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px}.journey-stat{display:flex;align-items:flex-start;gap:13px;padding:17px;border:1px solid #e7ebf1;border-radius:15px;background:#fff;box-shadow:0 3px 10px #17233505}.journey-stat-icon{display:grid;place-items:center;width:39px;height:39px;flex:0 0 39px;border-radius:12px}.tone-slate{background:#f1f4f7;color:#64748b}.tone-blue{background:#edf5ff;color:#3974c5}.tone-green{background:#eaf9f2;color:#11966c}.tone-amber{background:#fff7e7;color:#bd821c}.journey-stat div{display:grid;gap:3px}.journey-stat div span{color:#778397;font-size:11px;font-weight:650}.journey-stat strong{font-size:23px;line-height:1.1;letter-spacing:-.04em}.journey-stat small{color:#9aa4b2;font-size:10px}
.journey-panel{overflow:hidden;border:1px solid #e5eaf1;border-radius:17px;background:#fff;box-shadow:0 5px 18px #17233506}.journey-panel-head{display:flex;justify-content:space-between;align-items:center;gap:14px;padding:20px 22px;border-bottom:1px solid #edf0f4}.journey-panel-title{display:flex;align-items:center;gap:10px}.journey-panel-title h2{margin:0;font-size:16px;font-weight:780;letter-spacing:-.025em}.journey-panel-mark{display:grid;place-items:center;width:30px;height:30px;border-radius:9px;background:#eef5ff;color:#4775b8}.journey-panel-head p{margin:5px 0 0}.journey-count{padding:8px 11px;border:1px solid #dcefe7;border-radius:20px;background:#f2fbf7;color:#148363;font-size:10px;font-weight:750;white-space:nowrap}
.journey-toolbar{display:flex;align-items:center;gap:9px;padding:13px 18px;border-bottom:1px solid #edf0f4}.journey-search{display:flex;align-items:center;gap:10px;flex:1;min-width:180px;height:42px;padding:0 12px;border:1px solid #e0e6ee;border-radius:10px;color:#8b98a9}.journey-search input{width:100%;border:0;outline:0;background:transparent;color:#27364a;font-size:12px}.journey-search input::placeholder{color:#a0a9b6}.journey-search kbd{padding:3px 6px;border:1px solid #e6eaf0;border-radius:5px;color:#98a2b0;font-size:10px}
.journey-select{display:flex;align-items:center;gap:7px;height:42px;padding:0 10px;border:1px solid #e0e6ee;border-radius:10px;color:#78869a}.journey-select select{max-width:175px;border:0;outline:0;background:transparent;color:#344256;font-size:11px;font-weight:650}.journey-clear{min-height:42px}
.journey-table-wrap{overflow-x:auto}.journey-table{width:100%;border-collapse:separate;border-spacing:0;min-width:1000px}.journey-table th{padding:12px 15px;background:#f8fafc;color:#8792a2;text-align:left;font-size:9px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;white-space:nowrap}.journey-table td{padding:14px 15px;border-top:1px solid #eef1f5;vertical-align:middle}.journey-table tbody tr{transition:background .15s}.journey-table tbody tr:hover{background:#f8fcfa}.journey-order{display:grid;gap:4px;min-width:175px}.journey-order strong{color:#167d68;font-size:12px}.journey-order span{color:#2c394c;font-size:12px;font-weight:700}.journey-order small{display:flex;align-items:center;gap:5px;color:#98a2b0;font-size:10px}.journey-date,.journey-muted{color:#7f8a9b;font-size:11px}.journey-channel{display:inline-flex;align-items:center;gap:6px;color:#66758a;font-size:10px}.journey-money{font-size:12px;color:#344256;white-space:nowrap}
.journey-status{display:inline-flex;align-items:center;gap:6px;padding:7px 9px;border-radius:8px;font-size:10px;font-weight:750;white-space:nowrap}.status-amber{background:#fff7e7;color:#a96f12}.status-blue{background:#eef5ff;color:#3c6fb4}.status-indigo{background:#f0efff;color:#6659b6}.status-teal{background:#eafaf8;color:#148b83}.status-green{background:#eaf8f1;color:#13845f}.status-rose{background:#fff0f0;color:#c14e52}.status-slate{background:#f1f4f7;color:#66758a}.journey-exception{display:grid;gap:4px;max-width:220px}.journey-exception strong{color:#bd5555;font-size:10px}.journey-exception span{color:#7d8796;font-size:10px;line-height:1.45}.journey-delivered{display:inline-flex;align-items:center;gap:6px;color:#14845f;font-size:10px;font-weight:700}.journey-view{display:inline-flex;align-items:center;gap:6px;padding:8px 10px;border:1px solid #e1e7ef;border-radius:9px;background:#fff;color:#526176;font-size:10px;font-weight:700;cursor:pointer}.journey-view:hover{border-color:#b8d9ce;color:#07845f;background:#f4fbf8}
.journey-state{height:150px;text-align:center;color:#8592a3;font-size:12px}.journey-state>*{margin:4px auto}.journey-state strong,.journey-state span{display:block}.journey-pagination{display:flex;align-items:center;justify-content:space-between;padding:13px 18px;border-top:1px solid #edf0f4;color:#8994a4;font-size:10px}.journey-pagination div{display:flex;gap:7px}.journey-pagination button{min-height:34px;font-size:10px}
.journey-shortcuts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.journey-shortcuts a{display:flex;align-items:center;gap:11px;padding:15px;border:1px solid #e6ebf1;border-radius:13px;background:#fff;color:#168365;text-decoration:none;transition:.15s}.journey-shortcuts a:hover{transform:translateY(-2px);border-color:#b8dfd0;box-shadow:0 8px 20px #0a765b0c}.journey-shortcuts a span{display:grid;gap:4px;flex:1}.journey-shortcuts strong{color:#344256;font-size:11px}.journey-shortcuts small{color:#8b96a5;font-size:10px}
.journey-backdrop{position:fixed;z-index:1000;inset:0;display:grid;place-items:center;padding:22px;background:#0b1729a6;backdrop-filter:blur(9px)}.journey-dialog{display:flex;flex-direction:column;width:min(920px,100%);max-height:92dvh;overflow:hidden;border:1px solid #e4eaf1;border-radius:21px;background:#fff;box-shadow:0 35px 100px #02081740}.journey-dialog-head{display:flex;justify-content:space-between;align-items:flex-start;padding:21px 24px;border-bottom:1px solid #e9edf3;background:linear-gradient(125deg,#f7f9ff,#fff 70%)}.journey-dialog-head h2{margin:5px 0 3px;font-size:21px;letter-spacing:-.035em}.journey-dialog-head p{margin:0;color:#8290a2;font-size:12px}.journey-close{display:grid;place-items:center;width:37px;height:37px;border:1px solid #e1e7ef;border-radius:10px;background:#fff;color:#64748b;cursor:pointer}.journey-dialog-body{overflow:auto;min-height:0;padding:20px 24px}.journey-detail-banner{display:flex;justify-content:space-between;align-items:center;padding:16px 18px;border:1px solid #e4ebf2;border-radius:14px;background:#fbfcfe}.journey-status.large{margin-top:7px;font-size:12px}.journey-detail-total{display:grid;gap:4px;text-align:right}.journey-detail-total small,.journey-info-grid small{color:#8a96a6;font-size:10px}.journey-detail-total strong{font-size:19px}.journey-detail-section{margin-top:15px;padding:16px 17px;border:1px solid #e7ecf2;border-radius:14px}.journey-detail-section h3{display:flex;align-items:center;gap:8px;margin:0 0 13px;color:#344256;font-size:12px}.journey-item{display:grid;grid-template-columns:1fr auto auto;gap:18px;align-items:center;padding:10px 0;border-top:1px solid #f0f2f5;font-size:11px}.journey-item span{display:grid;gap:3px}.journey-item span small{color:#8d98a7}.journey-item b{color:#7b8798}.journey-info-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:13px}.journey-info-grid div{display:grid;gap:5px}.journey-info-grid strong{color:#344256;font-size:11px}.journey-address{display:flex;gap:7px;align-items:flex-start;margin:14px 0 0;color:#778497;font-size:11px}.exception-box{border-color:#f2dada;background:#fffafa}.exception-box h3{color:#b94d51}.exception-box p{margin:0 0 8px;color:#5d6878;font-size:12px}.exception-box small{color:#9a8585;font-size:10px}.journey-timeline{display:grid;gap:0;list-style:none;margin:0;padding:0}.journey-timeline li{display:flex;gap:11px;padding:0 0 15px}.journey-timeline li:last-child{padding-bottom:0}.journey-timeline-dot{display:grid;place-items:center;width:26px;height:26px;flex:0 0 26px;border-radius:50%;background:#eaf8f1;color:#13845f}.journey-timeline li div{display:grid;gap:4px}.journey-timeline strong{font-size:11px;color:#344256}.journey-timeline p{margin:0;color:#748194;font-size:11px}.journey-timeline small{color:#9aa4b1;font-size:10px}.journey-care-actions{display:flex;flex-wrap:wrap;gap:8px}.journey-care-actions a,.journey-primary-link{display:inline-flex;align-items:center;gap:7px;padding:9px 11px;border:1px solid #dcebe5;border-radius:9px;background:#f4fbf8;color:#117b5d;text-decoration:none;font-size:10px;font-weight:750}.journey-dialog-foot{display:flex;justify-content:flex-end;gap:9px;padding:13px 24px;border-top:1px solid #e9edf3;background:#fff}
.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
@media(max-width:1000px){.journey-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.journey-toolbar{flex-wrap:wrap}.journey-search{flex-basis:100%}.journey-shortcuts{grid-template-columns:1fr}}
@media(max-width:650px){.journey-page{padding:17px 12px 28px;gap:15px}.journey-heading{align-items:flex-start;flex-direction:column}.journey-title h1{font-size:21px}.journey-stats{gap:8px}.journey-stat{padding:12px;gap:8px}.journey-stat-icon{width:33px;height:33px;flex-basis:33px}.journey-stat strong{font-size:19px}.journey-stat small{font-size:9px}.journey-panel-head{align-items:flex-start;padding:15px}.journey-count{font-size:9px}.journey-toolbar{padding:11px}.journey-select{flex:1;min-width:0}.journey-select select{max-width:100%;width:100%}.journey-clear{flex:0 0 auto}.journey-pagination{padding:12px;gap:8px}.journey-pagination button{padding:0 8px}.journey-backdrop{align-items:end;padding:8px}.journey-dialog{max-height:94dvh;border-radius:18px 18px 12px 12px}.journey-dialog-head{padding:17px}.journey-dialog-body{padding:14px}.journey-dialog-foot{padding:12px 14px calc(12px + env(safe-area-inset-bottom))}.journey-info-grid{grid-template-columns:1fr 1fr}.journey-item{gap:8px}.journey-detail-banner{padding:13px}.journey-detail-section{padding:13px}}
</style>
