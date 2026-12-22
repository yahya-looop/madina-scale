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
        <section class="orders-page cod-settlements-page order-master-page">
            <header class="orders-hero cod-hero">
                <div>
                    <div class="orders-breadcrumb"><a href="/backend/dashboard">Workspace</a><Icon name="chevron-right" :size="13"/><a href="/backend/shipping-delivery">Shipping &amp; Delivery</a><Icon name="chevron-right" :size="13"/><strong>COD Settlements</strong></div>
                    <div class="orders-title"><span class="orders-title-icon cod-title-icon"><Icon name="wallet" :size="24"/></span><div><h1>Courier COD Settlements</h1><p>Import courier statements, match consignment records and reconcile actual payouts.</p></div></div>
                </div>
                <a href="/templates/steadfast-cod-settlement-template.csv" download class="orders-secondary cod-template-button"><Icon name="download" :size="16"/> Download CSV template</a>
            </header>
            <div v-if="error" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ error }}</div>
            <div v-if="success" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700">{{ success }}</div>
            <section v-if="props.canManage" class="orders-panel cod-import-panel">
                <h2 class="font-semibold">Import Steadfast statement</h2><p class="mt-1 text-xs text-slate-500">CSV only. Import does not post accounting journals or mark a payout as received.</p>
                <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                    <label class="text-sm">Statement reference<input v-model="importForm.statement_reference" required class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" placeholder="Unique statement ID" /></label>
                    <label class="text-sm">Payout reference<input v-model="importForm.payout_reference" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label>
                    <label class="text-sm">Payout date<input v-model="importForm.payout_date" type="date" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label>
                    <label class="text-sm">CSV statement<input type="file" accept=".csv,text/csv" class="mt-1 block w-full text-sm" @change="statement = ($event.target as HTMLInputElement).files?.[0] ?? null" /></label>
                    <label class="text-sm md:col-span-2 xl:col-span-3">Notes<input v-model="importForm.notes" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label>
                    <div class="flex items-end"><button @click="importStatement" :disabled="busy || !importForm.statement_reference || !statement" class="w-full rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{{ busy ? 'Importing…' : 'Import statement' }}</button></div>
                </div>
            </section>
            <section class="orders-panel cod-register-panel">
                <div class="orders-panel-head"><h2 class="font-semibold">Imported payouts</h2><button @click="load" class="orders-secondary">Refresh</button></div>
                <div class="orders-table-wrap"><table class="orders-table cod-table"><thead class="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-800"><tr><th class="p-3">Statement</th><th class="p-3">Payout date</th><th class="p-3">Rows</th><th class="p-3">Net payable</th><th class="p-3">Received</th><th class="p-3">Status</th><th class="p-3">Actions</th></tr></thead><tbody><tr v-for="item in rows" :key="item.id" class="border-t dark:border-slate-700"><td class="p-3 font-medium">{{ item.statement_reference }}<div class="text-xs text-slate-500">{{ item.payout_reference || 'No payout ref' }}</div></td><td class="p-3">{{ item.payout_date || '—' }}</td><td class="p-3">{{ item.lines_count ?? 0 }}</td><td class="p-3">{{ money(item.net_payable) }}</td><td class="p-3">{{ item.received_amount ? money(item.received_amount) : '—' }}</td><td class="p-3"><span class="rounded-full bg-slate-100 px-2 py-1 text-xs dark:bg-slate-800">{{ item.status.replaceAll('_',' ') }}</span></td><td class="p-3"><div class="cod-row-actions"><button @click="openSettlement(item)" class="orders-secondary">Details</button><button v-if="props.canManage && props.canPostFinance && (['imported','short_paid','overpaid'].includes(item.status) || (item.status === 'reconciled' && !item.journal_entry_id))" @click="startReconcile(item)" class="orders-primary">Reconcile</button></div></td></tr><tr v-if="!loading && rows.length === 0"><td colspan="7" class="p-8 text-center text-slate-500">No courier settlement statements imported yet.</td></tr></tbody></table></div>
            </section>
            <section v-if="selected && !showReconcile" class="orders-panel cod-details-panel"><div class="mb-3 flex items-center justify-between"><div><h2 class="font-semibold">Statement details · {{ selected.statement_reference }}</h2><div v-if="selected.journal_entries?.length" class="mt-2 space-y-1 text-xs text-emerald-700"><p class="font-medium">Posted accounting journals</p><p v-for="item in selected.journal_entries" :key="item.id"> {{ item.location?.name || `Location ${item.location_id}` }}: {{ item.journal_entry?.entry_number || 'Journal posted' }} <span class="text-slate-500">({{ item.journal_entry?.status || 'posted' }})</span></p></div><p v-else-if="selected.journal_entry" class="mt-1 text-xs text-emerald-700">Posted journal: {{ selected.journal_entry.entry_number }}</p></div><button @click="selected = null; lines = []" class="text-sm text-slate-500">Close</button></div><div class="orders-table-wrap"><table class="orders-table cod-table"><thead class="text-xs uppercase text-slate-500"><tr><th class="p-2">Tracking</th><th class="p-2">Order</th><th class="p-2">Gross COD</th><th class="p-2">Expected COD</th><th class="p-2">Variance</th><th class="p-2">Delivery</th><th class="p-2">COD fee</th><th class="p-2">Return</th><th class="p-2">Net</th><th class="p-2">Match</th></tr></thead><tbody><tr v-for="line in lines" :key="String(line.id)" class="border-t dark:border-slate-700"><td class="p-2">{{ line.tracking_code }}</td><td class="p-2">{{ (line.shipment as Record<string, any> | undefined)?.order?.order_number || line.invoice_reference || '—' }}</td><td class="p-2">{{ money(line.gross_cod as string) }}</td><td class="p-2">{{ (line.metadata as Record<string, any> | undefined)?.expected_cod ? money((line.metadata as Record<string, any>).expected_cod as string) : '—' }}</td><td class="p-2">{{ (line.metadata as Record<string, any> | undefined)?.cod_variance ? money((line.metadata as Record<string, any>).cod_variance as string) : '—' }}</td><td class="p-2">{{ money(line.delivery_charge as string) }}</td><td class="p-2">{{ money(line.cod_fee as string) }}</td><td class="p-2">{{ money(line.return_charge as string) }}</td><td class="p-2">{{ money(line.net_payable as string) }}</td><td class="p-2"><span>{{ line.match_status }}</span><button v-if="props.canManage && ['unmatched','amount_mismatch'].includes(String(line.match_status))" @click="matchLine(line)" class="orders-secondary ml-2">Match</button></td></tr></tbody></table></div></section>
            <div v-if="showReconcile && selected" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"><div class="w-full max-w-lg rounded-xl bg-white p-5 dark:bg-slate-900"><h2 class="text-lg font-semibold">Reconcile payout</h2><p class="mt-1 text-sm text-slate-500">Expected: {{ money(selected.net_payable) }}. The general-ledger journal is posted only when the full bank receipt matches exactly.</p><div class="mt-4 space-y-3"><label class="block text-sm">Actual total received to date<input v-model="reconcileForm.received_amount" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label><label class="block text-sm">Received at<input v-model="reconcileForm.received_at" type="datetime-local" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label><label class="block text-sm">Deposit account<select v-model="reconcileForm.bank_account_id" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"><option v-for="account in bankAccounts" :key="account.id" :value="String(account.id)">{{ account.code }} · {{ account.name }}</option></select></label><label class="block text-sm">Payout reference<input v-model="reconcileForm.payout_reference" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label><label class="block text-sm">Reconciliation note<textarea v-model="reconcileForm.notes" rows="3" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" placeholder="Bank/cash receipt evidence or variance explanation" /></label></div><div class="mt-5 flex justify-end gap-2"><button @click="showReconcile = false" class="orders-secondary">Cancel</button><button @click="reconcile" :disabled="busy || !reconcileForm.received_amount || !reconcileForm.received_at || !reconcileForm.bank_account_id || reconcileForm.notes.trim().length < 5" class="orders-primary">{{ busy ? 'Saving…' : 'Save reconciliation' }}</button></div></div></div>
        </section>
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

