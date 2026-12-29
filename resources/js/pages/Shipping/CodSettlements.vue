<script setup lang="ts">
import { onMounted, reactive, ref, watch } from 'vue';
import Swal from 'sweetalert2';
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

const shippingToast = Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 4200, timerProgressBar: true, customClass: { popup: 'ms-swal-toast' } });
watch(error, (message) => { if (message) shippingToast.fire({ icon: 'error', title: 'Something went wrong', text: message }); });
watch(success, (message) => { if (message) shippingToast.fire({ icon: 'success', title: 'Completed', text: message }); });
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
    const shipmentResult = await Swal.fire({ title: 'Match shipment', text: 'Enter the shipment ID from the Shipping register.', input: 'number', inputAttributes: { min: '1', step: '1' }, showCancelButton: true, confirmButtonText: 'Continue', cancelButtonText: 'Cancel', customClass: { popup: 'ms-swal-dialog' } });
    const shipmentId = String(shipmentResult.value ?? '');
    if (!shipmentResult.isConfirmed || !/^\d+$/.test(shipmentId)) return;
    const trackingResult = await Swal.fire({ title: 'Confirm tracking code', text: 'Enter the exact tracking code shown on that shipment.', input: 'text', inputPlaceholder: 'Tracking code', showCancelButton: true, confirmButtonText: 'Continue', cancelButtonText: 'Cancel', customClass: { popup: 'ms-swal-dialog' } });
    const tracking = String(trackingResult.value ?? '');
    if (!trackingResult.isConfirmed || !tracking.trim()) return;
    const reasonResult = await Swal.fire({ title: 'Reason for manual match', text: 'Provide an audit note (at least 10 characters).', input: 'textarea', inputPlaceholder: 'Explain why this row is being matched…', inputValidator: (value) => !value || value.trim().length < 10 ? 'Enter at least 10 characters.' : undefined, showCancelButton: true, confirmButtonText: 'Match row', cancelButtonText: 'Cancel', customClass: { popup: 'ms-swal-dialog' } });
    const reason = String(reasonResult.value ?? '');
    if (!reasonResult.isConfirmed) return;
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
            <div v-if="selected && !showReconcile" class="ms-modal-overlay"><section class="ms-modal ms-modal--detail cod-details-panel"><div class="ms-modal-header"><div><span class="ms-modal-eyebrow">COURIER PAYOUT AUDIT</span><h2 class="font-semibold">Statement details · {{ selected.statement_reference }}</h2><div v-if="selected.journal_entries?.length" class="mt-2 space-y-1 text-xs text-emerald-700"><p class="font-medium">Posted accounting journals</p><p v-for="item in selected.journal_entries" :key="item.id"> {{ item.location?.name || `Location ${item.location_id}` }}: {{ item.journal_entry?.entry_number || 'Journal posted' }} <span class="text-slate-500">({{ item.journal_entry?.status || 'posted' }})</span></p></div><p v-else-if="selected.journal_entry" class="mt-1 text-xs text-emerald-700">Posted journal: {{ selected.journal_entry.entry_number }}</p></div><button type="button" class="ms-modal-close" aria-label="Close dialog" @click="selected = null; lines = []"><Icon name="x" :size="18" /></button></div><div class="ms-modal-body"><div class="orders-table-wrap"><table class="orders-table cod-table"><thead class="text-xs uppercase text-slate-500"><tr><th class="p-2">Tracking</th><th class="p-2">Order</th><th class="p-2">Gross COD</th><th class="p-2">Expected COD</th><th class="p-2">Variance</th><th class="p-2">Delivery</th><th class="p-2">COD fee</th><th class="p-2">Return</th><th class="p-2">Net</th><th class="p-2">Match</th></tr></thead><tbody><tr v-for="line in lines" :key="String(line.id)" class="border-t dark:border-slate-700"><td class="p-2">{{ line.tracking_code }}</td><td class="p-2">{{ (line.shipment as Record<string, any> | undefined)?.order?.order_number || line.invoice_reference || '—' }}</td><td class="p-2">{{ money(line.gross_cod as string) }}</td><td class="p-2">{{ (line.metadata as Record<string, any> | undefined)?.expected_cod ? money((line.metadata as Record<string, any>).expected_cod as string) : '—' }}</td><td class="p-2">{{ (line.metadata as Record<string, any> | undefined)?.cod_variance ? money((line.metadata as Record<string, any>).cod_variance as string) : '—' }}</td><td class="p-2">{{ money(line.delivery_charge as string) }}</td><td class="p-2">{{ money(line.cod_fee as string) }}</td><td class="p-2">{{ money(line.return_charge as string) }}</td><td class="p-2">{{ money(line.net_payable as string) }}</td><td class="p-2"><span>{{ line.match_status }}</span><button v-if="props.canManage && ['unmatched','amount_mismatch'].includes(String(line.match_status))" @click="matchLine(line)" class="orders-secondary ml-2">Match</button></td></tr></tbody></table></div></div></section></div>
            <div v-if="showReconcile && selected" class="ms-modal-overlay"><div class="ms-modal ms-modal--form"><div class="ms-modal-header"><div><span class="ms-modal-eyebrow">FINANCE RECONCILIATION</span><h2 class="text-lg font-semibold">Reconcile payout</h2></div><button type="button" class="ms-modal-close" aria-label="Close dialog" @click="showReconcile = false"><Icon name="x" :size="18" /></button></div><div class="ms-modal-body"><p class="mt-1 text-sm text-slate-500">Expected: {{ money(selected.net_payable) }}. The general-ledger journal is posted only when the full bank receipt matches exactly.</p><div class="mt-4 space-y-3"><label class="block text-sm">Actual total received to date<input v-model="reconcileForm.received_amount" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label><label class="block text-sm">Received at<input v-model="reconcileForm.received_at" type="datetime-local" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label><label class="block text-sm">Deposit account<select v-model="reconcileForm.bank_account_id" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"><option v-for="account in bankAccounts" :key="account.id" :value="String(account.id)">{{ account.code }} · {{ account.name }}</option></select></label><label class="block text-sm">Payout reference<input v-model="reconcileForm.payout_reference" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label><label class="block text-sm">Reconciliation note<textarea v-model="reconcileForm.notes" rows="3" class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" placeholder="Bank/cash receipt evidence or variance explanation" /></label></div><div class="ms-modal-footer flex justify-end gap-2"><button @click="showReconcile = false" class="orders-secondary">Cancel</button><button @click="reconcile" :disabled="busy || !reconcileForm.received_amount || !reconcileForm.received_at || !reconcileForm.bank_account_id || reconcileForm.notes.trim().length < 5" class="orders-primary">{{ busy ? 'Saving…' : 'Save reconciliation' }}</button></div></div></div></div>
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

