<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

interface Props { userName?: string; userEmail?: string; canManage?: boolean; canPostFinance?: boolean }
interface Settlement {
    id: number; provider: string; statement_reference: string; payout_reference?: string | null;
    payout_date?: string | null; gross_cod: string; delivery_charges: string; cod_fees: string;
    return_charges: string; adjustments: string; net_payable: string; received_amount?: string | null;
    received_at?: string | null; status: string; lines_count?: number; journal_entry_id?: number | null;
    journal_entry?: { id: number; entry_number: string; status: string } | null;
    journal_entries?: { id: number; location_id: number; location?: { id: number; name: string } | null; journal_entry?: { id: number; entry_number: string; status: string } | null }[];
    bank_account?: { id: number; code: string; name: string } | null;
}
const props = withDefaults(defineProps<Props>(), { userName: '', userEmail: '', canManage: false, canPostFinance: false });
const rows = ref<Settlement[]>([]);
const loading = ref(false); const busy = ref(false); const error = ref(''); const success = ref('');
const statement = ref<File | null>(null);
const importForm = reactive({ statement_reference: '', payout_reference: '', payout_date: '', notes: '' });
const selected = ref<Settlement | null>(null);
const lines = ref<Record<string, unknown>[]>([]);
const reconcileForm = reactive({ received_amount: '', received_at: '', payout_reference: '', notes: '', bank_account_id: '' });
const bankAccounts = ref<{ id: number; code: string; name: string }[]>([]);
const showReconcile = ref(false);
const money = (v?: string | number | null) => new Intl.NumberFormat('en-BD', { style: 'currency', currency: 'BDT', maximumFractionDigits: 2 }).format(Number(v ?? 0));
const csrf = () => decodeURIComponent(document.cookie.split('; ').find(v => v.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
async function api<T>(url: string, options: RequestInit = {}): Promise<T> {
    const response = await fetch(url, { credentials: 'same-origin', ...options, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(options.body && !(options.body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}), ...(options.body ? { 'X-XSRF-TOKEN': csrf() } : {}), ...options.headers } });
    const body = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(body.message || Object.values(body.errors ?? {}).flat().join(' ') || `Request failed (${response.status})`);
    return body as T;
}
async function loadFinanceOptions() {
    if (!props.canPostFinance) return;
    try {
        const result = await api<{ data: { id: number; code: string; name: string }[] }>('/api/v1/backend/shipping/cod-settlements/finance-options');
        bankAccounts.value = result.data;
        if (!reconcileForm.bank_account_id && bankAccounts.value.length) reconcileForm.bank_account_id = String(bankAccounts.value[0].id);
    } catch (e) { error.value = e instanceof Error ? e.message : 'Unable to load finance bank accounts.'; }
}
async function load() {
    loading.value = true; error.value = '';
    try { const result = await api<{ data: { data: Settlement[] } }>('/api/v1/backend/shipping/cod-settlements'); rows.value = result.data.data; }
    catch (e) { error.value = e instanceof Error ? e.message : 'Unable to load courier settlements.'; }
    finally { loading.value = false; }
}
async function importStatement() {
    if (!statement.value) { error.value = 'Select a CSV statement first.'; return; }
    busy.value = true; error.value = ''; success.value = '';
    try {
        const body = new FormData(); body.append('statement', statement.value); body.append('statement_reference', importForm.statement_reference);
        if (importForm.payout_reference) body.append('payout_reference', importForm.payout_reference);
        if (importForm.payout_date) body.append('payout_date', importForm.payout_date);
        if (importForm.notes) body.append('notes', importForm.notes);
        const result = await api<{ message: string; data: { imported_rows: number; matched_rows: number; unmatched_rows: number } }>('/api/v1/backend/shipping/cod-settlements/import', { method: 'POST', body });
        success.value = `${result.message} ${result.data.matched_rows} matched, ${result.data.unmatched_rows} unmatched.`;
        statement.value = null; importForm.statement_reference = ''; importForm.payout_reference = ''; importForm.payout_date = ''; importForm.notes = '';
        await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Statement import failed.'; }
    finally { busy.value = false; }
}
async function openSettlement(item: Settlement) {
    error.value = ''; selected.value = item;
    try { const result = await api<{ data: Settlement & { lines: Record<string, unknown>[] } }>(`/api/v1/backend/shipping/cod-settlements/${item.id}`); lines.value = result.data.lines; }
    catch (e) { error.value = e instanceof Error ? e.message : 'Unable to load settlement details.'; }
}
function startReconcile(item: Settlement) {
    selected.value = item; reconcileForm.received_amount = item.received_amount || item.net_payable; reconcileForm.received_at = new Date().toISOString().slice(0, 16);
    reconcileForm.payout_reference = item.payout_reference ?? ''; reconcileForm.notes = ''; reconcileForm.bank_account_id = String(item.bank_account?.id ?? bankAccounts.value[0]?.id ?? ''); showReconcile.value = true;
}
async function matchLine(line: Record<string, unknown>) {
    if (!selected.value) return;
    const shipmentId = window.prompt('Enter the shipment ID from the Shipping register:');
    if (!shipmentId || !/^\d+$/.test(shipmentId)) return;
    const tracking = window.prompt('Confirm the exact tracking code shown on that shipment:');
    if (!tracking) return;
    const reason = window.prompt('Why is this statement row being manually matched?');
    if (!reason || reason.trim().length < 10) return;
    busy.value = true; error.value = '';
    try {
        await api(`/api/v1/backend/shipping/cod-settlements/${selected.value.id}/lines/${line.id}/match`, { method: 'POST', body: JSON.stringify({ shipment_id: Number(shipmentId), confirmed_tracking_code: tracking.trim(), reason: reason.trim() }) });
        const result = await api<{ data: Settlement & { lines: Record<string, unknown>[] } }>(`/api/v1/backend/shipping/cod-settlements/${selected.value.id}`);
        lines.value = result.data.lines; await load(); success.value = 'Statement row manually matched and audited.';
    } catch (e) { error.value = e instanceof Error ? e.message : 'Unable to match statement row.'; }
    finally { busy.value = false; }
}
async function reconcile() {
    if (!selected.value) return; busy.value = true; error.value = ''; success.value = '';
    try {
        const result = await api<{ message: string }>(`/api/v1/backend/shipping/cod-settlements/${selected.value.id}/reconcile`, { method: 'POST', body: JSON.stringify({ ...reconcileForm, bank_account_id: Number(reconcileForm.bank_account_id), received_at: new Date(reconcileForm.received_at).toISOString() }) });
        success.value = result.message; showReconcile.value = false; await load();
    } catch (e) { error.value = e instanceof Error ? e.message : 'Reconciliation failed.'; }
    finally { busy.value = false; }
}
onMounted(async () => { await loadFinanceOptions(); await load(); });
</script>
<template>
    <Head title="Courier COD Settlements" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <section class="orders-page shipping-cod-page order-master-page">
            <header class="orders-hero shipping-hero">
                <div>
                    <div class="orders-breadcrumb">
                        <a href="/backend/shipping-delivery">Shipping &amp; Delivery</a>
                        <Icon name="chevron-right" :size="13" />
                        <strong>COD Settlements</strong>
                    </div>
                    <div class="orders-title">
                        <span class="orders-title-icon"><Icon name="wallet" :size="24" /></span>
                        <div>
                            <h1>Courier COD Settlements</h1>
                            <p>Import courier statements, match consignment records and reconcile actual payouts.</p>
                        </div>
                    </div>
                </div>
                <a href="/templates/steadfast-cod-settlement-template.csv" download class="orders-secondary">
                    <Icon name="download" :size="16" /> Download CSV template
                </a>
            </header>

            <div v-if="error" class="orders-error" role="alert">
                <Icon name="alert-circle" :size="18" /><span>{{ error }}</span>
            </div>
            <div v-if="success" class="orders-notice" role="status">
                <Icon name="check-circle" :size="18" /><span>{{ success }}</span>
            </div>

            <section v-if="props.canManage" class="orders-panel shipping-import-panel">
                <div class="orders-panel-head">
                    <div>
                        <h2><Icon name="file-up" :size="17" /> Import Steadfast statement</h2>
                        <p>CSV only. Import does not post accounting journals or mark a payout as received.</p>
                    </div>
                </div>
                <div class="shipping-import-form">
                    <label>Statement reference<input v-model="importForm.statement_reference" required class="shipping-form-control" placeholder="Unique statement ID" /></label>
                    <label>Payout reference<input v-model="importForm.payout_reference" class="shipping-form-control" /></label>
                    <label>Payout date<input v-model="importForm.payout_date" type="date" class="shipping-form-control" /></label>
                    <label>CSV statement<input type="file" accept=".csv,text/csv" class="shipping-form-control file-control" @change="statement = ($event.target as HTMLInputElement).files?.[0] ?? null" /></label>
                    <label class="shipping-import-notes">Notes<input v-model="importForm.notes" class="shipping-form-control" /></label>
                    <div class="shipping-import-submit">
                        <button @click="importStatement" :disabled="busy || !importForm.statement_reference || !statement" class="orders-primary">
                            <Icon name="upload" :size="16" /> {{ busy ? 'Importing…' : 'Import statement' }}
                        </button>
                    </div>
                </div>
            </section>

            <section class="orders-panel shipping-settlement-panel">
                <div class="orders-panel-head">
                    <div>
                        <h2>Imported payouts</h2>
                        <p>Review courier remittances, compare payout values and reconcile bank receipts.</p>
                    </div>
                    <div class="shipping-register-actions">
                        <span class="orders-count">{{ rows.length }} statements</span>
                        <button class="orders-secondary compact" @click="load"><Icon name="refresh-cw" :size="15" /> Refresh</button>
                    </div>
                </div>
                <div class="orders-table-wrap">
                    <table class="orders-table shipping-table">
                        <thead><tr>
                            <th>Statement</th><th>Payout date</th><th>Rows</th><th>Net payable</th><th>Received</th><th>Status</th><th><span class="sr-only">Actions</span></th>
                        </tr></thead>
                        <tbody>
                            <tr v-if="loading"><td colspan="7" class="orders-empty">Loading settlement statements…</td></tr>
                            <tr v-else-if="rows.length === 0"><td colspan="7" class="orders-empty"><Icon name="wallet" :size="25" /><strong>No settlement statements yet</strong><span>Import a courier CSV statement to begin reconciliation.</span></td></tr>
                            <tr v-for="item in rows" :key="item.id">
                                <td><strong>{{ item.statement_reference }}</strong><small>{{ item.payout_reference || 'No payout ref' }}</small></td>
                                <td>{{ item.payout_date || '—' }}</td>
                                <td>{{ item.lines_count ?? 0 }}</td>
                                <td><strong>{{ money(item.net_payable) }}</strong></td>
                                <td>{{ item.received_amount ? money(item.received_amount) : '—' }}</td>
                                <td><span class="shipping-status-pill" :class="`status-${item.status}`">{{ item.status.replaceAll('_', ' ') }}</span></td>
                                <td>
                                    <div class="orders-row-actions">
                                        <button title="View statement details" aria-label="View statement details" @click="openSettlement(item)"><Icon name="eye" :size="16" /></button>
                                        <button v-if="props.canManage && props.canPostFinance && (['imported','short_paid','overpaid'].includes(item.status) || (item.status === 'reconciled' && !item.journal_entry_id))" title="Reconcile payout" aria-label="Reconcile payout" class="shipping-row-primary" @click="startReconcile(item)"><Icon name="scale" :size="16" /></button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section v-if="selected && !showReconcile" class="orders-panel shipping-settlement-details">
                <div class="orders-panel-head">
                    <div>
                        <h2>Statement details</h2>
                        <p>{{ selected.statement_reference }} <span v-if="selected.payout_reference">· {{ selected.payout_reference }}</span></p>
                        <div v-if="selected.journal_entries?.length" class="shipping-journal-note">
                            <strong>Posted accounting journals</strong>
                            <p v-for="item in selected.journal_entries" :key="item.id">{{ item.location?.name || `Location ${item.location_id}` }}: {{ item.journal_entry?.entry_number || 'Journal posted' }} ({{ item.journal_entry?.status || 'posted' }})</p>
                        </div>
                        <p v-else-if="selected.journal_entry" class="shipping-journal-note">Posted journal: {{ selected.journal_entry.entry_number }}</p>
                    </div>
                    <button class="orders-secondary compact" @click="selected = null; lines = []"><Icon name="x" :size="15" /> Close</button>
                </div>
                <div class="orders-table-wrap">
                    <table class="orders-table shipping-detail-table">
                        <thead><tr><th>Tracking</th><th>Order</th><th>Gross COD</th><th>Expected COD</th><th>Variance</th><th>Delivery</th><th>COD fee</th><th>Return</th><th>Net</th><th>Match</th></tr></thead>
                        <tbody>
                            <tr v-for="line in lines" :key="String(line.id)">
                                <td>{{ line.tracking_code }}</td>
                                <td>{{ (line.shipment as Record<string, any> | undefined)?.order?.order_number || line.invoice_reference || '—' }}</td>
                                <td>{{ money(line.gross_cod as string) }}</td>
                                <td>{{ (line.metadata as Record<string, any> | undefined)?.expected_cod ? money((line.metadata as Record<string, any>).expected_cod as string) : '—' }}</td>
                                <td>{{ (line.metadata as Record<string, any> | undefined)?.cod_variance ? money((line.metadata as Record<string, any>).cod_variance as string) : '—' }}</td>
                                <td>{{ money(line.delivery_charge as string) }}</td>
                                <td>{{ money(line.cod_fee as string) }}</td>
                                <td>{{ money(line.return_charge as string) }}</td>
                                <td><strong>{{ money(line.net_payable as string) }}</strong></td>
                                <td><span class="shipping-status-pill" :class="`status-${line.match_status}`">{{ line.match_status }}</span><button v-if="props.canManage && ['unmatched','amount_mismatch'].includes(String(line.match_status))" @click="matchLine(line)" class="shipping-text-action">Match</button></td>
                            </tr>
                            <tr v-if="!lines.length"><td colspan="10" class="orders-empty">No statement lines available.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div v-if="showReconcile && selected" class="shipping-modal-backdrop">
                <div class="shipping-modal shipping-reconcile-modal">
                    <div class="shipping-modal-head">
                        <div><span class="shipping-modal-eyebrow">FINANCE CONTROL</span><h2>Reconcile payout</h2><p>Expected: {{ money(selected.net_payable) }}. A general-ledger journal is posted only when the full bank receipt matches exactly.</p></div>
                        <button class="shipping-modal-close" aria-label="Close dialog" @click="showReconcile = false"><Icon name="x" :size="18" /></button>
                    </div>
                    <div class="shipping-reconcile-fields">
                        <label>Actual total received to date<input v-model="reconcileForm.received_amount" type="number" min="0" step="0.01" class="shipping-form-control" /></label>
                        <label>Received at<input v-model="reconcileForm.received_at" type="datetime-local" class="shipping-form-control" /></label>
                        <label>Deposit account<select v-model="reconcileForm.bank_account_id" class="shipping-form-control"><option v-for="account in bankAccounts" :key="account.id" :value="String(account.id)">{{ account.code }} · {{ account.name }}</option></select></label>
                        <label>Payout reference<input v-model="reconcileForm.payout_reference" class="shipping-form-control" /></label>
                        <label class="span-two">Reconciliation note<textarea v-model="reconcileForm.notes" rows="3" class="shipping-form-control" placeholder="Bank/cash receipt evidence or variance explanation" /></label>
                    </div>
                    <div class="shipping-modal-footer">
                        <button class="orders-secondary" @click="showReconcile = false">Cancel</button>
                        <button class="orders-primary" @click="reconcile" :disabled="busy || !reconcileForm.received_amount || !reconcileForm.received_at || !reconcileForm.bank_account_id || reconcileForm.notes.trim().length < 5">{{ busy ? 'Saving…' : 'Save reconciliation' }}</button>
                    </div>
                </div>
            </div>
        </section>
    </ErpLayout>
</template>
<style scoped>
.shipping-cod-page { display:flex; flex-direction:column; gap:18px; min-width:0; }
.shipping-hero { align-items:flex-end; justify-content:space-between; gap:20px; margin:0 !important; }
.shipping-cod-page .orders-primary,.shipping-cod-page .orders-secondary { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:40px; padding:0 14px; border:1px solid var(--ms-border); border-radius:10px; background:var(--ms-surface); color:var(--ms-text-primary); font-size:12px; font-weight:650; text-decoration:none; white-space:nowrap; }
.shipping-cod-page .orders-primary { border-color:var(--ms-primary); background:var(--ms-primary); color:#fff; }
.shipping-cod-page .orders-secondary:hover { border-color:var(--ms-primary); background:var(--ms-primary-soft); color:var(--ms-primary); }
.shipping-cod-page .orders-panel { overflow:hidden; }
.shipping-cod-page .orders-panel-head { display:flex; align-items:center; justify-content:space-between; gap:14px; padding:18px 20px; border-bottom:1px solid var(--ms-border); }
.shipping-cod-page .orders-panel-head h2 { display:flex; align-items:center; gap:8px; margin:0; color:var(--ms-text-primary); font-size:15px; font-weight:750; }
.shipping-cod-page .orders-panel-head h2 svg { color:var(--ms-primary); }
.shipping-cod-page .orders-panel-head p { margin:5px 0 0; color:var(--ms-text-secondary); font-size:11px; line-height:1.5; }
.shipping-import-form { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; padding:18px 20px; }
.shipping-import-form label,.shipping-reconcile-fields label { display:flex; flex-direction:column; gap:6px; min-width:0; color:var(--ms-text-secondary); font-size:11px; font-weight:650; }
.shipping-form-control { width:100%; min-width:0; min-height:38px; padding:8px 10px; border:1px solid var(--ms-border); border-radius:9px; background:var(--ms-control-bg,var(--ms-surface)); color:var(--ms-text-primary); font:inherit; font-size:12px; }
.shipping-form-control.file-control { padding:7px; font-size:10px; }
.shipping-import-notes { grid-column:span 3; }
.shipping-import-submit { display:flex; align-items:flex-end; }
.shipping-import-submit button { width:100%; min-height:38px; }
.shipping-register-actions { display:flex; align-items:center; gap:9px; }
.shipping-cod-page .orders-secondary.compact { min-height:34px; padding:0 11px; font-size:11px; }
.shipping-cod-page .orders-table { min-width:850px; }
.shipping-cod-page .orders-table th { padding:12px 15px; text-align:left; }
.shipping-cod-page .orders-table td { padding:13px 15px; border-top:1px solid var(--ms-border); color:var(--ms-text-primary); font-size:12px; vertical-align:middle; }
.shipping-cod-page .orders-table td strong { color:var(--ms-text-primary); font-weight:700; }
.shipping-cod-page .orders-table td small { display:block; margin-top:4px; color:var(--ms-text-muted); font-size:10px; }
.shipping-cod-page .orders-table tbody tr:hover { background:var(--ms-table-row-hover); }
.shipping-cod-page .orders-empty { height:130px; text-align:center; color:var(--ms-text-secondary); }
.shipping-cod-page .orders-empty > * { display:block; margin:5px auto; }
.shipping-cod-page .orders-row-actions { display:flex; gap:5px; }
.shipping-cod-page .orders-row-actions button { display:grid; place-items:center; width:32px; height:32px; padding:0; border:1px solid var(--ms-border); border-radius:8px; background:var(--ms-surface); color:var(--ms-text-secondary); }
.shipping-cod-page .orders-row-actions button:hover { border-color:var(--ms-primary); background:var(--ms-primary-soft); color:var(--ms-primary); }
.shipping-cod-page .orders-row-actions button.shipping-row-primary { border-color:var(--ms-primary); background:var(--ms-primary); color:#fff; }
.shipping-status-pill { display:inline-flex; align-items:center; padding:5px 8px; border-radius:7px; background:var(--ms-surface-muted); color:var(--ms-text-secondary); font-size:10px; font-weight:700; text-transform:capitalize; white-space:nowrap; }
.shipping-status-pill.status-reconciled,.shipping-status-pill.status-matched { background:#eaf8f1; color:#07865f; }
.shipping-status-pill.status-short_paid,.shipping-status-pill.status-amount_mismatch,.shipping-status-pill.status-unmatched { background:#fff6df; color:#9a6700; }
.shipping-status-pill.status-overpaid { background:#fef0e8; color:#b45309; }
.shipping-text-action { margin-left:7px; color:var(--ms-primary); font-size:10px; font-weight:700; }
.shipping-settlement-details .orders-panel-head { align-items:flex-start; }
.shipping-journal-note { margin-top:9px; color:var(--ms-success); font-size:10px; line-height:1.5; }
.shipping-journal-note p { margin-top:3px; }
.shipping-detail-table { min-width:1150px; }
.shipping-detail-table th,.shipping-detail-table td { padding:10px 11px !important; }
.shipping-modal-backdrop { position:fixed; inset:0; z-index:80; display:flex; align-items:center; justify-content:center; overflow-y:auto; padding:18px; background:#0f172a80; backdrop-filter:blur(4px); }
.shipping-reconcile-modal { width:min(100%,620px); padding:22px; border:1px solid var(--ms-border); border-radius:18px; background:var(--ms-surface); color:var(--ms-text-primary); box-shadow:0 28px 90px #02081740; }
.shipping-modal-head { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; padding-bottom:16px; border-bottom:1px solid var(--ms-border); }
.shipping-modal-head h2 { margin:4px 0 0; color:var(--ms-text-primary); font-size:18px; font-weight:750; }
.shipping-modal-head p { margin:6px 0 0; color:var(--ms-text-secondary); font-size:11px; line-height:1.55; }
.shipping-modal-eyebrow { color:var(--ms-primary); font-size:9px; font-weight:800; letter-spacing:.12em; }
.shipping-modal-close { display:grid; place-items:center; width:34px; height:34px; border:1px solid var(--ms-border); border-radius:9px; background:var(--ms-surface); color:var(--ms-text-secondary); }
.shipping-reconcile-fields { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; padding-top:17px; }
.shipping-reconcile-fields .span-two { grid-column:span 2; }
.shipping-modal-footer { display:flex; justify-content:flex-end; gap:8px; margin-top:20px; padding-top:15px; border-top:1px solid var(--ms-border); }
.shipping-modal-footer button { min-height:40px; padding:0 16px; border-radius:9px; }
@media(max-width:1000px) { .shipping-import-form { grid-template-columns:repeat(2,minmax(0,1fr)); } .shipping-import-notes { grid-column:auto; } }
@media(max-width:760px) { .shipping-hero { align-items:flex-start; flex-direction:column; } .shipping-import-form { grid-template-columns:1fr 1fr; } .shipping-reconcile-modal { padding:16px; } }
@media(max-width:560px) { .shipping-import-form,.shipping-reconcile-fields { grid-template-columns:1fr; } .shipping-reconcile-fields .span-two { grid-column:auto; } .shipping-import-notes { grid-column:auto; } .shipping-import-submit { grid-column:1; } .shipping-register-actions { width:100%; justify-content:space-between; } .shipping-cod-page .orders-panel-head { align-items:flex-start; flex-direction:column; } .shipping-modal-footer { flex-direction:column-reverse; } .shipping-modal-footer button { width:100%; } }
</style>