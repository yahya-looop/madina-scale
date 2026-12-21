<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';

const props = defineProps<{ userName?: string; userEmail?: string }>();
const today = new Date().toISOString().slice(0, 10);
const filters = reactive({ from: `${today.slice(0, 4)}-01-01`, to: today });
const report = ref<any>(null);
const periods = ref<any[]>([]);
const reconciliations = ref<any[]>([]);
const bankAccounts = ref<any[]>([]);
const locations = ref<any[]>([]);
const candidates = ref<Record<number, any[]>>({});
const candidateSelections = reactive<Record<number, number>>({});
const bankForm = reactive({ financial_account_id: '', location_id: '', statement_from: today, statement_to: today, opening_balance: '0.00', closing_balance: '0.00' });
const bankLineForm = reactive({ transaction_date: today, description: '', reference: '', amount: '' });
const activeReconciliationId = ref<number | null>(null);
const yearEndLocationId = ref('');
const loading = ref(false);
const busy = ref(false);
const error = ref('');
const success = ref('');
const form = reactive({ name: '', period_type: 'regular', starts_on: `${today.slice(0, 4)}-01-01`, ends_on: today });
const money = (v: unknown) => new Intl.NumberFormat('en-BD', { style: 'currency', currency: 'BDT' }).format(Number(v ?? 0));
const csrf = () => decodeURIComponent(document.cookie.split('; ').find(v => v.startsWith('XSRF-TOKEN='))?.split('=').slice(1).join('=') ?? '');
async function api(url: string, method = 'GET', body?: unknown) {
    const response = await fetch(url, { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(body ? { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': csrf() } : {}) }, body: body ? JSON.stringify(body) : undefined });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(payload.message || Object.values(payload.errors ?? {}).flat().join(' ') || `Request failed (${response.status})`);
    return payload;
}
async function load() {
    loading.value = true; error.value = '';
    try {
        const [statements, periodRows, overview, accounts] = await Promise.all([
            api(`/api/v1/backend/finance/statements?from=${filters.from}&to=${filters.to}`),
            api('/api/v1/backend/finance/periods'),
            api('/api/v1/backend/finance/overview'),
            api('/api/v1/backend/finance/accounts'),
        ]);
        report.value = statements; periods.value = periodRows.data;
        locations.value = overview.data.locations ?? [];
        bankAccounts.value = (accounts.data ?? []).filter((account: any) => account.is_cash_bank && account.is_active);
        if (!bankForm.location_id && locations.value.length) bankForm.location_id = String(locations.value[0].id);
        if (!yearEndLocationId.value && locations.value.length) yearEndLocationId.value = String(locations.value[0].id);
        if (!bankForm.financial_account_id && bankAccounts.value.length) bankForm.financial_account_id = String(bankAccounts.value[0].id);
        try { reconciliations.value = (await api('/api/v1/backend/finance/bank-reconciliations')).data ?? []; } catch { reconciliations.value = []; }
    } catch (e) { error.value = e instanceof Error ? e.message : 'Unable to load financial statements.'; }
    finally { loading.value = false; }
}
async function createPeriod() {
    busy.value = true; error.value = ''; success.value = '';
    try { await api('/api/v1/backend/finance/periods', 'POST', form); success.value = 'Financial period created.'; form.name = ''; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Unable to create period.'; }
    finally { busy.value = false; }
}
async function createReconciliation() {
    busy.value = true; error.value = ''; success.value = '';
    try { const result = await api('/api/v1/backend/finance/bank-reconciliations', 'POST', { ...bankForm, financial_account_id: Number(bankForm.financial_account_id), location_id: Number(bankForm.location_id) }); activeReconciliationId.value = result.data.id; success.value = 'Bank reconciliation created.'; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Unable to create bank reconciliation.'; }
    finally { busy.value = false; }
}
async function addStatementLine(reconciliationId: number) {
    busy.value = true; error.value = ''; success.value = '';
    try { await api(`/api/v1/backend/finance/bank-reconciliations/${reconciliationId}/lines`, 'POST', bankLineForm); success.value = 'Statement line added.'; bankLineForm.description = ''; bankLineForm.reference = ''; bankLineForm.amount = ''; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Unable to add statement line.'; }
    finally { busy.value = false; }
}
async function loadCandidates(reconciliationId: number, lineId: number) {
    error.value = '';
    try { candidates.value[lineId] = (await api(`/api/v1/backend/finance/bank-reconciliations/${reconciliationId}/lines/${lineId}/candidates`)).data ?? []; }
    catch (e) { error.value = e instanceof Error ? e.message : 'Unable to load matching ledger entries.'; }
}
async function matchStatementLine(reconciliationId: number, lineId: number) {
    const journalLineId = candidateSelections[lineId]; if (!journalLineId) { error.value = 'Select a matching ledger entry first.'; return; }
    busy.value = true; error.value = '';
    try { await api(`/api/v1/backend/finance/bank-reconciliations/${reconciliationId}/lines/${lineId}/match`, 'POST', { journal_entry_line_id: journalLineId }); success.value = 'Statement line matched.'; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Unable to match statement line.'; }
    finally { busy.value = false; }
}
async function completeReconciliation(id: number) {
    if (!window.confirm('Complete this reconciliation? All statement lines must be matched and the statement balance must calculate correctly.')) return;
    busy.value = true; error.value = '';
    try { await api(`/api/v1/backend/finance/bank-reconciliations/${id}/complete`, 'POST', {}); success.value = 'Bank reconciliation completed.'; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Unable to complete reconciliation.'; }
    finally { busy.value = false; }
}
async function yearEndClose(id: number) {
    const locationId = yearEndLocationId.value;
    if (!locationId) { error.value = 'Select a location for the year-end close.'; return; }
    if (!window.confirm('Post the year-end closing journal for this closed period and location? This action creates a permanent ledger entry.')) return;
    busy.value = true; error.value = ''; success.value = '';
    try { await api(`/api/v1/backend/finance/periods/${id}/year-end-close`, 'POST', { location_id: Number(locationId) }); success.value = 'Year-end closing journal posted.'; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Unable to post year-end closing.'; }
    finally { busy.value = false; }
}
async function transition(id: number, action: 'close' | 'reopen') {
    const note = window.prompt(action === 'close' ? 'Closing note (optional):' : 'Reopen reason (required, minimum 10 characters):');
    if (note === null) return;
    busy.value = true; error.value = ''; success.value = '';
    try { await api(`/api/v1/backend/finance/periods/${id}/${action}`, 'POST', action === 'close' ? { note } : { reason: note }); success.value = action === 'close' ? 'Period closed.' : 'Period reopened.'; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Unable to update period.'; }
    finally { busy.value = false; }
}
onMounted(load);
</script>

<template>
    <Head title="Financial Statements" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <div class="mx-auto max-w-7xl space-y-6 p-4 md:p-6 order-master-page">
            <div class="flex flex-wrap items-center justify-between gap-3"><div><h1 class="text-2xl font-semibold text-slate-900">Financial Statements & Period Close</h1><p class="mt-1 text-sm text-slate-500">Ledger-backed statements and controlled accounting period management.</p></div><button class="rounded-lg border px-4 py-2 text-sm" :disabled="loading" @click="load">Refresh</button></div>
            <div v-if="error" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ error }}</div><div v-if="success" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700">{{ success }}</div>
            <section class="rounded-xl border bg-white p-4 shadow-sm"><div class="mb-4 flex flex-wrap items-end gap-3"><label class="text-sm">From<input v-model="filters.from" type="date" class="mt-1 block rounded-lg border-slate-300"></label><label class="text-sm">To<input v-model="filters.to" type="date" class="mt-1 block rounded-lg border-slate-300"></label><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white" :disabled="loading" @click="load">Generate statements</button></div>
                <div v-if="report" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"><div class="rounded-lg bg-slate-50 p-4"><p class="text-xs text-slate-500">Income</p><p class="mt-1 text-xl font-semibold">{{ money(report.profit_and_loss.income) }}</p></div><div class="rounded-lg bg-slate-50 p-4"><p class="text-xs text-slate-500">Expenses</p><p class="mt-1 text-xl font-semibold">{{ money(report.profit_and_loss.expense) }}</p></div><div class="rounded-lg bg-slate-50 p-4"><p class="text-xs text-slate-500">Net profit / (loss)</p><p class="mt-1 text-xl font-semibold">{{ money(report.profit_and_loss.net_profit) }}</p></div><div class="rounded-lg bg-slate-50 p-4"><p class="text-xs text-slate-500">Trial balance</p><p class="mt-1 text-xl font-semibold" :class="report.trial_balance.balanced ? 'text-emerald-700' : 'text-red-700'">{{ report.trial_balance.balanced ? 'Balanced' : 'Out of balance' }}</p></div></div>
            </section>
            <section v-if="report" class="grid gap-5 lg:grid-cols-2"><div class="rounded-xl border bg-white p-4"><h2 class="mb-3 font-semibold">Trial Balance</h2><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr class="border-b text-xs text-slate-500"><th class="py-2">Code / Account</th><th class="py-2 text-right">Closing debit</th><th class="py-2 text-right">Closing credit</th></tr></thead><tbody><tr v-for="r in report.trial_balance.rows" :key="r.code" class="border-b last:border-0"><td class="py-2"><span class="font-mono text-xs">{{ r.code }}</span> {{ r.account }}</td><td class="py-2 text-right tabular-nums">{{ money(r.closing_debit) }}</td><td class="py-2 text-right tabular-nums">{{ money(r.closing_credit) }}</td></tr></tbody><tfoot><tr class="font-semibold"><td class="py-2">Total</td><td class="py-2 text-right">{{ money(report.trial_balance.total_debit) }}</td><td class="py-2 text-right">{{ money(report.trial_balance.total_credit) }}</td></tr></tfoot></table></div></div>
                <div class="space-y-5"><div class="rounded-xl border bg-white p-4"><h2 class="mb-3 font-semibold">Balance Sheet</h2><div class="grid grid-cols-3 gap-2 text-sm"><div><p class="text-slate-500">Assets</p><p class="font-semibold">{{ money(report.balance_sheet.total_assets) }}</p></div><div><p class="text-slate-500">Liabilities</p><p class="font-semibold">{{ money(report.balance_sheet.total_liabilities) }}</p></div><div><p class="text-slate-500">Equity</p><p class="font-semibold">{{ money(report.balance_sheet.total_equity) }}</p><p class="text-xs" :class="report.balance_sheet.balanced ? 'text-emerald-700' : 'text-red-700'">{{ report.balance_sheet.balanced ? 'Assets = Liabilities + Equity' : 'Balance sheet out of balance' }}</p></div></div></div><div class="rounded-xl border bg-white p-4"><h2 class="mb-3 font-semibold">Cash Flow Statement</h2><div class="grid grid-cols-2 gap-3 text-sm"><div><p class="text-slate-500">Operating</p><p class="font-semibold">{{ money(report.cash_flow_statement.operating) }}</p></div><div><p class="text-slate-500">Investing</p><p class="font-semibold">{{ money(report.cash_flow_statement.investing) }}</p></div><div><p class="text-slate-500">Financing</p><p class="font-semibold">{{ money(report.cash_flow_statement.financing) }}</p></div><div><p class="text-slate-500">Unclassified</p><p class="font-semibold">{{ money(report.cash_flow_statement.unclassified) }}</p></div></div><p class="mt-3 text-xs text-slate-500">Classified from posted cash/bank journal movements using each counterpart account’s cash-flow activity mapping. Unmapped activity remains visible as unclassified.</p><p class="mt-3 text-xs text-slate-500">Opening cash: {{ money(report.cash_flow_statement.opening_balance) }} · Closing cash: {{ money(report.cash_flow_statement.closing_balance) }}</p><p class="mt-1 text-sm font-semibold">Net change: {{ money(report.cash_flow_statement.net_change) }}</p><p class="mt-1 text-xs" :class="report.cash_flow_statement.reconciles_to_cash_balance ? 'text-emerald-700' : 'text-red-700'">{{ report.cash_flow_statement.reconciles_to_cash_balance ? 'Cash flow reconciles to ledger cash balances' : 'Cash flow does not reconcile to ledger cash balances' }}</p></div></div></section>
            <section v-if="report" class="grid gap-5 lg:grid-cols-2"><div class="rounded-xl border bg-white p-4"><h2 class="mb-3 font-semibold">Customer Subledger</h2><div class="mb-3 grid grid-cols-2 gap-2 text-sm"><div><p class="text-slate-500">Accounts receivable</p><p class="font-semibold">{{ money(report.customer_subledger.accounts_receivable) }}</p></div><div><p class="text-slate-500">Customer advances</p><p class="font-semibold">{{ money(report.customer_subledger.customer_advances) }}</p></div></div><div class="max-h-64 overflow-auto"><table class="w-full text-sm"><tbody><tr v-for="(r, i) in report.customer_subledger.balances" :key="`${r.customer_id}-${r.account_code}-${i}`" class="border-b"><td class="py-2">{{ r.customer }}<span class="block text-xs text-slate-500">{{ r.account_code }} · {{ r.account }}</span></td><td class="py-2 text-right">{{ money(r.balance) }}</td></tr></tbody></table></div></div><div class="rounded-xl border bg-white p-4"><h2 class="mb-1 font-semibold">Supplier Payables</h2><p class="mb-3 text-xl font-semibold">{{ money(report.supplier_payables.outstanding) }}</p><p class="mb-2 text-xs text-slate-500">Historical invoice balance as of the selected report date, less payments and posted returns recorded by that date.</p><div class="max-h-64 overflow-auto"><table class="w-full text-sm"><tbody><tr v-for="r in report.supplier_payables.invoices" :key="`${r.supplier_id}-${r.invoice_number}`" class="border-b"><td class="py-2">{{ r.supplier }}<span class="block text-xs text-slate-500">{{ r.invoice_number }} · Due {{ r.due_date ?? 'not set' }}</span></td><td class="py-2 text-right">{{ money(r.outstanding) }}</td></tr></tbody></table></div></div></section>
            <section class="rounded-xl border bg-white p-4 shadow-sm"><h2 class="mb-1 font-semibold">Bank Reconciliation</h2><p class="mb-4 text-xs text-slate-500">Create a statement session, enter statement transactions, match each line to an exact posted cash/bank ledger entry, then complete the reconciliation.</p>
                <form class="mb-5 grid gap-3 md:grid-cols-3" @submit.prevent="createReconciliation"><select v-model="bankForm.financial_account_id" required class="rounded-lg border-slate-300"><option value="" disabled>Select bank account</option><option v-for="a in bankAccounts" :key="a.id" :value="String(a.id)">{{ a.code }} · {{ a.name }}</option></select><select v-model="bankForm.location_id" required class="rounded-lg border-slate-300"><option value="" disabled>Select location</option><option v-for="l in locations" :key="l.id" :value="String(l.id)">{{ l.name }}</option></select><input v-model="bankForm.statement_from" required type="date" class="rounded-lg border-slate-300"><input v-model="bankForm.statement_to" required type="date" class="rounded-lg border-slate-300"><input v-model="bankForm.opening_balance" required type="number" step="0.01" placeholder="Opening balance" class="rounded-lg border-slate-300"><input v-model="bankForm.closing_balance" required type="number" step="0.01" placeholder="Closing balance" class="rounded-lg border-slate-300"><button :disabled="busy || !bankAccounts.length || !locations.length" class="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white md:col-span-3">Create reconciliation</button></form>
                <div v-for="r in reconciliations" :key="r.id" class="mb-4 rounded-lg border p-3"><div class="flex flex-wrap items-center justify-between gap-2"><div><p class="font-medium">{{ r.reference }} · {{ r.account?.name }} · {{ r.location?.name }}</p><p class="text-xs text-slate-500">{{ r.statement_from }} – {{ r.statement_to }} · {{ r.status }} · {{ r.matched_lines_count }}/{{ r.lines_count }} matched</p></div><button v-if="r.status === 'draft'" :disabled="busy" class="text-sm font-medium underline" @click="completeReconciliation(r.id)">Complete</button></div>
                    <form v-if="r.status === 'draft'" class="mt-3 grid gap-2 md:grid-cols-4" @submit.prevent="addStatementLine(r.id)"><input v-model="bankLineForm.transaction_date" required type="date" class="rounded-lg border-slate-300"><input v-model="bankLineForm.description" required placeholder="Statement description" class="rounded-lg border-slate-300"><input v-model="bankLineForm.reference" placeholder="Reference (optional)" class="rounded-lg border-slate-300"><input v-model="bankLineForm.amount" required type="number" step="0.01" placeholder="Signed amount (+/-)" class="rounded-lg border-slate-300"><button :disabled="busy" class="rounded-lg border px-3 py-2 text-sm md:col-span-4">Add statement line</button></form>
                    <div v-for="line in r.lines" :key="line.id" class="mt-3 flex flex-wrap items-center gap-2 border-t pt-3 text-sm"><span class="min-w-48 flex-1">{{ line.transaction_date }} · {{ line.description }} · {{ money(line.amount) }}</span><span class="text-xs" :class="line.status === 'matched' ? 'text-emerald-700' : 'text-amber-700'">{{ line.status }}</span><template v-if="r.status === 'draft' && line.status === 'unmatched'"><button class="text-xs underline" @click="loadCandidates(r.id, line.id)">Find ledger match</button><select v-if="candidates[line.id]?.length" v-model="candidateSelections[line.id]" class="max-w-sm rounded-lg border-slate-300 text-xs"><option :value="undefined" disabled>Select ledger entry</option><option v-for="c in candidates[line.id]" :key="c.id" :value="c.id">{{ c.entry_number }} · {{ c.journal_description }} · {{ money(Number(c.debit) - Number(c.credit)) }}</option></select><button v-if="candidates[line.id]?.length" class="text-xs font-medium underline" :disabled="busy" @click="matchStatementLine(r.id, line.id)">Match</button><span v-else-if="candidates[line.id]" class="text-xs text-slate-500">No exact ledger match found.</span></template></div>
                </div><p v-if="!reconciliations.length" class="text-sm text-slate-500">No bank reconciliation sessions available. If this section is empty, confirm that your role has the new bank reconciliation permissions.</p>
            </section>
            <section class="rounded-xl border bg-white p-4 shadow-sm"><div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h2 class="font-semibold">Financial Periods</h2><label class="text-sm">Year-end location<select v-model="yearEndLocationId" class="ml-2 rounded-lg border-slate-300"><option value="" disabled>Select location</option><option v-for="l in locations" :key="l.id" :value="String(l.id)">{{ l.name }}</option></select></label></div><form class="mb-5 grid gap-3 sm:grid-cols-5" @submit.prevent="createPeriod"><input v-model="form.name" required maxlength="80" placeholder="Period name" class="rounded-lg border-slate-300"><select v-model="form.period_type" class="rounded-lg border-slate-300"><option value="regular">Regular period</option><option value="fiscal_year">Fiscal year</option></select><input v-model="form.starts_on" required type="date" class="rounded-lg border-slate-300"><input v-model="form.ends_on" required type="date" class="rounded-lg border-slate-300"><button :disabled="busy" class="rounded-lg bg-slate-900 px-4 py-2 text-sm text-white">Create period</button></form><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr class="border-b text-xs text-slate-500"><th class="py-2">Period</th><th class="py-2">Dates</th><th class="py-2">Status</th><th class="py-2">Last closed by</th><th class="py-2 text-right">Action</th></tr></thead><tbody><tr v-for="p in periods" :key="p.id" class="border-b last:border-0"><td class="py-3 font-medium">{{ p.name }}<span class="block text-xs text-slate-500">{{ p.period_type === 'fiscal_year' ? 'Fiscal year' : 'Regular period' }}</span></td><td class="py-3">{{ p.starts_on }} – {{ p.ends_on }}</td><td class="py-3"><span class="rounded-full px-2 py-1 text-xs" :class="p.status === 'closed' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'">{{ p.status }}</span></td><td class="py-3">{{ p.closer?.name ?? '—' }}</td><td class="py-3 text-right"><button class="text-sm font-medium underline" :disabled="busy" @click="transition(p.id, p.status === 'closed' ? 'reopen' : 'close')">{{ p.status === 'closed' ? 'Reopen' : 'Close period' }}</button> <button v-if="p.status === 'closed'" class="ml-3 text-sm font-medium text-emerald-700 underline" :disabled="busy" @click="yearEndClose(p.id)">Post year-end close</button></td></tr><tr v-if="periods.length === 0"><td colspan="5" class="py-6 text-center text-slate-500">No financial periods configured.</td></tr></tbody></table></div></section>
        </div>
    </ErpLayout>
</template>
