<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import { useAuthorization } from '@/composables/useAuthorization';

type FinanceTab = 'overview' | 'transactions' | 'accounts' | 'journals' | 'controlled';

interface Props {
    userName?: string;
    userEmail?: string;
    initialTab?: FinanceTab;
}
interface LocationOption {
    id: number;
    name: string;
    code?: string | null;
    access_level: string;
}
interface Account {
    id: number;
    code: string;
    name: string;
    type: string;
    normal_balance: string;
    is_system: boolean;
    is_cash_bank: boolean;
    is_active: boolean;
    cash_flow_activity?: 'operating' | 'investing' | 'financing' | null;
    ledger_balance?: string;
}
interface Transaction {
    id: number;
    transaction_number: string;
    type: string;
    transaction_date: string;
    amount: string;
    payment_method: string;
    description: string;
    reference?: string | null;
    cash_account?: Account;
    category_account?: Account;
    customer?: { name: string } | null;
}
interface CustomerOption {
    id: number;
    customer_code: string;
    name: string;
    phone?: string | null;
}
interface Journal {
    id: number;
    entry_number: string;
    entry_date: string;
    description: string;
    status: string;
    lines: Array<{ account?: Account; debit: string; credit: string }>;
}
interface ControlledEntry {
    id: number;
    workflow_type: 'opening_balance' | 'company_adjustment';
    fiscal_year?: number | null;
    location_id?: number | null;
    status: string;
    journal_entry_id: number;
    journal?: {
        entry_number: string;
        entry_date: string;
        description: string;
        lines: Array<{ account?: Account; debit: string; credit: string }>;
    };
    location?: { name: string } | null;
    creator?: { name: string } | null;
    approver?: { name: string } | null;
}
interface Overview {
    month_income: string;
    month_expenses: string;
    customer_receipts: string;
    cash_bank_balances: Array<{
        id: number;
        code: string;
        name: string;
        balance: string;
    }>;
    recent_transactions: Transaction[];
    locations: LocationOption[];
}
const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
    initialTab: 'overview',
});
const { can } = useAuthorization();
const financeTabRoutes: Record<FinanceTab, string> = {
    overview: '/backend/finance',
    transactions: '/backend/finance/transactions',
    accounts: '/backend/finance/accounts',
    journals: '/backend/finance/journals',
    controlled: '/backend/finance/controlled-accounting',
};
const financePageTitle = computed(() => ({
    overview: 'Finance Overview',
    transactions: 'Financial Transactions',
    accounts: 'Chart of Accounts',
    journals: 'Journal Entries',
    controlled: 'Controlled Accounting',
}[tab.value]));
const tab = ref<FinanceTab>(props.initialTab);
watch(() => props.initialTab, (nextTab) => { tab.value = nextTab; });
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const success = ref('');
const overview = ref<Overview | null>(null);
const accounts = ref<Account[]>([]);
const transactions = ref<Transaction[]>([]);
const journals = ref<Journal[]>([]);
const openingBalances = ref<ControlledEntry[]>([]);
const companyAdjustments = ref<ControlledEntry[]>([]);
const controlledSummary = computed(() => {
    const all = [...openingBalances.value, ...companyAdjustments.value];
    return {
        total: all.length,
        pending: all.filter((entry) => entry.status === 'submitted').length,
        approved: all.filter((entry) => entry.status === 'approved').length,
        posted: all.filter((entry) => entry.status === 'posted').length,
        rejected: all.filter((entry) => entry.status === 'rejected').length,
    };
});
const controlledModal = ref(false);
const rejectModal = ref(false);
const rejectingEntryId = ref<number | null>(null);
const rejectNote = ref('');
const controlledType = ref<'opening_balance' | 'company_adjustment'>(
    'opening_balance',
);
const controlledForm = reactive({
    entry_date: new Date().toISOString().slice(0, 10),
    fiscal_year: new Date().getFullYear(),
    location_id: '',
    description: '',
    reference: '',
    lines: [
        { account_id: '', debit: '', credit: '' },
        { account_id: '', debit: '', credit: '' },
    ],
});
const customers = ref<CustomerOption[]>([]);
const selectedLocation = ref('');
const transactionModal = ref(false);
const accountModal = ref(false);
const journalModal = ref(false);

const financeModalStates = [
    rejectModal,
    controlledModal,
    transactionModal,
    accountModal,
    journalModal,
];
function closeFinanceModals(): void {
    if (saving.value) return;
    financeModalStates.forEach((state) => { state.value = false; });
}
function handleFinanceModalKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && financeModalStates.some((state) => state.value)) {
        event.preventDefault();
        closeFinanceModals();
    }
}
watch(
    () => financeModalStates.map((state) => state.value),
    (states) => { document.body.style.overflow = states.some(Boolean) ? 'hidden' : ''; },
);
onMounted(() => {
    window.addEventListener('keydown', handleFinanceModalKeydown);
    load();
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleFinanceModalKeydown);
    document.body.style.overflow = '';
});

const transactionForm = reactive({
    idempotency_key: '',
    type: 'income',
    transaction_date: new Date().toISOString().slice(0, 10),
    amount: '',
    payment_method: 'cash',
    cash_account_id: '',
    category_account_id: '',
    customer_id: '',
    description: '',
    reference: '',
    location_id: '',
});
const accountForm = reactive({
    code: '',
    name: '',
    type: 'expense',
    normal_balance: 'debit',
    is_cash_bank: false,
    cash_flow_activity: null as 'operating' | 'investing' | 'financing' | null,
    description: '',
});
const journalForm = reactive({
    entry_date: new Date().toISOString().slice(0, 10),
    description: '',
    reference: '',
    location_id: '',
    lines: [
        { account_id: '', debit: '', credit: '' },
        { account_id: '', debit: '', credit: '' },
    ],
});
const manageableLocations = computed(() =>
    (overview.value?.locations ?? []).filter(
        (l) => l.access_level === 'manage',
    ),
);
const cashAccounts = computed(() =>
    accounts.value.filter((a) => a.is_cash_bank && a.is_active),
);
const categoryAccounts = computed(() =>
    accounts.value.filter(
        (a) =>
            a.is_active &&
            !a.is_cash_bank &&
            a.type ===
                (transactionForm.type === 'income' ? 'income' : 'expense'),
    ),
);
const money = (v?: string | number) =>
    new Intl.NumberFormat('en-BD', {
        style: 'currency',
        currency: 'BDT',
        maximumFractionDigits: 2,
    }).format(Number(v ?? 0));
