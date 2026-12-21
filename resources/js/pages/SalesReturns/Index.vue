<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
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
    returnable_quantity: number;
}
type ReturnDisposition = 'restock' | 'damaged' | 'quarantine' | 'rejected';
interface Order {
    id: number;
    order_number: string;
    customer_name: string;
    location_id: number;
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
const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
});
const { can } = useAuthorization();
const orders = ref<Order[]>([]);
const cashAccounts = ref<CashAccount[]>([]);
const records = ref<ReturnRecord[]>([]);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const success = ref('');
const form = reactive({
    sales_order_id: '',
    return_date: new Date().toISOString().slice(0, 10),
    refund_method: 'cash',
    cash_account_id: '',
    reason: '',
    quantities: {} as Record<number, string>,
    dispositions: {} as Record<number, ReturnDisposition>,
    dispositionNotes: {} as Record<number, string>,
});
const selectedOrder = computed(() =>
    orders.value.find((o) => String(o.id) === form.sales_order_id),
);
const total = computed(() =>
    (selectedOrder.value?.items ?? []).reduce(
        (sum, item) =>
            sum +
            Number(form.quantities[item.id] || 0) * Number(item.unit_price),
        0,
    ),
);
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
    const r = await fetch(url, {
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
    const p = await r.json().catch(() => ({}));
    if (!r.ok)
        throw new Error(
            p.message ||
                Object.values(p.errors ?? {})
                    .flat()
                    .join(' ') ||
                `Request failed (${r.status})`,
        );
    return p as T;
}
async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const [o, r] = await Promise.all([
            api<{ data: Order[]; cash_accounts: CashAccount[] }>(
                '/api/v1/backend/sales-returns/options',
            ),
            api<{ data: ReturnRecord[] }>(
                '/api/v1/backend/sales-returns?per_page=50',
            ),
        ]);
        orders.value = o.data;
        cashAccounts.value = o.cash_accounts;
        records.value = r.data;
        if (!form.cash_account_id && cashAccounts.value.length)
            form.cash_account_id = String(cashAccounts.value[0].id);
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to load sales returns.';
    } finally {
        loading.value = false;
    }
}
async function submit(): Promise<void> {
    if (!selectedOrder.value) return;
    const items = selectedOrder.value.items
        .filter((i) => Number(form.quantities[i.id] || 0) > 0)
        .map((i) => ({
            sales_order_item_id: i.id,
            quantity: form.quantities[i.id],
            disposition: form.dispositions[i.id] || 'restock',
            disposition_note: form.dispositionNotes[i.id] || null,
        }));
    if (!items.length) {
        error.value = 'Select at least one return quantity.';
        return;
    }
    saving.value = true;
    error.value = '';
    try {
        await api('/api/v1/backend/sales-returns', {
            method: 'POST',
            body: JSON.stringify({
                sales_order_id: Number(form.sales_order_id),
                idempotency_key: crypto.randomUUID(),
                return_date: form.return_date,
                refund_method: form.refund_method,
                cash_account_id:
                    form.refund_method === 'store_credit'
                        ? null
                        : Number(form.cash_account_id),
                reason: form.reason,
                items,
            }),
        });
        success.value =
            'Return recorded and refund posted. Only items marked Restock were added to sellable inventory.';
        form.sales_order_id = '';
        form.quantities = {};
        form.dispositions = {};
        form.dispositionNotes = {};
        form.reason = '';
        await load();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to complete return.';
    } finally {
        saving.value = false;
    }
}
onMounted(load);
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
                <button
                    class="sr-btn sr-secondary"
                    type="button"
                    :disabled="loading"
                    @click="load"
                >
                    <Icon name="refresh-cw" :size="14" />{{
                        loading ? 'Refreshing…' : 'Refresh records'
                    }}
                </button>
            </header>
            <div v-if="error" class="sr-alert sr-alert-error" role="alert">
                <Icon name="alert-circle" :size="17" /><span>{{ error }}</span
                ><button
                    type="button"
                    aria-label="Dismiss error"
                    @click="error = ''"
                >
                    <Icon name="x" :size="14" />
                </button>
            </div>
            <div v-if="success" class="sr-alert sr-alert-success" role="status">
                <Icon name="check-circle-2" :size="17" /><span>{{
                    success
                }}</span
                ><button
                    type="button"
                    aria-label="Dismiss success"
                    @click="success = ''"
                >
                    <Icon name="x" :size="14" />
                </button>
            </div>
            <section class="sr-kpis" aria-label="Sales return overview">
                <article>
                    <span class="sr-kpi-icon"
                        ><Icon name="receipt" :size="17"
                    /></span>
                    <div>
                        <small>Recorded returns</small
                        ><strong>{{
                            records.length.toLocaleString('en-BD')
                        }}</strong>
                    </div>
                </article>
                <article>
                    <span class="sr-kpi-icon sr-kpi-green"
                        ><Icon name="wallet" :size="17"
                    /></span>
                    <div>
                        <small>Total refunds</small
                        ><strong
                            >BDT
                            {{
                                records
                                    .reduce(
                                        (sum, item) =>
                                            sum +
                                            Number(item.refund_amount || 0),
                                        0,
                                    )
                                    .toLocaleString('en-BD', {
                                        minimumFractionDigits: 2,
                                        maximumFractionDigits: 2,
                                    })
                            }}</strong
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
                            orders.length.toLocaleString('en-BD')
                        }}</strong>
                    </div>
                </article>
            </section>
            <section v-if="can('system.sales_returns.create')" class="sr-card">
                <header class="sr-card-head">
                    <div class="sr-section-icon">
                        <Icon name="corner-up-left" :size="17" />
                    </div>
                    <div class="sr-head-copy">
                        <h2>Process a sales return</h2>
                        <p>
                            Select fulfilled quantities, classify each returned
                            item and choose the refund method.
                        </p>
                    </div>
                    <span class="sr-chip">Return workflow</span>
                </header>
                <div class="sr-card-body">
                    <div class="sr-form-grid">
                        <label
                            ><span>Sales order <i>*</i></span
                            ><select v-model="form.sales_order_id" required>
                                <option value="">Choose fulfilled order</option>
                                <option
                                    v-for="o in orders"
                                    :key="o.id"
                                    :value="String(o.id)"
                                >
                                    {{ o.order_number }} — {{ o.customer_name }}
                                </option></select
                            ><small
                                >Only orders with fulfilled quantities are
                                available.</small
                            ></label
                        >
                        <label
                            ><span>Return date</span
                            ><input v-model="form.return_date" type="date"
                        /></label>
                        <label
                            ><span>Refund method</span
                            ><select v-model="form.refund_method">
                                <option value="cash">Cash refund</option>
                                <option value="bank">Bank refund</option>
                                <option value="store_credit">
                                    Customer store credit
                                </option>
                            </select></label
                        >
                        <label
                            v-if="form.refund_method !== 'store_credit'"
                            class="sr-wide"
                            ><span>Refund cash / bank account</span
                            ><select v-model="form.cash_account_id">
                                <option value="">Choose account</option>
                                <option
                                    v-for="a in cashAccounts"
                                    :key="a.id"
                                    :value="String(a.id)"
                                >
                                    {{ a.code }} — {{ a.name }}
                                </option>
                            </select></label
                        >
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
                                >{{ selectedOrder.items.length }} items</span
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
                                                :aria-label="`Return quantity for ${i.product_name}`"
                                                :disabled="
                                                    i.returnable_quantity <= 0
                                                "
                                            />
                                        </td>
                                        <td>
                                            <div class="sr-disposition-cell">
                                                <select
                                                    v-model="
                                                        form.dispositions[i.id]
                                                    "
                                                    class="sr-disposition-select"
                                                    :disabled="
                                                        i.returnable_quantity <=
                                                        0
                                                    "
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
                                                    placeholder="Optional note"
                                                    :disabled="
                                                        i.returnable_quantity <=
                                                        0
                                                    "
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
                    </div>
                    <div v-else class="sr-placeholder">
                        <Icon name="package-search" :size="21" />
                        <div>
                            <strong>Select an order to continue</strong>
                            <p>
                                Its fulfilled items and remaining returnable
                                quantities will appear here.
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
                            {{
                                total.toLocaleString('en-BD', {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2,
                                })
                            }}</strong
                        >
                    </div>
                    <button
                        class="sr-btn sr-primary"
                        type="button"
                        :disabled="saving || !selectedOrder || total <= 0"
                        @click="submit"
                    >
                        <Icon
                            :name="saving ? 'loader-circle' : 'check-circle-2'"
                            :size="15"
                        />{{
                            saving
                                ? 'Processing return…'
                                : 'Complete return & refund'
                        }}
                    </button>
                </footer>
                <div class="sr-note">
                    <Icon name="shield-check" :size="14" />Only items marked
                    Restock increase sellable inventory. Damaged, quarantine and
                    rejected items remain excluded; the refund is recorded in
                    the finance ledger.
                </div>
            </section>
            <section class="sr-card sr-records">
                <header class="sr-card-head">
                    <div class="sr-section-icon sr-muted-icon">
                        <Icon name="clipboard-list" :size="17" />
                    </div>
                    <div class="sr-head-copy">
                        <h2>Recent return records</h2>
                        <p>Completed return and refund transactions.</p>
                    </div>
                    <span class="sr-chip">{{ records.length }} records</span>
                </header>
                <div v-if="loading" class="sr-state">
                    <span class="sr-loader"></span
                    ><strong>Loading return records…</strong>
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
                            <tr v-for="r in records" :key="r.id">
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
                                <td class="sr-nowrap">{{ r.return_date }}</td>
                                <td class="sr-capitalize">
                                    {{ r.refund_method.replace('_', ' ') }}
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
                                        Number(r.refund_amount).toLocaleString(
                                            'en-BD',
                                            {
                                                minimumFractionDigits: 2,
                                                maximumFractionDigits: 2,
                                            },
                                        )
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
                                        >{{ r.status }}</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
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
</style>
