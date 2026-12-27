<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

const props = withDefaults(
    defineProps<{ userName?: string; userEmail?: string }>(),
    { userName: '', userEmail: '' },
);
type Account = {
    id: number;
    account_code: string;
    company_name: string;
    legal_name: string | null;
    business_type: string;
    tier: string;
    status: string;
    customer_id: number | null;
    lead_id: number | null;
    contact_name: string | null;
    email: string | null;
    phone: string | null;
    tax_id: string | null;
    registration_number: string | null;
    payment_terms: string;
    credit_limit: string | number;
    default_discount_percent: number;
    billing_address: string | null;
    billing_area: string | null;
    billing_district: string | null;
    billing_division: string | null;
    billing_postal_code: string | null;
    shipping_address: string | null;
    shipping_area: string | null;
    shipping_district: string | null;
    shipping_division: string | null;
    shipping_postal_code: string | null;
    notes: string | null;
    quotes_count?: number;
    quoted_value?: string | number;
    customer?: { id: number; customer_code: string; name: string } | null;
    lead?: {
        id: number;
        lead_code: string;
        name: string;
        status: string;
    } | null;
    quotes?: Quote[];
    credit_summary?: {
        payment_terms: string;
        credit_limit: string;
        outstanding: string;
        available_credit: string;
        utilization_percent: string;
    };
};
type Rfq = {
    id: number; rfq_number: string; company_name: string; contact_name: string;
    email: string | null; phone: string; status: string; required_by: string | null;
    delivery_location: string | null; requirements: string | null; admin_notes: string | null;
    b2b_account_id: number | null;
    items: Array<{ id: number; description: string; sku: string | null; quantity: string | number; unit: string | null; specifications: string | null }>;
    account?: { id: number; company_name: string } | null;
    quotes?: Array<{ id: number; quote_number: string; status: string; total: string | number }>;
};
type Quote = {
    id: number;
    quote_number: string;
    status: string;
    currency: string;
    valid_until: string | null;
    subtotal: string | number;
    discount_amount: string | number;
    tax_amount: string | number;
    total: string | number;
    items_count?: number;
    account?: { id: number; account_code: string; company_name: string };
};
type Variant = {
    id: number;
    product_id: number;
    name: string | null;
    sku: string | null;
    selling_price: string | number;
    wholesale_price: string | number | null;
    product?: { id: number; name: string };
};
type Api<T> = {
    data?: T;
    message?: string;
    errors?: Record<string, string[]>;
    stats?: Record<string, number>;
    current_page?: number;
    last_page?: number;
    total?: number;
    customers?: any[];
    leads?: any[];
    variants?: Variant[];
};
const tab = ref<'accounts' | 'quotes' | 'rfqs'>('accounts'),
    loading = ref(false),
    saving = ref(false),
    search = ref(''),
    statusFilter = ref('all'),
    tierFilter = ref('all'),
    page = ref(1),
    lastPage = ref(1),
    total = ref(0),
    viewMode = ref<'list' | 'grid'>('list');
const accounts = ref<Account[]>([]),
    quotes = ref<Quote[]>([]),
    rfqs = ref<Rfq[]>([]),
    stats = ref({
        accounts: 0,
        active: 0,
        pending: 0,
        quoted_value: 0,
        open_quotes: 0,
    }),
    quoteStats = ref({ total: 0, draft: 0, sent: 0, accepted: 0 });
const customers = ref<any[]>([]),
    leads = ref<any[]>([]),
    variants = ref<Variant[]>([]),
    notice = ref(''),
    noticeType = ref<'success' | 'error'>('success'),
    errors = ref<Record<string, string>>({});
const formOpen = ref(false),
    editing = ref<Account | null>(null),
    detail = ref<Account | null>(null),
    deleteTarget = ref<Account | null>(null),
    quoteOpen = ref(false),
    quoteDetail = ref<any | null>(null),
    revisionQuoteId = ref<number | null>(null);
const emptyAccount = () => ({
    company_name: '',
    legal_name: '',
    business_type: 'retailer',
    tier: 'standard',
    status: 'pending',
    customer_id: null as number | null,
    lead_id: null as number | null,
    contact_name: '',
    email: '',
    phone: '',
    tax_id: '',
    registration_number: '',
    payment_terms: 'prepaid',
    credit_limit: 0,
    default_discount_percent: 0,
    billing_address: '',
    billing_area: '',
    billing_district: '',
    billing_division: '',
    billing_postal_code: '',
    shipping_address: '',
    shipping_area: '',
    shipping_district: '',
    shipping_division: '',
    shipping_postal_code: '',
    notes: '',
});
const form = reactive(emptyAccount());
type QuoteLine = {
    product_variant_id: number | null;
    description: string;
    sku: string;
    quantity: number;
    unit_price: number;
    discount_percent: number;
};
const quoteForm = reactive({
    b2b_account_id: null as number | null,
    currency: 'BDT',
    valid_until: '',
    discount_amount: 0,
    tax_amount: 0,
    terms: 'Prices are valid until the date shown. Supply is subject to stock availability.',
    notes: '',
    b2b_rfq_id: null as number | null,
    items: [
        {
            product_variant_id: null,
            description: '',
            sku: '',
            quantity: 1,
            unit_price: 0,
            discount_percent: 0,
        },
    ] as QuoteLine[],
});
const quoteSubtotal = computed(() =>
    quoteForm.items.reduce(
        (sum, l) =>
            sum +
            Math.max(0, Number(l.quantity) || 0) *
                Math.max(0, Number(l.unit_price) || 0) *
                (1 -
                    Math.min(
                        100,
                        Math.max(0, Number(l.discount_percent) || 0),
                    ) /
                        100),
        0,
    ),
);
const quoteTotal = computed(() =>
    Math.max(
        0,
        quoteSubtotal.value -
            (Number(quoteForm.discount_amount) || 0) +
            (Number(quoteForm.tax_amount) || 0),
    ),
);
function headers() {
    const csrf =
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? '';
    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
    };
}
let noticeTimer: ReturnType<typeof setTimeout> | undefined;

function dismissNotice() {
    if (noticeTimer) clearTimeout(noticeTimer);
    noticeTimer = undefined;
    notice.value = '';
}

function notify(message: string, type: 'success' | 'error' = 'success') {
    if (noticeTimer) clearTimeout(noticeTimer);
    notice.value = message;
    noticeType.value = type;
    noticeTimer = setTimeout(() => {
        notice.value = '';
        noticeTimer = undefined;
    }, 4800);
}

onBeforeUnmount(() => {
    if (noticeTimer) clearTimeout(noticeTimer);
});
async function requestError(r: Response, fallback: string) {
    const p = (await r.json().catch(() => ({}))) as Api<unknown>;
    errors.value = Object.fromEntries(
        Object.entries(p.errors ?? {}).map(([k, v]) => [
            k,
            v[0] ?? 'Invalid value',
        ]),
    );
    return p.message ?? Object.values(p.errors ?? {}).flat()[0] ?? fallback;
}
async function loadOptions() {
    try {
        const r = await fetch('/api/v1/backend/b2b/options', {
            credentials: 'same-origin',
            headers: headers(),
        });
        if (!r.ok) return;
        const p = await r.json();
        customers.value = p.customers ?? [];
        leads.value = p.leads ?? [];
        variants.value = p.variants ?? [];
    } catch {
        /* keep page usable when optional suggestions are unavailable */
    }
}
async function loadAccounts() {
    loading.value = true;
    try {
        const q = new URLSearchParams({
            search: search.value,
            status: statusFilter.value,
            tier: tierFilter.value,
            page: String(page.value),
            per_page: '15',
        });
        const r = await fetch(`/api/v1/backend/b2b/accounts?${q}`, {
            credentials: 'same-origin',
            headers: headers(),
        });
        if (!r.ok)
            throw new Error(
                await requestError(r, 'Could not load B2B accounts.'),
            );
        const p = (await r.json()) as Api<Account[]>;
        accounts.value =
            (p.data as any)?.length !== undefined
                ? (p.data as Account[])
                : ((p as any).data?.data ?? []); // paginator payload normalization
        if (Array.isArray((p as any).data?.data))
            accounts.value = (p as any).data.data;
        lastPage.value =
            (p as any).last_page ?? (p as any).data?.last_page ?? 1;
        total.value =
            (p as any).total ?? (p as any).data?.total ?? accounts.value.length;
        const s = (p as any).stats ?? (p as any).data?.stats;
        if (s) stats.value = s;
    } catch (e) {
        notify(
            e instanceof Error ? e.message : 'Could not load accounts.',
            'error',
        );
    } finally {
        loading.value = false;
    }
}
async function loadQuotes() {
    loading.value = true;
    try {
        const q = new URLSearchParams({
            search: search.value,
            status: statusFilter.value,
            page: String(page.value),
        });
        const r = await fetch(`/api/v1/backend/b2b/quotes?${q}`, {
            credentials: 'same-origin',
            headers: headers(),
        });
        if (!r.ok)
            throw new Error(
                await requestError(r, 'Could not load quotations.'),
            );
        const p = await r.json();
        quotes.value = p.data ?? [];
        lastPage.value = p.last_page ?? 1;
        total.value = p.total ?? 0;
        quoteStats.value = p.stats ?? {
            total: 0,
            draft: 0,
            sent: 0,
            accepted: 0,
        };
    } catch (e) {
        notify(
            e instanceof Error ? e.message : 'Could not load quotations.',
            'error',
        );
    } finally {
        loading.value = false;
    }
}
async function loadRfqs() {
    loading.value = true;
    try {
        const q = new URLSearchParams({ search: search.value, status: statusFilter.value, page: String(page.value) });
        const r = await fetch(`/api/v1/backend/b2b/rfqs?${q}`, { credentials: 'same-origin', headers: headers() });
        if (!r.ok) throw new Error(await requestError(r, 'Could not load RFQs.'));
        const p = await r.json();
        rfqs.value = p.data?.data ?? p.data ?? [];
        lastPage.value = p.data?.last_page ?? p.last_page ?? 1;
        total.value = p.data?.total ?? p.total ?? rfqs.value.length;
    } catch (e) { notify(e instanceof Error ? e.message : 'Could not load RFQs.', 'error'); }
    finally { loading.value = false; }
}
async function updateRfqStatus(rfq: Rfq, status: string) {
    try {
        const r = await fetch(`/api/v1/backend/b2b/rfqs/${rfq.id}`, {
            method: 'PATCH', credentials: 'same-origin', headers: headers(),
            body: JSON.stringify({ status, b2b_account_id: rfq.b2b_account_id, admin_notes: rfq.admin_notes }),
        });
        if (!r.ok) throw new Error(await requestError(r, 'Could not update RFQ.'));
        notify((await r.json()).message || 'RFQ updated.');
        await loadRfqs();
    } catch (e) { notify(e instanceof Error ? e.message : 'Could not update RFQ.', 'error'); }
}
function startQuoteForRfq(rfq: Rfq) {
    if (!rfq.b2b_account_id) { notify('Link this RFQ to a B2B account before creating its quotation.', 'error'); return; }
    openQuote();
    quoteForm.b2b_account_id = rfq.b2b_account_id;
    quoteForm.b2b_rfq_id = rfq.id;
    quoteForm.items = rfq.items.map((item) => ({
        product_variant_id: null, description: item.description, sku: item.sku || '',
        quantity: Number(item.quantity), unit_price: 0, discount_percent: 0,
    }));
}