const dateLabel = (v?: string) =>
    v
        ? new Intl.DateTimeFormat('en-BD', { dateStyle: 'medium' }).format(
              new Date(v),
          )
        : '—';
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
    const response = await fetch(url, {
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
    const payload = await response.json().catch(() => ({}));
    if (!response.ok)
        throw new Error(
            payload.message ||
                Object.values(payload.errors ?? {})
                    .flat()
                    .join(' ') ||
                `Request failed (${response.status})`,
        );
    return payload as T;
}
async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const suffix = selectedLocation.value
            ? `?location_id=${selectedLocation.value}`
            : '';
        const [o, a, t, j, c, ob, ca] = await Promise.all([
            api<{ data: Overview }>(
                `/api/v1/backend/finance/overview${suffix}`,
            ),
            api<{ data: Account[] }>(
                `/api/v1/backend/finance/accounts${suffix}`,
            ),
            can('system.finance.transactions.view')
                ? api<{ data: Transaction[] }>(
                      `/api/v1/backend/finance/transactions${suffix || '?'}${suffix ? '&' : ''}per_page=12`,
                  )
                : Promise.resolve({ data: [] as Transaction[] }),
            can('system.finance.journals.view')
                ? api<{ data: Journal[] }>(
                      `/api/v1/backend/finance/journals${suffix || '?'}${suffix ? '&' : ''}per_page=10`,
                  )
                : Promise.resolve({ data: [] as Journal[] }),
            can('system.finance.transactions.create')
                ? api<{ data: CustomerOption[] }>(
                      '/api/v1/backend/finance/customer-options',
                  )
                : Promise.resolve({ data: [] as CustomerOption[] }),
            can('system.finance.opening_balances.view')
                ? api<{ data: { data: ControlledEntry[] } }>(
                      '/api/v1/backend/finance/opening-balances?per_page=100',
                  )
                : Promise.resolve({ data: { data: [] as ControlledEntry[] } }),
            can('system.finance.company_adjustments.view')
                ? api<{ data: { data: ControlledEntry[] } }>(
                      '/api/v1/backend/finance/company-adjustments?per_page=100',
                  )
                : Promise.resolve({ data: { data: [] as ControlledEntry[] } }),
        ]);
        overview.value = o.data;
        accounts.value = a.data;
        transactions.value = t.data;
        journals.value = j.data;
        customers.value = c.data;
        openingBalances.value = ob.data.data;
        companyAdjustments.value = ca.data.data;
        if (
            !transactionForm.location_id &&
            o.data.locations.some((l) => l.access_level === 'manage')
        ) {
            const preferred = o.data.locations.find(
                (l) => l.access_level === 'manage',
            )!;
            transactionForm.location_id = String(preferred.id);
            journalForm.location_id = String(preferred.id);
        }
        if (!selectedLocation.value && o.data.locations.length === 1)
            selectedLocation.value = String(o.data.locations[0].id);
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to load finance data.';
    } finally {
        loading.value = false;
    }
}
function notify(message: string): void {
    success.value = message;
    window.setTimeout(() => {
        success.value = '';
    }, 3500);
}
async function saveTransaction(): Promise<void> {
    saving.value = true;
    error.value = '';
    try {
        if (!transactionForm.idempotency_key)
            transactionForm.idempotency_key = `${Date.now()}-${Math.random().toString(36).slice(2, 14)}`;
        await api('/api/v1/backend/finance/transactions', {
            method: 'POST',
            body: JSON.stringify({
                ...transactionForm,
                amount: transactionForm.amount,
                cash_account_id: Number(transactionForm.cash_account_id),
                category_account_id:
                    transactionForm.type === 'customer_receipt'
                        ? null
                        : Number(transactionForm.category_account_id),
                customer_id: transactionForm.customer_id
                    ? Number(transactionForm.customer_id)
                    : null,
                location_id: Number(transactionForm.location_id),
            }),
        });
        transactionModal.value = false;
        transactionForm.amount = '';
        transactionForm.description = '';
        transactionForm.reference = '';
        transactionForm.idempotency_key = '';
        notify('Financial transaction posted to the general ledger.');
        await load();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to save transaction.';
    } finally {
        saving.value = false;
    }
}
async function updateCashFlowMapping(account: Account, activity: 'operating' | 'investing' | 'financing' | null): Promise<void> {
    saving.value = true;
    error.value = '';
    try {
        await api(`/api/v1/backend/finance/accounts/${account.id}`, {
            method: 'PUT',
            body: JSON.stringify({ cash_flow_activity: activity }),
        });
        account.cash_flow_activity = activity;
        notify(`Cash-flow classification updated for ${account.code}.`);
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to update cash-flow classification.';
        await load();
    } finally {
        saving.value = false;
    }
}
async function saveAccount(): Promise<void> {
    saving.value = true;
    error.value = '';
    try {
        await api('/api/v1/backend/finance/accounts', {
            method: 'POST',
            body: JSON.stringify(accountForm),
        });
        accountModal.value = false;
        Object.assign(accountForm, {
            code: '',
            name: '',
            type: 'expense',
            normal_balance: 'debit',
            is_cash_bank: false,
            cash_flow_activity: null,
            description: '',
        });
        notify('Chart-of-account entry created.');
        await load();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to create account.';
    } finally {
        saving.value = false;
    }
}
async function saveJournal(): Promise<void> {
    const debitTotal = journalForm.lines.reduce(
        (sum, line) => sum + Number(line.debit || 0),
        0,
    );
    const creditTotal = journalForm.lines.reduce(
        (sum, line) => sum + Number(line.credit || 0),
        0,
    );
    if (debitTotal <= 0 || Math.abs(debitTotal - creditTotal) > 0.001) {
        error.value =
            'Journal must have equal debit and credit totals greater than zero.';
        return;
    }
    saving.value = true;
    error.value = '';
    try {
        const created = await api<{ data: Journal }>(
            '/api/v1/backend/finance/journals',
            {
                method: 'POST',
                body: JSON.stringify({
                    ...journalForm,
                    location_id: Number(journalForm.location_id),
                    lines: journalForm.lines.map((l) => ({
                        ...l,
                        account_id: Number(l.account_id),
                        debit: l.debit || '0',
                        credit: l.credit || '0',
                    })),
                }),
            },
        );
        await api(`/api/v1/backend/finance/journals/${created.data.id}/post`, {
            method: 'POST',
            body: JSON.stringify({}),
        });
        journalModal.value = false;
        journalForm.description = '';
        journalForm.reference = '';
        journalForm.lines = [
            { account_id: '', debit: '', credit: '' },
            { account_id: '', debit: '', credit: '' },
        ];
        notify('Balanced journal posted successfully.');
        await load();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to post journal.';
    } finally {
        saving.value = false;
    }
}
function openControlled(type: 'opening_balance' | 'company_adjustment'): void {
    controlledType.value = type;
    controlledForm.entry_date = new Date().toISOString().slice(0, 10);
    controlledForm.fiscal_year = new Date().getFullYear();
    controlledForm.location_id = manageableLocations.value[0]
        ? String(manageableLocations.value[0].id)
        : '';
    controlledForm.description = '';
    controlledForm.reference = '';
    controlledForm.lines = [
        { account_id: '', debit: '', credit: '' },
        { account_id: '', debit: '', credit: '' },
    ];
    controlledModal.value = true;
}
function addControlledLine(): void {
    controlledForm.lines.push({ account_id: '', debit: '', credit: '' });
}
async function saveControlled(): Promise<void> {
    const debitTotal = controlledForm.lines.reduce(
        (sum, line) => sum + Number(line.debit || 0),
        0,
    );
    const creditTotal = controlledForm.lines.reduce(
        (sum, line) => sum + Number(line.credit || 0),
        0,
    );
    if (debitTotal <= 0 || Math.abs(debitTotal - creditTotal) > 0.001) {
        error.value = 'Controlled journal must be balanced before submission.';
        return;
    }
    saving.value = true;
    error.value = '';
    try {
        const payload = {
            entry_date: controlledForm.entry_date,
            ...(controlledType.value === 'opening_balance'
                ? {
                      fiscal_year: Number(controlledForm.fiscal_year),
                      location_id: Number(controlledForm.location_id),
                  }
                : {}),
            description: controlledForm.description,
            reference: controlledForm.reference,
            lines: controlledForm.lines.map((line) => ({
                account_id: Number(line.account_id),
                debit: line.debit || '0',
                credit: line.credit || '0',
            })),
        };
        const url =
            controlledType.value === 'opening_balance'
                ? '/api/v1/backend/finance/opening-balances'
                : '/api/v1/backend/finance/company-adjustments';
        await api(url, { method: 'POST', body: JSON.stringify(payload) });
        controlledModal.value = false;
        notify('Entry submitted for independent approval.');
        await load();
    } catch (e) {
        error.value =
            e instanceof Error
                ? e.message
                : 'Unable to submit controlled accounting entry.';
    } finally {
        saving.value = false;
    }
}
function openReject(entry: ControlledEntry): void {
    rejectingEntryId.value = entry.id;
    rejectNote.value = '';
    rejectModal.value = true;
}
async function submitControlledRejection(): Promise<void> {
    if (!rejectingEntryId.value || rejectNote.value.trim().length < 5) {
        error.value = 'Enter a rejection reason of at least 5 characters.';
        return;
    }
    saving.value = true;
    error.value = '';
    try {
        await api(
            `/api/v1/backend/finance/controlled-accounting/${rejectingEntryId.value}/reject`,
            {
                method: 'POST',
                body: JSON.stringify({ note: rejectNote.value.trim() }),
            },
        );
        rejectModal.value = false;
        rejectingEntryId.value = null;
        rejectNote.value = '';
        notify('Controlled accounting entry rejected.');
        await load();
    } catch (e) {
        error.value =
            e instanceof Error
                ? e.message
                : 'Unable to reject accounting entry.';
    } finally {
        saving.value = false;
    }
}
async function runControlledAction(
    entry: ControlledEntry,
    action: 'approve' | 'post',
): Promise<void> {
    saving.value = true;
    error.value = '';
    try {
        await api(
            `/api/v1/backend/finance/controlled-accounting/${entry.id}/${action}`,
            {
                method: 'POST',
                body: JSON.stringify({}),
            },
        );
        notify(
            action === 'approve'
                ? 'Accounting entry approved.'
                : 'Accounting entry posted to the ledger.',
        );
        await load();
    } catch (e) {
        error.value =
            e instanceof Error
                ? e.message
                : `Unable to ${action} accounting entry.`;
    } finally {
        saving.value = false;
    }
}
function controlledPermission(
    entry: ControlledEntry,
    action: 'view' | 'create' | 'approve' | 'post',
): boolean {
    const allowed = can(
        `system.finance.${entry.workflow_type === 'opening_balance' ? 'opening_balances' : 'company_adjustments'}.${action}`,
    );
    if (!allowed) return false;
    if (entry.workflow_type === 'opening_balance' && action !== 'view') {
        return manageableLocations.value.some(
            (location) => location.id === entry.location_id,
        );
    }
    return true;
}
function addJournalLine(): void {
    journalForm.lines.push({ account_id: '', debit: '', credit: '' });
}
function formatType(type: string): string {
    return (
        (
            {
                income: 'Income',
                expense: 'Expense',
                customer_receipt: 'Customer receipt',
            } as Record<string, string>
        )[type] ?? type
    );
}

</script>