.cod-settlements-page { gap:20px; }
.cod-hero { align-items:flex-end; }
.cod-title-icon { width:50px;height:50px;display:grid;place-items:center;border:1px solid #d1fae5;border-radius:16px;background:linear-gradient(145deg,#f0fdf7,#e6f7ef);color:#059669; }
.cod-template-button { text-decoration:none; }
.cod-import-panel { padding:20px 22px; }
.cod-import-panel h2,.cod-register-panel h2,.cod-details-panel h2 { margin:0;color:var(--foreground,#172033);font-size:16px;font-weight:700; }
.cod-import-panel p { color:var(--muted-foreground,#788397); }
.cod-settlements-page input:not([type=file]),.cod-settlements-page select,.cod-settlements-page textarea {
 min-height:40px;border:1px solid var(--border,#dfe5ef);border-radius:10px;background:var(--background,#fff);padding:9px 11px;color:var(--foreground,#172033);font-size:13px;
}
.cod-settlements-page input[type=file] { width:100%;padding:9px;border:1px dashed var(--border,#dfe5ef);border-radius:10px;background:var(--background,#fff); }
.cod-register-panel > div:first-child { padding:18px 22px;border-bottom:1px solid var(--border,#e8edf4); }
.cod-register-panel > div:first-child button { min-height:34px;padding:0 12px;border:1px solid var(--border,#dfe5ef);border-radius:9px;background:var(--card,#fff);color:var(--foreground,#344054);font-size:12px;font-weight:650; }
.cod-table { width:100%;min-width:850px;border-collapse:collapse;white-space:nowrap; }
.cod-table th { padding:12px 16px;background:var(--muted,#f8fafc);color:var(--muted-foreground,#788397);text-align:left;font-size:10px;text-transform:uppercase;letter-spacing:.08em;font-weight:700; }
.cod-table td { padding:14px 16px;border-top:1px solid var(--border,#edf0f5);font-size:12px;vertical-align:middle; }
.cod-table tbody tr:hover { background:color-mix(in srgb,var(--muted,#f8fafc) 65%,transparent); }
.cod-table td button { min-height:30px;padding:0 10px;border:1px solid var(--border,#dfe5ef);border-radius:8px;background:var(--card,#fff);color:var(--foreground,#344054);font-size:11px;font-weight:650; }
.cod-details-panel { padding:20px 22px; }
.cod-settlements-page button.bg-indigo-600 { border:1px solid #059669!important;border-radius:10px!important;background:#059669!important;color:#fff!important;padding:10px 14px!important;font-size:12px;font-weight:700; }
.cod-settlements-page button.bg-indigo-600:hover { background:#047857!important; }
@media(max-width:760px) { .cod-hero { align-items:flex-start;flex-direction:column; } .cod-template-button { align-self:flex-start; } }
.cod-row-actions { display:flex;align-items:center;gap:6px; }
.cod-row-actions .orders-secondary,.cod-table td > .orders-secondary { min-height:30px;padding:0 10px;border-radius:8px;font-size:11px; }
.cod-settlements-page .fixed input,.cod-settlements-page .fixed select,.cod-settlements-page .fixed textarea { width:100%; }
</style>