function refresh() {
    page.value = 1;
    if (tab.value === 'accounts') {
        loadAccounts();
    } else if (tab.value === 'quotes') {
        loadQuotes();
    } else {
        loadRfqs();
    }
}
watch([search, statusFilter, tierFilter], refresh);
watch(tab, () => {
    search.value = '';
    statusFilter.value = 'all';
    tierFilter.value = 'all';
    page.value = 1;
    if (tab.value === 'accounts') {
        loadAccounts();
    } else if (tab.value === 'quotes') {
        loadQuotes();
    } else {
        loadRfqs();
    }
});
function openCreate() {
    editing.value = null;
    Object.assign(form, emptyAccount());
    errors.value = {};
    formOpen.value = true;
}
function fillFromLead() {
    const lead = leads.value.find((l) => l.id === form.lead_id);
    if (!lead) return;
    if (!form.company_name) form.company_name = lead.name || '';
    if (!form.contact_name) form.contact_name = lead.name || '';
    if (!form.phone) form.phone = lead.phone || '';
    if (!form.email) form.email = lead.email || '';
}
function openEdit(a: Account) {
    editing.value = a;
    Object.assign(
        form,
        emptyAccount(),
        Object.fromEntries(
            Object.keys(emptyAccount()).map((k) => [
                k,
                (a as any)[k] ?? (emptyAccount() as any)[k],
            ]),
        ),
    );
    errors.value = {};
    formOpen.value = true;
}
async function saveAccount() {
    saving.value = true;
    errors.value = {};
    try {
        const r = await fetch(
            editing.value
                ? `/api/v1/backend/b2b/accounts/${editing.value.id}`
                : '/api/v1/backend/b2b/accounts',
            {
                method: editing.value ? 'PUT' : 'POST',
                credentials: 'same-origin',
                headers: headers(),
                body: JSON.stringify(form),
            },
        );
        if (!r.ok)
            throw new Error(await requestError(r, 'Could not save account.'));
        const p = await r.json();
        formOpen.value = false;
        notify(p.message ?? 'Account saved.');
        await Promise.all([loadAccounts(), loadOptions()]);
    } catch (e) {
        notify(
            e instanceof Error ? e.message : 'Could not save account.',
            'error',
        );
    } finally {
        saving.value = false;
    }
}
async function showAccount(a: Account) {
    try {
        const r = await fetch(`/api/v1/backend/b2b/accounts/${a.id}`, {
            credentials: 'same-origin',
            headers: headers(),
        });
        if (!r.ok)
            throw new Error(
                await requestError(r, 'Could not load account details.'),
            );
        detail.value = (await r.json()).data;
    } catch (e) {
        notify(
            e instanceof Error ? e.message : 'Could not load details.',
            'error',
        );
    }
}
async function deleteAccount() {
    if (!deleteTarget.value) return;
    try {
        const r = await fetch(
            `/api/v1/backend/b2b/accounts/${deleteTarget.value.id}`,
            {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: headers(),
            },
        );
        if (!r.ok)
            throw new Error(await requestError(r, 'Could not delete account.'));
        notify((await r.json()).message ?? 'Account deleted.');
        deleteTarget.value = null;
        await loadAccounts();
    } catch (e) {
        notify(
            e instanceof Error ? e.message : 'Could not delete account.',
            'error',
        );
    }
}
function addQuoteLine() {
    quoteForm.items.push({
        product_variant_id: null,
        description: '',
        sku: '',
        quantity: 1,
        unit_price: 0,
        discount_percent: 0,
    });
}
function selectVariant(line: QuoteLine) {
    const v = variants.value.find((x) => x.id === line.product_variant_id);
    if (!v) return;
    line.description =
        [v.product?.name, v.name].filter(Boolean).join(' — ') ||
        v.sku ||
        'Product';
    line.sku = v.sku ?? '';
    line.unit_price = Number(v.wholesale_price ?? v.selling_price ?? 0);
}
function openQuote() {
    revisionQuoteId.value = null;
    Object.assign(quoteForm, {
        b2b_account_id:
            accounts.value.find((a) => a.status === 'active')?.id ??
            accounts.value[0]?.id ??
            null,
        currency: 'BDT',
        valid_until: '',
        discount_amount: 0,
        tax_amount: 0,
        terms: 'Prices are valid until the date shown. Supply is subject to stock availability.',
        notes: '',
        b2b_rfq_id: null,
        items: [
            {
                product_variant_id: null,
                description: '',
                sku: '',
                quantity: 1,
                unit_price: 0,
                discount_percent: 0,
            },
        ],
    });
    errors.value = {};
    quoteOpen.value = true;
}
async function beginQuoteRevision(q: any) {
    try {
        const r = await fetch(`/api/v1/backend/b2b/quotes/${q.id}`, { credentials: 'same-origin', headers: headers() });
        if (!r.ok) throw new Error(await requestError(r, 'Could not load quotation.'));
        const quote = (await r.json()).data;
        Object.assign(quoteForm, {
            b2b_account_id: quote.b2b_account_id,
            b2b_rfq_id: quote.b2b_rfq_id,
            currency: quote.currency,
            valid_until: quote.valid_until || '',
            discount_amount: Number(quote.discount_amount) || 0,
            tax_amount: Number(quote.tax_amount) || 0,
            terms: quote.terms || '',
            notes: quote.notes || '',
            items: quote.items.map((line: any) => ({
                product_variant_id: line.product_variant_id,
                description: line.description,
                sku: line.sku || '',
                quantity: Number(line.quantity),
                unit_price: Number(line.unit_price),
                discount_percent: Number(line.discount_percent) || 0,
            })),
        });
        revisionQuoteId.value = quote.id;
        quoteDetail.value = null;
        errors.value = {};
        quoteOpen.value = true;
    } catch (e) { notify(e instanceof Error ? e.message : 'Could not start quotation revision.', 'error'); }
}
async function saveQuote() {
    saving.value = true;
    errors.value = {};
    try {
        const endpoint = revisionQuoteId.value
            ? `/api/v1/backend/b2b/quotes/${revisionQuoteId.value}/revisions`
            : '/api/v1/backend/b2b/quotes';
        const r = await fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: headers(),
            body: JSON.stringify(quoteForm),
        });
        if (!r.ok)
            throw new Error(
                await requestError(r, 'Could not create quotation.'),
            );
        const p = await r.json();
        quoteOpen.value = false;
        revisionQuoteId.value = null;
        tab.value = 'quotes';
        notify(p.message ?? 'Quotation created.');
        await loadQuotes();
    } catch (e) {
        notify(
            e instanceof Error ? e.message : 'Could not create quotation.',
            'error',
        );
    } finally {
        saving.value = false;
    }
}
async function changeQuoteStatus(q: Quote, status: string) {
    try {
        const r = await fetch(`/api/v1/backend/b2b/quotes/${q.id}/status`, {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: headers(),
            body: JSON.stringify({ status }),
        });
        if (!r.ok)
            throw new Error(
                await requestError(r, 'Could not update quotation.'),
            );
        notify((await r.json()).message ?? 'Quotation updated.');
        await loadQuotes();
    } catch (e) {
        notify(
            e instanceof Error ? e.message : 'Could not update quotation.',
            'error',
        );
    }
}
async function showQuote(q: Quote) {
    try {
        const r = await fetch(`/api/v1/backend/b2b/quotes/${q.id}`, {
            credentials: 'same-origin',
            headers: headers(),
        });
        if (!r.ok)
            throw new Error(await requestError(r, 'Could not load quotation.'));
        quoteDetail.value = (await r.json()).data;
    } catch (e) {
        notify(
            e instanceof Error ? e.message : 'Could not load quotation.',
            'error',
        );
    }
}
function money(value: number | string, currency = 'BDT') {
    return new Intl.NumberFormat('en-BD', {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(Number(value) || 0);
}
function pretty(value: string) {
    return value.replaceAll('_', ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}
function clearFilters() {
    search.value = '';
    statusFilter.value = 'all';
    tierFilter.value = 'all';
    page.value = 1;
}
function exportRecords() {
    const rows =
        tab.value === 'accounts'
            ? [
                  [
                      'Account code',
                      'Company',
                      'Legal name',
                      'Business type',
                      'Tier',
                      'Status',
                      'Contact',
                      'Email',
                      'Phone',
                      'Payment terms',
                      'Credit limit',
                      'Default discount (%)',
                      'Customer code',
                      'Lead code',
                  ],
                  ...accounts.value.map((a) => [
                      a.account_code,
                      a.company_name,
                      a.legal_name ?? '',
                      a.business_type,
                      a.tier,
                      a.status,
                      a.contact_name ?? '',
                      a.email ?? '',
                      a.phone ?? '',
                      a.payment_terms,
                      a.credit_limit,
                      a.default_discount_percent,
                      a.customer?.customer_code ?? '',
                      a.lead?.lead_code ?? '',
                  ]),
              ]
            : [
                  [
                      'Quote number',
                      'Company',
                      'Account code',
                      'Status',
                      'Currency',
                      'Valid until',
                      'Items',
                      'Subtotal',
                      'Discount',
                      'Tax / charges',
                      'Total',
                  ],
                  ...quotes.value.map((q) => [
                      q.quote_number,
                      q.account?.company_name ?? '',
                      q.account?.account_code ?? '',
                      q.status,
                      q.currency,
                      q.valid_until ?? '',
                      q.items_count ?? '',
                      q.subtotal,
                      q.discount_amount,
                      q.tax_amount,
                      q.total,
                  ]),
              ];
    const csv = rows
        .map((row) =>
            row
                .map((value) => {
                    const text = String(value ?? '');
                    return /[",\r\n]/.test(text)
                        ? '"' + text.replaceAll('"', '""') + '"'
                        : text;
                })
                .join(','),
        )
        .join('\r\n');
    const blob = new Blob(['\ufeff', csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download =
        tab.value === 'accounts'
            ? 'b2b-business-accounts.csv'
            : 'b2b-quotations.csv';
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}
onMounted(() => {
    loadOptions();
    loadAccounts();
});
</script>

<template>
    <Head title="B2B & Wholesale" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <main class="b2b-page order-master-page">
            <header class="page-head">
                <div>
                    <div class="crumb">
                        Sales <Icon name="chevron-right" :size="12" /><b
                            >B2B &amp; Wholesale</b
                        >
                    </div>
                    <div class="title-line">
                        <div class="hero-icon">
                            <Icon name="building-2" :size="23" />
                        </div>
                        <div>
                            <h1>B2B &amp; Wholesale</h1>
                            <p>
                                Manage business accounts, commercial terms and
                                the quotation-to-order pipeline.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="head-actions">
                    <button class="btn secondary" @click="openQuote">
                        <Icon name="file-plus-2" :size="15" /> Create quotation</button
                    ><button class="btn primary" @click="openCreate">
                        <Icon name="building-2" :size="15" /> Add business
                        account
                    </button>
                </div>
            </header>
            <nav class="tabs">
                <button
                    :class="{ active: tab === 'accounts' }"
                    @click="tab = 'accounts'"
                >
                    <Icon name="building-2" :size="15" /> Business accounts
                    <span>{{ stats.accounts }}</span></button
                ><button
                    :class="{ active: tab === 'quotes' }"
                    @click="tab = 'quotes'"
                >
                    <Icon name="file-text" :size="15" /> Quotations
                    <span>{{ quoteStats.total }}</span>
                </button><button
                    :class="{ active: tab === 'rfqs' }"
                    @click="tab = 'rfqs'"
                >
                    <Icon name="clipboard-list" :size="15" /> RFQs
                    <span>{{ rfqs.length }}</span>
                </button>
            </nav>
            <section v-if="tab === 'rfqs'" class="panel">
                <header class="directory-head"><div><h2>Corporate RFQ inbox</h2><p>Review customer requirements and move each request through quotation.</p></div></header>
                <div v-if="loading" class="state">Loading RFQs…</div>
                <div v-else-if="!rfqs.length" class="state">No RFQ requests found.</div>
                <div v-else class="table-wrap"><table class="data-table">
                    <thead><tr><th>RFQ / Company</th><th>Contact</th><th>Requirements</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody><tr v-for="rfq in rfqs" :key="rfq.id">
                        <td><strong>{{ rfq.rfq_number }}</strong><small>{{ rfq.company_name }}</small><small>{{ rfq.required_by ? 'Required by ' + rfq.required_by : 'No required date' }}</small></td>
                        <td>{{ rfq.contact_name }}<small>{{ rfq.phone }}</small><small>{{ rfq.email || '—' }}</small></td>
                        <td><strong>{{ rfq.items.length }} line(s)</strong><small v-for="line in rfq.items.slice(0, 3)" :key="line.id">{{ line.description }} · Qty {{ line.quantity }} {{ line.unit || '' }}</small><small v-if="rfq.items.length > 3">+{{ rfq.items.length - 3 }} more</small></td>
                        <td><span class="status" :class="rfq.status">{{ pretty(rfq.status) }}</span>
                            <select v-model="rfq.b2b_account_id" @change="updateRfqStatus(rfq, rfq.status)" aria-label="Link business account">
                                <option :value="null">Link account…</option>
                                <option v-for="account in accounts.filter(a => a.status === 'active')" :key="account.id" :value="account.id">{{ account.company_name }}</option>
                            </select>
                            <small>{{ rfq.account?.company_name || 'Account not linked' }}</small></td>
                        <td class="actions">
                            <button v-if="rfq.status === 'submitted'" class="btn secondary" @click="updateRfqStatus(rfq, 'under_review')">Start review</button>
                            <button v-if="rfq.status === 'under_review' && rfq.b2b_account_id" class="btn primary" @click="startQuoteForRfq(rfq)">Create quote</button>
                            <button v-if="['submitted','under_review','quoted'].includes(rfq.status)" class="btn danger" @click="updateRfqStatus(rfq, 'rejected')">Reject</button>
                            <button v-if="rfq.status !== 'closed' && ['accepted','rejected','quoted'].includes(rfq.status)" class="btn ghost" @click="updateRfqStatus(rfq, 'closed')">Close</button>
                        </td>
                    </tr></tbody>
                </table></div>
            </section>
            <section v-if="tab === 'accounts'" class="stats">
                <article>
                    <div class="metric-top">
                        <span>Total accounts</span
                        ><span class="metric-icon blue"
                            ><Icon name="building-2" :size="19"
                        /></span>
                    </div>
                    <strong>{{ stats.accounts }}</strong
                    ><small>Business relationships</small>
                </article>
                <article>
                    <div class="metric-top">
                        <span>Active accounts</span
                        ><span class="metric-icon teal"
                            ><Icon name="badge-check" :size="19"
                        /></span>
                    </div>
                    <strong>{{ stats.active }}</strong
                    ><small>Approved to trade</small>
                </article>
                <article>
                    <div class="metric-top">
                        <span>Pending approval</span
                        ><span class="metric-icon amber"
                            ><Icon name="clock-3" :size="19"
                        /></span>
                    </div>
                    <strong>{{ stats.pending }}</strong
                    ><small>Awaiting review</small>
                </article>
                <article>
                    <div class="metric-top">
                        <span>Open quote value</span
                        ><span class="metric-icon violet"
                            ><Icon name="chart-no-axes-combined" :size="19"
                        /></span>
                    </div>
                    <strong>{{ money(stats.quoted_value) }}</strong
                    ><small>Non-rejected quotations</small>
                </article>
            </section>
            <section v-else class="stats">
                <article>
                    <div class="metric-top">
                        <span>Total quotations</span
                        ><span class="metric-icon blue"
                            ><Icon name="files" :size="19"
                        /></span>
                    </div>
                    <strong>{{ quoteStats.total }}</strong
                    ><small>All quote records</small>
                </article>
                <article>
                    <div class="metric-top">
                        <span>Drafts</span
                        ><span class="metric-icon violet"
                            ><Icon name="file-pen-line" :size="19"
                        /></span>
                    </div>
                    <strong>{{ quoteStats.draft }}</strong
                    ><small>Not yet sent</small>
                </article>
                <article>
                    <div class="metric-top">
                        <span>Sent / reviewing</span
                        ><span class="metric-icon amber"
                            ><Icon name="send" :size="19"
                        /></span>
                    </div>
                    <strong>{{ quoteStats.sent }}</strong
                    ><small>Awaiting customer response</small>
                </article>
                <article>
                    <div class="metric-top">
                        <span>Accepted</span
                        ><span class="metric-icon teal"
                            ><Icon name="check-circle-2" :size="19"
                        /></span>
                    </div>
                    <strong>{{ quoteStats.accepted }}</strong
                    ><small>Commercially accepted</small>
                </article>
            </section>
            <section v-if="tab !== 'rfqs'" class="panel">
                <header class="directory-head">
                    <div class="directory-title">
                        <span class="directory-icon"
                            ><Icon
                                :name="
                                    tab === 'accounts'
                                        ? 'building-2'
                                        : 'file-text'
                                "
                                :size="19"
                        /></span>
                        <div>
                            <h2>
                                {{
                                    tab === 'accounts'
                                        ? 'Business account directory'
                                        : 'Quotation register'
                                }}
                            </h2>
                            <p>
                                {{
                                    tab === 'accounts'
                                        ? 'Search and manage wholesale buyers, tiers, credit and CRM links.'
                                        : 'Track quote value, validity and customer decisions.'
                                }}
                            </p>
                        </div>
                    </div>
                    <div class="directory-actions">
                        <button
                            class="btn secondary"
                            @click="
                                tab === 'accounts'
                                    ? loadAccounts()
                                    : loadQuotes()
                            "
                            :disabled="loading"
                        >
                            <Icon name="refresh-cw" :size="14" />
                            Refresh</button
                        ><button
                            class="btn ghost export-btn"
                            @click="exportRecords"
                            :disabled="
                                loading ||
                                !(tab === 'accounts'
                                    ? accounts.length
                                    : quotes.length)
                            "
                        >
                            <Icon name="download" :size="14" /> Export CSV
                        </button>
                        <div
                            v-if="tab === 'accounts'"
                            class="view-switch"
                            aria-label="Directory view"
                        >
                            <button
                                :class="{ selected: viewMode === 'list' }"
                                :aria-pressed="viewMode === 'list'"
                                @click="viewMode = 'list'"
                                title="List view"
                            >
                                <Icon name="list" :size="15" /><span
                                    >List</span
                                ></button
                            ><button
                                :class="{ selected: viewMode === 'grid' }"
                                :aria-pressed="viewMode === 'grid'"
                                @click="viewMode = 'grid'"
                                title="Grid view"
                            >
                                <Icon name="layout-grid" :size="15" /><span
                                    >Grid</span
                                >
                            </button>
                        </div>
                    </div>
                </header>
                <div class="directory-filters">
                    <label class="search"
                        ><Icon name="search" :size="16" /><input
                            v-model="search"
                            :placeholder="
                                tab === 'accounts'
                                    ? 'Search company, code, contact, email or phone…'
                                    : 'Search quote or company…'
                            " /><button
                            v-if="search"
                            @click="search = ''"
                            aria-label="Clear search"
                        >
                            <Icon name="x" :size="14" /></button></label
                    ><select v-model="statusFilter" aria-label="Filter status">
                        <option value="all">All statuses</option>
                        <option v-if="tab === 'accounts'" value="pending">
                            Pending
                        </option>
                        <option v-if="tab === 'accounts'" value="active">
                            Active
                        </option>
                        <option v-if="tab === 'accounts'" value="on_hold">
                            On hold
                        </option>
                        <option v-if="tab === 'accounts'" value="inactive">
                            Inactive
                        </option>
                        <option v-if="tab === 'quotes'" value="draft">
                            Draft
                        </option>
                        <option v-if="tab === 'quotes'" value="sent">
                            Sent
                        </option>
                        <option v-if="tab === 'quotes'" value="under_review">
                            Under review
                        </option>
                        <option v-if="tab === 'quotes'" value="accepted">
                            Accepted
                        </option>
                        <option v-if="tab === 'quotes'" value="rejected">
                            Rejected
                        </option>
                        <option v-if="tab === 'quotes'" value="expired">
                            Expired
                        </option>
                        <option v-if="tab === 'quotes'" value="superseded">Superseded</option>
                    </select>
                    <select
                        v-if="tab === 'accounts'"
                        v-model="tierFilter"
                        aria-label="Filter tier"
                    >
                        <option value="all">All tiers</option>
                        <option value="standard">Standard</option>
                        <option value="silver">Silver</option>
                        <option value="gold">Gold</option>
                        <option value="platinum">Platinum</option></select
                    ><button
                        class="clear-filters"
                        v-if="
                            search ||
                            statusFilter !== 'all' ||
                            tierFilter !== 'all'
                        "
                        @click="clearFilters"
                    >
                        <Icon name="x" :size="14" /> Clear filters
                    </button>
                </div>
                <div v-if="loading" class="state">
                    <Icon name="loader-circle" :size="20" /> Loading records…
                </div>
                <div
                    v-else-if="tab === 'accounts' && viewMode === 'grid'"
                    class="account-grid"
                >
                    <article
                        v-for="a in accounts"
                        :key="a.id"
                        class="account-card"
                    >
                        <div class="account-card-top">
                            <span class="account-avatar"
                                ><Icon name="building-2" :size="19" /></span
                            ><span class="status" :class="a.status">{{
                                pretty(a.status)
                            }}</span>
                        </div>
                        <button
                            class="entity-link account-card-name"
                            @click="showAccount(a)"
                        >
                            {{ a.company_name }}</button
                        ><small class="subline">{{ a.account_code }}</small>
                        <div class="account-card-contact">
                            <Icon name="user-round" :size="14" /><span>{{
                                a.contact_name || 'No primary contact'
                            }}</span>
                        </div>
                        <div class="account-card-meta">
                            <span class="tier" :class="a.tier">{{
                                pretty(a.tier)
                            }}</span
                            ><strong>{{ money(a.credit_limit) }}</strong>
                        </div>
                        <div class="account-card-actions">
                            <button
                                class="icon-btn"
                                title="View account"
                                @click="showAccount(a)"
                            >
                                <Icon name="eye" :size="16" /></button
                            ><button
                                class="icon-btn"
                                title="Edit account"
                                @click="openEdit(a)"
                            >
                                <Icon name="pencil" :size="16" /></button
                            ><button
                                class="icon-btn danger"
                                title="Delete account"
                                @click="deleteTarget = a"
                            >
                                <Icon name="trash-2" :size="16" />
                            </button>
                        </div>
                    </article>
                    <div v-if="!accounts.length" class="empty grid-empty">
                        <Icon name="building-2" :size="26" /><strong
                            >No business accounts found</strong
                        ><span
                            >Try changing your filters or add your first
                            wholesale account.</span
                        ><button class="btn primary" @click="openCreate">
                            Add business account
                        </button>
                    </div>
                </div>
                <div v-else-if="tab === 'accounts'" class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Business</th>
                                <th>Primary contact</th>
                                <th>Tier / terms</th>
                                <th>Credit limit</th>
                                <th>CRM relationship</th>
                                <th>Status</th>
                                <th class="right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="a in accounts" :key="a.id">
                                <td>
                                    <button
                                        class="entity-link"
                                        @click="showAccount(a)"
                                    >
                                        {{ a.company_name }}</button
                                    ><small class="subline"
                                        >{{ a.account_code }}
                                        <span v-if="a.quotes_count"
                                            >· {{ a.quotes_count }} quotes</span
                                        ></small
                                    >
                                </td>
                                <td>
                                    <strong>{{ a.contact_name || '—' }}</strong
                                    ><small class="subline">{{
                                        a.email ||
                                        a.phone ||
                                        'No contact details'
                                    }}</small>
                                </td>
                                <td>
                                    <span class="tier" :class="a.tier">{{
                                        pretty(a.tier)
                                    }}</span
                                    ><small class="subline"
                                        >{{ pretty(a.payment_terms) }} ·
                                        {{ a.default_discount_percent }}%
                                        default discount</small
                                    >
                                </td>
                                <td>
                                    <strong>{{ money(a.credit_limit) }}</strong>
                                </td>
                                <td>
                                    <template v-if="a.customer"
                                        ><span class="link-chip"
                                            >Customer ·
                                            {{ a.customer.customer_code }}</span
                                        ><small class="subline">{{
                                            a.customer.name
                                        }}</small></template
                                    ><template v-else-if="a.lead"
                                        ><span class="link-chip lead"
                                            >Lead · {{ a.lead.lead_code }}</span
                                        ><small class="subline">{{
                                            a.lead.name
                                        }}</small></template
                                    ><span v-else class="muted"
                                        >Not linked</span
                                    >
                                </td>
                                <td>
                                    <span class="status" :class="a.status">{{
                                        pretty(a.status)
                                    }}</span>
                                </td>
                                <td>
                                    <div class="row-actions">
                                        <button
                                            class="icon-btn"
                                            title="View account"
                                            @click="showAccount(a)"
                                        >
                                            <Icon
                                                name="eye"
                                                :size="16"
                                            /></button
                                        ><button
                                            class="icon-btn"
                                            title="Edit account"
                                            @click="openEdit(a)"
                                        >
                                            <Icon
                                                name="pencil"
                                                :size="16"
                                            /></button
                                        ><button
                                            class="icon-btn danger"
                                            title="Delete account"
                                            @click="deleteTarget = a"
                                        >
                                            <Icon name="trash-2" :size="16" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!accounts.length">
                                <td colspan="7">
                                    <div class="empty">
                                        <Icon
                                            name="building-2"
                                            :size="26"
                                        /><strong
                                            >No business accounts found</strong
                                        ><span
                                            >Try changing your filters or add
                                            your first wholesale account.</span
                                        ><button
                                            class="btn primary"
                                            @click="openCreate"
                                        >
                                            Add business account
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Quotation</th>
                                <th>Business account</th>
                                <th>Valid until</th>
                                <th>Items</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th class="right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="q in quotes" :key="q.id">
                                <td>
                                    <button
                                        class="entity-link"
                                        @click="showQuote(q)"
                                    >
                                        {{ q.quote_number }}</button
                                    ><small class="subline"
                                        >{{ q.currency }} · created
                                        quotation</small
                                    >
                                </td>
                                <td>
                                    <strong>{{
                                        q.account?.company_name ||
                                        'Unknown account'
                                    }}</strong
                                    ><small class="subline">{{
                                        q.account?.account_code
                                    }}</small>
                                </td>
                                <td>{{ q.valid_until || 'No expiry' }}</td>
                                <td>{{ q.items_count ?? '—' }}</td>
                                <td>
                                    <strong>{{
                                        money(q.total, q.currency)
                                    }}</strong>
                                </td>
                                <td>
                                    <span class="status" :class="q.status">{{
                                        pretty(q.status)
                                    }}</span>
                                </td>
                                <td>
                                    <div class="row-actions">
                                        <button
                                            class="icon-btn"
                                            title="View quotation"
                                            @click="showQuote(q)"
                                        >
                                            <Icon
                                                name="eye"
                                                :size="16"
                                            /></button
                                        ><button
                                            v-if="q.status === 'draft'"
                                            class="icon-btn"
                                            title="Mark sent"
                                            @click="
                                                changeQuoteStatus(q, 'sent')
                                            "
                                        >
                                            <Icon
                                                name="send"
                                                :size="16"
                                            /></button
                                        ><button
                                            v-if="
                                                [
                                                    'sent',
                                                    'under_review',
                                                ].includes(q.status)
                                            "
                                            class="icon-btn"
                                            title="Mark accepted"
                                            @click="
                                                changeQuoteStatus(q, 'accepted')
                                            "
                                        >
                                            <Icon name="check" :size="16" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!quotes.length">
                                <td colspan="7">
                                    <div class="empty">
                                        <Icon
                                            name="file-text"
                                            :size="26"
                                        /><strong>No quotations found</strong
                                        ><span
                                            >Create a quote for an active
                                            business account to begin.</span
                                        ><button
                                            class="btn primary"
                                            @click="openQuote"
                                        >
                                            Create quotation
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <footer class="pagination">
                    <span
                        >Showing
                        {{
                            tab === 'accounts' ? accounts.length : quotes.length
                        }}
                        of {{ total }} records</span
                    >
                    <div>
                        <button
                            class="btn ghost"
                            :disabled="page <= 1"
                            @click="
                                page--;
                                tab === 'accounts'
                                    ? loadAccounts()
                                    : loadQuotes();
                            "
                        >
                            Previous</button
                        ><span>Page {{ page }} of {{ lastPage }}</span
                        ><button
                            class="btn ghost"
                            :disabled="page >= lastPage"
                            @click="
                                page++;
                                tab === 'accounts'
                                    ? loadAccounts()
                                    : loadQuotes();
                            "
                        >
                            Next
                        </button>
                    </div>
                </footer>
            </section>
        </main>
        <Teleport to="body">
        <div
            v-if="formOpen"
            class="b2b-overlay"
            role="presentation"
            @click.self="formOpen = false"
            @keydown.esc="formOpen = false"
        >
            <section
                class="modal wide b2b-dialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="b2b-account-form-title"
                tabindex="-1"
            >
                <header class="modal-head">
                    <span class="b2b-modal-heading-icon"><Icon name="building-2" :size="21" /></span>
                    <div>
                        <span class="eyebrow">BUSINESS PROFILE</span>
                        <h2 id="b2b-account-form-title">
                            {{
                                editing
                                    ? 'Edit business account'
                                    : 'Create business account'
                            }}
                        </h2>
                        <p>
                            Commercial identity, CRM linkage, credit and
                            delivery preferences.
                        </p>
                    </div>
                    <button class="icon-btn" type="button" @click="formOpen = false">
                        <Icon name="x" :size="18" />
                    </button>
                </header>
                <form @submit.prevent="saveAccount">
                    <div class="form-grid">
                        <label class="field span2"
                            ><span>Company name *</span
                            ><input
                                v-model="form.company_name"
                                required
                                maxlength="180"
                                placeholder="e.g. Rahman Trading Co."
                            /><small
                                v-if="errors.company_name"
                                class="field-error"
                                >{{ errors.company_name }}</small
                            ></label
                        ><label class="field"
                            ><span>Legal name</span
                            ><input
                                v-model="form.legal_name"
                                maxlength="180"
                                placeholder="Registered legal entity" /></label
                        ><label class="field"
                            ><span>Business type *</span
                            ><select v-model="form.business_type">
                                <option value="retailer">Retailer</option>
                                <option value="distributor">Distributor</option>
                                <option value="reseller">Reseller</option>
                                <option value="corporate">Corporate</option>
                                <option value="institution">Institution</option>
                                <option value="other">Other</option>
                            </select></label
                        ><label class="field"
                            ><span>Account tier *</span
                            ><select v-model="form.tier">
                                <option value="standard">Standard</option>
                                <option value="silver">Silver</option>
                                <option value="gold">Gold</option>
                                <option value="platinum">Platinum</option>
                            </select></label
                        ><label class="field"
                            ><span>Account status *</span
                            ><select v-model="form.status">
                                <option value="pending">
                                    Pending approval
                                </option>
                                <option value="active">Active</option>
                                <option value="on_hold">On hold</option>
                                <option value="inactive">Inactive</option>
                            </select></label
                        >
                        <div class="section-label span2">Primary contact</div>
                        <label class="field"
                            ><span>Contact name</span
                            ><input
                                v-model="form.contact_name"
                                maxlength="160" /></label
                        ><label class="field"
                            ><span>Business email</span
                            ><input
                                v-model="form.email"
                                type="email"
                                maxlength="190"
                            /><small v-if="errors.email" class="field-error">{{
                                errors.email
                            }}</small></label
                        ><label class="field"
                            ><span>Phone</span
                            ><input
                                v-model="form.phone"
                                maxlength="40"
                                placeholder="+880…"
                            /><small v-if="errors.phone" class="field-error">{{
                                errors.phone
                            }}</small></label
                        ><label class="field"
                            ><span>Tax ID / BIN</span
                            ><input
                                v-model="form.tax_id"
                                maxlength="100" /></label
                        ><label class="field"
                            ><span>Registration number</span
                            ><input
                                v-model="form.registration_number"
                                maxlength="100"
                        /></label>
                        <div class="section-label span2">
                            Connect with Sales CRM
                        </div>
                        <label class="field"
                            ><span>Existing customer</span
                            ><select v-model="form.customer_id">
                                <option :value="null">
                                    No linked customer
                                </option>
                                <option
                                    v-for="c in customers"
                                    :key="c.id"
                                    :value="c.id"
                                >
                                    {{ c.customer_code }} —
                                    {{ c.company_name || c.name }}
                                </option></select
                            ><small
                                v-if="errors.customer_id"
                                class="field-error"
                                >{{ errors.customer_id }}</small
                            ></label
                        ><label class="field"
                            ><span>B2B lead</span
                            ><select
                                v-model="form.lead_id"
                                @change="fillFromLead"
                            >
                                <option :value="null">No linked lead</option>
                                <option
                                    v-for="l in leads"
                                    :key="l.id"
                                    :value="l.id"
                                >
                                    {{ l.lead_code }} — {{ l.name }}
                                </option></select
                            ><small v-if="errors.lead_id" class="field-error">{{
                                errors.lead_id
                            }}</small></label
                        >
                        <div class="section-label span2">Commercial terms</div>
                        <label class="field"
                            ><span>Payment terms *</span
                            ><select v-model="form.payment_terms">
                                <option value="prepaid">Prepaid</option>
                                <option value="cod">Cash on delivery</option>
                                <option value="net_7">Net 7 days</option>
                                <option value="net_15">Net 15 days</option>
                                <option value="net_30">Net 30 days</option>
                                <option value="net_60">Net 60 days</option>
                            </select></label
                        ><label class="field"
                            ><span>Credit limit (BDT) *</span
                            ><input
                                v-model.number="form.credit_limit"
                                type="number"
                                min="0"
                                step="0.01"
                                required
                            /><small
                                v-if="errors.credit_limit"
                                class="field-error"
                                >{{ errors.credit_limit }}</small
                            ></label
                        ><label class="field"
                            ><span>Default discount (%) *</span
                            ><input
                                v-model.number="form.default_discount_percent"
                                type="number"
                                min="0"
                                max="100"
                                step="1"
                                required
                        /></label>
                        <div class="section-label span2">Billing address</div>
                        <label class="field span2"
                            ><span>Address</span
                            ><input
                                v-model="form.billing_address"
                                maxlength="500" /></label
                        ><label class="field"
                            ><span>Area / Upazila</span
                            ><input
                                v-model="form.billing_area"
                                maxlength="120" /></label
                        ><label class="field"
                            ><span>District</span
                            ><input
                                v-model="form.billing_district"
                                maxlength="120" /></label
                        ><label class="field"
                            ><span>Division</span
                            ><input
                                v-model="form.billing_division"
                                maxlength="120" /></label
                        ><label class="field"
                            ><span>Postal code</span
                            ><input
                                v-model="form.billing_postal_code"
                                maxlength="20"
                        /></label>
                        <div class="section-label span2">
                            Shipping address
                            <span class="optional">(if different)</span>
                        </div>
                        <label class="field span2"
                            ><span>Address</span
                            ><input
                                v-model="form.shipping_address"
                                maxlength="500" /></label
                        ><label class="field"
                            ><span>Area / Upazila</span
                            ><input
                                v-model="form.shipping_area"
                                maxlength="120" /></label
                        ><label class="field"
                            ><span>District</span
                            ><input
                                v-model="form.shipping_district"
                                maxlength="120" /></label
                        ><label class="field"
                            ><span>Division</span
                            ><input
                                v-model="form.shipping_division"
                                maxlength="120" /></label
                        ><label class="field"
                            ><span>Postal code</span
                            ><input
                                v-model="form.shipping_postal_code"
                                maxlength="20" /></label
                        ><label class="field span2"
                            ><span>Internal notes</span
                            ><textarea
                                v-model="form.notes"
                                rows="3"
                                maxlength="10000"
                                placeholder="Onboarding notes, buying preferences, approval context…"
                            />
                        </label>
                    </div>
                    <footer class="modal-foot">
                        <button
                            type="button"
                            class="btn ghost"
                            @click="formOpen = false"
                        >
                            Cancel</button
                        ><button
                            type="submit"
                            class="btn primary"
                            :disabled="saving"
                        >
                            <Icon name="check" :size="15" />
                            {{
                                saving
                                    ? 'Saving…'
                                    : editing
                                      ? 'Save changes'
                                      : 'Create account'
                            }}
                        </button>
                    </footer>
                </form>
            </section>
        </div>
        <div
            v-if="quoteOpen"
            class="b2b-overlay"
            role="presentation"
            @click.self="quoteOpen = false"
            @keydown.esc="quoteOpen = false"
        >
            <section
                class="modal wide b2b-dialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="b2b-quote-form-title"
                tabindex="-1"
            >
                <header class="modal-head">
                    <span class="b2b-modal-heading-icon"><Icon name="file-text" :size="21" /></span>
                    <div>
                        <span class="eyebrow">COMMERCIAL DOCUMENT</span>
                        <h2 id="b2b-quote-form-title">{{ revisionQuoteId ? "Create quotation revision" : "Create quotation" }}</h2>
                        <p>
                            Build a priced proposal for a business account. The
                            quote is saved as a draft.
                        </p>
                    </div>
                    <button class="icon-btn" type="button" @click="quoteOpen = false">
                        <Icon name="x" :size="18" />
                    </button>
                </header>
                <form @submit.prevent="saveQuote">
                    <div class="form-grid">
                        <label class="field span2"
                            ><span>Business account *</span
                            ><select
                                v-model="quoteForm.b2b_account_id"
                                required
                            >
                                <option :value="null" disabled>
                                    Select an account
                                </option>
                                <option
                                    v-for="a in accounts.filter(
                                        (x) => x.status === 'active',
                                    )"
                                    :key="a.id"
                                    :value="a.id"
                                >
                                    {{ a.account_code }} — {{ a.company_name }}
                                </option></select
                            ><small
                                v-if="
                                    !accounts.some((a) => a.status === 'active')
                                "
                                class="field-error"
                                >An active business account is required before
                                creating a quotation.</small
                            ></label
                        ><label class="field"
                            ><span>Currency</span
                            ><select v-model="quoteForm.currency">
                                <option value="BDT">
                                    BDT — Bangladeshi Taka
                                </option>
                                <option value="USD">USD — US Dollar</option>
                                <option value="EUR">EUR — Euro</option>
                            </select></label
                        ><label class="field"
                            ><span>Valid until</span
                            ><input
                                v-model="quoteForm.valid_until"
                                type="date"
                                :min="new Date().toISOString().slice(0, 10)"
                        /></label>
                        <div class="section-label span2">Quote line items</div>
                        <div class="quote-lines span2">
                            <div
                                v-for="(line, i) in quoteForm.items"
                                :key="i"
                                class="quote-line"
                            >
                                <label class="field"
                                    ><span>Catalog variant</span
                                    ><select
                                        v-model="line.product_variant_id"
                                        @change="selectVariant(line)"
                                    >
                                        <option :value="null">
                                            Custom line item
                                        </option>
                                        <option
                                            v-for="v in variants"
                                            :key="v.id"
                                            :value="v.id"
                                        >
                                            {{ v.product?.name || 'Product' }} ·
                                            {{
                                                v.name ||
                                                v.sku ||
                                                `Variant ${v.id}`
                                            }}
                                        </option>
                                    </select></label
                                ><label class="field"
                                    ><span>Description *</span
                                    ><input
                                        v-model="line.description"
                                        required
                                        maxlength="240" /></label
                                ><label class="field"
                                    ><span>SKU</span
                                    ><input
                                        v-model="line.sku"
                                        maxlength="100" /></label
                                ><label class="field"
                                    ><span>Qty *</span
                                    ><input
                                        v-model.number="line.quantity"
                                        type="number"
                                        min="0.001"
                                        step="0.001"
                                        required /></label
                                ><label class="field"
                                    ><span>Unit price *</span
                                    ><input
                                        v-model.number="line.unit_price"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        required /></label
                                ><label class="field"
                                    ><span>Line discount %</span
                                    ><input
                                        v-model.number="line.discount_percent"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.01" /></label
                                ><button
                                    v-if="quoteForm.items.length > 1"
                                    type="button"
                                    class="icon-btn danger remove-line"
                                    @click="quoteForm.items.splice(i, 1)"
                                    title="Remove line"
                                >
                                    <Icon name="trash-2" :size="15" />
                                </button>
                            </div>
                            <button
                                type="button"
                                class="btn ghost"
                                @click="addQuoteLine"
                            >
                                <Icon name="plus" :size="15" /> Add line item
                            </button>
                        </div>
                        <label class="field"
                            ><span
                                >Additional quote discount ({{
                                    quoteForm.currency
                                }})</span
                            ><input
                                v-model.number="quoteForm.discount_amount"
                                type="number"
                                min="0"
                                step="0.01" /></label
                        ><label class="field"
                            ><span
                                >Tax / charges ({{ quoteForm.currency }})</span
                            ><input
                                v-model.number="quoteForm.tax_amount"
                                type="number"
                                min="0"
                                step="0.01" /></label
                        ><label class="field"
                            ><span>Linked RFQ</span><select v-model="quoteForm.b2b_rfq_id"><option :value="null">No RFQ</option><option v-for="rfq in rfqs.filter(x => x.b2b_account_id === quoteForm.b2b_account_id)" :key="rfq.id" :value="rfq.id">{{ rfq.rfq_number }}</option></select></label><label class="field span2"
                            ><span>Commercial terms</span
                            ><textarea
                                v-model="quoteForm.terms"
                                rows="2"
                                maxlength="5000"
                            /></label
                        ><label class="field span2"
                            ><span>Internal notes</span
                            ><textarea
                                v-model="quoteForm.notes"
                                rows="2"
                                maxlength="5000"
                            />
                        </label>
                        <div class="quote-total span2">
                            <div>
                                <span>Net subtotal</span
                                ><strong>{{
                                    money(quoteSubtotal, quoteForm.currency)
                                }}</strong>
                            </div>
                            <div>
                                <span>Quote total</span
                                ><strong>{{
                                    money(quoteTotal, quoteForm.currency)
                                }}</strong>
                            </div>
                        </div>
                    </div>
                    <small v-if="errors.items" class="field-error">{{
                        errors.items
                    }}</small>
                    <footer class="modal-foot">
                        <button
                            type="button"
                            class="btn ghost"
                            @click="quoteOpen = false"
                        >
                            Cancel</button
                        ><button
                            type="submit"
                            class="btn primary"
                            :disabled="
                                saving ||
                                !accounts.some((a) => a.status === 'active')
                            "
                        >
                            <Icon name="file-check" :size="15" />
                            {{ saving ? 'Saving…' : 'Save draft quotation' }}
                        </button>
                    </footer>
                </form>
            </section>
        </div>
        <div
            v-if="detail"
            class="b2b-overlay"
            role="presentation"
            @click.self="detail = null"
            @keydown.esc="detail = null"
        >
            <section
                class="modal b2b-dialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="b2b-account-detail-title"
                tabindex="-1"
            >
                <header class="modal-head">
                    <span class="b2b-modal-heading-icon"><Icon name="building-2" :size="21" /></span>
                    <div>
                        <span class="eyebrow">{{ detail.account_code }}</span>
                        <h2 id="b2b-account-detail-title">{{ detail.company_name }}</h2>
                        <p>
                            {{ pretty(detail.business_type) }} ·
                            {{ pretty(detail.tier) }} tier
                        </p>
                    </div>
                    <button class="icon-btn" type="button" @click="detail = null">
                        <Icon name="x" :size="18" />
                    </button>
                </header>
                <section class="detail-grid" aria-label="Business account information">
                    <div>
                        <span>Status</span
                        ><strong
                            ><span class="status" :class="detail.status">{{
                                pretty(detail.status)
                            }}</span></strong
                        >
                    </div>
                    <div>
                        <span>Credit limit</span
                        ><strong>{{ money(detail.credit_limit) }}</strong>
                    </div>
                    <div>
                        <span>Outstanding credit</span
                        ><strong>{{
                            money(detail.credit_summary?.outstanding ?? 0)
                        }}</strong>
                    </div>
                    <div>
                        <span>Available credit</span
                        ><strong>{{
                            money(
                                detail.credit_summary?.available_credit ??
                                    detail.credit_limit,
                            )
                        }}</strong>
                    </div>
                    <div>
                        <span>Credit utilization</span
                        ><strong
                            >{{
                                detail.credit_summary?.utilization_percent ??
                                '0.00'
                            }}%</strong
                        >
                    </div>
                    <div>
                        <span>Payment terms</span
                        ><strong>{{ pretty(detail.payment_terms) }}</strong>
                    </div>
                    <div>
                        <span>Default discount</span
                        ><strong>{{ detail.default_discount_percent }}%</strong>
                    </div>
                    <div>
                        <span>Primary contact</span
                        ><strong>{{ detail.contact_name || '—' }}</strong
                        ><small>{{ detail.email || detail.phone || '' }}</small>
                    </div>
                    <div>
                        <span>CRM customer</span
                        ><strong>{{
                            detail.customer?.customer_code || 'Not linked'
                        }}</strong
                        ><small>{{ detail.customer?.name || '' }}</small>
                    </div>
                    <div>
                        <span>Linked lead</span
                        ><strong>{{
                            detail.lead?.lead_code || 'Not linked'
                        }}</strong
                        ><small>{{ detail.lead?.name || '' }}</small>
                    </div>
                    <div>
                        <span>Tax / BIN</span
                        ><strong>{{ detail.tax_id || '—' }}</strong>
                    </div>
                    <div>
                        <span>Legal business name</span>
                        <strong>{{ detail.legal_name || 'Not provided' }}</strong>
                    </div>
                    <div>
                        <span>Registration number</span>
                        <strong>{{ detail.registration_number || 'Not provided' }}</strong>
                    </div>
                    <div>
                        <span>Contact phone</span>
                        <strong>{{ detail.phone || 'Not provided' }}</strong>
                    </div>
                    <div>
                        <span>Contact email</span>
                        <strong>{{ detail.email || 'Not provided' }}</strong>
                    </div>
                    <div>
                        <span>Quotation count</span>
                        <strong>{{ detail.quotes_count ?? detail.quotes?.length ?? 0 }}</strong>
                    </div>
                    <div>
                        <span>Total quoted value</span>
                        <strong>{{ money(detail.quoted_value ?? 0) }}</strong>
                    </div>
                    <div class="span2">
                        <span>Billing address</span
                        ><strong>{{
                            [
                                detail.billing_address,
                                detail.billing_area,
                                detail.billing_district,
                                detail.billing_division,
                                detail.billing_postal_code,
                            ]
                                .filter(Boolean)
                                .join(', ') || 'Not provided'
                        }}</strong>
                    </div>
                    <div class="span2">
                        <span>Shipping address</span
                        ><strong>{{
                            [
                                detail.shipping_address,
                                detail.shipping_area,
                                detail.shipping_district,
                                detail.shipping_division,
                                detail.shipping_postal_code,
                            ]
                                .filter(Boolean)
                                .join(', ') || 'Same as billing / not provided'
                        }}</strong>
                    </div>
                    <div class="span2">
                        <span>Notes</span>
                        <p>{{ detail.notes || 'No internal notes.' }}</p>
                    </div>
                    <div class="span2">
                        <span>Recent quotations</span>
                        <div v-if="detail.quotes?.length" class="mini-quotes">
                            <div v-for="q in detail.quotes" :key="q.id">
                                <strong>{{ q.quote_number }}</strong
                                ><span>{{ money(q.total, q.currency) }}</span
                                ><span class="status" :class="q.status">{{
                                    pretty(q.status)
                                }}</span>
                            </div>
                        </div>
                        <p v-else>No quotations created yet.</p>
                    </div>
                </section>
                <footer class="modal-foot">
                    <button class="btn ghost" @click="detail = null">
                        Close</button
                    ><button
                        class="btn primary"
                        @click="
                            openEdit(detail);
                            detail = null;
                        "
                    >
                        <Icon name="pencil" :size="15" /> Edit account
                    </button>
                </footer>
            </section>
        </div>
        <div
            v-if="quoteDetail"
            class="b2b-overlay"
            role="presentation"
            @click.self="quoteDetail = null"
            @keydown.esc="quoteDetail = null"
        >
            <section
                class="modal b2b-dialog"
                role="dialog"
                aria-modal="true"
                aria-labelledby="b2b-quote-detail-title"
                tabindex="-1"
            >
                <header class="modal-head">
                    <span class="b2b-modal-heading-icon"><Icon name="file-text" :size="21" /></span>
                    <div>
                        <span class="eyebrow">{{
                            quoteDetail.quote_number
                        }}</span>
                        <h2 id="b2b-quote-detail-title">Quotation details</h2>
                        <p>{{ quoteDetail.account?.company_name }}</p>
                    </div>
                    <button class="icon-btn" type="button" @click="quoteDetail = null">
                        <Icon name="x" :size="18" />
                    </button>
                </header>
                <div class="detail-grid">
                    <div>
                        <span>Status</span
                        ><strong
                            ><span class="status" :class="quoteDetail.status">{{
                                pretty(quoteDetail.status)
                            }}</span></strong
                        >
                    </div>
                    <div>
                        <span>Valid until</span
                        ><strong>{{
                            quoteDetail.valid_until || 'No expiry'
                        }}</strong>
                    </div>
                    <div class="span2">
                        <span>Line items</span>
                        <div class="mini-quotes">
                            <div
                                v-for="line in quoteDetail.items"
                                :key="line.id"
                            >
                                <strong>{{ line.description }}</strong
                                ><span
                                    >{{ line.quantity }} ×
                                    {{
                                        money(
                                            line.unit_price,
                                            quoteDetail.currency,
                                        )
                                    }}</span
                                ><span>{{
                                    money(line.line_total, quoteDetail.currency)
                                }}</span>
                            </div>
                        </div>
                    </div>
                    <div>
                        <span>Subtotal</span
                        ><strong>{{
                            money(quoteDetail.subtotal, quoteDetail.currency)
                        }}</strong>
                    </div>
                    <div>
                        <span>Additional discount</span
                        ><strong
                            >−{{
                                money(
                                    quoteDetail.discount_amount,
                                    quoteDetail.currency,
                                )
                            }}</strong
                        >
                    </div>
                    <div>
                        <span>Tax / charges</span
                        ><strong>{{
                            money(quoteDetail.tax_amount, quoteDetail.currency)
                        }}</strong>
                    </div>
                    <div>
                        <span>Total</span
                        ><strong class="total-amount">{{
                            money(quoteDetail.total, quoteDetail.currency)
                        }}</strong>
                    </div>
                    <div class="span2">
                        <span>Commercial terms</span>
                        <p>{{ quoteDetail.terms || '—' }}</p>
                    </div>
                    <div class="span2">
                        <span>Notes</span>
                        <p>{{ quoteDetail.notes || '—' }}</p>
                    </div>
                </div>
                <footer class="modal-foot">
                    <button class="btn ghost" @click="quoteDetail = null">
                        Close</button
                    ><button
                        v-if="['draft', 'sent', 'under_review'].includes(quoteDetail.status)"
                        class="btn secondary"
                        @click="beginQuoteRevision(quoteDetail)"
                    >
                        <Icon name="copy" :size="15" /> Create revision</button
                    ><button
                        v-if="quoteDetail.status === 'draft'"
                        class="btn primary"
                        @click="
                            changeQuoteStatus(quoteDetail, 'sent');
                            quoteDetail = null;
                        "
                    >
                        <Icon name="send" :size="15" /> Mark as sent</button
                    ><button
                        v-if="
                            ['sent', 'under_review'].includes(
                                quoteDetail.status,
                            )
                        "
                        class="btn primary"
                        @click="
                            changeQuoteStatus(quoteDetail, 'accepted');
                            quoteDetail = null;
                        "
                    >
                        <Icon name="check" :size="15" /> Mark accepted
                    </button>
                </footer>
            </section>
        </div>
        <div
            v-if="deleteTarget"
            class="b2b-overlay"
            role="presentation"
            @click.self="deleteTarget = null"
            @keydown.esc="deleteTarget = null"
        >
            <section
                class="modal confirm b2b-dialog b2b-confirm-dialog"
                role="alertdialog"
                aria-modal="true"
                aria-labelledby="b2b-delete-title"
                tabindex="-1"
            >
                <div class="confirm-icon">
                    <Icon name="alert-triangle" :size="24" />
                </div>
                <h2 id="b2b-delete-title">Delete business account?</h2>
                <p>
                    You're about to delete
                    <strong>{{ deleteTarget.company_name }}</strong
                    >. Accounts with quotation history cannot be deleted; mark
                    those inactive instead.
                </p>
                <footer class="modal-foot">
                    <button class="btn ghost" @click="deleteTarget = null">
                        Cancel</button
                    ><button class="btn danger-btn" @click="deleteAccount">
                        Delete account
                    </button>
                </footer>
            </section>
        </div>
        </Teleport>

        <Teleport to="body">
            <Transition name="b2b-toast">
                <div
                    v-if="notice"
                    class="b2b-toast"
                    :class="noticeType"
                    :role="noticeType === 'error' ? 'alert' : 'status'"
                    aria-live="polite"
                >
                    <span class="b2b-toast-icon">
                        <Icon
                            :name="noticeType === 'success' ? 'check-circle' : 'alert-circle'"
                            :size="19"
                        />
                    </span>
                    <span class="b2b-toast-message">{{ notice }}</span>
                    <button type="button" aria-label="Dismiss notification" @click="dismissNotice">
                        <Icon name="x" :size="15" />
                    </button>
                </div>
            </Transition>
        </Teleport>
    </ErpLayout>
</template>

<style scoped>
:global(.erp-content:has(.b2b-page)) {
    padding: 16px !important;
    max-width: none !important;
    margin: 0 !important;
    box-sizing: border-box;
}
.b2b-page {
    padding: 0;
    max-width: none;
    margin: 0;
    color: var(--color-foreground, #172033);
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
}
.page-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    margin-bottom: 24px;
}
.crumb {
    display: flex;
    align-items: center;
    gap: 7px;
    color: var(--color-muted-foreground, #7a8495);
    font-size: 12px;
    margin-bottom: 12px;
}
.crumb b {
    color: var(--color-foreground, #172033);
    font-weight: 650;
}
.title-line {
    display: flex;
    align-items: center;
    gap: 13px;
}
.hero-icon {
    width: 48px;
    height: 48px;
    display: grid;
    place-items: center;
    border-radius: 15px;
    background: linear-gradient(145deg, #e8f1ff, #f0eaff);
    color: #435fc4;
}
.title-line h1 {
    font-size: 20px;
    line-height: 1.35;
    font-weight: 750;
    letter-spacing: -0.35px;
    margin: 0;
}
.title-line p,
.panel-head p {
    font-size: 13px;
    color: var(--color-muted-foreground, #7a8495);
    margin: 6px 0 0;
}
.head-actions,
.panel-tools {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;
}
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 9px 13px;
    border: 1px solid var(--color-border, #e1e5ed);
    border-radius: 9px;
    font-size: 12px;
    font-weight: 650;
    white-space: nowrap;
    transition: all 0.15s;
    cursor: pointer;
}
.btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.btn:focus-visible,
.tabs button:focus-visible,
.icon-btn:focus-visible {
    outline: 2px solid #059669;
    outline-offset: 2px;
}
.btn.primary {
    background: #059669;
    border-color: #059669;
    color: white;
    box-shadow: 0 3px 8px #05966924;
}
.btn.primary:hover {
    background: #047857;
    border-color: #047857;
}
.btn.secondary {
    background: #ecfdf5;
    color: #047857;
    border-color: #a7f3d0;
}
.btn.secondary:hover {
    background: #d1fae5;
    border-color: #6ee7b7;
    color: #047857;
}
.btn.ghost {
    background: transparent;
    color: var(--color-muted-foreground, #6d7788);
}
.btn.ghost:hover,
.icon-btn:hover {
    background: var(--color-muted, #f3f5f9);
    color: var(--color-foreground, #172033);
}
.notice {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 12px 14px;
    border-radius: 10px;
    margin-bottom: 16px;
    font-size: 13px;
}
.notice button {
    margin-left: auto;
}
.notice.success {
    background: #eaf8ef;
    color: #187345;
}
.notice.error {
    background: #fff0ef;
    color: #b52e2e;
}
.tabs {
    display: flex;
    gap: 6px;
    border-bottom: 1px solid var(--color-border, #e5e7eb);
    margin-bottom: 17px;
}
.tabs button {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 12px 15px;
    margin-bottom: -1px;
    border-bottom: 2px solid transparent;
    color: var(--color-muted-foreground, #7a8495);
    font-size: 13px;
    font-weight: 650;
}
.tabs button.active {
    color: #047857;
    border-color: #047857;
    background: #ecfdf5;
    border-radius: 8px 8px 0 0;
}
.tabs button span {
    background: #f0f2f7;
    border-radius: 6px;
    padding: 2px 7px;
    font-size: 11px;
}
.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 18px;
}
.stats article {
    padding: 17px 18px;
    border: 1px solid var(--color-border, #e6e9ef);
    background: var(--color-card, #fff);
    border-radius: 13px;
    box-shadow: 0 2px 6px #16213b04;
}
.metric-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    color: var(--color-muted-foreground, #7a8495);
    font-size: 12px;
}
.metric-icon {
    width: 35px;
    height: 35px;
    display: grid;
    place-items: center;
    border-radius: 10px;
}
.metric-icon.blue {
    background: #edf3ff;
    color: #4169d8;
}
.metric-icon.teal {
    background: #e6f8f5;
    color: #159b88;
}
.metric-icon.amber {
    background: #fff4df;
    color: #bb7a13;
}
.metric-icon.violet {
    background: #f1eaff;
    color: #8051cf;
}
.stats article > strong {
    display: block;
    font-size: 24px;
    font-weight: 760;
    letter-spacing: -0.5px;
    margin-top: 8px;
}
.stats article > small {
    display: block;
    color: var(--color-muted-foreground, #8a93a2);
    font-size: 11px;
    margin-top: 3px;
}
.panel {
    border: 1px solid var(--color-border, #e4e7ed);
    border-radius: 14px;
    background: var(--color-card, #fff);
    overflow: hidden;
    box-shadow: 0 3px 12px #14203b05;
}
.panel-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 19px 20px;
    border-bottom: 1px solid var(--color-border, #e9ecf1);
}
.panel-head h2 {
    font-size: 15px;
    font-weight: 750;
    margin: 0;
}
.directory-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 14px 16px 12px;
    border-bottom: 1px solid var(--color-border, #edf0f4);
}
.directory-title {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 220px;
}
.directory-icon {
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    background: linear-gradient(145deg, #dff8ed, #effcf6);
    color: #059669;
}
.directory-title h2 {
    font-size: 14px;
    line-height: 1.35;
    font-weight: 750;
    margin: 0;
    color: var(--color-foreground, #172033);
}
.directory-title p {
    font-size: 11px;
    line-height: 1.45;
    color: var(--color-muted-foreground, #7a8495);
    margin: 3px 0 0;
}
.directory-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 7px;
    flex-wrap: wrap;
}
.directory-actions .btn {
    padding: 8px 10px;
    font-size: 11px;
}
.view-switch {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 3px;
    border: 1px solid var(--color-border, #e0e5eb);
    border-radius: 9px;
    background: var(--color-muted, #f8fafc);
}
.view-switch button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 7px 10px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 650;
    color: var(--color-muted-foreground, #748094);
}
.view-switch button.selected {
    background: #059669;
    color: white;
    box-shadow: 0 2px 5px #05966926;
}
.directory-filters {
    display: grid;
    grid-template-columns:
        minmax(230px, 1.8fr) repeat(2, minmax(115px, 0.55fr))
        auto;
    align-items: center;
    gap: 8px;
    padding: 11px 16px 14px;
}
.directory-filters .search {
    width: 100%;
    min-width: 0;
}
.directory-filters select {
    height: 35px;
    width: 100%;
    min-width: 0;
    padding: 0 10px;
    border: 1px solid var(--color-border, #e0e4eb);
    border-radius: 8px;
    background: var(--color-card, #fff);
    font-size: 11px;
    color: var(--color-foreground, #303849);
}
.clear-filters {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    min-height: 34px;
    padding: 0 8px;
    color: var(--color-muted-foreground, #7a8495);
    font-size: 11px;
    white-space: nowrap;
}
.clear-filters:hover {
    color: #047857;
}
.search {
    height: 35px;
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 0 10px;
    border: 1px solid var(--color-border, #e0e4eb);
    border-radius: 8px;
    min-width: 245px;
    color: #929aaa;
}
.search input {
    width: 100%;
    outline: none;
    background: transparent;
    border: 0;
    font-size: 12px;
    color: var(--color-foreground, #172033);
}
.search button {
    display: grid;
    place-items: center;
}
.panel-tools select {
    height: 35px;
    padding: 0 9px;
    border: 1px solid var(--color-border, #e0e4eb);
    border-radius: 8px;
    background: var(--color-card, #fff);
    font-size: 12px;
    color: var(--color-foreground, #303849);
}
.account-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    padding: 14px;
}
.account-card {
    min-width: 0;
    border: 1px solid var(--color-border, #e6eaf0);
    border-radius: 12px;
    padding: 14px;
    background: var(--color-card, #fff);
    transition:
        border-color 0.15s,
        box-shadow 0.15s;
}
.account-card:hover {
    border-color: #9bdcc3;
    box-shadow: 0 5px 16px #0f51320a;
}
.account-card-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 12px;
}
.account-avatar {
    width: 35px;
    height: 35px;
    display: grid;
    place-items: center;
    border-radius: 10px;
    background: #e9f9f1;
    color: #059669;
}
.account-card-name {
    display: block;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.account-card-contact {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-top: 13px;
    color: var(--color-muted-foreground, #7a8495);
    font-size: 11px;
    min-width: 0;
}
.account-card-contact span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.account-card-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-top: 13px;
    padding-top: 12px;
    border-top: 1px solid var(--color-border, #edf0f4);
}
.account-card-meta strong {
    font-size: 12px;
}
.account-card-actions {
    display: flex;
    justify-content: flex-end;
    gap: 5px;
    margin-top: 12px;
}
.grid-empty {
    grid-column: 1/-1;
}
.table-wrap {
    overflow-x: auto;
}
table {
    width: 100%;
    border-collapse: collapse;
    white-space: nowrap;
}
th {
    text-align: left;
    background: var(--color-muted, #f8f9fb);
    color: #7b8493;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.55px;
    font-weight: 750;
    padding: 12px 15px;
    border-bottom: 1px solid var(--color-border, #e8ebf0);
}
td {
    padding: 14px 15px;
    border-bottom: 1px solid var(--color-border, #edf0f4);
    font-size: 12px;
    vertical-align: middle;
}
tbody tr:last-child td {
    border-bottom: 0;
}
tbody tr:hover {
    background: var(--color-muted, #fafbfc);
}
td strong {
    font-size: 12px;
    font-weight: 650;
}
.entity-link {
    font-size: 12px;
    font-weight: 750;
    color: #059669;
    text-align: left;
}
.entity-link:hover {
    text-decoration: underline;
}
.subline {
    display: block;
    margin-top: 5px;
    font-size: 10px;
    color: #8b94a3;
}
.tier,
.status,
.link-chip {
    display: inline-flex;
    align-items: center;
    border-radius: 6px;
    padding: 4px 7px;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.05px;
}
.tier.standard {
    background: #f0f2f6;
    color: #626d7d;
}
.tier.silver {
    background: #edf2f7;
    color: #52677d;
}
.tier.gold {
    background: #fff3d9;
    color: #9c6a12;
}
.tier.platinum {
    background: #eee8ff;
    color: #7352b4;
}
.status.active,
.status.accepted {
    background: #e5f7ec;
    color: #197445;
}
.status.pending,
.status.draft,
.status.under_review {
    background: #fff4df;
    color: #9b6814;
}
.status.on_hold,
.status.rejected,
.status.expired,
.status.inactive {
    background: #ffeded;
    color: #b83a3a;
}
.status.sent {
    background: #e9efff;
    color: #355cc0;
}
.link-chip {
    background: #e8f7f3;
    color: #167a6a;
}
.link-chip.lead {
    background: #f0eaff;
    color: #7952bd;
}
.muted {
    color: #98a0ad;
    font-size: 11px;
}
.right {
    text-align: right;
}
.row-actions {
    display: flex;
    justify-content: flex-end;
    gap: 5px;
}
.icon-btn {
    width: 31px;
    height: 31px;
    border: 1px solid var(--color-border, #e6e9ef);
    border-radius: 8px;
    display: inline-grid;
    place-items: center;
    color: #7c8697;
    background: transparent;
    cursor: pointer;
}
.icon-btn.danger:hover {
    background: #fff0ef;
    color: #c03939;
    border-color: #f5c9c7;
}
.state,
.empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 45px 20px;
    color: #8a94a3;
    font-size: 12px;
}
.empty strong {
    color: var(--color-foreground, #263247);
    font-size: 14px;
}
.pagination {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 14px 19px;
    border-top: 1px solid var(--color-border, #e9ecf1);
    color: #8a94a3;
    font-size: 11px;
}
.pagination > div {
    display: flex;
    align-items: center;
    gap: 10px;
}
.pagination .btn {
    padding: 6px 10px;
}
.overlay {
    position: fixed;
    inset: 0;
    z-index: 1000;
    background: #11182780;
    backdrop-filter: blur(4px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}
.modal {
    width: min(680px, 100%);
    max-height: 92vh;
    overflow: auto;
    background: var(--color-card, #fff);
    border: 1px solid var(--color-border, #e4e8ef);
    border-radius: 17px;
    box-shadow: 0 25px 90px #0c173333;
    padding: 22px;
}
.modal.wide {
    width: min(960px, 100%);
}
.modal-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 15px;
    padding-bottom: 17px;
    margin-bottom: 18px;
    border-bottom: 1px solid var(--color-border, #e9ecf1);
}
.modal-head h2 {
    font-size: 20px;
    font-weight: 760;
    letter-spacing: -0.4px;
    margin: 4px 0;
}
.modal-head p {
    font-size: 12px;
    color: #828c9c;
    margin: 0;
}
.eyebrow {
    font-size: 9px;
    letter-spacing: 1.1px;
    font-weight: 800;
    color: #526dcc;
}
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}
.field {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 0;
}
.field > span {
    font-size: 11px;
    font-weight: 700;
    color: #566174;
}
.field input,
.field select,
.field textarea {
    width: 100%;
    border: 1px solid var(--color-border, #dfe4eb);
    border-radius: 8px;
    padding: 9px 10px;
    background: var(--color-background, #fff);
    color: var(--color-foreground, #273348);
    font-size: 12px;
    outline: none;
}
.field input:focus,
.field select:focus,
.field textarea:focus {
    border-color: #718be1;
    box-shadow: 0 0 0 3px #4169d812;
}
.field-error {
    font-size: 10px;
    color: #c03939;
}
.span2 {
    grid-column: span 2;
}
.section-label {
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.65px;
    text-transform: uppercase;
    color: #7a8494;
    padding-top: 12px;
    border-top: 1px solid var(--color-border, #edf0f4);
}
.optional {
    font-weight: 500;
    text-transform: none;
    letter-spacing: 0;
}
.modal-foot {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 8px;
    padding-top: 18px;
    margin-top: 19px;
    border-top: 1px solid var(--color-border, #e9ecf1);
}
.quote-lines {
    display: flex;
    flex-direction: column;
    gap: 11px;
}
.quote-line {
    display: grid;
    grid-template-columns: 1.25fr 1.5fr 0.8fr 0.55fr 0.8fr 0.65fr 30px;
    gap: 8px;
    align-items: end;
    padding: 12px;
    background: var(--color-muted, #f8f9fb);
    border: 1px solid var(--color-border, #eaedf2);
    border-radius: 10px;
}
.quote-line .field > span {
    font-size: 10px;
}
.quote-line .field input,
.quote-line .field select {
    padding: 8px 7px;
    font-size: 11px;
}
.remove-line {
    margin-bottom: 1px;
}
.quote-total {
    display: flex;
    justify-content: flex-end;
    gap: 35px;
    padding: 14px 16px;
    background: #f3f6ff;
    border: 1px solid #e0e8ff;
    border-radius: 10px;
}
.quote-total div {
    display: flex;
    flex-direction: column;
    gap: 5px;
}
.quote-total span {
    font-size: 10px;
    color: #64748b;
}
.quote-total strong {
    font-size: 17px;
    color: #047857;
}
.detail-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 17px;
}
.detail-grid > div {
    min-width: 0;
}
.detail-grid > div > span {
    display: block;
    font-size: 10px;
    color: #8791a1;
    margin-bottom: 5px;
}
.detail-grid > div > strong {
    font-size: 12px;
    font-weight: 700;
    overflow-wrap: anywhere;
}
.detail-grid p {
    font-size: 12px;
    color: #6d7787;
    line-height: 1.6;
    margin: 0;
}
.detail-grid small {
    display: block;
    color: #8b94a3;
    font-size: 10px;
    margin-top: 4px;
}
.mini-quotes {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.mini-quotes > div {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 9px;
    border: 1px solid var(--color-border, #eaedf2);
    border-radius: 8px;
}
.mini-quotes > div strong {
    flex: 1;
}
.mini-quotes > div span {
    font-size: 10px;
}
.total-amount {
    color: #059669;
    font-size: 16px !important;
}
.confirm {
    width: min(430px, 100%);
    text-align: center;
    padding: 28px;
}
.confirm-icon {
    width: 48px;
    height: 48px;
    border-radius: 14px;
    background: #fff2df;
    color: #b77b18;
    display: grid;
    place-items: center;
    margin: 0 auto 12px;
}
.confirm h2 {
    font-size: 18px;
    font-weight: 750;
}
.confirm p {
    font-size: 12px;
    color: #7e8797;
    line-height: 1.65;
}
.confirm .modal-foot {
    justify-content: center;
}
.danger-btn {
    background: #c63838;
    border-color: #c63838;
    color: #fff;
}
@media (max-width: 1100px) {
    .panel-head {
        align-items: flex-start;
        flex-direction: column;
    }
    .panel-tools {
        width: 100%;
    }
    .directory-head {
        align-items: flex-start;
        flex-direction: column;
    }
    .directory-actions {
        width: 100%;
        justify-content: flex-start;
    }
    .directory-filters {
        grid-template-columns:
            minmax(180px, 1fr) repeat(2, minmax(110px, 0.55fr))
            auto;
    }
    .account-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .search {
        flex: 1;
    }
    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .quote-line {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .remove-line {
        justify-self: end;
    }
    .head-actions {
        flex-wrap: wrap;
        justify-content: flex-end;
    }
}
@media (min-width: 701px) and (max-width: 980px) {
    .b2b-dialog .detail-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }
}
@media (max-width: 700px) {
    :global(.erp-content:has(.b2b-page)) {
        padding: 12px !important;
    }
    .b2b-page {
        padding: 0;
    }
    .page-head {
        align-items: flex-start;
        flex-direction: column;
    }
    .head-actions {
        width: 100%;
        justify-content: flex-start;
    }
    .head-actions .btn {
        flex: 1;
    }
    .stats {
        gap: 9px;
    }
    .stats article {
        padding: 13px;
    }
    .stats article > strong {
        font-size: 19px;
    }
    .title-line h1 {
        font-size: 20px;
    }
    .panel-tools {
        align-items: stretch;
    }
    .directory-head {
        padding: 12px;
    }
    .directory-filters {
        grid-template-columns: 1fr 1fr;
        padding: 10px 12px 12px;
    }
    .directory-filters .search {
        grid-column: 1/-1;
        min-width: 0;
    }
    .directory-filters select {
        min-width: 0;
    }
    .clear-filters {
        justify-content: flex-start;
    }
    .directory-actions .btn {
        flex: 1;
    }
    .view-switch {
        flex: 1;
    }
    .view-switch button {
        flex: 1;
    }
    .account-grid {
        grid-template-columns: 1fr;
        padding: 12px;
    }
    .search {
        min-width: 100%;
    }
    .panel-tools select {
        flex: 1;
        min-width: 0;
    }
    .form-grid,
    .detail-grid {
        grid-template-columns: 1fr;
    }
    .span2 {
        grid-column: span 1;
    }
    .modal {
        padding: 16px;
    }
    .pagination {
        align-items: flex-start;
        flex-direction: column;
    }
    .quote-total {
        justify-content: space-between;
        gap: 12px;
    }
    .tabs button {
        padding: 11px 9px;
        font-size: 12px;
    }
}

/* B2B modal system — aligned with Sales / Products / Customers / Inventory */
.b2b-overlay {
    position: fixed;
    z-index: 1000;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 22px;
    overflow-y: auto;
    background: rgb(10 20 34 / 54%);
    backdrop-filter: blur(7px);
    -webkit-backdrop-filter: blur(7px);
}
.b2b-dialog.modal {
    display: flex;
    flex-direction: column;
    width: min(760px, 100%);
    max-height: min(92dvh, 920px);
    min-height: 0;
    overflow: hidden;
    padding: 0;
    border: 1px solid #e3eaf0;
    border-radius: 20px;
    background: #fff;
    box-shadow: 0 30px 90px rgb(8 24 40 / 28%), 0 4px 14px rgb(8 24 40 / 8%);
    color: #243247;
}
.b2b-dialog.modal.wide {
    width: min(1000px, 100%);
}
.b2b-dialog .modal-head {
    position: relative;
    z-index: 2;
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    gap: 14px;
    margin: 0;
    padding: 21px 24px;
    border-bottom: 1px solid #e9eef3;
    background: linear-gradient(115deg, #f7fbf9 0%, #fff 66%);
}
.b2b-modal-heading-icon {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    border: 1px solid #cceee1;
    border-radius: 13px;
    background: #ecfaf4;
    color: #078b68;
}
.b2b-dialog .modal-head > div {
    flex: 1;
    min-width: 0;
}
.b2b-dialog .modal-head h2 {
    margin: 4px 0 3px;
    color: #172536;
    font-size: 21px;
    font-weight: 760;
    letter-spacing: -.035em;
    line-height: 1.25;
}
.b2b-dialog .modal-head p {
    margin: 0;
    color: #8290a0;
    font-size: 12px;
    line-height: 1.55;
}
.b2b-dialog .eyebrow {
    color: #078b68;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.15px;
}
.b2b-dialog .icon-btn {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    border: 1px solid #e3e9ee;
    border-radius: 11px;
    background: #fff;
    color: #667487;
    transition: .18s ease;
}
.b2b-dialog .icon-btn:hover {
    border-color: #b8e5d5;
    background: #f0fbf6;
    color: #078b68;
}
.b2b-dialog > form {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    min-height: 0;
    overflow: auto;
    overscroll-behavior: contain;
    padding: 21px 24px 0;
}
.b2b-dialog > form .modal-foot {
    position: sticky;
    z-index: 1;
    bottom: 0;
    flex: 0 0 auto;
    margin: 20px -24px 0;
    padding: 15px 24px calc(15px + env(safe-area-inset-bottom));
    border-top: 1px solid #e9eef3;
    background: rgb(255 255 255 / 96%);
    backdrop-filter: blur(12px);
}
.b2b-dialog:not(:has(> form)) {
    overflow: hidden;
    overscroll-behavior: contain;
}
.b2b-dialog:not(:has(> form)) .modal-head {
    position: relative;
    top: auto;
}
.b2b-dialog .detail-grid {
    display: grid;
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overflow-x: hidden;
    overscroll-behavior: contain;
    scrollbar-gutter: stable;
    padding: 22px 24px;
    align-content: start;
}
.b2b-dialog .detail-grid > div {
    padding: 14px 15px;
    border: 1px solid #e9eef2;
    border-radius: 13px;
    background: #fbfcfd;
}
.b2b-dialog .detail-grid > div > span {
    color: #8491a0;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .035em;
    text-transform: uppercase;
}
.b2b-dialog .detail-grid > div > strong {
    color: #26364a;
    font-size: 12px;
    line-height: 1.55;
}
.b2b-dialog .modal-foot {
    position: sticky;
    bottom: 0;
    display: flex;
    flex: 0 0 auto;
    justify-content: flex-end;
    gap: 9px;
    margin: 0;
    padding: 15px 24px calc(15px + env(safe-area-inset-bottom));
    border-top: 1px solid #e9eef3;
    background: rgb(255 255 255 / 96%);
    backdrop-filter: blur(12px);
}
.b2b-dialog .btn {
    min-height: 40px;
    border-radius: 10px;
    font-weight: 700;
    transition: .18s ease;
}
.b2b-dialog .btn.primary {
    background: linear-gradient(135deg, #078b68, #0ca77a);
    box-shadow: 0 6px 16px rgb(8 145 105 / 16%);
}
.b2b-dialog .btn.primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 9px 20px rgb(8 145 105 / 22%);
}
.b2b-dialog .field input,
.b2b-dialog .field select,
.b2b-dialog .field textarea {
    min-height: 41px;
    border: 1px solid #dfe7ed;
    border-radius: 10px;
    background: #fff;
    transition: border-color .16s ease, box-shadow .16s ease;
}
.b2b-dialog .field input:focus,
.b2b-dialog .field select:focus,
.b2b-dialog .field textarea:focus {
    border-color: #31a987;
    box-shadow: 0 0 0 3px rgb(16 163 127 / 12%);
}
.b2b-dialog .section-label {
    color: #647487;
}
.b2b-dialog .quote-line {
    border-radius: 12px;
    border-color: #e7edf1;
    background: #f8fafb;
}
.b2b-dialog .quote-total {
    border-color: #cceee1;
    border-radius: 13px;
    background: #effaf5;
}
.b2b-confirm-dialog {
    width: min(470px, 100%) !important;
    padding: 27px !important;
    text-align: center;
}
.b2b-confirm-dialog .confirm-icon {
    width: 54px;
    height: 54px;
    margin: 0 auto 14px;
    border: 1px solid #f4dfb7;
    border-radius: 16px;
    background: #fff8e9;
    color: #b7791f;
}
.b2b-confirm-dialog h2 {
    margin: 0 0 8px;
    color: #1d2b3c;
    font-size: 20px;
    letter-spacing: -.03em;
}
.b2b-confirm-dialog > p {
    margin: 0;
    color: #788697;
    font-size: 12px;
    line-height: 1.65;
}
.b2b-confirm-dialog .modal-foot {
    justify-content: center;
    margin: 20px -27px -27px;
    padding: 15px 20px 22px;
}
.b2b-toast {
    position: fixed;
    z-index: 999999999;
    top: max(18px, env(safe-area-inset-top));
    right: max(18px, env(safe-area-inset-right));
    display: flex;
    align-items: center;
    gap: 11px;
    width: min(410px, calc(100vw - 32px));
    min-height: 62px;
    padding: 12px 13px;
    border: 1px solid #dce8e2;
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 18px 50px rgb(15 35 28 / 17%), 0 3px 10px rgb(15 35 28 / 7%);
    color: #26364a;
}
.b2b-toast.success { border-left: 4px solid #0a9b70; }
.b2b-toast.error { border-left: 4px solid #dc5656; }
.b2b-toast-icon {
    display: grid;
    place-items: center;
    width: 35px;
    height: 35px;
    flex: 0 0 35px;
    border-radius: 11px;
    background: #eaf9f2;
    color: #078b68;
}
.b2b-toast.error .b2b-toast-icon {
    background: #fff0ef;
    color: #c34444;
}
.b2b-toast-message {
    flex: 1;
    color: #334155;
    font-size: 12px;
    font-weight: 650;
    line-height: 1.5;
}
.b2b-toast > button {
    display: grid;
    place-items: center;
    width: 29px;
    height: 29px;
    flex: 0 0 29px;
    border: 0;
    border-radius: 8px;
    background: transparent;
    color: #8995a4;
    cursor: pointer;
}
.b2b-toast > button:hover { background: #f1f5f4; color: #344256; }
.b2b-toast-enter-active,
.b2b-toast-leave-active { transition: opacity .2s ease, transform .2s ease; }
.b2b-toast-enter-from,
.b2b-toast-leave-to { opacity: 0; transform: translate3d(18px, -8px, 0); }
.b2b-toast-leave-active { position: fixed; }
@media (max-width: 700px) {
    .b2b-overlay { align-items: flex-end; padding: 8px; }
    .b2b-dialog.modal,
    .b2b-dialog.modal.wide {
        width: 100%;
        max-height: 94dvh;
        border-radius: 18px 18px 12px 12px;
    }
    .b2b-dialog .modal-head { padding: 16px; }
    .b2b-modal-heading-icon { width: 39px; height: 39px; flex-basis: 39px; }
    .b2b-dialog > form { padding: 16px 16px 0; }
    .b2b-dialog > form .modal-foot {
        margin-right: -16px;
        margin-left: -16px;
        padding-right: 16px;
        padding-left: 16px;
    }
    .b2b-dialog .detail-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 10px;
        padding: 16px;
        -webkit-overflow-scrolling: touch;
    }
    .b2b-dialog .detail-grid > div.span2 { grid-column: auto; }
    .b2b-dialog .modal-foot { padding-right: 16px; padding-left: 16px; }
    .b2b-confirm-dialog { padding: 22px !important; }
    .b2b-confirm-dialog .modal-foot { margin: 18px -22px -22px; }
    .b2b-toast { top: 12px; right: 12px; width: calc(100vw - 24px); }
}

</style>
