<script setup lang="ts">
import { onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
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
const reconciliationModal = ref(false);
const statementLineModal = ref(false);
const periodModal = ref(false);
const actionDialog = reactive({
    open: false,
    title: '',
    description: '',
    confirmLabel: 'Confirm',
    noteLabel: '',
    note: '',
    noteRequired: false,
    noteMinLength: 0,
    action: null as null | ((note: string) => Promise<void>),
});
function openActionDialog(config: {
    title: string;
    description: string;
    confirmLabel: string;
    noteLabel?: string;
    noteRequired?: boolean;
    noteMinLength?: number;
    action: (note: string) => Promise<void>;
}) {
    Object.assign(actionDialog, {
        ...config,
        open: true,
        note: '',
        noteLabel: config.noteLabel ?? '',
        noteRequired: config.noteRequired ?? false,
        noteMinLength: config.noteMinLength ?? 0,
    });
}
function closeActionDialog() {
    if (!busy.value) actionDialog.open = false;
}
function closeFinanceDialog() {
    if (busy.value) return;
    reconciliationModal.value = false;
    statementLineModal.value = false;
    periodModal.value = false;
}
function openStatementLine(reconciliationId: number) {
    activeReconciliationId.value = reconciliationId;
    bankLineForm.transaction_date = today;
    bankLineForm.description = '';
    bankLineForm.reference = '';
    bankLineForm.amount = '';
    statementLineModal.value = true;
}
async function confirmActionDialog() {
    if (actionDialog.noteRequired && actionDialog.note.trim().length < actionDialog.noteMinLength) {
        error.value = `Please enter at least ${actionDialog.noteMinLength} characters.`;
        return;
    }
    const action = actionDialog.action;
    const note = actionDialog.note.trim();
    if (!action) return;
    actionDialog.open = false;
    await action(note);
}
function handleStatementsKeydown(event: KeyboardEvent) {
    if (event.key !== 'Escape' || busy.value) return;
    if (actionDialog.open || reconciliationModal.value || statementLineModal.value || periodModal.value) {
        event.preventDefault();
        actionDialog.open = false;
        closeFinanceDialog();
    }
}
watch(
    () => [actionDialog.open, reconciliationModal.value, statementLineModal.value, periodModal.value],
    (states) => { document.body.style.overflow = states.some(Boolean) ? 'hidden' : ''; },
);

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
    try { await api('/api/v1/backend/finance/periods', 'POST', form); success.value = 'Financial period created.'; form.name = ''; periodModal.value = false; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Unable to create period.'; }
    finally { busy.value = false; }
}
async function createReconciliation() {
    busy.value = true; error.value = ''; success.value = '';
    try { const result = await api('/api/v1/backend/finance/bank-reconciliations', 'POST', { ...bankForm, financial_account_id: Number(bankForm.financial_account_id), location_id: Number(bankForm.location_id) }); activeReconciliationId.value = result.data.id; success.value = 'Bank reconciliation created.'; reconciliationModal.value = false; await load(); }
    catch (e) { error.value = e instanceof Error ? e.message : 'Unable to create bank reconciliation.'; }
    finally { busy.value = false; }
}
async function addStatementLine(reconciliationId: number) {
    busy.value = true; error.value = ''; success.value = '';
    try { await api(`/api/v1/backend/finance/bank-reconciliations/${reconciliationId}/lines`, 'POST', bankLineForm); success.value = 'Statement line added.'; statementLineModal.value = false; bankLineForm.description = ''; bankLineForm.reference = ''; bankLineForm.amount = ''; await load(); }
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
function completeReconciliation(id: number) {
    openActionDialog({
        title: 'Complete bank reconciliation',
        description: 'All statement lines must be matched and the statement balance must calculate correctly before this reconciliation can be completed.',
        confirmLabel: 'Complete reconciliation',
        action: async () => {
            busy.value = true; error.value = '';
            try { await api(`/api/v1/backend/finance/bank-reconciliations/${id}/complete`, 'POST', {}); success.value = 'Bank reconciliation completed.'; await load(); }
            catch (e) { error.value = e instanceof Error ? e.message : 'Unable to complete reconciliation.'; }
            finally { busy.value = false; }
        },
    });
}
function yearEndClose(id: number) {
    const locationId = yearEndLocationId.value;
    if (!locationId) { error.value = 'Select a location for the year-end close.'; return; }
    openActionDialog({
        title: 'Post year-end closing journal',
        description: 'This action creates a permanent ledger entry for the selected closed period and location. Review the selection before continuing.',
        confirmLabel: 'Post closing journal',
        action: async () => {
            busy.value = true; error.value = ''; success.value = '';
            try { await api(`/api/v1/backend/finance/periods/${id}/year-end-close`, 'POST', { location_id: Number(locationId) }); success.value = 'Year-end closing journal posted.'; await load(); }
            catch (e) { error.value = e instanceof Error ? e.message : 'Unable to post year-end closing.'; }
            finally { busy.value = false; }
        },
    });
}
function transition(id: number, action: 'close' | 'reopen') {
    const isReopen = action === 'reopen';
    openActionDialog({
        title: isReopen ? 'Reopen financial period' : 'Close financial period',
        description: isReopen
            ? 'Provide a reason of at least 10 characters. Reopening a period changes which dates can receive accounting entries.'
            : 'You may add an optional closing note. Closing a period restricts further accounting changes within its date range.',
        confirmLabel: isReopen ? 'Reopen period' : 'Close period',
        noteLabel: isReopen ? 'Reopen reason' : 'Closing note (optional)',
        noteRequired: isReopen,
        noteMinLength: isReopen ? 10 : 0,
        action: async (note) => {
            busy.value = true; error.value = ''; success.value = '';
            try { await api(`/api/v1/backend/finance/periods/${id}/${action}`, 'POST', action === 'close' ? { note } : { reason: note }); success.value = action === 'close' ? 'Period closed.' : 'Period reopened.'; await load(); }
            catch (e) { error.value = e instanceof Error ? e.message : 'Unable to update period.'; }
            finally { busy.value = false; }
        },
    });
}
onMounted(() => {
    window.addEventListener('keydown', handleStatementsKeydown);
    load();
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleStatementsKeydown);
    document.body.style.overflow = '';
});

</script>

<template>
    <Head title="Financial Statements & Period Close" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <main class="finance-statements-page order-master-page">
            <header class="fs-page-header">
                <div>
                    <nav class="fs-breadcrumb" aria-label="Breadcrumb">
                        <a href="/backend/dashboard">Workspace</a>
                        <span aria-hidden="true">/</span>
                        <a href="/backend/finance">Accounts &amp; Finance</a>
                        <span aria-hidden="true">/</span>
                        <strong>Financial Statements</strong>
                    </nav>
                    <div class="fs-heading">
                        <span class="fs-heading-icon" aria-hidden="true">▤</span>
                        <div>
                            <p class="fs-eyebrow">FINANCE MANAGEMENT</p>
                            <h1>Financial Statements &amp; Period Close</h1>
                            <p>Ledger-backed reporting, bank reconciliation and controlled accounting periods.</p>
                        </div>
                    </div>
                </div>
                <button type="button" class="fs-button fs-button-secondary" :disabled="loading" @click="load">
                    <span aria-hidden="true">↻</span> {{ loading ? 'Refreshing…' : 'Refresh data' }}
                </button>
            </header>

            <div v-if="error" class="fs-alert fs-alert-error" role="alert" aria-live="assertive">
                <span>{{ error }}</span>
                <button type="button" aria-label="Dismiss error" @click="error = ''">×</button>
            </div>
            <div v-if="success" class="fs-alert fs-alert-success" role="status" aria-live="polite">
                <span>{{ success }}</span>
                <button type="button" aria-label="Dismiss notification" @click="success = ''">×</button>
            </div>

            <section class="fs-panel fs-report-filter" aria-labelledby="fs-report-title">
                <div class="fs-section-heading">
                    <div>
                        <h2 id="fs-report-title">Financial report</h2>
                        <p>Select a reporting period to refresh ledger-backed statements.</p>
                    </div>
                    <span class="fs-live-tag">LIVE LEDGER DATA</span>
                </div>
                <form class="fs-filter-form" @submit.prevent="load">
                    <label>From date
                        <input v-model="filters.from" type="date" required>
                    </label>
                    <label>To date
                        <input v-model="filters.to" type="date" :min="filters.from" required>
                    </label>
                    <button type="submit" class="fs-button fs-button-primary" :disabled="loading || filters.from > filters.to">
                        {{ loading ? 'Generating…' : 'Generate statements' }}
                    </button>
                </form>
            </section>

            <div v-if="loading && !report" class="fs-loading" role="status">
                <span class="fs-spinner"></span> Loading financial statements…
            </div>

            <template v-if="report">
                <section class="fs-kpi-grid" aria-label="Financial summary">
                    <article class="fs-kpi-card">
                        <span class="fs-kpi-label">Income</span>
                        <strong>{{ money(report.profit_and_loss.income) }}</strong>
                        <small>Selected reporting period</small>
                    </article>
                    <article class="fs-kpi-card">
                        <span class="fs-kpi-label">Expenses</span>
                        <strong>{{ money(report.profit_and_loss.expense) }}</strong>
                        <small>Selected reporting period</small>
                    </article>
                    <article class="fs-kpi-card">
                        <span class="fs-kpi-label">Net profit / (loss)</span>
                        <strong :class="Number(report.profit_and_loss.net_profit) < 0 ? 'is-negative' : 'is-positive'">{{ money(report.profit_and_loss.net_profit) }}</strong>
                        <small>Income less expenses</small>
                    </article>
                    <article class="fs-kpi-card">
                        <span class="fs-kpi-label">Trial balance</span>
                        <strong :class="report.trial_balance.balanced ? 'is-positive' : 'is-negative'">{{ report.trial_balance.balanced ? 'Balanced' : 'Out of balance' }}</strong>
                        <small>{{ report.trial_balance.balanced ? 'Debits equal credits' : 'Review ledger totals' }}</small>
                    </article>
                </section>

                <section class="fs-report-grid">
                    <article class="fs-panel">
                        <div class="fs-section-heading">
                            <div><h2>Trial Balance</h2><p>Closing debit and credit by account.</p></div>
                            <span class="fs-count">{{ report.trial_balance.rows.length }} accounts</span>
                        </div>
                        <div class="fs-table-wrap">
                            <table class="fs-table">
                                <thead><tr><th>Code / Account</th><th class="text-right">Closing debit</th><th class="text-right">Closing credit</th></tr></thead>
                                <tbody>
                                    <tr v-for="r in report.trial_balance.rows" :key="r.code">
                                        <td><span class="fs-code">{{ r.code }}</span>{{ r.account }}</td>
                                        <td class="text-right tabular-nums">{{ money(r.closing_debit) }}</td>
                                        <td class="text-right tabular-nums">{{ money(r.closing_credit) }}</td>
                                    </tr>
                                    <tr v-if="!report.trial_balance.rows.length"><td colspan="3" class="fs-empty">No trial balance rows for this period.</td></tr>
                                </tbody>
                                <tfoot><tr><td>Total</td><td class="text-right">{{ money(report.trial_balance.total_debit) }}</td><td class="text-right">{{ money(report.trial_balance.total_credit) }}</td></tr></tfoot>
                            </table>
                        </div>
                    </article>

                    <div class="fs-report-stack">
                        <article class="fs-panel">
                            <div class="fs-section-heading"><div><h2>Balance Sheet</h2><p>Assets, liabilities and equity.</p></div></div>
                            <div class="fs-metric-grid">
                                <div><span>Assets</span><strong>{{ money(report.balance_sheet.total_assets) }}</strong></div>
                                <div><span>Liabilities</span><strong>{{ money(report.balance_sheet.total_liabilities) }}</strong></div>
                                <div><span>Equity</span><strong>{{ money(report.balance_sheet.total_equity) }}</strong></div>
                            </div>
                            <p class="fs-reconcile-note" :class="report.balance_sheet.balanced ? 'is-positive' : 'is-negative'">
                                {{ report.balance_sheet.balanced ? '✓ Assets = Liabilities + Equity' : '⚠ Balance sheet out of balance' }}
                            </p>
                        </article>
                        <article class="fs-panel">
                            <div class="fs-section-heading"><div><h2>Cash Flow Statement</h2><p>Cash and bank movements by activity.</p></div></div>
                            <div class="fs-metric-grid fs-metric-grid-two">
                                <div><span>Operating</span><strong>{{ money(report.cash_flow_statement.operating) }}</strong></div>
                                <div><span>Investing</span><strong>{{ money(report.cash_flow_statement.investing) }}</strong></div>
                                <div><span>Financing</span><strong>{{ money(report.cash_flow_statement.financing) }}</strong></div>
                                <div><span>Unclassified</span><strong>{{ money(report.cash_flow_statement.unclassified) }}</strong></div>
                            </div>
                            <div class="fs-cash-summary">
                                <span>Opening cash <strong>{{ money(report.cash_flow_statement.opening_balance) }}</strong></span>
                                <span>Closing cash <strong>{{ money(report.cash_flow_statement.closing_balance) }}</strong></span>
                                <span>Net change <strong>{{ money(report.cash_flow_statement.net_change) }}</strong></span>
                            </div>
                            <p class="fs-reconcile-note" :class="report.cash_flow_statement.reconciles_to_cash_balance ? 'is-positive' : 'is-negative'">
                                {{ report.cash_flow_statement.reconciles_to_cash_balance ? '✓ Cash flow reconciles to ledger cash balances' : '⚠ Cash flow does not reconcile to ledger cash balances' }}
                            </p>
                        </article>
                    </div>
                </section>

                <section class="fs-report-grid fs-subledger-grid">
                    <article class="fs-panel">
                        <div class="fs-section-heading"><div><h2>Customer Subledger</h2><p>Receivables and customer advances.</p></div></div>
                        <div class="fs-metric-grid fs-metric-grid-two">
                            <div><span>Accounts receivable</span><strong>{{ money(report.customer_subledger.accounts_receivable) }}</strong></div>
                            <div><span>Customer advances</span><strong>{{ money(report.customer_subledger.customer_advances) }}</strong></div>
                        </div>
                        <div class="fs-compact-list">
                            <div v-for="(r, i) in report.customer_subledger.balances" :key="`${r.customer_id}-${r.account_code}-${i}`">
                                <span>{{ r.customer }}<small>{{ r.account_code }} · {{ r.account }}</small></span>
                                <strong>{{ money(r.balance) }}</strong>
                            </div>
                            <p v-if="!report.customer_subledger.balances.length" class="fs-empty">No customer balances for this period.</p>
                        </div>
                    </article>
                    <article class="fs-panel">
                        <div class="fs-section-heading"><div><h2>Supplier Payables</h2><p>Outstanding invoice balance as of the report date.</p></div></div>
                        <div class="fs-payables-total">{{ money(report.supplier_payables.outstanding) }}</div>
                        <p class="fs-help-text">Historical invoice balance less payments and posted returns recorded by the selected date.</p>
                        <div class="fs-compact-list">
                            <div v-for="r in report.supplier_payables.invoices" :key="`${r.supplier_id}-${r.invoice_number}`">
                                <span>{{ r.supplier }}<small>{{ r.invoice_number }} · Due {{ r.due_date ?? 'not set' }}</small></span>
                                <strong>{{ money(r.outstanding) }}</strong>
                            </div>
                            <p v-if="!report.supplier_payables.invoices.length" class="fs-empty">No outstanding supplier invoices.</p>
                        </div>
                    </article>
                </section>
            </template>

            <section class="fs-panel fs-management-panel">
                <div class="fs-section-heading">
                    <div><h2>Bank Reconciliation</h2><p>Match bank statement lines against posted cash and bank ledger entries.</p></div>
                    <button type="button" class="fs-button fs-button-primary" :disabled="busy || !bankAccounts.length || !locations.length" @click="reconciliationModal = true">＋ New reconciliation</button>
                </div>
                <div v-for="r in reconciliations" :key="r.id" class="fs-reconciliation-card">
                    <div class="fs-reconciliation-head">
                        <div>
                            <h3>{{ r.reference }} <span class="fs-muted">· {{ r.account?.name }} · {{ r.location?.name }}</span></h3>
                            <p>{{ r.statement_from }} – {{ r.statement_to }} <span class="fs-status" :class="r.status === 'completed' ? 'is-complete' : 'is-draft'">{{ r.status }}</span></p>
                        </div>
                        <div class="fs-row-actions">
                            <span class="fs-count">{{ r.matched_lines_count }}/{{ r.lines_count }} matched</span>
                            <button v-if="r.status === 'draft'" type="button" class="fs-button fs-button-secondary" :disabled="busy" @click="openStatementLine(r.id)">＋ Add statement line</button>
                            <button v-if="r.status === 'draft'" type="button" class="fs-button fs-button-primary" :disabled="busy" @click="completeReconciliation(r.id)">Complete</button>
                        </div>
                    </div>
                    <div v-if="r.lines?.length" class="fs-statement-lines">
                        <div v-for="line in r.lines" :key="line.id" class="fs-statement-line">
                            <div class="fs-line-main"><strong>{{ line.description }}</strong><small>{{ line.transaction_date }} <span v-if="line.reference">· {{ line.reference }}</span></small></div>
                            <strong class="tabular-nums">{{ money(line.amount) }}</strong>
                            <span class="fs-status" :class="line.status === 'matched' ? 'is-complete' : 'is-pending'">{{ line.status }}</span>
                            <div v-if="r.status === 'draft' && line.status === 'unmatched'" class="fs-match-controls">
                                <button type="button" class="fs-text-button" @click="loadCandidates(r.id, line.id)">Find ledger match</button>
                                <select v-if="candidates[line.id]?.length" v-model="candidateSelections[line.id]" aria-label="Select matching ledger entry">
                                    <option :value="undefined" disabled>Select ledger entry</option>
                                    <option v-for="c in candidates[line.id]" :key="c.id" :value="c.id">{{ c.entry_number }} · {{ c.journal_description }} · {{ money(Number(c.debit) - Number(c.credit)) }}</option>
                                </select>
                                <button v-if="candidates[line.id]?.length" type="button" class="fs-button fs-button-secondary" :disabled="busy" @click="matchStatementLine(r.id, line.id)">Match</button>
                                <span v-else-if="candidates[line.id]" class="fs-help-text">No exact ledger match found.</span>
                            </div>
                        </div>
                    </div>
                    <p v-else class="fs-empty">No statement lines have been added to this reconciliation.</p>
                </div>
                <div v-if="!reconciliations.length" class="fs-empty-state">
                    <span aria-hidden="true">▤</span>
                    <strong>No bank reconciliations yet</strong>
                    <p>Create a reconciliation to begin matching statement activity with the ledger.</p>
                </div>
            </section>

            <section class="fs-panel fs-management-panel">
                <div class="fs-section-heading">
                    <div><h2>Financial Periods</h2><p>Manage accounting periods and controlled year-end closing.</p></div>
                    <button type="button" class="fs-button fs-button-primary" :disabled="busy" @click="periodModal = true">＋ Create period</button>
                </div>
                <div class="fs-period-toolbar">
                    <span>Year-end closing location</span>
                    <select v-model="yearEndLocationId" aria-label="Year-end closing location">
                        <option value="" disabled>Select location</option>
                        <option v-for="l in locations" :key="l.id" :value="String(l.id)">{{ l.name }}</option>
                    </select>
                </div>
                <div class="fs-table-wrap">
                    <table class="fs-table">
                        <thead><tr><th>Period</th><th>Date range</th><th>Status</th><th>Last closed by</th><th class="text-right">Actions</th></tr></thead>
                        <tbody>
                            <tr v-for="p in periods" :key="p.id">
                                <td><strong>{{ p.name }}</strong><small class="fs-cell-subtitle">{{ p.period_type === 'fiscal_year' ? 'Fiscal year' : 'Regular period' }}</small></td>
                                <td>{{ p.starts_on }} – {{ p.ends_on }}</td>
                                <td><span class="fs-status" :class="p.status === 'closed' ? 'is-draft' : 'is-complete'">{{ p.status }}</span></td>
                                <td>{{ p.closer?.name ?? '—' }}</td>
                                <td class="text-right">
                                    <div class="fs-row-actions">
                                        <button type="button" class="fs-text-button" :disabled="busy" @click="transition(p.id, p.status === 'closed' ? 'reopen' : 'close')">{{ p.status === 'closed' ? 'Reopen' : 'Close period' }}</button>
                                        <button v-if="p.status === 'closed'" type="button" class="fs-text-button is-green" :disabled="busy" @click="yearEndClose(p.id)">Post year-end close</button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!periods.length"><td colspan="5" class="fs-empty">No financial periods configured.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <Teleport to="body">
                <div v-if="reconciliationModal" class="fs-modal-backdrop" role="presentation" @click.self="closeFinanceDialog">
                    <form class="fs-modal" role="dialog" aria-modal="true" aria-labelledby="fs-reconciliation-title" @submit.prevent="createReconciliation">
                        <header class="fs-modal-header">
                            <div><p class="fs-modal-eyebrow">BANKING</p><h2 id="fs-reconciliation-title">Create bank reconciliation</h2><p>Set the statement period and opening / closing balances.</p></div>
                            <button type="button" class="fs-modal-close" aria-label="Close dialog" :disabled="busy" @click="closeFinanceDialog">×</button>
                        </header>
                        <div class="fs-modal-body">
                            <div class="fs-form-grid">
                                <label>Bank account<select v-model="bankForm.financial_account_id" required><option value="" disabled>Select bank account</option><option v-for="a in bankAccounts" :key="a.id" :value="String(a.id)">{{ a.code }} · {{ a.name }}</option></select></label>
                                <label>Location<select v-model="bankForm.location_id" required><option value="" disabled>Select location</option><option v-for="l in locations" :key="l.id" :value="String(l.id)">{{ l.name }}</option></select></label>
                                <label>Statement from<input v-model="bankForm.statement_from" required type="date"></label>
                                <label>Statement to<input v-model="bankForm.statement_to" required type="date" :min="bankForm.statement_from"></label>
                                <label>Opening balance (BDT)<input v-model="bankForm.opening_balance" required type="number" step="0.01"></label>
                                <label>Closing balance (BDT)<input v-model="bankForm.closing_balance" required type="number" step="0.01"></label>
                            </div>
                        </div>
                        <footer class="fs-modal-footer"><button type="button" class="fs-button fs-button-secondary" :disabled="busy" @click="closeFinanceDialog">Cancel</button><button type="submit" class="fs-button fs-button-primary" :disabled="busy || !bankAccounts.length || !locations.length">{{ busy ? 'Creating…' : 'Create reconciliation' }}</button></footer>
                    </form>
                </div>

                <div v-if="statementLineModal" class="fs-modal-backdrop" role="presentation" @click.self="closeFinanceDialog">
                    <form class="fs-modal" role="dialog" aria-modal="true" aria-labelledby="fs-statement-line-title" @submit.prevent="activeReconciliationId && addStatementLine(activeReconciliationId)">
                        <header class="fs-modal-header">
                            <div><p class="fs-modal-eyebrow">STATEMENT ACTIVITY</p><h2 id="fs-statement-line-title">Add statement line</h2><p>Enter one transaction exactly as it appears on the bank statement.</p></div>
                            <button type="button" class="fs-modal-close" aria-label="Close dialog" :disabled="busy" @click="closeFinanceDialog">×</button>
                        </header>
                        <div class="fs-modal-body">
                            <div class="fs-form-grid">
                                <label>Transaction date<input v-model="bankLineForm.transaction_date" required type="date"></label>
                                <label>Signed amount (BDT)<input v-model="bankLineForm.amount" required type="number" step="0.01" placeholder="Use negative for debit"></label>
                                <label class="fs-field-span">Description<input v-model="bankLineForm.description" required maxlength="255" placeholder="Bank statement description"></label>
                                <label class="fs-field-span">Reference <span class="fs-optional">Optional</span><input v-model="bankLineForm.reference" maxlength="120"></label>
                            </div>
                        </div>
                        <footer class="fs-modal-footer"><button type="button" class="fs-button fs-button-secondary" :disabled="busy" @click="closeFinanceDialog">Cancel</button><button type="submit" class="fs-button fs-button-primary" :disabled="busy">{{ busy ? 'Adding…' : 'Add statement line' }}</button></footer>
                    </form>
                </div>

                <div v-if="periodModal" class="fs-modal-backdrop" role="presentation" @click.self="closeFinanceDialog">
                    <form class="fs-modal" role="dialog" aria-modal="true" aria-labelledby="fs-period-title" @submit.prevent="createPeriod">
                        <header class="fs-modal-header">
                            <div><p class="fs-modal-eyebrow">ACCOUNTING CONTROLS</p><h2 id="fs-period-title">Create financial period</h2><p>Define the date range that controls accounting entry access.</p></div>
                            <button type="button" class="fs-modal-close" aria-label="Close dialog" :disabled="busy" @click="closeFinanceDialog">×</button>
                        </header>
                        <div class="fs-modal-body">
                            <div class="fs-form-grid">
                                <label class="fs-field-span">Period name<input v-model="form.name" required maxlength="80" placeholder="e.g. FY 2027"></label>
                                <label>Period type<select v-model="form.period_type"><option value="regular">Regular period</option><option value="fiscal_year">Fiscal year</option></select></label>
                                <label>Starts on<input v-model="form.starts_on" required type="date"></label>
                                <label>Ends on<input v-model="form.ends_on" required type="date" :min="form.starts_on"></label>
                            </div>
                        </div>
                        <footer class="fs-modal-footer"><button type="button" class="fs-button fs-button-secondary" :disabled="busy" @click="closeFinanceDialog">Cancel</button><button type="submit" class="fs-button fs-button-primary" :disabled="busy || form.starts_on > form.ends_on">{{ busy ? 'Creating…' : 'Create period' }}</button></footer>
                    </form>
                </div>

                <div v-if="actionDialog.open" class="fs-modal-backdrop" role="presentation" @click.self="closeActionDialog">
                    <section class="fs-modal fs-confirm-modal" role="dialog" aria-modal="true" aria-labelledby="fs-action-title" aria-describedby="fs-action-description">
                        <header class="fs-modal-header">
                            <div><p class="fs-modal-eyebrow">CONFIRM ACCOUNTING ACTION</p><h2 id="fs-action-title">{{ actionDialog.title }}</h2><p id="fs-action-description">{{ actionDialog.description }}</p></div>
                            <button type="button" class="fs-modal-close" aria-label="Close confirmation" :disabled="busy" @click="closeActionDialog">×</button>
                        </header>
                        <div v-if="actionDialog.noteLabel" class="fs-modal-body">
                            <label class="fs-note-field">{{ actionDialog.noteLabel }} <span v-if="actionDialog.noteRequired" class="fs-required">Required</span>
                                <textarea v-model="actionDialog.note" :required="actionDialog.noteRequired" :minlength="actionDialog.noteMinLength || undefined" rows="3" :placeholder="actionDialog.noteRequired ? 'Enter a clear reason…' : 'Add a note (optional)…'"></textarea>
                                <small v-if="actionDialog.noteRequired">At least {{ actionDialog.noteMinLength }} characters.</small>
                            </label>
                        </div>
                        <footer class="fs-modal-footer"><button type="button" class="fs-button fs-button-secondary" :disabled="busy" @click="closeActionDialog">Cancel</button><button type="button" class="fs-button fs-button-primary" :disabled="busy || (actionDialog.noteRequired && actionDialog.note.trim().length < actionDialog.noteMinLength)" @click="confirmActionDialog">{{ busy ? 'Processing…' : actionDialog.confirmLabel }}</button></footer>
                    </section>
                </div>
            </Teleport>
        </main>
    </ErpLayout>
</template>

<style scoped>
.finance-statements-page {
    display: flex;
    flex-direction: column;
    gap: 14px;
    max-width: 1500px;
    margin: 0 auto;
    padding: 18px 22px 28px;
    color: #172033;
    min-width: 0;
}
.fs-page-header { display:flex; align-items:flex-end; justify-content:space-between; gap:18px; flex-wrap:wrap; }
.fs-breadcrumb { display:flex; align-items:center; gap:8px; margin-bottom:12px; color:#98a2b3; font-size:11px; font-weight:600; }
.fs-breadcrumb a { color:#667085; text-decoration:none; }
.fs-breadcrumb a:hover { color:#079b6b; }
.fs-breadcrumb strong { color:#344054; }
.fs-heading { display:flex; align-items:center; gap:12px; }
.fs-heading-icon { display:grid; place-items:center; width:44px; height:44px; flex:0 0 44px; border:1px solid #ccebdd; border-radius:13px; background:#eaf8f1; color:#079669; font-size:23px; }
.fs-eyebrow,.fs-modal-eyebrow { margin:0 0 3px; color:#079669; font-size:10px; font-weight:800; letter-spacing:.12em; }
.fs-heading h1 { margin:0; color:#172033; font-size:clamp(21px,2vw,25px); font-weight:760; letter-spacing:-.035em; line-height:1.2; }
.fs-heading p:not(.fs-eyebrow) { margin:4px 0 0; color:#748094; font-size:12px; }
.fs-button { display:inline-flex; align-items:center; justify-content:center; gap:7px; min-height:36px; padding:8px 12px; border:1px solid #dfe5ec; border-radius:9px; font-size:12px; font-weight:700; line-height:1.2; cursor:pointer; transition:background .15s,border-color .15s,transform .15s; }
.fs-button:disabled { opacity:.55; cursor:not-allowed; }
.fs-button-primary { border-color:#079b6b; background:#079b6b; color:#fff; }
.fs-button-primary:hover:not(:disabled) { border-color:#07845e; background:#07845e; }
.fs-button-secondary { background:#fff; color:#344054; }
.fs-button-secondary:hover:not(:disabled) { background:#f8fafc; border-color:#cbd5e1; }
.fs-alert { display:flex; align-items:flex-start; justify-content:space-between; gap:12px; padding:10px 13px; border:1px solid; border-radius:10px; font-size:12px; line-height:1.5; }
.fs-alert button { flex:0 0 24px; width:24px; height:24px; margin:-3px -4px 0 0; border:0; border-radius:7px; background:transparent; color:inherit; font-size:19px; cursor:pointer; }
.fs-alert-error { border-color:#fecaca; background:#fff7f7; color:#a32828; }
.fs-alert-success { border-color:#bdebd0; background:#f1fbf5; color:#176d3a; }
.fs-panel { min-width:0; padding:16px; border:1px solid #e5eaf1; border-radius:14px; background:#fff; box-shadow:0 2px 8px rgba(20,35,59,.035); }
.fs-section-heading { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:13px; }
.fs-section-heading h2 { margin:0; color:#202b3c; font-size:15px; font-weight:750; letter-spacing:-.02em; }
.fs-section-heading p { margin:3px 0 0; color:#7b8798; font-size:11px; line-height:1.5; }
.fs-live-tag,.fs-count { display:inline-flex; align-items:center; padding:5px 8px; border:1px solid #e5eaf1; border-radius:7px; background:#f8fafc; color:#667085; font-size:10px; font-weight:700; white-space:nowrap; }
.fs-live-tag { border-color:#ccebdd; background:#f0fbf5; color:#07845e; letter-spacing:.05em; }
.fs-filter-form { display:grid; grid-template-columns:minmax(160px,1fr) minmax(160px,1fr) auto; align-items:end; gap:10px; }
.fs-filter-form label,.fs-modal label { display:flex; flex-direction:column; gap:6px; color:#475467; font-size:11px; font-weight:700; }
.fs-filter-form input,.fs-modal input,.fs-modal select,.fs-modal textarea,.fs-period-toolbar select,.fs-match-controls select {
    width:100%; min-width:0; min-height:39px; padding:9px 11px; border:1px solid #dce3eb; border-radius:9px; background:#fff; color:#172033; font:inherit; font-size:12px; outline:none;
}
.fs-filter-form input:focus,.fs-modal input:focus,.fs-modal select:focus,.fs-modal textarea:focus,.fs-period-toolbar select:focus,.fs-match-controls select:focus { border-color:#079b6b; box-shadow:0 0 0 3px rgba(7,155,107,.11); }
.fs-kpi-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:10px; }
.fs-kpi-card { min-width:0; padding:14px 15px; border:1px solid #e5eaf1; border-radius:12px; background:#fff; box-shadow:0 2px 8px rgba(20,35,59,.03); }
.fs-kpi-label,.fs-kpi-card small { display:block; color:#7b8798; font-size:11px; }
.fs-kpi-card strong { display:block; overflow-wrap:anywhere; margin:7px 0 3px; color:#172033; font-size:clamp(17px,1.7vw,22px); font-weight:760; letter-spacing:-.03em; }
.fs-kpi-card small { font-size:10px; }
.is-positive { color:#07845e !important; }
.is-negative { color:#b42318 !important; }
.fs-report-grid { display:grid; grid-template-columns:minmax(0,1.15fr) minmax(0,.85fr); align-items:start; gap:12px; }
.fs-report-stack { display:grid; gap:12px; min-width:0; }
.fs-metric-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:8px; }
.fs-metric-grid-two { grid-template-columns:repeat(2,minmax(0,1fr)); }
.fs-metric-grid > div { min-width:0; padding:10px; border:1px solid #edf0f4; border-radius:9px; background:#fbfcfe; }
.fs-metric-grid span { display:block; color:#7b8798; font-size:10px; }
.fs-metric-grid strong { display:block; overflow-wrap:anywhere; margin-top:5px; color:#263449; font-size:13px; font-weight:750; }
.fs-reconcile-note { margin:10px 0 0; font-size:11px; font-weight:650; }
.fs-cash-summary { display:grid; gap:6px; margin-top:10px; padding:9px 10px; border-radius:9px; background:#f8fafc; color:#667085; font-size:10px; }
.fs-cash-summary span { display:flex; justify-content:space-between; gap:8px; }
.fs-cash-summary strong { color:#344054; font-size:11px; }
.fs-table-wrap { width:100%; overflow:auto; border:1px solid #edf0f4; border-radius:9px; }
.fs-table { width:100%; border-collapse:collapse; white-space:nowrap; font-size:11px; }
.fs-table th { padding:9px 10px; background:#f8fafc; color:#667085; font-size:9px; font-weight:750; letter-spacing:.05em; text-align:left; text-transform:uppercase; }
.fs-table td { padding:9px 10px; border-top:1px solid #edf0f4; color:#475467; }
.fs-table tbody tr:hover { background:#fbfcfe; }
.fs-table tfoot td { border-top:1px solid #dfe5ec; background:#fbfcfe; color:#263449; font-weight:750; }
.fs-code { display:inline-block; margin-right:7px; color:#079669; font-family:ui-monospace,monospace; font-size:10px; }
.fs-cell-subtitle { display:block; margin-top:3px; color:#98a2b3; font-size:10px; }
.fs-subledger-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
.fs-compact-list { display:grid; max-height:230px; overflow:auto; margin-top:10px; }
.fs-compact-list > div { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:9px 2px; border-bottom:1px solid #f0f2f5; font-size:11px; }
.fs-compact-list > div:last-child { border-bottom:0; }
.fs-compact-list span { min-width:0; color:#344054; font-weight:650; }
.fs-compact-list small { display:block; margin-top:3px; color:#98a2b3; font-size:10px; font-weight:500; }
.fs-compact-list strong { color:#263449; font-size:11px; white-space:nowrap; }
.fs-payables-total { color:#172033; font-size:22px; font-weight:780; letter-spacing:-.03em; }
.fs-help-text { margin:6px 0 0; color:#8a94a5; font-size:10px; line-height:1.5; }
.fs-management-panel { display:flex; flex-direction:column; gap:11px; }
.fs-management-panel > .fs-section-heading { margin-bottom:2px; }
.fs-reconciliation-card { padding:13px; border:1px solid #e7ecf2; border-radius:11px; background:#fcfdff; }
.fs-reconciliation-head { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; }
.fs-reconciliation-head h3 { margin:0; color:#263449; font-size:12px; font-weight:750; }
.fs-reconciliation-head p { display:flex; align-items:center; gap:8px; margin:5px 0 0; color:#8a94a5; font-size:10px; }
.fs-muted { color:#7b8798; font-weight:500; }
.fs-row-actions { display:flex; align-items:center; justify-content:flex-end; flex-wrap:wrap; gap:7px; }
.fs-status { display:inline-flex; padding:4px 7px; border-radius:6px; background:#f1f5f9; color:#64748b; font-size:9px; font-weight:750; text-transform:capitalize; }
.fs-status.is-complete { background:#eaf8f0; color:#07845e; }
.fs-status.is-draft,.fs-status.is-pending { background:#fff7e8; color:#a16207; }
.fs-statement-lines { display:grid; gap:7px; margin-top:12px; }
.fs-statement-line { display:grid; grid-template-columns:minmax(150px,1fr) auto auto; align-items:center; gap:10px; padding:9px 10px; border:1px solid #edf0f4; border-radius:9px; background:#fff; }
.fs-line-main { min-width:0; }
.fs-line-main strong { display:block; overflow-wrap:anywhere; color:#344054; font-size:11px; }
.fs-line-main small { display:block; margin-top:3px; color:#98a2b3; font-size:10px; }
.fs-match-controls { grid-column:1/-1; display:flex; align-items:center; flex-wrap:wrap; gap:8px; padding-top:7px; border-top:1px solid #f0f2f5; }
.fs-match-controls select { flex:1 1 260px; min-height:34px; padding:7px 9px; font-size:10px; }
.fs-text-button { border:0; background:transparent; color:#1755aa; font-size:11px; font-weight:700; cursor:pointer; }
.fs-text-button:disabled { opacity:.5; cursor:not-allowed; }
.fs-text-button.is-green { color:#07845e; }
.fs-period-toolbar { display:flex; align-items:center; justify-content:flex-end; gap:10px; color:#667085; font-size:11px; font-weight:650; }
.fs-period-toolbar select { width:min(280px,100%); min-height:35px; }
.fs-empty,.fs-empty-state { padding:18px 12px; color:#98a2b3; font-size:11px; text-align:center; }
.fs-empty-state { display:grid; justify-items:center; gap:5px; padding:24px 12px; border:1px dashed #dfe5ec; border-radius:10px; background:#fcfdff; }
.fs-empty-state > span { color:#9aa5b4; font-size:22px; }
.fs-empty-state strong { color:#475467; font-size:12px; }
.fs-empty-state p { margin:0; color:#98a2b3; font-size:10px; }
.fs-loading { display:flex; align-items:center; justify-content:center; gap:9px; min-height:140px; color:#667085; font-size:12px; }
.fs-spinner { width:17px; height:17px; border:2px solid #dcefe6; border-top-color:#079b6b; border-radius:50%; animation:fs-spin .7s linear infinite; }
@keyframes fs-spin { to { transform:rotate(360deg); } }
/* Shared premium modal shell */
.fs-modal-backdrop { position:fixed; inset:0; z-index:1400; display:grid; place-items:center; overflow-y:auto; padding:18px; background:rgba(15,23,42,.56); backdrop-filter:blur(7px); -webkit-backdrop-filter:blur(7px); }
.fs-modal { display:flex; flex-direction:column; width:min(680px,100%); max-height:min(86dvh,820px); min-height:0; overflow:hidden; border:1px solid #e5eaf1; border-radius:18px; background:#fff; color:#172033; box-shadow:0 28px 90px rgba(15,23,42,.24); }
.fs-confirm-modal { width:min(520px,100%); }
.fs-modal-header { display:flex; align-items:flex-start; justify-content:space-between; gap:14px; flex:0 0 auto; padding:19px 22px 16px; border-bottom:1px solid #edf0f4; }
.fs-modal-header h2 { margin:0; color:#172033; font-size:18px; font-weight:760; letter-spacing:-.025em; line-height:1.3; }
.fs-modal-header p:not(.fs-modal-eyebrow) { margin:5px 0 0; color:#7b8798; font-size:11px; line-height:1.5; }
.fs-modal-close { display:grid; place-items:center; flex:0 0 36px; width:36px; height:36px; border:1px solid #e3e8ef; border-radius:10px; background:#fff; color:#64748b; font-size:21px; cursor:pointer; }
.fs-modal-close:hover { background:#f8fafc; color:#172033; }
.fs-modal-body { min-height:0; flex:1 1 auto; overflow-y:auto; overscroll-behavior:contain; padding:17px 22px 20px; }
.fs-form-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:13px; }
.fs-field-span { grid-column:1/-1; }
.fs-modal textarea { min-height:90px; resize:vertical; }
.fs-modal-footer { display:flex; justify-content:flex-end; gap:8px; flex:0 0 auto; padding:13px 22px max(14px,env(safe-area-inset-bottom)); border-top:1px solid #edf0f4; background:#fff; }
.fs-note-field { display:flex; flex-direction:column; gap:7px; color:#475467; font-size:11px; font-weight:700; }
.fs-note-field small { color:#98a2b3; font-size:10px; font-weight:500; }
.fs-required { color:#b45309; font-size:9px; text-transform:uppercase; }
@media (max-width: 980px) {
    .fs-kpi-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .fs-report-grid { grid-template-columns:1fr; }
}
@media (max-width: 680px) {
    .finance-statements-page { gap:11px; padding:12px 12px 22px; }
    .fs-page-header { align-items:flex-start; flex-direction:column; }
    .fs-page-header > .fs-button { align-self:flex-start; }
    .fs-heading { align-items:flex-start; }
    .fs-heading-icon { width:40px; height:40px; flex-basis:40px; }
    .fs-heading p:not(.fs-eyebrow) { max-width:46ch; }
    .fs-panel { padding:13px; border-radius:12px; }
    .fs-section-heading { align-items:flex-start; }
    .fs-section-heading > .fs-button { flex:0 0 auto; }
    .fs-filter-form { grid-template-columns:1fr 1fr; }
    .fs-filter-form button { grid-column:1/-1; }
    .fs-kpi-grid { gap:8px; }
    .fs-kpi-card { padding:11px; }
    .fs-kpi-card strong { font-size:16px; }
    .fs-subledger-grid { grid-template-columns:1fr; }
    .fs-period-toolbar { align-items:flex-start; flex-direction:column; }
    .fs-period-toolbar select { width:100%; }
    .fs-reconciliation-head { align-items:flex-start; flex-direction:column; }
    .fs-row-actions { justify-content:flex-start; }
    .fs-statement-line { grid-template-columns:minmax(0,1fr) auto; }
    .fs-statement-line > .fs-status { grid-column:1/-1; justify-self:start; }
    .fs-modal-backdrop { align-items:end; padding:8px; }
    .fs-modal,.fs-confirm-modal { width:100%; max-height:94dvh; border-radius:17px 17px 12px 12px; }
    .fs-modal-header { padding:16px 17px 13px; }
    .fs-modal-header h2 { font-size:16px; }
    .fs-modal-body { padding:13px 17px 16px; }
    .fs-modal-footer { padding:11px 17px max(14px,env(safe-area-inset-bottom)); }
    .fs-modal-footer .fs-button { flex:1; }
}
@media (max-width: 420px) {
    .fs-filter-form,.fs-kpi-grid,.fs-form-grid { grid-template-columns:1fr; }
    .fs-field-span,.fs-filter-form button { grid-column:auto; }
    .fs-section-heading { flex-direction:column; }
    .fs-section-heading > .fs-button { width:100%; }
}
@media (prefers-reduced-motion: reduce) {
    .fs-spinner { animation:none; }
    .fs-button { transition:none; }
}

/* Portal-backed statement dialogs share the Orders full-viewport modal frame. */
.fs-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 5000;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100vw;
    min-height: 100vh;
    min-height: 100dvh;
    padding: 18px;
    overflow-y: auto;
    overscroll-behavior: contain;
    background: rgba(7, 16, 31, .62);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
}
.fs-modal {
    width: min(980px, 100%);
    max-width: 100%;
    max-height: min(90dvh, 940px);
    border: 1px solid #e2e8f0;
    border-radius: 22px;
    box-shadow: 0 30px 100px rgba(2, 8, 23, .30);
}
.fs-confirm-modal { width: min(620px, 100%); }
.fs-modal-header {
    align-items: center;
    gap: 16px;
    padding: 22px 28px 20px;
    background: linear-gradient(125deg, #f4faf7 0%, #fff 65%);
}
.fs-modal-header h2 { font-size: 24px; letter-spacing: -.04em; }
.fs-modal-header p:not(.fs-modal-eyebrow) { font-size: 12px; line-height: 1.55; }
.fs-modal-close { flex-basis: 42px; width: 42px; height: 42px; border-radius: 12px; }
.fs-modal-body { padding: 22px 28px 24px; scrollbar-gutter: stable; }
.fs-modal-footer { padding: 16px 28px max(18px, env(safe-area-inset-bottom)); }
@media (max-width: 760px) {
    .fs-modal-backdrop { align-items: flex-end; padding: 8px; }
    .fs-modal, .fs-confirm-modal {
        width: 100%;
        max-height: 94dvh;
        border-radius: 19px 19px 12px 12px;
    }
    .fs-modal-header { padding: 17px 18px 15px; }
    .fs-modal-header h2 { font-size: 18px; }
    .fs-modal-body { padding: 16px 18px 18px; }
    .fs-modal-footer { padding: 13px 18px max(15px, env(safe-area-inset-bottom)); }
}

</style>
