<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import Swal from 'sweetalert2';
import { Head, Link } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import { useAuthorization } from '@/composables/useAuthorization';

type TaxTab = 'overview' | 'rates' | 'calculator' | 'reports';
interface Props { userName?: string; userEmail?: string; initialTab?: TaxTab }
interface TaxRate {
    id: number; code: string; name: string; rate_percent: string; tax_behavior: 'inclusive' | 'exclusive';
    product_category_id: number | null; category?: { id: number; name: string } | null;
    is_default: boolean; is_active: boolean; effective_from: string; effective_to: string | null;
    description?: string | null; financial_account?: { id: number; code: string; name: string } | null;
}
interface Category { id: number; name: string }
interface TaxOrder {
    id: number; order_number: string; subtotal: string; discount_total: string; tax_total: string;
    grand_total: string; created_at: string; location?: { name: string } | null; customer?: { name: string } | null;
}
interface Overview {
    active_rates: number; default_rate: TaxRate | null; tax_collected_month: string;
    taxable_sales_month: string; taxed_orders_month: number; recent_orders: TaxOrder[];
    payable_account?: { id: number; code: string; name: string } | null;
}
interface TaxCalculation {
    taxable_amount: string; tax_amount: string; total: string; behavior: string; rate_percent: string;
    rate: { id: number; code: string; name: string; rate_percent: string; tax_behavior: string };
}
const props = withDefaults(defineProps<Props>(), { userName: '', userEmail: '', initialTab: 'overview' });
const { can } = useAuthorization();
const tab = ref<TaxTab>(props.initialTab);
watch(() => props.initialTab, value => { tab.value = value; });
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const success = ref('');
const overview = ref<Overview | null>(null);
const rates = ref<TaxRate[]>([]);
const categories = ref<Category[]>([]);
const reports = ref<TaxOrder[]>([]);
const reportSummary = ref({ orders: 0, taxable_sales: '0.00', tax_collected: '0.00' });
const reportMeta = ref({ current_page: 1, last_page: 1, per_page: 15, total: 0 });
const breakdown = ref<Array<{rate_code:string;rate_name:string;rate_percent:string;tax_behavior:string;order_count:number;taxable_amount:string;tax_amount:string}>>([]);
const search = ref('');
const reportFrom = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1).toISOString().slice(0, 10));
const reportTo = ref(new Date().toISOString().slice(0, 10));
const rateModal = ref(false);
const archiveModal = ref(false);
const editingRate = ref<TaxRate | null>(null);
const archivingRate = ref<TaxRate | null>(null);
const calculatorLoading = ref(false);
const calculation = ref<TaxCalculation | null>(null);
const calculatorForm = reactive({ rate_id: '', amount: '1000.00', discount: '0.00' });
const form = reactive({
    code: '', name: '', rate_percent: '5.0000', tax_behavior: 'exclusive' as 'inclusive' | 'exclusive',
    product_category_id: '', is_default: false, is_active: true,
    effective_from: new Date().toISOString().slice(0, 10), effective_to: '', description: '',
});
const routeMap: Record<TaxTab, string> = {
    overview: '/backend/sales-tax',
    rates: '/backend/sales-tax/rates',
    calculator: '/backend/sales-tax/calculator',
    reports: '/backend/sales-tax/reports',
};
const pageTitle = computed(() => ({
    overview: 'Tax Overview', rates: 'Tax Rates', calculator: 'Tax Calculator', reports: 'Tax Reports',
}[tab.value]));
const filteredRates = computed(() => {
    const term = search.value.trim().toLowerCase();
    return rates.value.filter(rate => !term || [rate.name, rate.code, rate.category?.name ?? ''].some(v => v.toLowerCase().includes(term)));
});
const currentMonthLabel = computed(() => new Intl.DateTimeFormat('en', { month: 'long', year: 'numeric' }).format(new Date()));
function money(value: string | number): string {
    return `BDT ${Number(value || 0).toLocaleString('en-BD', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
function dateLabel(value?: string | null): string {
    if (!value) return 'No end date';
    const parsed = new Date(`${value.slice(0, 10)}T00:00:00`);
    return Number.isNaN(parsed.getTime()) ? value : new Intl.DateTimeFormat('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }).format(parsed);
}
function localToday(): string {
    const date = new Date();
    return `${date.getFullYear()}-${String(date.getMonth()+1).padStart(2,'0')}-${String(date.getDate()).padStart(2,'0')}`;
}
function isRateEffective(rate: TaxRate): boolean {
    const today = localToday();
    return rate.is_active && rate.effective_from <= today && (!rate.effective_to || rate.effective_to >= today);
}
function rateStatus(rate: TaxRate): string {
    if (!rate.is_active) return 'Archived';
    const today = localToday();
    if (rate.effective_from > today) return 'Scheduled';
    if (rate.effective_to && rate.effective_to < today) return 'Expired';
    return 'Active';
}
const availableCalculatorRates = computed(() => rates.value.filter(isRateEffective));
function csrf(): string {
    return decodeURIComponent(document.cookie.split('; ').find(row => row.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
}
async function api<T>(url: string, options: RequestInit = {}): Promise<T> {
    const response = await fetch(url, {
        credentials: 'same-origin', ...options,
        headers: {
            Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest',
            ...(options.body ? { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': csrf() } : {}),
            ...options.headers,
        },
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const validation = Object.values(payload.errors ?? {}).flat().join(' ');
        throw new Error(payload.message || validation || `Request failed (${response.status})`);
    }
    return payload as T;
}
const taxToast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 3200,
    timerProgressBar: true,
    heightAuto: false,
    customClass: { popup: 'madina-swal-toast' },
});
function showTaxAlert(message: string, type: 'success' | 'error' | 'warning' = 'error'): void {
    void taxToast.fire({
        icon: type,
        title: type === 'success' ? 'Success' : type === 'warning' ? 'Attention' : 'Something went wrong',
        text: message,
    });
}
async function loadOverview(): Promise<void> {
    const result = await api<{data: Overview}>('/api/v1/backend/sales-tax/overview');
    overview.value = result.data;
}
async function loadRates(): Promise<void> {
    const result = await api<{data:{rates:TaxRate[];categories:Category[]}}>('/api/v1/backend/sales-tax/rates');
    rates.value = result.data.rates;
    categories.value = result.data.categories;
    if (!calculatorForm.rate_id) {
        const defaultRate = rates.value.find(rate => rate.is_default && isRateEffective(rate)) ?? rates.value.find(isRateEffective);
        if (defaultRate) calculatorForm.rate_id = String(defaultRate.id);
    }
}
async function loadReports(page = 1): Promise<void> {
    const params = new URLSearchParams();
    if (reportFrom.value) params.set('from', reportFrom.value);
    if (reportTo.value) params.set('to', reportTo.value);
    params.set('page', String(page));
    const result = await api<{data:TaxOrder[];meta:typeof reportMeta.value;summary:typeof reportSummary.value;breakdown:typeof breakdown.value}>(
        `/api/v1/backend/sales-tax/reports?${params.toString()}`,
    );
    reports.value = result.data;
    reportMeta.value = result.meta;
    reportSummary.value = result.summary;
    breakdown.value = result.breakdown;
}
async function load(): Promise<void> {
    loading.value = true; error.value = '';
    try {
        if (tab.value === 'overview') await Promise.all([loadOverview(), loadRates()]);
        else if (tab.value === 'rates' || tab.value === 'calculator') await loadRates();
        else await Promise.all([loadReports(), loadRates()]);
    } catch (e) { await showTaxAlert(e instanceof Error ? e.message : 'Unable to load sales tax data.'); }
    finally { loading.value = false; }
}
watch(() => form.product_category_id, value => { if (value) form.is_default = false; });
function resetForm(): void {
    Object.assign(form, {
        code: '', name: '', rate_percent: '5.0000', tax_behavior: 'exclusive',
        product_category_id: '', is_default: false, is_active: true,
        effective_from: new Date().toISOString().slice(0, 10), effective_to: '', description: '',
    });
}
function openCreate(): void { error.value = ''; editingRate.value = null; resetForm(); rateModal.value = true; }
function openEdit(rate: TaxRate): void {
    editingRate.value = rate;
    Object.assign(form, {
        code: rate.code, name: rate.name, rate_percent: String(rate.rate_percent),
        tax_behavior: rate.tax_behavior, product_category_id: rate.product_category_id ? String(rate.product_category_id) : '',
        is_default: rate.is_default, is_active: rate.is_active, effective_from: rate.effective_from,
        effective_to: rate.effective_to ?? '', description: rate.description ?? '',
    });
    rateModal.value = true;
}
function closeModals(): void {
    if (saving.value) return;
    rateModal.value = false; archiveModal.value = false;
}
function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && (rateModal.value || archiveModal.value)) {
        event.preventDefault(); closeModals();
    }
}
watch([rateModal, archiveModal], ([a, b]) => { document.body.style.overflow = a || b ? 'hidden' : ''; });
async function saveRate(): Promise<void> {
    saving.value = true; error.value = ''; success.value = '';
    try {
        const payload = {
            ...form,
            code: form.code.trim().toUpperCase(),
            product_category_id: form.product_category_id || null,
            effective_to: form.effective_to || null,
        };
        const wasEditing = !!editingRate.value;
        if (wasEditing) {
            await api(`/api/v1/backend/sales-tax/rates/${editingRate.value!.id}`, { method: 'PUT', body: JSON.stringify(payload) });
        } else {
            await api('/api/v1/backend/sales-tax/rates', { method: 'POST', body: JSON.stringify(payload) });
        }
        // Close immediately after the server confirms persistence; do not wait for
        // a blocking alert or secondary list/overview requests.
        rateModal.value = false;
        saving.value = false;
        showTaxAlert(wasEditing ? 'Tax rate updated successfully.' : 'Tax rate created successfully.', 'success');
        void loadRates().then(() => {
            if (tab.value === 'overview') return loadOverview();
        }).catch(e => showTaxAlert(e instanceof Error ? e.message : 'Saved, but the list could not refresh.', 'warning'));
    } catch (e) { showTaxAlert(e instanceof Error ? e.message : 'Unable to save tax rate.'); }
    finally { saving.value = false; }
}
function askArchive(rate: TaxRate): void { error.value = ''; archivingRate.value = rate; archiveModal.value = true; }
async function archiveRate(): Promise<void> {
    if (!archivingRate.value) return;
    saving.value = true; error.value = '';
    try {
        await api(`/api/v1/backend/sales-tax/rates/${archivingRate.value.id}/archive`, { method: 'POST', body: '{}' });
        archiveModal.value = false; await showTaxAlert('Tax rate archived. Historical order tax snapshots remain unchanged.', 'success');
        await loadRates();
        if (tab.value === 'overview') await loadOverview();
    } catch (e) { await showTaxAlert(e instanceof Error ? e.message : 'Unable to archive tax rate.'); }
    finally { saving.value = false; }
}
async function deleteRate(rate: TaxRate): Promise<void> {
    const confirmation = await Swal.fire({
        icon: 'warning',
        title: 'Delete tax rate?',
        text: `“${rate.name}” (${rate.code}) will be permanently removed. Historical order tax snapshots will be preserved.`,
        showCancelButton: true,
        confirmButtonText: 'Yes, delete rate',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusCancel: true,
        heightAuto: false,
        customClass: { popup: 'madina-swal-popup', confirmButton: 'madina-swal-danger', cancelButton: 'madina-swal-cancel' },
    });
    if (!confirmation.isConfirmed) return;

    try {
        await api(`/api/v1/backend/sales-tax/rates/${rate.id}`, { method: 'DELETE' });
        rates.value = rates.value.filter(item => item.id !== rate.id);
        if (overview.value?.default_rate?.id === rate.id) overview.value.default_rate = null;
        showTaxAlert('Tax rate deleted. Historical order tax snapshots were preserved.', 'success');
        if (tab.value === 'overview') {
            void loadOverview().catch(e => showTaxAlert(e instanceof Error ? e.message : 'Deleted, but overview could not refresh.', 'warning'));
        }
    } catch (e) {
        showTaxAlert(e instanceof Error ? e.message : 'Unable to delete tax rate.');
    }
}
async function calculate(): Promise<void> {
    calculatorLoading.value = true; error.value = ''; calculation.value = null;
    try {
        const result = await api<{data:TaxCalculation}>('/api/v1/backend/sales-tax/calculate', {
            method: 'POST', body: JSON.stringify(calculatorForm),
        });
        calculation.value = result.data;
    } catch (e) { await showTaxAlert(e instanceof Error ? e.message : 'Unable to calculate tax.'); }
    finally { calculatorLoading.value = false; }
}
async function refresh(): Promise<void> { success.value = ''; await load(); }
onMounted(() => { window.addEventListener('keydown', onKeydown); load(); });
onBeforeUnmount(() => { window.removeEventListener('keydown', onKeydown); document.body.style.overflow = ''; });
</script>

<template>
    <Head :title="`${pageTitle} | Sales Tax Rates`" />
    <ErpLayout :user-name="userName" :user-email="userEmail">
        <main class="sales-tax-page">
            <header class="tax-page-heading">
                <div class="tax-heading-copy">
                    <div class="tax-heading-icon"><Icon name="receipt-tax" :size="25" /></div>
                    <div>
                        <p class="tax-eyebrow">TAX MANAGEMENT</p>
                        <h1>Sales Tax Rates</h1>
                        <p class="tax-subtitle">Configure tax rules, calculate sales tax and reconcile tax collected from orders.</p>
                    </div>
                </div>
                <div class="tax-heading-actions">
                    <span class="tax-account-chip"><Icon name="building-bank" :size="15" /> Sales Tax Payable · 2200</span>
                    <button v-if="can('system.sales.tax.manage')" class="tax-button tax-button-primary" type="button" @click="openCreate">
                        <Icon name="circle-plus" :size="16" /> New tax rate
                    </button>
                </div>
            </header>

            <nav class="tax-tabs" aria-label="Sales tax sections">
                <div class="tax-tabs-list" role="list">
                    <Link v-for="item in [
                        {id:'overview',label:'Tax Overview',icon:'chart-bar'},
                        {id:'rates',label:'Tax Rates',icon:'percentage'},
                        {id:'calculator',label:'Tax Calculator',icon:'calculator'},
                        {id:'reports',label:'Tax Reports',icon:'file-chart'},
                    ]" :key="item.id" :href="routeMap[item.id as TaxTab]" class="tax-tab"
                        :class="{active:tab===item.id}" :aria-current="tab===item.id ? 'page' : undefined">
                        <span class="tax-tab-icon"><Icon :name="item.icon" :size="17" /></span>
                        <span class="tax-tab-label">{{ item.label }}</span>
                        <span v-if="tab===item.id" class="tax-tab-active-mark" aria-hidden="true"></span>
                    </Link>
                </div>
                <button class="tax-icon-button tax-tabs-refresh" type="button" :disabled="loading" aria-label="Refresh sales tax data" title="Refresh data" @click="refresh">
                    <Icon name="refresh-dot" :size="17" />
                </button>
            </nav>

            <div v-if="error && !rateModal && !archiveModal" class="tax-alert tax-alert-error" role="alert">
                <Icon name="alert-circle" :size="18" /><span>{{ error }}</span>
                <button type="button" aria-label="Dismiss error" @click="error=''"><Icon name="circle-x" :size="16" /></button>
            </div>
            <div v-if="success" class="tax-alert tax-alert-success" role="status">
                <Icon name="circle-check" :size="18" /><span>{{ success }}</span>
                <button type="button" aria-label="Dismiss message" @click="success=''"><Icon name="circle-x" :size="16" /></button>
            </div>

            <section v-if="loading" class="tax-loading" aria-live="polite">
                <span class="tax-spinner"></span> Loading sales tax records…
            </section>

            <template v-else-if="tab==='overview'">
                <section class="tax-metric-grid">
                    <article class="tax-metric-card">
                        <div class="tax-metric-top"><span>Tax collected · {{ currentMonthLabel }}</span><span class="tax-metric-icon green"><Icon name="building-bank" :size="17" /></span></div>
                        <strong>{{ money(overview?.tax_collected_month ?? '0') }}</strong>
                        <small>Recorded tax from sales orders</small>
                    </article>
                    <article class="tax-metric-card">
                        <div class="tax-metric-top"><span>Taxable sales</span><span class="tax-metric-icon blue"><Icon name="receipt-2" :size="17" /></span></div>
                        <strong>{{ money(overview?.taxable_sales_month ?? '0') }}</strong>
                        <small>After order and line discounts</small>
                    </article>
                    <article class="tax-metric-card">
                        <div class="tax-metric-top"><span>Taxed orders</span><span class="tax-metric-icon violet"><Icon name="shopping-bag" :size="17" /></span></div>
                        <strong>{{ overview?.taxed_orders_month ?? 0 }}</strong>
                        <small>Orders with a saved tax amount</small>
                    </article>
                    <article class="tax-metric-card">
                        <div class="tax-metric-top"><span>Active tax rates</span><span class="tax-metric-icon amber"><Icon name="chart-dots" :size="17" /></span></div>
                        <strong>{{ overview?.active_rates ?? 0 }}</strong>
                        <small>Includes category-specific rules</small>
                    </article>
                </section>

                <section class="tax-overview-grid">
                    <article class="tax-panel tax-default-panel">
                        <div class="tax-panel-heading">
                            <div><p class="tax-eyebrow">CURRENT CONFIGURATION</p><h2>Default tax rule</h2></div>
                            <span class="tax-status" :class="overview?.default_rate ? 'is-active' : 'is-muted'">{{ overview?.default_rate ? 'Active' : 'Not configured' }}</span>
                        </div>
                        <template v-if="overview?.default_rate">
                            <div class="tax-default-rate">
                                <strong>{{ Number(overview.default_rate.rate_percent).toLocaleString('en-BD') }}%</strong>
                                <span>{{ overview.default_rate.name }}</span>
                            </div>
                            <div class="tax-detail-row"><span>Rate code</span><strong>{{ overview.default_rate.code }}</strong></div>
                            <div class="tax-detail-row"><span>Calculation</span><strong>{{ overview.default_rate.tax_behavior==='inclusive' ? 'Tax inclusive' : 'Tax exclusive' }}</strong></div>
                            <div class="tax-detail-row"><span>Effective from</span><strong>{{ dateLabel(overview.default_rate.effective_from) }}</strong></div>
                            <button v-if="can('system.sales.tax.manage')" class="tax-text-action" type="button" @click="openEdit(overview.default_rate)">Manage default rate <Icon name="arrow-up-right" :size="15" /></button>
                        </template>
                        <div v-else class="tax-empty-inline">
                            <Icon name="info-circle" :size="20" />
                            <p>No global default rate is configured. Only products matching an active category-specific rate will be taxed.</p>
                            <button v-if="can('system.sales.tax.manage')" class="tax-button tax-button-primary" type="button" @click="openCreate">Create default rate</button>
                        </div>
                    </article>
                    <article class="tax-panel">
                        <div class="tax-panel-heading"><div><p class="tax-eyebrow">LEDGER MAPPING</p><h2>Tax liability account</h2></div><span class="tax-ledger-icon"><Icon name="file-text" :size="19" /></span></div>
                        <div class="tax-account-number">2200</div>
                        <h3>{{ overview?.payable_account?.name ?? 'Sales Tax Payable' }}</h3>
                        <p class="tax-panel-muted">Tax collected is tracked against this liability account during sales revenue recognition.</p>
                        <div class="tax-ledger-note"><Icon name="shield-check" :size="16" /> System-managed accounting mapping</div>
                    </article>
                </section>

                <section class="tax-panel">
                    <div class="tax-panel-heading">
                        <div><p class="tax-eyebrow">LATEST ACTIVITY</p><h2>Recently taxed orders</h2></div>
                        <Link href="/backend/sales-tax/reports" class="tax-text-action">View tax reports <Icon name="arrow-up-right" :size="15" /></Link>
                    </div>
                    <div class="tax-table-wrap">
                        <table class="tax-table">
                            <thead><tr><th>Order</th><th>Customer</th><th>Location</th><th>Taxable total</th><th>Tax amount</th><th>Order total</th><th>Date</th></tr></thead>
                            <tbody>
                                <tr v-for="order in overview?.recent_orders ?? []" :key="order.id">
                                    <td><strong>{{ order.order_number }}</strong></td><td>{{ order.customer?.name ?? 'Guest customer' }}</td>
                                    <td>{{ order.location?.name ?? '—' }}</td><td>{{ money(Number(order.subtotal)-Number(order.discount_total)) }}</td>
                                    <td class="tax-amount">{{ money(order.tax_total) }}</td><td>{{ money(order.grand_total) }}</td><td>{{ dateLabel(order.created_at) }}</td>
                                </tr>
                                <tr v-if="!(overview?.recent_orders?.length)"><td colspan="7" class="tax-empty-cell">No taxed orders recorded yet. Tax will be calculated for new orders when an applicable rate is active.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>

            <template v-else-if="tab==='rates'">
                <section class="tax-panel">
                    <div class="tax-panel-heading tax-rates-heading">
                        <div><p class="tax-eyebrow">RULE LIBRARY</p><h2>Tax rate configuration</h2><p class="tax-panel-muted">Rates are snapshotted on each order so historical tax values never change when a rule is edited.</p></div>
                        <button v-if="can('system.sales.tax.manage')" class="tax-button tax-button-primary" type="button" @click="openCreate"><Icon name="circle-plus" :size="16" /> Create tax rate</button>
                    </div>
                    <div class="tax-table-tools">
                        <label class="tax-search"><Icon name="list-search" :size="16" /><input v-model="search" type="search" placeholder="Search rate name, code or category…" /></label>
                        <span class="tax-record-count">{{ filteredRates.length }} rates</span>
                    </div>
                    <div class="tax-table-wrap">
                        <table class="tax-table">
                            <thead><tr><th>Tax rate</th><th>Rate</th><th>Calculation</th><th>Applies to</th><th>Effective period</th><th>Status</th><th v-if="can('system.sales.tax.manage')">Actions</th></tr></thead>
                            <tbody>
                                <tr v-for="rate in filteredRates" :key="rate.id">
                                    <td><div class="tax-rate-name"><strong>{{ rate.name }}</strong><small>{{ rate.code }} <span v-if="rate.is_default" class="tax-default-tag">DEFAULT</span></small></div></td>
                                    <td><strong class="tax-rate-value">{{ Number(rate.rate_percent).toLocaleString('en-BD',{maximumFractionDigits:4}) }}%</strong></td>
                                    <td><span class="tax-type-pill" :class="rate.tax_behavior">{{ rate.tax_behavior==='inclusive' ? 'Inclusive' : 'Exclusive' }}</span></td>
                                    <td>{{ rate.category?.name ?? (rate.is_default ? 'Global fallback · all unmatched products' : 'Manual / calculator only') }}</td>
                                    <td><span>{{ dateLabel(rate.effective_from) }}</span><small class="tax-cell-sub">to {{ dateLabel(rate.effective_to) }}</small></td>
                                    <td><span class="tax-status" :class="rateStatus(rate)==='Active' ? 'is-active' : 'is-muted'">{{ rateStatus(rate) }}</span></td>
                                    <td v-if="can('system.sales.tax.manage')"><div class="tax-row-actions"><button type="button" aria-label="Edit tax rate" title="Edit tax rate" @click="openEdit(rate)"><Icon name="file-pencil" :size="16" /></button><button type="button" aria-label="Archive tax rate" title="Archive tax rate" :disabled="!rate.is_active" @click="askArchive(rate)"><Icon name="archive-off" :size="16" /></button><button class="tax-row-delete" type="button" aria-label="Delete tax rate" title="Delete tax rate" @click="deleteRate(rate)"><Icon name="trash" :size="16" /></button></div></td>
                                </tr>
                                <tr v-if="!filteredRates.length"><td :colspan="can('system.sales.tax.manage') ? 7 : 6" class="tax-empty-cell">No matching tax rates. Create a rate to begin configuring tax rules.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
                <p class="tax-footnote"><Icon name="info-circle" :size="15" /> Category-specific rates take priority over the global default. Archived rates remain available in historical tax snapshots but are not applied to new orders.</p>
            </template>

            <template v-else-if="tab==='calculator'">
                <section class="tax-calculator-layout">
                    <article class="tax-panel tax-calculator-panel">
                        <div class="tax-panel-heading"><div><p class="tax-eyebrow">LIVE TAX PREVIEW</p><h2>Calculate sales tax</h2><p class="tax-panel-muted">Preview inclusive or exclusive tax after discount using a saved tax rate.</p></div><span class="tax-calculator-icon"><Icon name="chart-infographic" :size="22" /></span></div>
                        <form class="tax-calculator-form" @submit.prevent="calculate">
                            <label>Tax rate<select v-model="calculatorForm.rate_id" required><option value="" disabled>Select a tax rate</option><option v-for="rate in availableCalculatorRates" :key="rate.id" :value="String(rate.id)">{{ rate.name }} · {{ rate.rate_percent }}% · {{ rate.tax_behavior }}</option></select></label>
                            <div class="tax-form-grid">
                                <label>Amount (BDT)<input v-model="calculatorForm.amount" type="number" min="0" step="0.01" required /></label>
                                <label>Discount (BDT)<input v-model="calculatorForm.discount" type="number" min="0" step="0.01" /></label>
                            </div>
                            <div class="tax-calculator-actions"><button class="tax-button tax-button-primary" type="submit" :disabled="calculatorLoading || !calculatorForm.rate_id"><Icon name="chart-infographic" :size="16" /> {{ calculatorLoading ? 'Calculating…' : 'Calculate tax' }}</button></div>
                        </form>
                    </article>
                    <article class="tax-panel tax-result-panel">
                        <p class="tax-eyebrow">CALCULATION RESULT</p>
                        <template v-if="calculation">
                            <div class="tax-result-rate"><strong>{{ calculation.rate.name }}</strong><span>{{ calculation.rate.rate_percent }}% {{ calculation.behavior }}</span></div>
                            <div class="tax-result-line"><span>Amount after discount</span><strong>{{ money(calculation.taxable_amount) }}</strong></div>
                            <div class="tax-result-line"><span>Sales tax</span><strong class="tax-amount">{{ money(calculation.tax_amount) }}</strong></div>
                            <div class="tax-result-total"><span>{{ calculation.behavior==='inclusive' ? 'Total (tax included)' : 'Total payable' }}</span><strong>{{ money(calculation.total) }}</strong></div>
                        </template>
                        <div v-else class="tax-result-empty"><span class="tax-result-empty-icon"><Icon name="chart-infographic" :size="24" /></span><strong>Your calculation will appear here</strong><p>Select a rate and enter an amount to preview the tax breakdown.</p></div>
                    </article>
                </section>
            </template>

            <template v-else>
                <section class="tax-metric-grid tax-report-metrics">
                    <article class="tax-metric-card"><div class="tax-metric-top"><span>Tax collected</span><span class="tax-metric-icon green"><Icon name="building-bank" :size="17" /></span></div><strong>{{ money(reportSummary.tax_collected) }}</strong><small>For selected period</small></article>
                    <article class="tax-metric-card"><div class="tax-metric-top"><span>Taxable sales</span><span class="tax-metric-icon blue"><Icon name="receipt-2" :size="17" /></span></div><strong>{{ money(reportSummary.taxable_sales) }}</strong><small>After discounts</small></article>
                    <article class="tax-metric-card"><div class="tax-metric-top"><span>Taxed orders</span><span class="tax-metric-icon violet"><Icon name="shopping-bag" :size="17" /></span></div><strong>{{ reportSummary.orders }}</strong><small>Orders with tax lines</small></article>
                </section>
                <section class="tax-panel">
                    <div class="tax-panel-heading"><div><p class="tax-eyebrow">TAX RECONCILIATION</p><h2>Sales tax report</h2></div></div>
                    <div class="tax-report-filters">
                        <label>From <input v-model="reportFrom" type="date" /></label>
                        <label>To <input v-model="reportTo" type="date" /></label>
                        <button class="tax-button tax-button-secondary" type="button" @click="loadReports"><Icon name="filter-x" :size="15" /> Apply filters</button>
                    </div>
                    <div class="tax-table-wrap">
                        <table class="tax-table">
                            <thead><tr><th>Order</th><th>Customer</th><th>Location</th><th>Subtotal</th><th>Discount</th><th>Tax</th><th>Grand total</th><th>Date</th></tr></thead>
                            <tbody>
                                <tr v-for="order in reports" :key="order.id">
                                    <td><strong>{{ order.order_number }}</strong></td><td>{{ order.customer?.name ?? 'Guest customer' }}</td><td>{{ order.location?.name ?? '—' }}</td>
                                    <td>{{ money(order.subtotal) }}</td><td>{{ money(order.discount_total) }}</td><td class="tax-amount">{{ money(order.tax_total) }}</td><td><strong>{{ money(order.grand_total) }}</strong></td><td>{{ dateLabel(order.created_at) }}</td>
                                </tr>
                                <tr v-if="!reports.length"><td colspan="8" class="tax-empty-cell">No taxed sales orders found for this period.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-if="reportMeta.total > reportMeta.per_page" class="tax-pagination">
                        <span>Showing page {{ reportMeta.current_page }} of {{ reportMeta.last_page }} · {{ reportMeta.total }} orders</span>
                        <div><button type="button" :disabled="reportMeta.current_page<=1" @click="loadReports(reportMeta.current_page-1)">Previous</button><button type="button" :disabled="reportMeta.current_page>=reportMeta.last_page" @click="loadReports(reportMeta.current_page+1)">Next</button></div>
                    </div>
                </section>
                <section class="tax-panel">
                    <div class="tax-panel-heading"><div><p class="tax-eyebrow">RATE PERFORMANCE</p><h2>Tax breakdown by rate</h2></div></div>
                    <div class="tax-table-wrap">
                        <table class="tax-table"><thead><tr><th>Rate</th><th>Tax type</th><th>Orders</th><th>Taxable amount</th><th>Tax collected</th></tr></thead>
                            <tbody><tr v-for="line in breakdown" :key="line.rate_code"><td><strong>{{ line.rate_name }}</strong><small class="tax-cell-sub">{{ line.rate_code }} · {{ line.rate_percent==='—' ? 'Rate not recorded' : line.rate_percent + '%' }}</small></td><td>{{ line.tax_behavior }}</td><td>{{ line.order_count }}</td><td>{{ money(line.taxable_amount) }}</td><td class="tax-amount">{{ money(line.tax_amount) }}</td></tr>
                                <tr v-if="!breakdown.length"><td colspan="5" class="tax-empty-cell">No tax breakdown is available for the selected period.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </main>

        <Teleport to="body">
            <div v-if="rateModal" class="sales-tax-modal-backdrop" @click.self="closeModals">
                <form class="sales-tax-modal" role="dialog" aria-modal="true" aria-labelledby="tax-rate-modal-title" @submit.prevent="saveRate">
                    <header class="sales-tax-modal-header">
                        <div class="tax-modal-icon"><Icon name="receipt-tax" :size="22" /></div>
                        <div class="tax-modal-heading"><p class="tax-eyebrow">{{ editingRate ? 'UPDATE TAX CONFIGURATION' : 'NEW TAX CONFIGURATION' }}</p><h2 id="tax-rate-modal-title">{{ editingRate ? 'Edit tax rate' : 'Create tax rate' }}</h2><p>Define the rate, applicability and effective period. Saved orders keep their original tax snapshot.</p></div>
                        <button class="tax-modal-close" type="button" aria-label="Close dialog" @click="closeModals"><Icon name="circle-x" :size="19" /></button>
                    </header>
                    <div class="sales-tax-modal-body">
                        <div class="tax-form-grid">
                            <label>Rate name<input v-model="form.name" type="text" maxlength="140" placeholder="e.g. Standard VAT" required /></label>
                            <label>Rate code<input v-model="form.code" type="text" maxlength="32" placeholder="e.g. VAT_STD" required /></label>
                        </div>
                        <div class="tax-form-grid">
                            <label>Tax rate (%)<input v-model="form.rate_percent" type="number" min="0" max="100" step="0.0001" required /></label>
                            <label>Calculation method<select v-model="form.tax_behavior"><option value="exclusive">Tax exclusive — added to price</option><option value="inclusive">Tax inclusive — included in price</option></select></label>
                        </div>
                        <label><span class="tax-field-label">Product category <span class="tax-optional">Optional</span></span><select v-model="form.product_category_id"><option value="">Global / no category</option><option v-for="category in categories" :key="category.id" :value="String(category.id)">{{ category.name }}</option></select><small>Category-specific rates override the global default for matching products.</small></label>
                        <div class="tax-form-grid">
                            <label>Effective from<input v-model="form.effective_from" type="date" required /></label>
                            <label><span class="tax-field-label">Effective to <span class="tax-optional">Optional</span></span><input v-model="form.effective_to" type="date" /></label>
                        </div>
                        <div class="tax-checkbox-row">
                            <label class="tax-check"><input v-model="form.is_default" type="checkbox" :disabled="!!form.product_category_id" /><span>Set as global default</span></label>
                            <label class="tax-check"><input v-model="form.is_active" type="checkbox" /><span>Active for new orders</span></label>
                        </div>
                        <label><span class="tax-field-label">Description <span class="tax-optional">Optional</span></span><textarea v-model="form.description" rows="3" maxlength="2000" placeholder="Internal notes about this tax rule…" /></label>
                        <div class="tax-mapping-note"><Icon name="shield-check" :size="17" /><span>Tax collected is mapped to <strong>2200 · Sales Tax Payable</strong>.</span></div>
                    </div>
                    <footer class="sales-tax-modal-footer">
                        <button class="tax-button tax-button-secondary" type="button" :disabled="saving" @click="closeModals">Cancel</button>
                        <button class="tax-button tax-button-primary" type="submit" :disabled="saving">{{ saving ? 'Saving…' : (editingRate ? 'Save changes' : 'Save tax rate') }}</button>
                    </footer>
                </form>
            </div>
            <div v-if="archiveModal && archivingRate" class="sales-tax-modal-backdrop" @click.self="closeModals">
                <section class="sales-tax-modal sales-tax-confirm-modal" role="alertdialog" aria-modal="true" aria-labelledby="tax-archive-title">
                    <header class="sales-tax-modal-header">
                        <div class="tax-modal-icon warning"><Icon name="archive-off" :size="21" /></div>
                        <div class="tax-modal-heading"><p class="tax-eyebrow">CONFIRM ARCHIVE</p><h2 id="tax-archive-title">Archive tax rate?</h2><p>This stops the rate from being applied to new orders. Historical order tax records remain unchanged.</p></div>
                        <button class="tax-modal-close" type="button" aria-label="Close dialog" @click="closeModals"><Icon name="circle-x" :size="19" /></button>
                    </header>
                    <div class="tax-confirm-content">
                        <strong>{{ archivingRate.name }} · {{ archivingRate.rate_percent }}%</strong><span>{{ archivingRate.code }}</span>
                    </div>
                    <footer class="sales-tax-modal-footer"><button class="tax-button tax-button-secondary" type="button" :disabled="saving" @click="closeModals">Cancel</button><button class="tax-button tax-button-danger" type="button" :disabled="saving" @click="archiveRate">{{ saving ? 'Archiving…' : 'Archive rate' }}</button></footer>
                </section>
            </div>
        </Teleport>
    </ErpLayout>
</template>

<style>
.sales-tax-page { max-width: 1480px; margin: 0 auto; padding: 26px 28px 48px; color: #182233; }
.tax-page-heading { display:flex; align-items:center; justify-content:space-between; gap:22px; margin-bottom:24px; }
.tax-heading-copy { display:flex; align-items:center; gap:16px; min-width:0; }
.tax-heading-icon { display:grid; place-items:center; width:58px; height:58px; flex:0 0 58px; border:1px solid #d7f0e4; border-radius:18px; background:#ecfaf3; color:#079b6b; }
.tax-eyebrow { margin:0 0 5px; color:#078b62; font-size:9px; line-height:1.35; font-weight:850; letter-spacing:.14em; }
.tax-page-heading h1 { margin:0; color:#172033; font-size:27px; font-weight:790; letter-spacing:-.045em; line-height:1.2; }
.tax-subtitle { margin:5px 0 0; color:#7b8798; font-size:13px; }
.tax-heading-actions { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
.tax-account-chip { display:inline-flex; align-items:center; gap:7px; padding:9px 12px; border:1px solid #d7eee4; border-radius:999px; background:#f2fbf6; color:#087b59; font-size:11px; font-weight:750; }
.tax-button { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:40px; padding:9px 14px; border:1px solid transparent; border-radius:10px; font-size:12px; font-weight:750; cursor:pointer; transition:background .15s,border-color .15s,transform .15s; }
.tax-button:disabled { opacity:.55; cursor:not-allowed; }
.tax-button-primary { color:#fff; background:#079b6b; border-color:#079b6b; box-shadow:0 4px 12px rgba(7,155,107,.13); }
.tax-button-primary:hover:not(:disabled) { background:#07865e; }
.tax-button-secondary { color:#344054; background:#fff; border-color:#dce3eb; }
.tax-button-secondary:hover:not(:disabled) { background:#f8fafc; border-color:#cbd5e1; }
.tax-button-danger { color:#fff; background:#dc4545; border-color:#dc4545; }
.tax-tabs { display:flex; align-items:center; justify-content:space-between; gap:12px; min-width:0; padding:9px; margin-bottom:20px; border:1px solid #e5eaf0; border-radius:17px; background:linear-gradient(135deg,#fff 0%,#fbfdfc 100%); box-shadow:0 8px 24px rgba(15,23,42,.045),0 1px 2px rgba(15,23,42,.025); }
.tax-tabs-list { display:flex; align-items:center; gap:7px; min-width:0; }
.tax-tab { position:relative; display:inline-flex; align-items:center; gap:10px; min-height:48px; padding:7px 16px 7px 9px; border:1px solid transparent; border-radius:12px; color:#667085; font-size:12px; font-weight:720; text-decoration:none; white-space:nowrap; transition:color .18s ease,background .18s ease,border-color .18s ease,box-shadow .18s ease,transform .18s ease; }
.tax-tab-icon { display:grid; place-items:center; flex:0 0 33px; width:33px; height:33px; border:1px solid #e8edf1; border-radius:10px; color:#788596; background:#f7f9fb; transition:inherit; }
.tax-tab-label { line-height:1.2; }
.tax-tab:hover { color:#087b59; border-color:#e2f1e8; background:#f7fcf9; }
.tax-tab:hover .tax-tab-icon { color:#07845e; border-color:#d8eee2; background:#effaf4; }
.tax-tab.active { color:#087b59; border-color:#ccebd9; background:linear-gradient(135deg,#eaf8f0 0%,#f5fcf7 100%); box-shadow:0 3px 9px rgba(7,132,94,.07),inset 0 1px rgba(255,255,255,.9); }
.tax-tab.active .tax-tab-icon { color:#fff; border-color:#079b6b; background:linear-gradient(145deg,#10a875,#07845e); box-shadow:0 3px 7px rgba(7,132,94,.18); }
.tax-tab-active-mark { position:absolute; right:12px; bottom:5px; left:52px; height:2px; border-radius:3px; background:#079b6b; opacity:.75; }
.tax-tabs-refresh { flex:0 0 40px; width:40px; height:40px; border:1px solid #e2e9e5; border-radius:11px; color:#087b59; background:#fff; transition:background .15s,border-color .15s,transform .15s; }
.tax-tabs-refresh:hover:not(:disabled) { border-color:#bfe5d0; background:#f1faf5; transform:rotate(12deg); }
.tax-icon-button:disabled { opacity:.5; cursor:not-allowed; }
.tax-alert { display:flex; align-items:center; gap:10px; padding:11px 14px; margin:0 0 14px; border:1px solid; border-radius:12px; font-size:12px; font-weight:650; }
.tax-alert span { flex:1; }
.tax-alert button { display:grid; place-items:center; width:27px; height:27px; border:0; border-radius:7px; background:transparent; color:inherit; cursor:pointer; }
.tax-alert-error { color:#b42318; border-color:#fecdca; background:#fff6f5; }
.tax-alert-success { color:#087443; border-color:#abefc6; background:#f2fcf5; }
.tax-loading { display:flex; align-items:center; justify-content:center; gap:10px; min-height:220px; color:#667085; font-size:12px; }
.tax-spinner { width:18px; height:18px; border:2px solid #d8eee3; border-top-color:#079b6b; border-radius:50%; animation:tax-spin .8s linear infinite; }
@keyframes tax-spin { to { transform:rotate(360deg); } }
.tax-metric-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:13px; margin-bottom:15px; }
.tax-metric-card,.tax-panel { min-width:0; border:1px solid #e6eaf0; border-radius:16px; background:#fff; box-shadow:0 5px 18px rgba(15,23,42,.025); }
.tax-metric-card { padding:17px 18px; }
.tax-metric-top { display:flex; align-items:center; justify-content:space-between; gap:10px; color:#7b8798; font-size:11px; font-weight:700; }
.tax-metric-icon { display:grid; place-items:center; width:32px; height:32px; border-radius:10px; }
.tax-metric-icon.green { color:#07845e; background:#eaf9f1; }.tax-metric-icon.blue { color:#2463a5; background:#edf5ff; }.tax-metric-icon.violet { color:#6941c6; background:#f4f0ff; }.tax-metric-icon.amber { color:#a15c07; background:#fff6e8; }
.tax-metric-card>strong { display:block; margin-top:10px; color:#172033; font-size:23px; font-weight:800; letter-spacing:-.04em; }
.tax-metric-card>small { display:block; margin-top:4px; color:#98a2b3; font-size:10px; }
.tax-overview-grid { display:grid; grid-template-columns:1.1fr .9fr; gap:14px; margin-bottom:15px; }
.tax-panel { padding:20px 21px; margin-bottom:15px; }
.tax-panel-heading { display:flex; align-items:flex-start; justify-content:space-between; gap:18px; margin-bottom:17px; }
.tax-panel-heading h2 { margin:0; color:#1d2939; font-size:16px; font-weight:780; letter-spacing:-.025em; }
.tax-panel-muted { margin:5px 0 0; color:#8590a1; font-size:11px; line-height:1.55; }
.tax-status { display:inline-flex; align-items:center; width:max-content; padding:5px 9px; border-radius:999px; font-size:10px; font-weight:750; white-space:nowrap; }
.tax-status.is-active { color:#067647; background:#eafaf1; }.tax-status.is-muted { color:#667085; background:#f2f4f7; }
.tax-default-rate { display:flex; align-items:baseline; gap:12px; margin:10px 0 17px; }
.tax-default-rate strong { color:#07845e; font-size:37px; font-weight:820; letter-spacing:-.06em; }.tax-default-rate span { color:#344054; font-size:13px; font-weight:700; }
.tax-detail-row { display:flex; align-items:center; justify-content:space-between; gap:14px; padding:9px 0; border-top:1px solid #f0f2f5; color:#7b8798; font-size:11px; }.tax-detail-row strong { color:#344054; font-weight:700; }
.tax-text-action { display:inline-flex; align-items:center; gap:5px; border:0; padding:0; color:#1765a5; background:transparent; font-size:11px; font-weight:750; text-decoration:none; cursor:pointer; }
.tax-empty-inline { display:flex; flex-direction:column; align-items:flex-start; gap:10px; padding:16px 0 3px; color:#7b8798; }.tax-empty-inline p { margin:0; font-size:11px; line-height:1.6; }
.tax-ledger-icon { display:grid; place-items:center; width:38px; height:38px; border-radius:11px; color:#07845e; background:#edf9f3; }.tax-account-number { margin-top:15px; color:#98a2b3; font-size:11px; font-weight:750; letter-spacing:.12em; }.tax-panel h3 { margin:4px 0 0; font-size:17px; color:#1d2939; }.tax-ledger-note { display:flex; align-items:center; gap:7px; margin-top:18px; padding:10px 11px; border-radius:9px; color:#07845e; background:#f0faf5; font-size:10px; font-weight:700; }
.tax-table-wrap { width:100%; overflow-x:auto; border:1px solid #edf0f4; border-radius:11px; }
.tax-table { width:100%; min-width:760px; border-collapse:separate; border-spacing:0; }
.tax-table th { padding:11px 13px; color:#7b8798; background:#f8fafc; border-bottom:1px solid #e9edf2; font-size:9px; font-weight:850; letter-spacing:.045em; text-align:left; text-transform:uppercase; white-space:nowrap; }
.tax-table td { padding:12px 13px; border-bottom:1px solid #f0f2f5; color:#475467; font-size:11px; vertical-align:middle; white-space:nowrap; }
.tax-table tbody tr:last-child td { border-bottom:0; }.tax-table tbody tr:hover td { background:#fbfdfc; }.tax-table td strong { color:#253247; font-weight:750; }.tax-table td small,.tax-cell-sub { display:block; margin-top:4px; color:#98a2b3; font-size:9px; }
.tax-amount { color:#07845e !important; font-weight:800 !important; }.tax-empty-cell { height:100px; color:#98a2b3 !important; text-align:center !important; white-space:normal !important; }
.tax-rates-heading { align-items:center; }.tax-table-tools { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:13px; }
.tax-search { display:flex; align-items:center; gap:8px; width:min(390px,100%); height:39px; padding:0 11px; border:1px solid #e1e7ee; border-radius:9px; color:#98a2b3; }.tax-search input { width:100%; border:0; outline:0; color:#344054; background:transparent; font-size:11px; }.tax-record-count { color:#98a2b3; font-size:10px; font-weight:700; }
.tax-rate-name { display:flex; flex-direction:column; gap:4px; }.tax-default-tag { display:inline-flex; margin-left:5px; padding:2px 5px; border-radius:4px; color:#067647; background:#eafaf1; font-size:8px; font-weight:850; }
.tax-rate-value { color:#07845e !important; font-size:13px; }.tax-type-pill { display:inline-flex; padding:5px 8px; border-radius:7px; font-size:9px; font-weight:750; }.tax-type-pill.exclusive { color:#175cd3; background:#eff8ff; }.tax-type-pill.inclusive { color:#6941c6; background:#f4f0ff; }
.tax-row-actions { display:flex; gap:5px; }.tax-row-actions button { display:grid; place-items:center; width:31px; height:31px; border:1px solid #e6eaf0; border-radius:8px; color:#667085; background:#fff; cursor:pointer; }.tax-row-actions button:hover:not(:disabled) { color:#07845e; border-color:#b7e5cf; background:#f3fbf6; } .tax-row-actions button.tax-row-delete { color:#c43232; border-color:#f1d8d8; background:#fff; }.tax-row-actions button.tax-row-delete:hover { color:#fff; border-color:#c43232; background:#c43232; }.tax-row-actions button:disabled { opacity:.35; cursor:not-allowed; }
.tax-footnote { display:flex; align-items:flex-start; gap:8px; color:#8590a1; font-size:10px; line-height:1.6; }.tax-footnote svg { flex:0 0 auto; color:#07845e; }
.tax-calculator-layout { display:grid; grid-template-columns:1.1fr .9fr; gap:15px; align-items:stretch; }.tax-calculator-icon { display:grid; place-items:center; width:43px; height:43px; border-radius:13px; color:#07845e; background:#edfaf3; }
.tax-calculator-form { display:flex; flex-direction:column; gap:15px; }.tax-calculator-form label,.sales-tax-modal-body label,.tax-report-filters label { display:flex; flex-direction:column; gap:7px; color:#475467; font-size:11px; font-weight:700; }
.tax-calculator-form input,.tax-calculator-form select,.sales-tax-modal-body input,.sales-tax-modal-body select,.sales-tax-modal-body textarea,.tax-report-filters input { width:100%; min-height:42px; padding:10px 12px; border:1px solid #dce3eb; border-radius:10px; outline:0; color:#253247; background:#fff; font-size:12px; font-weight:550; }
.tax-calculator-form input:focus,.tax-calculator-form select:focus,.sales-tax-modal-body input:focus,.sales-tax-modal-body select:focus,.sales-tax-modal-body textarea:focus,.tax-report-filters input:focus { border-color:#079b6b; box-shadow:0 0 0 3px rgba(7,155,107,.11); }
.tax-form-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:13px; }.tax-calculator-actions { display:flex; justify-content:flex-end; padding-top:3px; }
.tax-result-panel { display:flex; flex-direction:column; min-height:280px; background:linear-gradient(145deg,#fbfefc,#fff 70%); }.tax-result-rate { display:flex; justify-content:space-between; gap:12px; padding:13px 0; border-bottom:1px solid #eaf0ec; color:#344054; font-size:12px; }.tax-result-rate span { color:#07845e; font-size:10px; font-weight:750; text-transform:capitalize; }
.tax-result-line { display:flex; justify-content:space-between; gap:12px; padding:12px 0; border-bottom:1px solid #f0f2f5; color:#7b8798; font-size:11px; }.tax-result-line strong { color:#344054; }.tax-result-total { display:flex; justify-content:space-between; align-items:center; gap:12px; margin-top:auto; padding:16px 13px; border:1px solid #d7eee4; border-radius:11px; background:#f1fbf5; color:#087b59; font-size:11px; font-weight:750; }.tax-result-total strong { font-size:20px; letter-spacing:-.04em; }.tax-result-empty { display:flex; flex:1; flex-direction:column; align-items:center; justify-content:center; text-align:center; color:#8590a1; }.tax-result-empty-icon { display:grid; place-items:center; width:52px; height:52px; margin-bottom:13px; border-radius:16px; color:#079b6b; background:#eaf9f1; }.tax-result-empty strong { color:#344054; font-size:12px; }.tax-result-empty p { max-width:250px; font-size:10px; line-height:1.6; }
.tax-report-metrics { grid-template-columns:repeat(3,minmax(0,1fr)); }.tax-report-filters { display:flex; align-items:flex-end; gap:10px; margin-bottom:15px; }.tax-report-filters label { width:180px; }
.sales-tax-modal-backdrop { position:fixed; inset:0; z-index:5000; display:flex; align-items:center; justify-content:center; width:100vw; min-height:100vh; min-height:100dvh; padding:18px; overflow-y:auto; overscroll-behavior:contain; background:rgba(7,16,31,.62); backdrop-filter:blur(8px); -webkit-backdrop-filter:blur(8px); animation:tax-overlay-in .16s ease-out; }
.sales-tax-modal { display:flex; flex-direction:column; width:min(760px,100%); max-height:min(90dvh,900px); min-height:0; overflow:hidden; border:1px solid #e2e8f0; border-radius:21px; background:#fff; color:#172033; box-shadow:0 30px 100px rgba(2,8,23,.3); animation:tax-modal-in .2s cubic-bezier(.2,.75,.25,1); }
.sales-tax-confirm-modal { width:min(540px,100%); }
.sales-tax-modal-header { display:flex; align-items:center; gap:15px; flex:0 0 auto; padding:21px 25px 18px; border-bottom:1px solid #e8edf4; background:linear-gradient(125deg,#f3faf6,#fff 70%); }
.tax-modal-icon { display:grid; place-items:center; flex:0 0 48px; width:48px; height:48px; border:1px solid #d7f0e4; border-radius:14px; color:#07845e; background:#eaf9f1; }.tax-modal-icon.warning { color:#a15c07; border-color:#f8dfb5; background:#fff7e8; }
.tax-modal-heading { flex:1; min-width:0; }.tax-modal-heading h2 { margin:0; color:#172033; font-size:21px; font-weight:790; letter-spacing:-.035em; }.tax-modal-heading p:not(.tax-eyebrow) { margin:5px 0 0; color:#7b8798; font-size:11px; line-height:1.55; }
.tax-modal-close { display:grid; place-items:center; flex:0 0 38px; width:38px; height:38px; border:1px solid #e2e8f0; border-radius:10px; color:#667085; background:#fff; cursor:pointer; }.tax-modal-close:hover { color:#344054; background:#f8fafc; }
.sales-tax-modal-body { display:flex; flex:1 1 auto; flex-direction:column; gap:15px; min-height:0; overflow:auto; padding:20px 25px 23px; overscroll-behavior:contain; scrollbar-gutter:stable; }.sales-tax-modal-body label small { color:#98a2b3; font-size:9px; font-weight:500; }.sales-tax-modal-body textarea { min-height:80px; resize:vertical; }.tax-optional { display:inline; color:#98a2b3; font-size:9px; font-weight:500; }

/* Keep every modal field label and control aligned on a consistent baseline. */
.sales-tax-modal-body > label,
.sales-tax-modal-body .tax-form-grid > label {
    display:flex;
    flex-direction:column;
    align-items:stretch;
    justify-content:flex-start;
    gap:8px;
    min-width:0;
    width:100%;
    line-height:1.35;
}
.sales-tax-modal-body label > input,
.sales-tax-modal-body label > select,
.sales-tax-modal-body label > textarea {
    display:block;
    flex:0 0 auto;
    width:100%;
    margin:0;
    box-sizing:border-box;
}
.sales-tax-modal-body .tax-field-label { display:flex; align-items:center; justify-content:space-between; gap:8px; width:100%; min-height:16px; }\n.sales-tax-modal-body label > .tax-optional {
    display:inline;
    align-self:flex-start;
    margin:0;
}
.sales-tax-modal-body label > small {
    display:block;
    margin:0;
    line-height:1.45;
}
.sales-tax-modal-body .tax-form-grid {
    align-items:start;
}
.sales-tax-modal-body .tax-checkbox-row {
    align-items:center;
}
.sales-tax-modal-body .tax-check {
    align-items:center;
    min-height:22px;
    line-height:1.35;
}

/* Checkbox settings are compact horizontal rows, not full-width text fields. */
.sales-tax-modal-body .tax-checkbox-row {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    align-items:center;
    gap:12px;
    padding:13px 15px;
}
.sales-tax-modal-body .tax-checkbox-row .tax-check {
    display:flex;
    flex-direction:row;
    align-items:center;
    justify-content:flex-start;
    gap:10px;
    min-width:0;
    width:100%;
    margin:0;
    color:#475467;
    font-size:11px;
    font-weight:650;
    line-height:1.4;
    white-space:normal;
}
.sales-tax-modal-body .tax-checkbox-row .tax-check span {
    display:block;
    min-width:0;
}
.sales-tax-modal-body .tax-checkbox-row .tax-check input[type="checkbox"] {
    display:block;
    flex:0 0 18px;
    width:18px;
    height:18px;
    min-height:18px;
    margin:0;
    padding:0;
    accent-color:#079b6b;
}
.madina-swal-toast {
    border:1px solid #e4e9ee !important;
    border-radius:14px !important;
    box-shadow:0 14px 40px rgba(15,23,42,.16) !important;
    font-family:inherit !important;
}
@media (max-width:560px) {
    .sales-tax-modal-body .tax-checkbox-row { grid-template-columns:1fr; gap:11px; }
}
\n.tax-checkbox-row { display:flex; flex-wrap:wrap; gap:18px; padding:12px 13px; border:1px solid #e9edf2; border-radius:10px; background:#fafbfc; }.sales-tax-modal-body .tax-check { display:flex; flex-direction:row; align-items:center; gap:8px; font-size:10px; }.tax-check input { width:15px; min-height:15px; accent-color:#079b6b; }
.tax-mapping-note { display:flex; align-items:center; gap:9px; padding:11px 12px; border:1px solid #d8efe2; border-radius:10px; color:#087b59; background:#f2fbf6; font-size:10px; }.tax-mapping-note svg { flex:0 0 auto; }
.sales-tax-modal-footer { display:flex; align-items:center; justify-content:flex-end; gap:9px; flex:0 0 auto; padding:14px 25px max(16px,env(safe-area-inset-bottom)); border-top:1px solid #e8edf4; background:#fff; }.sales-tax-modal-footer .tax-button { min-width:115px; min-height:42px; }
.tax-pagination { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:12px 2px 0; color:#98a2b3; font-size:10px; }.tax-pagination div { display:flex; gap:6px; }.tax-pagination button { padding:7px 10px; border:1px solid #e2e8f0; border-radius:8px; color:#475467; background:#fff; font-size:10px; font-weight:700; cursor:pointer; }.tax-pagination button:disabled { opacity:.4; cursor:not-allowed; }
.tax-modal-alert { margin:0 0 2px; }.tax-confirm-content { display:flex; flex-direction:column; gap:5px; padding:20px 25px; color:#344054; font-size:12px; }.tax-confirm-content span { color:#98a2b3; font-size:10px; }
@keyframes tax-overlay-in { from { opacity:0; } to { opacity:1; } } @keyframes tax-modal-in { from { opacity:0; transform:translateY(8px) scale(.99); } to { opacity:1; transform:translateY(0) scale(1); } }
@media (max-width:1100px) { .tax-metric-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }.tax-page-heading { align-items:flex-start; flex-direction:column; }.tax-overview-grid,.tax-calculator-layout { grid-template-columns:1fr; } }
@media (max-width:700px) {
    .sales-tax-page { padding:17px 13px 35px; }.tax-page-heading h1 { font-size:22px; }.tax-heading-icon { width:48px; height:48px; flex-basis:48px; border-radius:14px; }.tax-subtitle { font-size:11px; }
    .tax-tabs { gap:8px; padding:7px; border-radius:14px; }.tax-tabs-list { flex:1 1 auto; overflow-x:auto; gap:5px; padding:1px 1px 4px; scrollbar-width:thin; scrollbar-color:#cbded3 transparent; }.tax-tab { flex:0 0 auto; min-height:43px; gap:7px; padding:5px 11px 5px 6px; font-size:10px; }.tax-tab-icon { flex-basis:29px; width:29px; height:29px; border-radius:8px; }.tax-tab-active-mark { left:42px; right:9px; bottom:3px; }.tax-tabs-refresh { flex-basis:36px; width:36px; height:36px; }.tax-metric-grid,.tax-report-metrics { grid-template-columns:1fr 1fr; gap:9px; }.tax-metric-card { padding:13px; }.tax-metric-card>strong { font-size:19px; }
    .tax-panel { padding:15px 13px; }.tax-panel-heading { gap:10px; }.tax-panel-heading h2 { font-size:14px; }.tax-rates-heading { align-items:flex-start; flex-direction:column; }.tax-table-tools { align-items:flex-start; flex-direction:column; }
    .tax-calculator-form .tax-form-grid,.sales-tax-modal-body .tax-form-grid { grid-template-columns:1fr; }.tax-report-filters { align-items:stretch; flex-direction:column; }.tax-report-filters label { width:100%; }
    .sales-tax-modal-backdrop { align-items:flex-end; padding:8px; }.sales-tax-modal,.sales-tax-confirm-modal { width:100%; max-height:94dvh; border-radius:18px 18px 11px 11px; }.sales-tax-modal-header { gap:10px; padding:16px 17px 14px; }.tax-modal-icon { width:41px; height:41px; flex-basis:41px; border-radius:12px; }.tax-modal-heading h2 { font-size:17px; }.sales-tax-modal-body { padding:15px 17px 18px; gap:12px; }.sales-tax-modal-footer { padding:12px 17px max(14px,env(safe-area-inset-bottom)); }.sales-tax-modal-footer .tax-button { flex:1; min-width:0; }
}
@media (prefers-reduced-motion:reduce) { .sales-tax-modal-backdrop,.sales-tax-modal,.tax-spinner { animation:none; } }
</style>

<style>
.madina-swal-popup { border-radius: 18px !important; font-family: inherit !important; }
.madina-swal-confirm { border-radius: 10px !important; padding: 10px 22px !important; background: #079b6b !important; }
.madina-swal-danger { border-radius:10px !important; background:#c43232 !important; }
.madina-swal-cancel { border-radius:10px !important; }
</style>