<template>
    <Head :title="`${financePageTitle} | Accounts & Finance`" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <div class="finance-page order-master-page">
            <header class="finance-hero">
                <div class="erp-page-heading">
                    <nav class="finance-breadcrumb" aria-label="Breadcrumb">
                        <a href="/backend/dashboard">Workspace</a><Icon name="chevron-right" :size="13" /><strong>Accounts & Finance</strong>
                    </nav>
                    <div class="finance-title-line">
                        <span class="finance-title-icon"><Icon name="wallet" :size="23" /></span>
                        <div>
                            <p class="eyebrow">FINANCE MANAGEMENT</p>
                            <h1>Accounts & Finance</h1>
                            <p class="subtitle">
                                A central workspace for transactions, accounts, journals and financial control.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="finance-header-actions">
                    <span class="finance-workspace-chip">
                        <Icon name="shield-check" :size="14" />
                        Ledger workspace
                    </span>
                    <span class="finance-workspace-hint">Live accounting records</span>
                </div>
            </header>
            <div v-if="error" class="notice notice-error" role="alert" aria-live="assertive">
                {{ error }} <button type="button" aria-label="Dismiss error" @click="error = ''">×</button>
            </div>
            <div v-if="success" class="notice notice-success" role="status" aria-live="polite">
                {{ success }} <button type="button" aria-label="Dismiss notification" @click="success = ''">×</button>
            </div>
            <div class="finance-toolbar">
                <div class="tabs" role="tablist" aria-label="Finance sections">
                    <Link
                        v-for="item in [
                            { id: 'overview', label: 'Overview' },
                            { id: 'transactions', label: 'Transactions' },
                            { id: 'accounts', label: 'Chart of Accounts' },
                            { id: 'journals', label: 'Journal Entries' },
                            ...(can('system.finance.opening_balances.view') ||
                            can('system.finance.company_adjustments.view')
                                ? [
                                      {
                                          id: 'controlled',
                                          label: 'Controlled Accounting',
                                      },
                                  ]
                                : []),
                        ]"
                        :key="item.id"
                        :href="financeTabRoutes[item.id as FinanceTab]"
                        :class="{ active: tab === item.id }"
                        role="tab"
                        :aria-selected="tab === item.id"
                    >
                        {{ item.label }}
                    </Link>
                </div>
                <select v-model="selectedLocation" @change="load">
                    <option value="">All accessible locations</option>
                    <option
                        v-for="loc in overview?.locations ?? []"
                        :key="loc.id"
                        :value="String(loc.id)"
                    >
                        {{ loc.name }}
                    </option>
                </select>
            </div>
            <div v-if="loading" class="empty">Loading finance records…</div>
            <template v-else>
                <section v-if="tab === 'overview'">
                    <div class="kpi-grid">
                        <article class="kpi">
                            <span>Income this month</span
                            ><strong>{{ money(overview?.month_income) }}</strong
                            ><small>Posted income transactions</small>
                        </article>
                        <article class="kpi">
                            <span>Expenses this month</span
                            ><strong>{{
                                money(overview?.month_expenses)
                            }}</strong
                            ><small>Posted expense transactions</small>
                        </article>
                        <article class="kpi">
                            <span>Customer receipts</span
                            ><strong>{{
                                money(overview?.customer_receipts)
                            }}</strong
                            ><small>Unallocated customer advances</small>
                        </article>
                    </div>
                    <section class="panel">
                        <div class="panel-heading">
                            <div>
                                <h2>Cash & bank balances</h2>
                                <p>Calculated from posted journal lines only</p>
                            </div>
                            <button
                                class="text-button"
                                @click="tab = 'accounts'"
                            >
                                View chart of accounts →
                            </button>
                        </div>
                        <div class="balance-grid">
                            <div
                                v-for="account in overview?.cash_bank_balances ??
                                []"
                                :key="account.id"
                                class="balance-item"
                            >
                                <span
                                    >{{ account.code }} ·
                                    {{ account.name }}</span
                                ><strong>{{ money(account.balance) }}</strong>
                            </div>
                            <div
                                v-if="!overview?.cash_bank_balances.length"
                                class="empty"
                            >
                                No posted cash or bank activity yet.
                            </div>
                        </div>
                    </section>
                    <section class="panel">
                        <div class="panel-heading">
                            <div>
                                <h2>Recent transactions</h2>
                                <p>Latest posted financial activity</p>
                            </div>
                            <button
                                class="text-button"
                                @click="tab = 'transactions'"
                            >
                                All transactions →
                            </button>
                        </div>
                        <div class="table-wrap">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Reference</th>
                                        <th>Date</th>
                                        <th>Type</th>
                                        <th>Description</th>
                                        <th>Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="row in overview?.recent_transactions ??
                                        []"
                                        :key="row.id"
                                    >
                                        <td>{{ row.transaction_number }}</td>
                                        <td>
                                            {{
                                                dateLabel(row.transaction_date)
                                            }}
                                        </td>
                                        <td>{{ formatType(row.type) }}</td>
                                        <td>{{ row.description }}</td>
                                        <td class="amount">
                                            {{ money(row.amount) }}
                                        </td>
                                    </tr>
                                    <tr
                                        v-if="
                                            !overview?.recent_transactions
                                                .length
                                        "
                                    >
                                        <td colspan="5" class="empty">
                                            No financial transactions recorded
                                            yet.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </section>
                <section v-else-if="tab === 'transactions'" class="panel">
                    <div class="panel-heading">
                        <div>
                            <h2>Financial transactions</h2>
                            <p>
                                Income, operating expenses and customer receipts
                            </p>
                        </div>
                        <button
                            v-if="
                                can('system.finance.transactions.create') &&
                                manageableLocations.length
                            "
                            class="btn btn-primary"
                            @click="transactionModal = true"
                        >
                            Record transaction
                        </button>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Transaction</th>
                                    <th>Date</th>
                                    <th>Type</th>
                                    <th>Description</th>
                                    <th>Cash / Bank</th>
                                    <th>Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in transactions" :key="row.id">
                                    <td>{{ row.transaction_number }}</td>
                                    <td>
                                        {{ dateLabel(row.transaction_date) }}
                                    </td>
                                    <td>{{ formatType(row.type) }}</td>
                                    <td>{{ row.description }}</td>
                                    <td>{{ row.cash_account?.name ?? '—' }}</td>
                                    <td class="amount">
                                        {{ money(row.amount) }}
                                    </td>
                                </tr>
                                <tr v-if="!transactions.length">
                                    <td colspan="6" class="empty">
                                        No transactions found.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
                <section v-else-if="tab === 'accounts'" class="panel">
                    <div class="panel-heading">
                        <div>
                            <h2>Chart of Accounts</h2>
                            <p>
                                System accounts are protected; custom accounts
                                can be added as needed.
                            </p>
                        </div>
                        <button
                            v-if="can('system.finance.accounts.manage')"
                            class="btn btn-primary"
                            @click="accountModal = true"
                        >
                            ＋ Add account
                        </button>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Account name</th>
                                    <th>Type</th>
                                    <th>Normal balance</th>
                                    <th>Ledger balance</th>
                                    <th>Cash-flow activity</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="account in accounts"
                                    :key="account.id"
                                >
                                    <td>{{ account.code }}</td>
                                    <td>
                                        {{ account.name }}
                                        <span
                                            v-if="account.is_system"
                                            class="system-tag"
                                            >System</span
                                        >
                                    </td>
                                    <td>{{ account.type }}</td>
                                    <td>{{ account.normal_balance }}</td>
                                    <td class="amount">
                                        {{ money(account.ledger_balance) }}
                                    </td>
                                    <td>
                                        <select
                                            v-if="can('system.finance.accounts.manage')"
                                            :value="account.cash_flow_activity ?? ''"
                                            :disabled="saving"
                                            @change="updateCashFlowMapping(account, (($event.target as HTMLSelectElement).value || null) as 'operating' | 'investing' | 'financing' | null)"
                                        >
                                            <option value="">Unclassified</option>
                                            <option value="operating">Operating</option>
                                            <option value="investing">Investing</option>
                                            <option value="financing">Financing</option>
                                        </select>
                                        <span v-else>{{ account.cash_flow_activity ?? 'Unclassified' }}</span>
                                    </td>
                                    <td>
                                        {{
                                            account.is_active
                                                ? 'Active'
                                                : 'Inactive'
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
                <section v-else-if="tab === 'journals'" class="panel">
                    <div class="panel-heading">
                        <div>
                            <h2>Journal entries</h2>
                            <p>
                                Only posted, balanced journals affect ledger
                                balances.
                            </p>
                        </div>
                        <button
                            v-if="
                                can('system.finance.journals.create') &&
                                can('system.finance.journals.post')
                            "
                            class="btn btn-primary"
                            @click="journalModal = true"
                        >
                            ＋ Journal entry
                        </button>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Entry</th>
                                    <th>Date</th>
                                    <th>Description</th>
                                    <th>Lines</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="entry in journals" :key="entry.id">
                                    <td>{{ entry.entry_number }}</td>
                                    <td>{{ dateLabel(entry.entry_date) }}</td>
                                    <td>{{ entry.description }}</td>
                                    <td>{{ entry.lines?.length ?? 0 }}</td>
                                    <td>
                                        <span
                                            class="status"
                                            :class="entry.status"
                                            >{{ entry.status }}</span
                                        >
                                    </td>
                                </tr>
                                <tr v-if="!journals.length">
                                    <td colspan="5" class="empty">
                                        No journal entries yet.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
                <section v-else-if="tab === 'controlled'" class="controlled-workspace">
                    <header class="controlled-hero">
                        <div class="controlled-hero-copy">
                            <span class="controlled-hero-icon"><Icon name="shield-check" :size="22" /></span>
                            <div>
                                <p class="controlled-eyebrow">FINANCIAL GOVERNANCE</p>
                                <h2>Controlled accounting</h2>
                                <p>Review, approve and post opening balances and company-wide adjustments with a clear audit trail.</p>
                            </div>
                        </div>
                        <div class="controlled-hero-actions">
                            <button
                                v-if="can('system.finance.opening_balances.create') && manageableLocations.length"
                                class="btn btn-secondary"
                                @click="openControlled('opening_balance')"
                            ><Icon name="building-bank" :size="15" /> Opening balance</button>
                            <button
                                v-if="can('system.finance.company_adjustments.create')"
                                class="btn btn-primary"
                                @click="openControlled('company_adjustment')"
                            ><Icon name="plus" :size="15" /> Company adjustment</button>
                        </div>
                    </header>

                    <div class="controlled-metrics" aria-label="Controlled accounting summary">
                        <article class="controlled-metric">
                            <span class="controlled-metric-icon metric-total"><Icon name="layers-subtract" :size="17" /></span>
                            <div><small>Loaded workflows</small><strong>{{ controlledSummary.total }}</strong></div>
                        </article>
                        <article class="controlled-metric">
                            <span class="controlled-metric-icon metric-pending"><Icon name="clock" :size="17" /></span>
                            <div><small>Awaiting approval</small><strong>{{ controlledSummary.pending }}</strong></div>
                        </article>
                        <article class="controlled-metric">
                            <span class="controlled-metric-icon metric-approved"><Icon name="circle-check" :size="17" /></span>
                            <div><small>Approved · ready to post</small><strong>{{ controlledSummary.approved }}</strong></div>
                        </article>
                        <article class="controlled-metric">
                            <span class="controlled-metric-icon metric-posted"><Icon name="checklist" :size="17" /></span>
                            <div><small>Posted to ledger</small><strong>{{ controlledSummary.posted }}</strong></div>
                        </article>
                    </div>

                    <section v-if="can('system.finance.opening_balances.view')" class="controlled-section">
                        <div class="controlled-section-heading">
                            <div class="controlled-section-title">
                                <span class="controlled-section-icon"><Icon name="map-pin" :size="18" /></span>
                                <div><h3>Location opening balances</h3><p>Opening ledger positions submitted for individual business locations.</p></div>
                            </div>
                            <span class="controlled-count">{{ openingBalances.length }} records</span>
                        </div>
                        <div class="controlled-table-wrap">
                            <table>
                                <thead><tr><th>Journal reference</th><th>Fiscal year</th><th>Location</th><th>Created by</th><th>Status</th><th class="controlled-action-col">Actions</th></tr></thead>
                                <tbody>
                                    <tr v-for="entry in openingBalances" :key="entry.id">
                                        <td><strong class="controlled-reference">{{ entry.journal?.entry_number ?? entry.journal_entry_id }}</strong></td>
                                        <td>{{ entry.fiscal_year ?? '—' }}</td>
                                        <td><span class="controlled-location"><Icon name="map-pin" :size="13" />{{ entry.location?.name ?? '—' }}</span></td>
                                        <td>{{ entry.creator?.name ?? '—' }}</td>
                                        <td><span class="status controlled-status" :class="entry.status">{{ entry.status }}</span></td>
                                        <td><div class="controlled-row-actions">
                                            <button v-if="entry.status === 'submitted' && controlledPermission(entry, 'approve')" class="controlled-action approve" :disabled="saving" @click="runControlledAction(entry, 'approve')"><Icon name="check" :size="13" /> Approve</button>
                                            <button v-if="entry.status === 'submitted' && controlledPermission(entry, 'approve')" class="controlled-action reject" :disabled="saving" @click="openReject(entry)"><Icon name="x" :size="13" /> Reject</button>
                                            <button v-if="entry.status === 'approved' && controlledPermission(entry, 'post')" class="controlled-action post" :disabled="saving" @click="runControlledAction(entry, 'post')"><Icon name="cube-send" :size="13" /> Post</button>
                                            <span v-if="!((entry.status === 'submitted' && controlledPermission(entry, 'approve')) || (entry.status === 'approved' && controlledPermission(entry, 'post')))" class="controlled-no-action">—</span>
                                        </div></td>
                                    </tr>
                                    <tr v-if="!openingBalances.length"><td colspan="6"><div class="controlled-empty"><span><Icon name="inbox" :size="20" /></span><strong>No opening balances yet</strong><small>Location opening balance submissions will appear here.</small><button v-if="can('system.finance.opening_balances.create') && manageableLocations.length" class="controlled-empty-link" @click="openControlled('opening_balance')">Create opening balance <Icon name="arrow-right" :size="13" /></button></div></td></tr>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section v-if="can('system.finance.company_adjustments.view')" class="controlled-section">
                        <div class="controlled-section-heading">
                            <div class="controlled-section-title">
                                <span class="controlled-section-icon adjustment"><Icon name="building" :size="18" /></span>
                                <div><h3>Company-wide adjustments</h3><p>Central journal adjustments requiring independent review before posting.</p></div>
                            </div>
                            <span class="controlled-count">{{ companyAdjustments.length }} records</span>
                        </div>
                        <div class="controlled-table-wrap">
                            <table>
                                <thead><tr><th>Journal reference</th><th>Date</th><th>Description</th><th>Created by</th><th>Status</th><th class="controlled-action-col">Actions</th></tr></thead>
                                <tbody>
                                    <tr v-for="entry in companyAdjustments" :key="entry.id">
                                        <td><strong class="controlled-reference">{{ entry.journal?.entry_number ?? entry.journal_entry_id }}</strong></td>
                                        <td>{{ dateLabel(entry.journal?.entry_date) }}</td>
                                        <td class="controlled-description">{{ entry.journal?.description ?? '—' }}</td>
                                        <td>{{ entry.creator?.name ?? '—' }}</td>
                                        <td><span class="status controlled-status" :class="entry.status">{{ entry.status }}</span></td>
                                        <td><div class="controlled-row-actions">
                                            <button v-if="entry.status === 'submitted' && controlledPermission(entry, 'approve')" class="controlled-action approve" :disabled="saving" @click="runControlledAction(entry, 'approve')"><Icon name="check" :size="13" /> Approve</button>
                                            <button v-if="entry.status === 'submitted' && controlledPermission(entry, 'approve')" class="controlled-action reject" :disabled="saving" @click="openReject(entry)"><Icon name="x" :size="13" /> Reject</button>
                                            <button v-if="entry.status === 'approved' && controlledPermission(entry, 'post')" class="controlled-action post" :disabled="saving" @click="runControlledAction(entry, 'post')"><Icon name="cube-send" :size="13" /> Post</button>
                                            <span v-if="!((entry.status === 'submitted' && controlledPermission(entry, 'approve')) || (entry.status === 'approved' && controlledPermission(entry, 'post')))" class="controlled-no-action">—</span>
                                        </div></td>
                                    </tr>
                                    <tr v-if="!companyAdjustments.length"><td colspan="6"><div class="controlled-empty"><span><Icon name="inbox" :size="20" /></span><strong>No company adjustments yet</strong><small>Company-wide adjustment submissions will appear here.</small><button v-if="can('system.finance.company_adjustments.create')" class="controlled-empty-link" @click="openControlled('company_adjustment')">Create company adjustment <Icon name="arrow-right" :size="13" /></button></div></td></tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </section>            </template>

            <Teleport to="body">
            <div
                v-if="rejectModal"
                class="modal-backdrop"
                role="presentation"
                @click.self="!saving && (rejectModal = false)"
            >
                <form class="modal finance-dialog" role="dialog" aria-modal="true" aria-labelledby="finance-reject-title" @submit.prevent="submitControlledRejection">
                    <header class="modal-title finance-dialog-head">
                        <span class="finance-dialog-icon"><Icon name="shield-x" :size="21" /></span>
                        <div>
                            <p class="finance-dialog-eyebrow">CONTROLLED ACCOUNTING</p>
                            <h2 id="finance-reject-title">Reject accounting entry</h2>
                            <p>
                                Provide a clear reason. Rejected entries cannot
                                be posted.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="close"
                            aria-label="Close dialog"
                            @click="rejectModal = false" :disabled="saving"
                        >
                            ×
                        </button>
                    </header>
                    <div class="modal-body">

                    <label
                        >Rejection reason<textarea
                            v-model="rejectNote"
                            required
                            minlength="5"
                            maxlength="2000"
                            rows="4"
                        ></textarea>
                    </label>
                                        </div>
                    <footer class="modal-actions finance-dialog-footer">
                        <button
                            type="button"
                            class="btn btn-secondary"
                            @click="rejectModal = false" :disabled="saving"
                        >
                            Cancel</button
                        ><button
                            class="btn btn-primary"
                            :disabled="saving || rejectNote.trim().length < 5"
                        >
                            {{ saving ? 'Rejecting…' : 'Confirm rejection' }}
                        </button>
                    </footer>
                </form>
            </div>

            <div
                v-if="controlledModal"
                class="modal-backdrop"
                role="presentation"
                @click.self="!saving && (controlledModal = false)"
            >
                <form class="modal wide finance-dialog" role="dialog" aria-modal="true" aria-labelledby="finance-controlled-title" @submit.prevent="saveControlled">
                    <header class="modal-title finance-dialog-head">
                        <span class="finance-dialog-icon"><Icon name="shield-check" :size="21" /></span>
                        <div>
                            <p class="finance-dialog-eyebrow">ACCOUNTING CONTROL</p>
                            <h2 id="finance-controlled-title">
                                {{
                                    controlledType === 'opening_balance'
                                        ? 'Submit location opening balance'
                                        : 'Submit company-wide adjustment'
                                }}
                            </h2>
                            <p>
                                Balanced journal required. A different
                                authorized user must approve it before posting.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="close"
                            aria-label="Close dialog"
                            @click="controlledModal = false" :disabled="saving"
                        >
                            ×
                        </button>
                    </header>
                    <div class="modal-body">

                    <div class="form-grid">
                        <label
                            >Entry date<input
                                v-model="controlledForm.entry_date"
                                type="date"
                                required
                        /></label>
                        <label v-if="controlledType === 'opening_balance'"
                            >Fiscal year<input
                                v-model.number="controlledForm.fiscal_year"
                                type="number"
                                min="2000"
                                max="2100"
                                required
                        /></label>
                        <label v-if="controlledType === 'opening_balance'"
                            >Location<select
                                v-model="controlledForm.location_id"
                                required
                            >
                                <option value="">Select location</option>
                                <option
                                    v-for="l in manageableLocations"
                                    :key="l.id"
                                    :value="String(l.id)"
                                >
                                    {{ l.name }}
                                </option>
                            </select></label
                        >
                    </div>
                    <label
                        >Description<input
                            v-model="controlledForm.description"
                            required
                            maxlength="500" /></label
                    ><label
                        >Reference<input
                            v-model="controlledForm.reference"
                            maxlength="120"
                    /></label>
                    <div
                        v-for="(line, index) in controlledForm.lines"
                        :key="index"
                        class="journal-line"
                    >
                        <select v-model="line.account_id" required>
                            <option value="">Account</option>
                            <option
                                v-for="a in accounts.filter((x) => x.is_active)"
                                :key="a.id"
                                :value="String(a.id)"
                            >
                                {{ a.code }} · {{ a.name }}
                            </option></select
                        ><input
                            v-model="line.debit"
                            type="number"
                            min="0"
                            step="0.01"
                            placeholder="Debit"
                        /><input
                            v-model="line.credit"
                            type="number"
                            min="0"
                            step="0.01"
                            placeholder="Credit"
                        /><button
                            type="button"
                            class="text-button danger"
                            @click="controlledForm.lines.splice(index, 1)"
                            :disabled="controlledForm.lines.length <= 2"
                        >
                            Remove
                        </button>
                    </div>
                    <button
                        type="button"
                        class="text-button"
                        @click="addControlledLine"
                    >
                        ＋ Add line
                    </button>
                                        </div>
                    <footer class="modal-actions finance-dialog-footer">
                        <button
                            type="button"
                            class="btn btn-secondary"
                            @click="controlledModal = false" :disabled="saving"
                        >
                            Cancel</button
                        ><button class="btn btn-primary" :disabled="saving">
                            {{ saving ? 'Submitting…' : 'Submit for approval' }}
                        </button>
                    </footer>
                </form>
            </div>

            <div
                v-if="transactionModal"
                class="modal-backdrop"
                role="presentation"
                @click.self="!saving && (transactionModal = false)"
            >
                <form class="modal finance-dialog" role="dialog" aria-modal="true" aria-labelledby="finance-transaction-title" @submit.prevent="saveTransaction">
                    <header class="modal-title finance-dialog-head">
                        <span class="finance-dialog-icon"><Icon name="receipt-2" :size="21" /></span>
                        <div>
                            <p class="finance-dialog-eyebrow">TRANSACTION ENTRY</p>
                            <h2 id="finance-transaction-title">Record financial transaction</h2>
                            <p>
                                Each transaction creates and posts a balanced
                                journal.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="close"
                            aria-label="Close dialog"
                            @click="transactionModal = false" :disabled="saving"
                        >
                            ×
                        </button>
                    </header>
                    <div class="modal-body">

                    <label
                        >Transaction type<select v-model="transactionForm.type">
                            <option value="income">Income</option>
                            <option value="expense">Expense</option>
                            <option value="customer_receipt">
                                Customer receipt / advance
                            </option>
                        </select></label
                    >
                    <div class="form-grid">
                        <label
                            >Date<input
                                v-model="transactionForm.transaction_date"
                                type="date"
                                required /></label
                        ><label
                            >Amount (BDT)<input
                                v-model="transactionForm.amount"
                                type="number"
                                min="0.01"
                                step="0.01"
                                required
                        /></label>
                    </div>
                    <label
                        >Cash / Bank account<select
                            v-model="transactionForm.cash_account_id"
                            required
                        >
                            <option value="">Select account</option>
                            <option
                                v-for="a in cashAccounts"
                                :key="a.id"
                                :value="String(a.id)"
                            >
                                {{ a.code }} · {{ a.name }}
                            </option>
                        </select></label
                    >
                    <label v-if="transactionForm.type !== 'customer_receipt'"
                        >{{
                            transactionForm.type === 'income'
                                ? 'Income category'
                                : 'Expense category'
                        }}<select
                            v-model="transactionForm.category_account_id"
                            required
                        >
                            <option value="">Select category</option>
                            <option
                                v-for="a in categoryAccounts"
                                :key="a.id"
                                :value="String(a.id)"
                            >
                                {{ a.code }} · {{ a.name }}
                            </option>
                        </select></label
                    >
                    <label v-if="transactionForm.type === 'customer_receipt'"
                        >Customer<select
                            v-model="transactionForm.customer_id"
                            required
                        >
                            <option value="">Select customer</option>
                            <option
                                v-for="customer in customers"
                                :key="customer.id"
                                :value="String(customer.id)"
                            >
                                {{ customer.customer_code }} ·
                                {{ customer.name }}
                            </option>
                        </select></label
                    >
                    <div class="form-grid">
                        <label
                            >Payment method<select
                                v-model="transactionForm.payment_method"
                            >
                                <option value="cash">Cash</option>
                                <option value="bank">Bank</option>
                                <option value="mobile_banking">
                                    Mobile banking
                                </option>
                                <option value="card">Card</option>
                                <option value="other">Other</option>
                            </select></label
                        ><label
                            >Location<select
                                v-model="transactionForm.location_id"
                                required
                            >
                                <option value="">Select location</option>
                                <option
                                    v-for="l in manageableLocations"
                                    :key="l.id"
                                    :value="String(l.id)"
                                >
                                    {{ l.name }}
                                </option>
                            </select></label
                        >
                    </div>
                    <label
                        >Description<input
                            v-model="transactionForm.description"
                            required
                            maxlength="500" /></label
                    ><label
                        >Reference (optional)<input
                            v-model="transactionForm.reference"
                            maxlength="120"
                    /></label>
                                        </div>
                    <footer class="modal-actions finance-dialog-footer">
                        <button
                            type="button"
                            class="btn btn-secondary"
                            @click="transactionModal = false" :disabled="saving"
                        >
                            Cancel</button
                        ><button class="btn btn-primary" :disabled="saving">
                            {{ saving ? 'Posting…' : 'Save & post' }}
                        </button>
                    </footer>
                </form>
            </div>

            <div
                v-if="accountModal"
                class="modal-backdrop"
                role="presentation"
                @click.self="!saving && (accountModal = false)"
            >
                <form class="modal finance-dialog" role="dialog" aria-modal="true" aria-labelledby="finance-account-title" @submit.prevent="saveAccount">
                    <header class="modal-title finance-dialog-head">
                        <span class="finance-dialog-icon"><Icon name="list-details" :size="21" /></span>
                        <div>
                            <p class="finance-dialog-eyebrow">CHART OF ACCOUNTS</p>
                            <h2 id="finance-account-title">Add chart-of-account entry</h2>
                            <p>
                                Use a unique code and the correct account class.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="close"
                            aria-label="Close dialog"
                            @click="accountModal = false" :disabled="saving"
                        >
                            ×
                        </button>
                    </header>
                    <div class="modal-body">

                    <div class="form-grid">
                        <label
                            >Code<input
                                v-model="accountForm.code"
                                required
                                maxlength="24" /></label
                        ><label
                            >Name<input
                                v-model="accountForm.name"
                                required
                                maxlength="160"
                        /></label>
                    </div>
                    <label
                        >Account type<select v-model="accountForm.type">
                            <option value="asset">Asset</option>
                            <option value="liability">Liability</option>
                            <option value="equity">Equity</option>
                            <option value="income">Income</option>
                            <option value="expense">Expense</option>
                        </select></label
                    >
                    <label class="check"
                        ><input
                            v-model="accountForm.is_cash_bank"
                            type="checkbox"
                        />
                        This is a cash / bank account</label
                    >
                    <label
                        >Cash-flow activity<select v-model="accountForm.cash_flow_activity">
                            <option :value="null">Unclassified</option>
                            <option value="operating">Operating</option>
                            <option value="investing">Investing</option>
                            <option value="financing">Financing</option>
                        </select></label
                    >
                    <label
                        >Description<input
                            v-model="accountForm.description"
                            maxlength="2000"
                    /></label>
                                        </div>
                    <footer class="modal-actions finance-dialog-footer">
                        <button
                            type="button"
                            class="btn btn-secondary"
                            @click="accountModal = false" :disabled="saving"
                        >
                            Cancel</button
                        ><button class="btn btn-primary" :disabled="saving">
                            {{ saving ? 'Saving…' : 'Create account' }}
                        </button>
                    </footer>
                </form>
            </div>

            <div
                v-if="journalModal"
                class="modal-backdrop"
                role="presentation"
                @click.self="!saving && (journalModal = false)"
            >
                <form class="modal wide finance-dialog" role="dialog" aria-modal="true" aria-labelledby="finance-journal-title" @submit.prevent="saveJournal">
                    <header class="modal-title finance-dialog-head">
                        <span class="finance-dialog-icon"><Icon name="file-text" :size="21" /></span>
                        <div>
                            <p class="finance-dialog-eyebrow">DOUBLE-ENTRY JOURNAL</p>
                            <h2 id="finance-journal-title">Manual journal entry</h2>
                            <p>
                                Debit and credit totals must match before
                                posting.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="close"
                            aria-label="Close dialog"
                            @click="journalModal = false" :disabled="saving"
                        >
                            ×
                        </button>
                    </header>
                    <div class="modal-body">

                    <div class="form-grid">
                        <label
                            >Date<input
                                v-model="journalForm.entry_date"
                                type="date"
                                required /></label
                        ><label
                            >Location<select
                                v-model="journalForm.location_id"
                                required
                            >
                                <option value="">Select location</option>
                                <option
                                    v-for="l in manageableLocations"
                                    :key="l.id"
                                    :value="String(l.id)"
                                >
                                    {{ l.name }}
                                </option>
                            </select></label
                        >
                    </div>
                    <label
                        >Description<input
                            v-model="journalForm.description"
                            required
                            maxlength="500" /></label
                    ><label
                        >Reference<input
                            v-model="journalForm.reference"
                            maxlength="120"
                    /></label>
                    <div
                        v-for="(line, index) in journalForm.lines"
                        :key="index"
                        class="journal-line"
                    >
                        <select v-model="line.account_id" required>
                            <option value="">Account</option>
                            <option
                                v-for="a in accounts.filter((x) => x.is_active)"
                                :key="a.id"
                                :value="String(a.id)"
                            >
                                {{ a.code }} · {{ a.name }}
                            </option></select
                        ><input
                            v-model="line.debit"
                            type="number"
                            min="0"
                            step="0.01"
                            placeholder="Debit"
                        /><input
                            v-model="line.credit"
                            type="number"
                            min="0"
                            step="0.01"
                            placeholder="Credit"
                        /><button
                            type="button"
                            class="text-button danger"
                            @click="journalForm.lines.splice(index, 1)"
                            :disabled="journalForm.lines.length <= 2"
                        >
                            Remove
                        </button>
                    </div>
                    <button
                        type="button"
                        class="text-button"
                        @click="addJournalLine"
                    >
                        ＋ Add line
                    </button>
                                        </div>
                    <footer class="modal-actions finance-dialog-footer">
                        <button
                            type="button"
                            class="btn btn-secondary"
                            @click="journalModal = false" :disabled="saving"
                        >
                            Cancel</button
                        ><button class="btn btn-primary" :disabled="saving">
                            {{ saving ? 'Posting…' : 'Create & post journal' }}
                        </button>
                    </footer>
                </form>
            </div>
            </Teleport>
        </div>
    </ErpLayout>
</template>

<style scoped>
.finance-page {
    display: flex;
    flex-direction: column;
    gap: 20px;
    color: var(--text-primary, #172033);
    min-width: 0;
}
.page-heading,
.panel-heading,
.modal-title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}
.page-heading h1 {
    font-size: 26px;
    font-weight: 750;
    margin: 2px 0;
}
.eyebrow {
    font-size: 11px;
    letter-spacing: 0.12em;
    font-weight: 700;
    color: #64748b;
    margin: 0;
}
.subtitle,
.panel-heading p,
.modal-title p {
    font-size: 13px;
    color: #64748b;
    margin: 4px 0 0;
}
.heading-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.btn {
    border: 1px solid #d7deea;
    border-radius: 9px;
    padding: 9px 13px;
    font-size: 13px;
    font-weight: 650;
    cursor: pointer;
}
.btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}
.btn-primary {
    background: #174ea6;
    border-color: #174ea6;
    color: white;
}
.btn-secondary {
    background: white;
    color: #243247;
}
.toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.toolbar select,
.finance-page input,
.finance-page select {
    border: 1px solid #d7deea;
    border-radius: 8px;
    padding: 9px 10px;
    background: white;
    color: #182338;
    min-width: 0;
}
.tabs {
    display: flex;
    gap: 4px;
    flex-wrap: wrap;
    border-bottom: 1px solid #e5eaf1;
}
.tabs button {
    padding: 10px 13px;
    border: 0;
    background: transparent;
    color: #64748b;
    border-bottom: 2px solid transparent;
    cursor: pointer;
    font-size: 13px;
}
.tabs button.active {
    color: #174ea6;
    border-color: #174ea6;
    font-weight: 700;
}
.kpi-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}
.kpi,
.panel {
    background: white;
    border: 1px solid #e4e9f0;
    border-radius: 13px;
    padding: 17px;
    box-shadow: 0 2px 8px #14233b08;
}
.kpi span,
.kpi small {
    display: block;
    color: #64748b;
    font-size: 12px;
}
.kpi strong {
    display: block;
    font-size: 24px;
    margin: 9px 0 4px;
    font-weight: 750;
}
.panel {
    margin-top: 16px;
}
.panel-heading {
    margin-bottom: 14px;
}
.panel-heading h2,
.modal h2 {
    font-size: 16px;
    font-weight: 750;
    margin: 0;
}
.text-button {
    border: 0;
    background: transparent;
    color: #1755aa;
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
}
.balance-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
}
.balance-item {
    padding: 13px;
    border: 1px solid #edf0f5;
    border-radius: 9px;
}
.balance-item span {
    display: block;
    color: #64748b;
    font-size: 12px;
}
.balance-item strong {
    display: block;
    margin-top: 7px;
    font-size: 18px;
}
.table-wrap {
    overflow: auto;
}
table {
    width: 100%;
    border-collapse: collapse;
    white-space: nowrap;
    font-size: 13px;
}
th {
    text-align: left;
    color: #64748b;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    background: #f8fafc;
}
td,
th {
    padding: 11px 10px;
    border-bottom: 1px solid #edf0f5;
}
.amount {
    text-align: right;
    font-weight: 700;
}
.system-tag {
    font-size: 10px;
    color: #64748b;
    background: #eef2f7;
    padding: 3px 6px;
    border-radius: 5px;
    margin-left: 5px;
}
.status {
    font-size: 11px;
    padding: 4px 7px;
    border-radius: 6px;
    background: #eef2f7;
}
.status.posted {
    background: #e8f7ee;
    color: #16723c;
}
.empty {
    text-align: center;
    color: #64748b;
    padding: 28px;
    font-size: 13px;
}
.notice {
    padding: 11px 14px;
    border-radius: 9px;
    font-size: 13px;
}
.notice-error {
    background: #fff0f0;
    color: #a32828;
}
.notice-success {
    background: #eaf8ef;
    color: #176d3a;
}
.notice button {
    float: right;
    border: 0;
    background: none;
    font-size: 18px;
}
.modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1200;
    display: grid;
    place-items: center;
    padding: clamp(12px, 3vw, 28px);
    background: rgba(15, 23, 42, .58);
    backdrop-filter: blur(7px);
    -webkit-backdrop-filter: blur(7px);
    animation: finance-overlay-in .18s ease-out;
}
.modal {
    display: flex;
    flex-direction: column;
    width: min(620px, 100%);
    max-height: min(88vh, 900px);
    max-height: min(88dvh, 900px);
    min-height: 0;
    overflow: auto;
    overscroll-behavior: contain;
    padding: 0;
    gap: 0;
    border: 1px solid #e5eaf1;
    border-radius: 20px;
    background: #fff;
    color: #172033;
    box-shadow: 0 28px 90px rgba(15, 23, 42, .24);
    animation: finance-modal-in .2s cubic-bezier(.2,.75,.25,1);
}
.modal.wide { width: min(920px, 100%); }
.modal-title {
    position: sticky;
    top: 0;
    z-index: 4;
    flex: 0 0 auto;
    min-height: 92px;
    margin: 0 0 4px;
    padding: 22px 26px 18px;
    border-bottom: 1px solid #edf0f4;
    background: rgba(255,255,255,.97);
    backdrop-filter: blur(12px);
}
.modal-title h2 {
    color: #172033;
    font-size: 19px;
    line-height: 1.3;
    letter-spacing: -.025em;
    font-weight: 750;
}
.modal-title p { max-width: 680px; line-height: 1.55; }
.modal > :not(.modal-title):not(.modal-actions) {
    margin-left: 26px;
    margin-right: 26px;
}
.modal > label,
.modal > .form-grid { margin-top: 16px; }
.modal label {
    display: flex;
    flex-direction: column;
    gap: 7px;
    color: #475569;
    font-size: 12px;
    font-weight: 650;
    line-height: 1.45;
}
.modal label.check {
    flex-direction: row;
    align-items: center;
    gap: 9px;
}
.modal input,
.modal select,
.modal textarea {
    width: 100%;
    min-height: 43px;
    border: 1px solid #dce3eb;
    border-radius: 10px;
    padding: 10px 12px;
    background: #fff;
    color: #172033;
    font-size: 13px;
    outline: none;
    transition: border-color .15s ease, box-shadow .15s ease;
}
.modal textarea { min-height: 100px; resize: vertical; }
.modal input:focus,
.modal select:focus,
.modal textarea:focus {
    border-color: #0d9b6c;
    box-shadow: 0 0 0 3px rgba(13,155,108,.12);
}
.modal input[type="checkbox"] {
    width: 17px;
    min-height: 17px;
    height: 17px;
    flex: 0 0 17px;
    accent-color: #079b6b;
}
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}
.modal-actions {
    position: sticky;
    bottom: 0;
    z-index: 4;
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 9px;
    flex: 0 0 auto;
    margin: 22px 0 0;
    padding: 16px 26px 20px;
    border-top: 1px solid #edf0f4;
    background: rgba(255,255,255,.98);
    backdrop-filter: blur(12px);
}
.modal-actions .btn {
    min-height: 42px;
    padding: 10px 16px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 700;
}
.modal-actions .btn-primary {
    background: #079b6b;
    border-color: #079b6b;
}
.modal-actions .btn-primary:hover:not(:disabled) { background: #07845e; }
.modal-actions .btn-secondary { border-color: #dfe5ec; background: #fff; }
.close {
    display: grid;
    place-items: center;
    flex: 0 0 40px;
    width: 40px;
    height: 40px;
    border: 1px solid #e3e8ef;
    border-radius: 11px;
    background: #fff;
    color: #64748b;
    font-size: 22px;
    line-height: 1;
    cursor: pointer;
    transition: background .15s ease, border-color .15s ease, color .15s ease;
}
.close:hover { background: #f8fafc; border-color: #cbd5e1; color: #172033; }
.journal-line {
    display: grid;
    grid-template-columns: minmax(180px, 2fr) 1fr 1fr auto;
    gap: 9px;
}
.danger { color: #b42318; }
.finance-page .notice {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
    padding: 12px 15px;
    border: 1px solid transparent;
    border-radius: 12px;
    font-size: 13px;
    line-height: 1.5;
    box-shadow: 0 3px 12px rgba(15,23,42,.04);
}
.finance-page .notice-error { border-color: #fecaca; background: #fff7f7; color: #a32828; }
.finance-page .notice-success { border-color: #bdebd0; background: #f1fbf5; color: #176d3a; }
.finance-page .notice button {
    float: none;
    flex: 0 0 26px;
    width: 26px;
    height: 26px;
    margin: -3px -5px 0 0;
    border-radius: 7px;
    color: inherit;
    cursor: pointer;
}
@keyframes finance-overlay-in { from { opacity: 0; } to { opacity: 1; } }
@keyframes finance-modal-in { from { opacity: 0; transform: translateY(8px) scale(.99); } to { opacity: 1; transform: translateY(0) scale(1); } }
@media (max-width: 760px) {
    .modal-backdrop { padding: 10px; align-items: end; }
    .modal,
    .modal.wide {
        width: 100%;
        max-height: 94vh;
        max-height: 94dvh;
        border-radius: 18px 18px 12px 12px;
    }
    .modal-title { min-height: 78px; padding: 18px 18px 15px; }
    .modal-title h2 { font-size: 17px; }
    .modal > :not(.modal-title):not(.modal-actions) { margin-left: 18px; margin-right: 18px; }
    .form-grid { grid-template-columns: 1fr; gap: 13px; }
    .modal-actions { padding: 13px 18px max(16px, env(safe-area-inset-bottom)); }
    .modal-actions .btn { flex: 1 1 0; }
    .journal-line { grid-template-columns: 1fr 1fr; }
    .journal-line select { grid-column: 1 / -1; }
}
@media (prefers-reduced-motion: reduce) {
    .modal-backdrop, .modal { animation: none; }
    .modal input, .modal select, .modal textarea, .close { transition: none; }
}
/* Finance overview — aligned with the Orders master-page hierarchy. */
.finance-page { gap: 18px; }
.finance-page .finance-hero {
    display:flex; align-items:flex-end; justify-content:space-between; gap:20px;
    flex-wrap:wrap; padding: 2px 0 4px; border:0; background:transparent;
}
.finance-page .erp-page-heading { display:flex; flex-direction:column; gap:10px; min-width:260px; }
.finance-page .finance-breadcrumb { display:flex; align-items:center; gap:8px; color:#7b8798; font-size:12px; font-weight:600; }
.finance-page .finance-breadcrumb a { color:#64748b; text-decoration:none; }
.finance-page .finance-breadcrumb a:hover { color:#0f9f6e; }
.finance-page .finance-breadcrumb strong { color:#475569; font-weight:650; }
.finance-page .finance-title-line { display:flex; align-items:center; gap:13px; }
.finance-page .finance-title-icon { display:grid; place-items:center; width:48px; height:48px; flex:0 0 48px; border:1px solid #ccebdd; border-radius:14px; background:#eaf8f1; color:#079669; }
.finance-page .finance-title-line h1 { margin:1px 0 3px; color:#172033; font-size:25px; line-height:1.2; font-weight:750; letter-spacing:-.035em; }
.finance-page .finance-title-line .subtitle { margin:0; color:#748094; font-size:13px; }
.finance-page .finance-header-actions { display:flex; justify-content:flex-end; align-items:center; gap:8px; flex-wrap:wrap; max-width:100%; }
.finance-page .finance-header-actions .btn { min-height:40px; padding:9px 13px; border-radius:9px; font-size:12px; font-weight:700; }
.finance-page .finance-header-actions .btn-primary { background:#079b6b; border-color:#079b6b; color:#fff; }
.finance-page .finance-header-actions .btn-primary:hover { background:#07865f; }
.finance-page .finance-header-actions .btn-secondary { background:#fff; border-color:#e1e7ef; color:#273449; }
.finance-page .finance-toolbar { display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; padding:12px 14px; border:1px solid #e6eaf0; border-radius:13px; background:#fff; box-shadow:0 2px 8px #14233b08; }
.finance-page .finance-toolbar .tabs { flex:1 1 560px; min-width:0; border:0; }
.finance-page .finance-toolbar .tabs button { padding:11px 13px; border-bottom:2px solid transparent; border-radius:7px 7px 0 0; }
.finance-page .finance-toolbar .tabs button.active { color:#0d5ca8; border-bottom-color:#0d5ca8; background:#f7faff; }
.finance-page .finance-toolbar select { min-width:210px; min-height:39px; border-radius:9px; font-size:12px; }
.finance-page .kpi-grid { gap:14px; }
.finance-page .kpi, .finance-page .panel { border-color:#e5eaf1; border-radius:14px; box-shadow:0 2px 8px #14233b08; }
.finance-page .kpi { padding:18px; }
.finance-page .kpi strong { color:#172033; font-size:25px; letter-spacing:-.03em; }
.finance-page .panel { margin-top:0; padding:20px; }
.finance-page .panel-heading { padding-bottom:13px; border-bottom:1px solid #edf0f4; }
.finance-page table th { padding:11px 12px; background:#f7f9fc; }
.finance-page table td { padding:12px; }
.finance-page table tbody tr:hover { background:#f8fafc; }
@media (max-width: 760px) {
    .finance-page .finance-hero { align-items:flex-start; flex-direction:column; }
    .finance-page .finance-header-actions { justify-content:flex-start; width:100%; }
    .finance-page .finance-toolbar .tabs { flex-basis:100%; overflow-x:auto; flex-wrap:nowrap; }
    .finance-page .finance-toolbar select { width:100%; }
}
@media (max-width: 760px) {
    .page-heading {
        align-items: flex-start;
        flex-direction: column;
    }
    .kpi-grid,
    .balance-grid {
        grid-template-columns: 1fr;
    }
    .form-grid {
        grid-template-columns: 1fr;
    }
    .journal-line {
        grid-template-columns: 1fr 1fr;
    }
    .journal-line select {
        grid-column: 1/-1;
    }
    .heading-actions {
        width: 100%;
    }
}

/* Accounts & Finance — compact workspace and unified modal shell */
.finance-page { gap: 14px; }
.finance-page .finance-hero { align-items: center; gap: 14px; }
.finance-page .finance-title-line h1 { font-size: clamp(21px, 2vw, 25px); }
.finance-page .finance-title-icon { width: 44px; height: 44px; flex-basis: 44px; }
.finance-page .finance-header-actions { gap: 7px; }
.finance-page .finance-header-actions .btn { min-height: 37px; padding: 8px 11px; }
.finance-page .finance-toolbar { padding: 8px 10px; gap: 10px; border-radius: 12px; }
.finance-page .finance-toolbar .tabs button { padding: 9px 11px; font-size: 12px; }
.finance-page .kpi-grid { gap: 11px; }
.finance-page .kpi { padding: 15px 16px; }
.finance-page .kpi strong { margin: 6px 0 3px; font-size: clamp(20px, 2vw, 24px); }
.finance-page .panel { padding: 16px; }
.finance-page .panel-heading { margin-bottom: 11px; padding-bottom: 10px; }
.finance-page table { font-size: 12px; }
.finance-page table th { padding: 9px 10px; }
.finance-page table td { padding: 10px; }
.finance-page .empty { padding: 22px 14px; }
.finance-page .modal-backdrop {
    padding: 18px;
    overflow-y: auto;
    overscroll-behavior: contain;
}
.finance-page .modal {
    width: min(680px, 100%);
    max-height: min(86dvh, 820px);
    overflow: hidden;
    display: flex;
    flex-direction: column;
    border-radius: 18px;
}
.finance-page .modal.wide { width: min(960px, 100%); }
.finance-page .modal-title {
    position: relative;
    top: auto;
    min-height: 0;
    margin: 0;
    padding: 19px 22px 16px;
    flex: 0 0 auto;
}
.finance-page .modal-title h2 { font-size: 18px; }
.finance-page .modal > .modal-body { margin-left: 0; margin-right: 0; }
.finance-page .modal-body {
    min-height: 0;
    flex: 1 1 auto;
    overflow-y: auto;
    overscroll-behavior: contain;
    display: flex;
    flex-direction: column;
    gap: 13px;
    padding: 16px 22px 20px;
    scrollbar-gutter: stable;
}
.finance-page .modal-body > * { margin: 0 !important; }
.finance-page .modal-body > label { width: 100%; }
.finance-page .modal-body .form-grid { width: 100%; gap: 12px; }
.finance-page .modal-body label { gap: 6px; font-size: 11px; }
.finance-page .modal-body input,
.finance-page .modal-body select,
.finance-page .modal-body textarea { min-height: 40px; padding: 9px 11px; border-radius: 9px; font-size: 12px; }
.finance-page .modal-body textarea { min-height: 84px; }
.finance-page .modal-actions {
    position: relative;
    bottom: auto;
    flex: 0 0 auto;
    margin: 0;
    padding: 13px 22px max(14px, env(safe-area-inset-bottom));
}
.finance-page .modal-actions .btn { min-height: 39px; padding: 9px 14px; }
.finance-page .journal-line {
    grid-template-columns: minmax(200px, 2fr) minmax(110px, 1fr) minmax(110px, 1fr) auto;
    gap: 8px;
    padding: 8px;
    border: 1px solid #e8edf2;
    border-radius: 11px;
    background: #fbfcfe;
}
.finance-page .journal-line input,
.finance-page .journal-line select { min-height: 38px; }
.finance-page .modal-body > .text-button {
    align-self: flex-start;
    min-height: 34px;
    padding: 7px 10px;
    border: 1px dashed #cbd5e1;
    border-radius: 8px;
    background: #fbfdff;
}
.finance-page .notice { padding: 10px 13px; }
.finance-page button:focus-visible,
.finance-page a:focus-visible,
.finance-page input:focus-visible,
.finance-page select:focus-visible,
.finance-page textarea:focus-visible {
    outline: 3px solid rgba(13,155,108,.22);
    outline-offset: 2px;
}
@media (max-width: 760px) {
    .finance-page .finance-hero { align-items: flex-start; }
    .finance-page .finance-header-actions { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); width: 100%; }
    .finance-page .finance-header-actions .btn { width: 100%; min-height: 38px; }
    .finance-page .modal-backdrop { padding: 8px; align-items: end; }
    .finance-page .modal,
    .finance-page .modal.wide { width: 100%; max-height: 94dvh; border-radius: 17px 17px 12px 12px; }
    .finance-page .modal-title { padding: 16px 17px 13px; }
    .finance-page .modal-body { padding: 13px 17px 16px; gap: 11px; }
    .finance-page .modal-actions { padding: 11px 17px max(14px, env(safe-area-inset-bottom)); }
    .finance-page .modal-actions .btn { flex: 1; }
    .finance-page .form-grid { grid-template-columns: 1fr; }
    .finance-page .journal-line { grid-template-columns: minmax(0,1fr) minmax(0,1fr); }
    .finance-page .journal-line select { grid-column: 1 / -1; }
    .finance-page .kpi-grid,
    .finance-page .balance-grid { grid-template-columns: 1fr; }
}
@media (prefers-reduced-motion: reduce) {
    .finance-page .modal, .finance-page .modal-backdrop { animation: none; }
}


/* Finance workspace refresh: compact hierarchy and route-aware section navigation. */
.finance-page {
    gap: 16px;
}
.finance-page .finance-hero {
    align-items: center;
    padding: 3px 0 5px;
}
.finance-page .finance-title-line {
    gap: 14px;
}
.finance-page .finance-title-icon {
    width: 50px;
    height: 50px;
    flex-basis: 50px;
    border-radius: 15px;
    box-shadow: 0 5px 16px rgba(7, 153, 105, .08);
}
.finance-page .finance-title-line h1 {
    font-size: clamp(23px, 2vw, 28px);
    letter-spacing: -.045em;
}
.finance-page .finance-title-line .subtitle {
    max-width: 620px;
    line-height: 1.55;
}
.finance-page .finance-header-actions {
    display: flex;
    align-items: flex-end;
    flex-direction: column;
    gap: 5px;
}
.finance-page .finance-workspace-chip {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    min-height: 32px;
    padding: 0 11px;
    border: 1px solid #ccebdd;
    border-radius: 999px;
    background: #effaf4;
    color: #087b58;
    font-size: 11px;
    font-weight: 750;
    letter-spacing: .01em;
}
.finance-page .finance-workspace-hint {
    color: #8792a2;
    font-size: 10px;
    font-weight: 550;
}
.finance-page .finance-toolbar {
    position: sticky;
    top: 76px;
    z-index: 12;
    padding: 8px 10px;
    gap: 10px;
    border-radius: 14px;
    box-shadow: 0 5px 18px rgba(20, 35, 59, .045);
}
.finance-page .finance-toolbar .tabs {
    gap: 3px;
}
.finance-page .finance-toolbar .tabs a {
    display: inline-flex;
    align-items: center;
    min-height: 38px;
    padding: 0 13px;
    border-bottom: 2px solid transparent;
    border-radius: 8px 8px 0 0;
    color: #718096;
    font-size: 12px;
    font-weight: 650;
    text-decoration: none;
    white-space: nowrap;
    transition: color .16s ease, background .16s ease, border-color .16s ease;
}
.finance-page .finance-toolbar .tabs a:hover {
    color: #087b58;
    background: #f5fbf8;
}
.finance-page .finance-toolbar .tabs a.active {
    color: #087b58;
    border-bottom-color: #079b6b;
    background: #f1faf5;
}
.finance-page .finance-toolbar select {
    min-width: 205px;
    background-color: #fff;
}
.finance-page .kpi-grid {
    gap: 12px;
}
.finance-page .kpi {
    min-height: 126px;
    padding: 17px 18px;
    transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
}
.finance-page .kpi:hover {
    border-color: #d3e9de;
    box-shadow: 0 8px 22px rgba(15, 45, 35, .055);
    transform: translateY(-1px);
}
.finance-page .panel {
    padding: 18px;
}
.finance-page .panel-heading {
    margin-bottom: 12px;
}
.finance-page .table-wrap {
    border: 1px solid #edf0f4;
    border-radius: 10px;
}
.finance-page table th:first-child,
.finance-page table td:first-child {
    padding-left: 14px;
}
.finance-page table tbody tr:last-child td {
    border-bottom: 0;
}
@media (max-width: 760px) {
    .finance-page .finance-header-actions {
        align-items: flex-start;
        width: 100%;
    }
    .finance-page .finance-toolbar {
        position: static;
    }
    .finance-page .finance-toolbar .tabs {
        overflow-x: auto;
        scrollbar-width: thin;
    }
    .finance-page .finance-toolbar .tabs a {
        flex: 0 0 auto;
    }
}

/* Finance dialogs are portalled to body, exactly like the Orders dialogs.
   Keep selectors unscoped by page ancestry so the full-viewport shell can render. */
.modal-backdrop {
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
    animation: finance-overlay-in .18s ease-out;
}
.modal.finance-dialog {
    width: min(980px, 100%);
    max-width: 100%;
    max-height: min(90dvh, 940px);
    min-height: 0;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid #e2e8f0;
    border-radius: 22px;
    background: #fff;
    color: #172033;
    box-shadow: 0 30px 100px rgba(2, 8, 23, .30);
    animation: finance-modal-in .2s cubic-bezier(.2,.75,.25,1);
}
.modal.finance-dialog.wide { width: min(1220px, 100%); }
.finance-dialog-head {
    display: flex;
    align-items: center;
    gap: 16px;
    flex: 0 0 auto;
    padding: 22px 28px 20px;
    border-bottom: 1px solid #e8edf4;
    background: linear-gradient(125deg, #f4faf7 0%, #fff 65%);
}
.finance-dialog-head > div { flex: 1; min-width: 0; }
.finance-dialog-icon {
    display: grid;
    place-items: center;
    flex: 0 0 54px;
    width: 54px;
    height: 54px;
    border: 1px solid #d7f0e4;
    border-radius: 17px;
    background: #edfaf3;
    color: #079b6b;
}
.finance-dialog-eyebrow {
    margin: 0 0 4px !important;
    color: #079669 !important;
    font-size: 9px !important;
    font-weight: 850 !important;
    letter-spacing: .14em;
}
.finance-dialog-head h2 {
    margin: 0;
    color: #172033;
    font-size: 24px;
    line-height: 1.2;
    font-weight: 780;
    letter-spacing: -.04em;
}
.finance-dialog-head p:not(.finance-dialog-eyebrow) {
    margin: 5px 0 0;
    max-width: 680px;
    color: #7b8798;
    font-size: 12px;
    line-height: 1.55;
}
.finance-dialog-head .close {
    flex: 0 0 42px;
    width: 42px;
    height: 42px;
    border-radius: 12px;
}
.modal.finance-dialog .modal-body {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    gap: 15px;
    min-height: 0;
    overflow: auto;
    padding: 22px 28px 24px;
    overscroll-behavior: contain;
    scrollbar-gutter: stable;
}
.modal.finance-dialog .modal-body > * { margin: 0 !important; }
.modal.finance-dialog .modal-body label {
    display: flex;
    flex-direction: column;
    gap: 7px;
    color: #475467;
    font-size: 12px;
    font-weight: 650;
}
.modal.finance-dialog .modal-body input,
.modal.finance-dialog .modal-body select,
.modal.finance-dialog .modal-body textarea {
    min-height: 46px;
    border: 1px solid #dce3eb;
    border-radius: 11px;
    padding: 11px 13px;
    background: #fff;
    color: #172033;
    font-size: 13px;
}
.modal.finance-dialog .modal-body textarea { min-height: 104px; }
.modal.finance-dialog .modal-body input:focus,
.modal.finance-dialog .modal-body select:focus,
.modal.finance-dialog .modal-body textarea:focus {
    border-color: #079b6b;
    box-shadow: 0 0 0 3px rgba(7, 155, 107, .12);
}
.finance-dialog-footer {
    position: relative;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    flex: 0 0 auto;
    margin: 0;
    padding: 16px 28px max(18px, env(safe-area-inset-bottom));
    border-top: 1px solid #e8edf4;
    background: rgba(255,255,255,.98);
}
.finance-dialog-footer .btn {
    min-width: 112px;
    min-height: 44px;
    padding: 11px 17px;
    border-radius: 11px;
    font-size: 13px;
    font-weight: 750;
}
.finance-dialog-footer .btn-primary {
    background: #079b6b;
    border-color: #079b6b;
    box-shadow: 0 5px 14px rgba(7,155,107,.14);
}
@media (max-width: 760px) {
    .modal-backdrop {
        align-items: flex-end;
        padding: 8px;
    }
    .modal.finance-dialog,
    .modal.finance-dialog.wide {
        width: 100%;
        max-height: 94dvh;
        border-radius: 19px 19px 12px 12px;
    }
    .finance-dialog-head { gap: 11px; padding: 17px 18px 15px; }
    .finance-dialog-icon { flex-basis: 43px; width: 43px; height: 43px; border-radius: 13px; }
    .finance-dialog-head h2 { font-size: 18px; }
    .finance-dialog-head p:not(.finance-dialog-eyebrow) { font-size: 11px; }
    .modal.finance-dialog .modal-body { padding: 16px 18px 18px; gap: 12px; }
    .finance-dialog-footer { padding: 13px 18px max(15px, env(safe-area-inset-bottom)); }
    .finance-dialog-footer .btn { flex: 1 1 0; min-width: 0; }
}
@media (prefers-reduced-motion: reduce) {
    .modal-backdrop, .modal.finance-dialog { animation: none; }
}



/* Controlled Accounting — governance workspace */
.finance-page .controlled-workspace {
    display: flex;
    flex-direction: column;
    gap: 14px;
    min-width: 0;
}
.finance-page .controlled-hero {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    padding: 19px 21px;
    border: 1px solid #dceee5;
    border-radius: 16px;
    background: linear-gradient(112deg, #f1faf5 0%, #ffffff 62%);
}
.finance-page .controlled-hero-copy,
.finance-page .controlled-section-title {
    display: flex;
    align-items: center;
    gap: 13px;
    min-width: 0;
}
.finance-page .controlled-hero-icon {
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    flex: 0 0 48px;
    border: 1px solid #ccebdd;
    border-radius: 15px;
    background: #e7f8ef;
    color: #079669;
}
.finance-page .controlled-eyebrow {
    margin: 0 0 3px;
    color: #079669;
    font-size: 9px;
    font-weight: 850;
    letter-spacing: .14em;
}
.finance-page .controlled-hero h2 {
    margin: 0;
    color: #172033;
    font-size: 19px;
    font-weight: 780;
    letter-spacing: -.035em;
}
.finance-page .controlled-hero-copy > div > p:last-child {
    max-width: 650px;
    margin: 4px 0 0;
    color: #748094;
    font-size: 12px;
    line-height: 1.5;
}
.finance-page .controlled-hero-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
    flex-wrap: wrap;
    flex: 0 0 auto;
}
.finance-page .controlled-hero-actions .btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 39px;
    padding: 9px 12px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 720;
}
.finance-page .controlled-hero-actions .btn-primary {
    background: #079b6b;
    border-color: #079b6b;
}
.finance-page .controlled-metrics {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
}
.finance-page .controlled-metric {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
    padding: 13px 14px;
    border: 1px solid #e6ebf1;
    border-radius: 13px;
    background: #fff;
    box-shadow: 0 2px 8px rgba(20,35,59,.025);
}
.finance-page .controlled-metric-icon {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    border-radius: 11px;
}
.finance-page .metric-total { color: #4767a8; background: #eef3ff; }
.finance-page .metric-pending { color: #b7791f; background: #fff7e8; }
.finance-page .metric-approved { color: #087e62; background: #e9f8f1; }
.finance-page .metric-posted { color: #3874a7; background: #edf6ff; }
.finance-page .controlled-metric small {
    display: block;
    overflow: hidden;
    color: #7b8798;
    font-size: 10px;
    font-weight: 650;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.finance-page .controlled-metric strong {
    display: block;
    margin-top: 3px;
    color: #172033;
    font-size: 21px;
    line-height: 1.1;
    font-weight: 780;
    letter-spacing: -.035em;
}
.finance-page .controlled-section {
    min-width: 0;
    padding: 16px;
    border: 1px solid #e5eaf1;
    border-radius: 15px;
    background: #fff;
    box-shadow: 0 2px 8px rgba(20,35,59,.025);
}
.finance-page .controlled-section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 13px;
}
.finance-page .controlled-section-icon {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    border: 1px solid #dceee5;
    border-radius: 12px;
    background: #f0faf5;
    color: #079669;
}
.finance-page .controlled-section-icon.adjustment {
    border-color: #e2e9f6;
    background: #f2f6fd;
    color: #5474a8;
}
.finance-page .controlled-section-title h3 {
    margin: 0;
    color: #1d2939;
    font-size: 14px;
    font-weight: 760;
    letter-spacing: -.02em;
}
.finance-page .controlled-section-title p {
    margin: 3px 0 0;
    color: #8490a0;
    font-size: 11px;
}
.finance-page .controlled-count {
    flex: 0 0 auto;
    padding: 5px 9px;
    border: 1px solid #e7ebf1;
    border-radius: 20px;
    background: #f8fafc;
    color: #64748b;
    font-size: 10px;
    font-weight: 700;
}
.finance-page .controlled-table-wrap {
    overflow: auto;
    border: 1px solid #e9edf3;
    border-radius: 11px;
    scrollbar-width: thin;
}
.finance-page .controlled-table-wrap table { min-width: 760px; white-space: nowrap; }
.finance-page .controlled-table-wrap th {
    padding: 10px 12px;
    border-bottom: 1px solid #e9edf3;
    background: #f7f9fc;
    color: #748094;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .07em;
}
.finance-page .controlled-table-wrap td {
    padding: 11px 12px;
    border-bottom: 1px solid #f0f2f6;
    color: #536174;
    font-size: 11px;
}
.finance-page .controlled-table-wrap tbody tr:last-child td { border-bottom: 0; }
.finance-page .controlled-table-wrap tbody tr:hover:not(:has(.controlled-empty)) { background: #fbfdfc; }
.finance-page .controlled-reference { color: #26364b; font-size: 11px; font-weight: 750; }
.finance-page .controlled-location { display: inline-flex; align-items: center; gap: 5px; color: #536174; }
.finance-page .controlled-description { max-width: 250px; overflow: hidden; text-overflow: ellipsis; }
.finance-page .controlled-status {
    display: inline-flex;
    align-items: center;
    min-height: 22px;
    padding: 3px 8px;
    border: 1px solid transparent;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 800;
    text-transform: capitalize;
}
.finance-page .controlled-status.submitted { color: #98600a; border-color: #f4dfb7; background: #fff7e8; }
.finance-page .controlled-status.approved { color: #087e62; border-color: #ccebdd; background: #eaf8f1; }
.finance-page .controlled-status.posted { color: #245c92; border-color: #d4e5f6; background: #eff6fd; }
.finance-page .controlled-status.rejected { color: #b42318; border-color: #f5d0ce; background: #fff1f0; }
.finance-page .controlled-row-actions { display: flex; align-items: center; gap: 5px; }
.finance-page .controlled-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    min-height: 27px;
    padding: 4px 8px;
    border: 1px solid transparent;
    border-radius: 7px;
    background: #f2faf6;
    color: #087e62;
    font-size: 10px;
    font-weight: 750;
    cursor: pointer;
}
.finance-page .controlled-action.reject { border-color: #f4dfdf; background: #fff7f6; color: #b42318; }
.finance-page .controlled-action.post { border-color: #dce8f7; background: #f2f7fd; color: #285e97; }
.finance-page .controlled-action:disabled { opacity: .5; cursor: not-allowed; }
.finance-page .controlled-no-action { color: #a0a8b5; }
.finance-page .controlled-empty {
    display: flex;
    align-items: center;
    flex-direction: column;
    gap: 5px;
    padding: 25px 12px 27px;
    text-align: center;
}
.finance-page .controlled-empty > span {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    margin-bottom: 3px;
    border-radius: 12px;
    background: #f2f6f8;
    color: #8290a1;
}
.finance-page .controlled-empty strong { color: #344054; font-size: 12px; }
.finance-page .controlled-empty small { color: #8994a3; font-size: 10px; }
.finance-page .controlled-empty-link {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-top: 7px;
    border: 0;
    background: transparent;
    color: #07865f;
    font-size: 11px;
    font-weight: 750;
    cursor: pointer;
}
@media (max-width: 980px) {
    .finance-page .controlled-hero { align-items: flex-start; flex-direction: column; }
    .finance-page .controlled-hero-actions { justify-content: flex-start; width: 100%; }
    .finance-page .controlled-metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 600px) {
    .finance-page .controlled-hero { padding: 15px; }
    .finance-page .controlled-hero-copy { align-items: flex-start; }
    .finance-page .controlled-hero-icon { width: 40px; height: 40px; flex-basis: 40px; }
    .finance-page .controlled-hero-actions { display: grid; grid-template-columns: 1fr; }
    .finance-page .controlled-hero-actions .btn { width: 100%; }
    .finance-page .controlled-metrics { gap: 8px; }
    .finance-page .controlled-metric { gap: 8px; padding: 10px; }
    .finance-page .controlled-metric-icon { width: 31px; height: 31px; flex-basis: 31px; }
    .finance-page .controlled-metric small { white-space: normal; line-height: 1.25; }
    .finance-page .controlled-metric strong { font-size: 18px; }
    .finance-page .controlled-section { padding: 12px; }
    .finance-page .controlled-section-heading { align-items: flex-start; }
    .finance-page .controlled-section-title { align-items: flex-start; gap: 9px; }
    .finance-page .controlled-section-title p { max-width: 230px; line-height: 1.4; }
}

</style>