:global(.ms-modal-overlay){position:fixed;inset:0;z-index:1000;display:flex;align-items:center;justify-content:center;overflow-y:auto;padding:clamp(12px,2.4vw,34px);background:rgb(9 18 32 / 62%);backdrop-filter:blur(10px) saturate(125%)}
:global(.ms-modal){display:flex;flex-direction:column;width:min(760px,calc(100vw - 24px));max-height:92dvh;overflow:hidden;border:1px solid #e2e8f0;border-radius:22px;background:#fff;color:#182230;box-shadow:0 36px 100px rgba(2,8,23,.28)}
:global(.ms-modal-header){display:flex;align-items:center;justify-content:space-between;gap:16px;flex:none;padding:22px 26px;border-bottom:1px solid #e8edf3;background:linear-gradient(120deg,#f1fbf6,#fff 58%)}
:global(.ms-modal-eyebrow){display:block;margin-bottom:5px;color:#078765;font-size:9px;font-weight:800;letter-spacing:.14em}
:global(.ms-modal-header h2){margin:0;color:#182230;font-size:21px;font-weight:780;letter-spacing:-.035em}
:global(.ms-modal-close){display:grid;width:40px;height:40px;flex:0 0 40px;place-items:center;border:1px solid #e2e8f0;border-radius:12px;background:#fff;color:#667487}
:global(.ms-modal-close:hover){border-color:#a7e5ca;background:#effaf4;color:#078765}
:global(.ms-modal-body){min-height:0;overflow:auto;overscroll-behavior:contain;padding:24px 26px;scrollbar-gutter:stable}
:global(.ms-modal-footer){position:sticky;bottom:0;flex:none;padding:14px 24px;border-top:1px solid #e8edf3;background:rgba(255,255,255,.96);backdrop-filter:blur(12px)}
:global(.ms-modal input:not([type=checkbox]),.ms-modal select,.ms-modal textarea){border:1px solid #dfe5ef;border-radius:10px}
:global(.ms-swal-toast){border:1px solid #dce9e2!important;border-radius:15px!important;box-shadow:0 16px 44px rgba(15,35,25,.18)!important;font-family:inherit!important}
:global(.ms-swal-dialog){border:1px solid #e2e8f0!important;border-radius:20px!important;box-shadow:0 30px 90px rgba(2,8,23,.25)!important}
:global(.swal2-container){z-index:3000!important}
@media(max-width:640px){:global(.ms-modal-overlay){padding:10px}:global(.ms-modal){width:100%;max-height:94dvh;border-radius:18px}:global(.ms-modal-header){padding:18px}:global(.ms-modal-body){padding:18px}:global(.ms-modal-footer){padding:12px 18px calc(12px + env(safe-area-inset-bottom))}}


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
