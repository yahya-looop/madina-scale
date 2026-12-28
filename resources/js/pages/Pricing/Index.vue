<script setup lang="ts">
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

const props = withDefaults(
    defineProps<{
        userName?: string;
        userEmail?: string;
        initialTab?: 'promotions' | 'flash';
    }>(),
    { userName: '', userEmail: '', initialTab: 'promotions' },
);
type Promotion = {
    id: number;
    name: string;
    code: string | null;
    discount_type: 'percent' | 'fixed';
    discount_value: string | number;
    scope: string;
    status: string;
    starts_at: string | null;
    ends_at: string | null;
    usage_count: number;
    usage_limit: number | null;
    priority: number;
    product?: { name: string } | null;
    variant?: { name: string; sku: string } | null;
    category?: { name: string } | null;
};
type FlashItem = {
    id?: number;
    product_variant_id: number;
    regular_price: number | string;
    sale_price: number | string;
    quantity_limit: number | null;
    quantity_sold?: number;
    variant?: { name: string; sku: string; product?: { name: string } };
};
type FlashSale = {
    id: number;
    title: string;
    slug: string;
    tagline: string | null;
    status: string;
    starts_at: string;
    ends_at: string;
    show_on_storefront: boolean;
    priority: number;
    items: FlashItem[];
};
type Option = {
    id: number;
    name: string;
    sku?: string | null;
    selling_price?: number | string;
    wholesale_price?: number | string | null;
    product?: { name: string };
};
const headers = () => ({
    Accept: 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
    'X-CSRF-TOKEN':
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? '',
});
const tab = ref<'promotions' | 'flash'>(props.initialTab),
    loading = ref(false),
    saving = ref(false),
    search = ref(''),
    statusFilter = ref('all'),
    notice = ref(''),
    noticeType = ref<'success' | 'error'>('success');
const promotions = ref<Promotion[]>([]),
    sales = ref<FlashSale[]>([]),
    products = ref<any[]>([]),
    categories = ref<any[]>([]),
    variants = ref<Option[]>([]);
const promotionStats = ref({ total: 0, active: 0, scheduled: 0, codes: 0 }),
    flashStats = ref({ total: 0, live: 0, scheduled: 0, products: 0 });
const promoModal = ref(false),
    flashModal = ref(false),
    detailTarget = ref<Promotion | FlashSale | null>(null),
    deleteTarget = ref<{ kind: 'promotions' | 'flash-sales'; id: number; name: string } | null>(null),
    currentPage = ref(1),
    lastPage = ref(1),
    totalRecords = ref(0),
    perPage = ref(10),
    promoEdit = ref<Promotion | null>(null),
    flashEdit = ref<FlashSale | null>(null);
const promo = reactive({
    name: '',
    code: '',
    description: '',
    discount_type: 'percent',
    discount_value: 10,
    scope: 'order',
    product_id: null as number | null,
    product_variant_id: null as number | null,
    product_category_id: null as number | null,
    minimum_order_amount: 0,
    minimum_quantity: 1,
    usage_limit: null as number | null,
    per_customer_limit: null as number | null,
    priority: 100,
    stackable: false,
    publicly_visible: true,
    status: 'draft',
    starts_at: '',
    ends_at: '',
});
const flash = reactive({
    title: '',
    slug: '',
    tagline: '',
    description: '',
    status: 'draft',
    banner_image: '',
    accent_color: '#059669',
    starts_at: '',
    ends_at: '',
    show_on_storefront: true,
    priority: 100,
    items: [
        {
            product_variant_id: 0,
            regular_price: 0,
            sale_price: 0,
            quantity_limit: null as number | null,
            sort_order: 0,
        },
    ],
});
const stats = computed(() =>
    tab.value === 'promotions'
        ? promotionStats.value
        : {
              total: flashStats.value.total,
              active: flashStats.value.live,
              scheduled: flashStats.value.scheduled,
              codes: flashStats.value.products,
          },
);
function notify(s: string, type: 'success' | 'error' = 'success') {
    notice.value = s;
    noticeType.value = type;
    window.setTimeout(() => {
        if (notice.value === s) notice.value = '';
    }, 4000);
}
async function call(url: string, method = 'GET', body?: unknown) {
    const r = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: headers(),
        ...(body ? { body: JSON.stringify(body) } : {}),
    });
    const p = await r.json().catch(() => ({}));
    if (!r.ok)
        throw new Error(
            p.message ??
                Object.values(p.errors ?? {}).flat()[0] ??
                'Request failed.',
        );
    return p;
}
async function load() {
    loading.value = true;
    try {
        const qs = new URLSearchParams({
            search: search.value,
            status: statusFilter.value,
            per_page: String(perPage.value),
            page: String(currentPage.value),
        });
        const p = await call(`/api/v1/backend/pricing/promotions?${qs}`);
        promotions.value = p.data ?? [];
        if (tab.value === 'promotions') { currentPage.value = p.current_page ?? 1; lastPage.value = p.last_page ?? 1; totalRecords.value = p.total ?? promotions.value.length; }
        promotionStats.value = p.stats ?? promotionStats.value;
        const f = await call(`/api/v1/backend/pricing/flash-sales?${qs}`);
        sales.value = f.data ?? [];
        if (tab.value === 'flash') { currentPage.value = f.current_page ?? 1; lastPage.value = f.last_page ?? 1; totalRecords.value = f.total ?? sales.value.length; }
        flashStats.value = f.stats ?? flashStats.value;
    } catch (e) {
        notify(
            e instanceof Error ? e.message : 'Could not load pricing data.',
            'error',
        );
    } finally {
        loading.value = false;
    }
}
async function loadOptions() {
    try {
        const p = await call('/api/v1/backend/pricing/options');
        products.value = p.products ?? [];
        categories.value = p.categories ?? [];
        variants.value = (p.variants ?? []).map((v: Option) => ({
            ...v,
            label: `${v.product?.name ?? 'Product'} · ${v.name || 'Standard'} · ${v.sku || 'No SKU'}`,
        }));
    } catch (e) {
        notify(
            e instanceof Error ? e.message : 'Could not load product options.',
            'error',
        );
    }
}
function resetPromo() {
    promoEdit.value = null;
    Object.assign(promo, {
        name: '',
        code: '',
        description: '',
        discount_type: 'percent',
        discount_value: 10,
        scope: 'order',
        product_id: null,
        product_variant_id: null,
        product_category_id: null,
        minimum_order_amount: 0,
        minimum_quantity: 1,
        usage_limit: null,
        per_customer_limit: null,
        priority: 100,
        stackable: false,
        publicly_visible: true,
        status: 'draft',
        starts_at: '',
        ends_at: '',
    });
    promoModal.value = true;
}
function editPromo(p: Promotion) {
    promoEdit.value = p;
    Object.assign(promo, {
        ...p,
        description: (p as any).description ?? '',
        starts_at: p.starts_at?.slice(0, 16) ?? '',
        ends_at: p.ends_at?.slice(0, 16) ?? '',
        product_id: (p as any).product_id ?? null,
        product_variant_id: (p as any).product_variant_id ?? null,
        product_category_id: (p as any).product_category_id ?? null,
        minimum_order_amount: (p as any).minimum_order_amount ?? 0,
        minimum_quantity: (p as any).minimum_quantity ?? 1,
        usage_limit: p.usage_limit ?? null,
        per_customer_limit: (p as any).per_customer_limit ?? null,
        priority: (p as any).priority ?? 100,
        stackable: (p as any).stackable ?? false,
        publicly_visible: (p as any).publicly_visible ?? true,
    });
    promoModal.value = true;
}
async function savePromo() {
    saving.value = true;
    try {
        const payload = {
            ...promo,
            code: promo.code || null,
            starts_at: promo.starts_at || null,
            ends_at: promo.ends_at || null,
        };
        await call(
            promoEdit.value
                ? `/api/v1/backend/pricing/promotions/${promoEdit.value.id}`
                : '/api/v1/backend/pricing/promotions',
            promoEdit.value ? 'PUT' : 'POST',
            payload,
        );
        promoModal.value = false;
        notify('Promotion saved successfully.');
        await load();
    } catch (e) {
        notify(
            e instanceof Error ? e.message : 'Could not save promotion.',
            'error',
        );
    } finally {
        saving.value = false;
    }
}
function resetFlash() {
    flashEdit.value = null;
    Object.assign(flash, {
        title: '',
        slug: '',
        tagline: '',
        description: '',
        status: 'draft',
        banner_image: '',
        accent_color: '#059669',
        starts_at: '',
        ends_at: '',
        show_on_storefront: true,
        priority: 100,
        items: [
            {
                product_variant_id: 0,
                regular_price: 0,
                sale_price: 0,
                quantity_limit: null,
                sort_order: 0,
            },
        ],
    });
    flashModal.value = true;
}
function editFlash(s: FlashSale) {
    flashEdit.value = s;
    Object.assign(flash, {
        ...s,
        starts_at: s.starts_at?.slice(0, 16) ?? '',
        ends_at: s.ends_at?.slice(0, 16) ?? '',
        items: s.items.map((i) => ({
            product_variant_id: i.product_variant_id,
            regular_price: Number(i.regular_price),
            sale_price: Number(i.sale_price),
            quantity_limit: i.quantity_limit,
            sort_order: 0,
        })),
    });
    if (!flash.items.length)
        flash.items = [
            {
                product_variant_id: 0,
                regular_price: 0,
                sale_price: 0,
                quantity_limit: null,
                sort_order: 0,
            },
        ];
    flashModal.value = true;
}
function addFlashItem() {
    flash.items.push({
        product_variant_id: 0,
        regular_price: 0,
        sale_price: 0,
        quantity_limit: null,
        sort_order: flash.items.length,
    });
}
async function saveFlash() {
    saving.value = true;
    try {
        await call(
            flashEdit.value
                ? `/api/v1/backend/pricing/flash-sales/${flashEdit.value.id}`
                : '/api/v1/backend/pricing/flash-sales',
            flashEdit.value ? 'PUT' : 'POST',
            {
                ...flash,
                starts_at: flash.starts_at,
                ends_at: flash.ends_at,
                items: flash.items.filter((i) => i.product_variant_id),
            },
        );
        flashModal.value = false;
        notify('Flash sale saved successfully.');
        await load();
    } catch (e) {
        notify(
            e instanceof Error ? e.message : 'Could not save flash sale.',
            'error',
        );
    } finally {
        saving.value = false;
    }
}
function askRemove(kind: 'promotions' | 'flash-sales', id: number, name: string) {
    deleteTarget.value = { kind, id, name };
}
async function confirmRemove() {
    if (!deleteTarget.value) return;
    const target = deleteTarget.value;
    saving.value = true;
    try {
        await call(`/api/v1/backend/pricing/${target.kind}/${target.id}`, 'DELETE');
        deleteTarget.value = null;
        notify('Record deleted successfully.');
        await load();
    } catch (e) {
        notify(e instanceof Error ? e.message : 'Could not delete record.', 'error');
    } finally {
        saving.value = false;
    }
}
function showDetails(record: Promotion | FlashSale) {
    detailTarget.value = record;
}
function closeOverlays() {
    promoModal.value = false;
    flashModal.value = false;
    detailTarget.value = null;
    deleteTarget.value = null;
}
function changePage(next: number) {
    if (next < 1 || next > lastPage.value || next === currentPage.value) return;
    currentPage.value = next;
    load();
}
function discountLabel(p: Promotion) {
    return p.discount_type === 'percent' ? `${p.discount_value}%` : money(p.discount_value);
}
function money(n: number | string) {
    return new Intl.NumberFormat('en-BD', {
        style: 'currency',
        currency: 'BDT',
        maximumFractionDigits: 2,
    }).format(Number(n) || 0);
}
function pretty(s: string) {
    return s.replaceAll('_', ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}
function onGlobalKeydown(event: KeyboardEvent) {
    if (event.key !== 'Escape' || saving.value) return;
    closeOverlays();
}
watch([promoModal, flashModal, detailTarget, deleteTarget], () => {
    if (typeof document === 'undefined') return;
    const isOpen = promoModal.value || flashModal.value || Boolean(detailTarget.value) || Boolean(deleteTarget.value);
    document.body.style.overflow = isOpen ? 'hidden' : '';
});
watch([tab, search, statusFilter, perPage], () => { currentPage.value = 1; load(); });
onMounted(() => {
    window.addEventListener('keydown', onGlobalKeydown);
    loadOptions();
    load();
});
onUnmounted(() => {
    window.removeEventListener('keydown', onGlobalKeydown);
    document.body.style.overflow = '';
});
</script>

<template>
    <Head title="Pricing & Promotions" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <div class="pricing-page order-master-page">
            <header class="pricing-hero">
                <div class="pricing-hero-main">
                    <nav class="pricing-breadcrumb" aria-label="Breadcrumb">
                        <a href="/backend/dashboard">Workspace</a>
                        <Icon name="chevron-right" :size="13" />
                        <strong>Pricing & Promotions</strong>
                    </nav>
                    <div class="pricing-title">
                        <span class="pricing-title-icon"
                            ><Icon name="tag" :size="22"
                        /></span>
                        <div>
                            <h1>Pricing & Promotions</h1>
                            <p>
                                Manage pricing rules, promotional offers and
                                time-bound flash campaigns.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="head-actions">
                    <a
                        class="btn soft"
                        href="/shop/flash-sales"
                        target="_blank"
                        rel="noreferrer"
                        ><Icon name="external-link" :size="16" /> Storefront
                        preview</a
                    >
                    <button
                        class="btn primary"
                        @click="
                            tab === 'promotions' ? resetPromo() : resetFlash()
                        "
                    >
                        <Icon name="plus" :size="16" />{{
                            tab === 'promotions'
                                ? 'Create promotion'
                                : 'Create flash sale'
                        }}
                    </button>
                </div>
            </header>
            <div v-if="notice" class="notice" :class="noticeType" :role="noticeType === 'error' ? 'alert' : 'status'" aria-live="polite" aria-atomic="true">
                {{ notice }}
            </div>
            <div class="tabs">
                <button
                    type="button"
                    :class="{ active: tab === 'promotions' }"
                    @click="tab = 'promotions'"
                >
                    <Icon name="tag" :size="16" /> Promotions</button
                ><button
                    type="button"
                    :class="{ active: tab === 'flash' }"
                    @click="tab = 'flash'"
                >
                    <Icon name="flame" :size="16" /> Flash sales
                </button>
            </div>
            <div class="stats">
                <article>
                    <span
                        >Total
                        {{
                            tab === 'promotions' ? 'promotions' : 'flash sales'
                        }}</span
                    ><strong>{{ stats.total }}</strong
                    ><small>All records</small>
                </article>
                <article>
                    <span>Active</span><strong>{{ stats.active }}</strong
                    ><small>Currently enabled</small>
                </article>
                <article>
                    <span>Scheduled</span><strong>{{ stats.scheduled }}</strong
                    ><small>Starts in the future</small>
                </article>
                <article>
                    <span>{{
                        tab === 'promotions' ? 'Coupon codes' : 'Sale products'
                    }}</span
                    ><strong>{{ stats.codes }}</strong
                    ><small>{{
                        tab === 'promotions'
                            ? 'Promotions with a code'
                            : 'Products in campaigns'
                    }}</small>
                </article>
            </div>
            <section class="directory">
                <header class="directory-head">
                    <div>
                        <h2>
                            {{
                                tab === 'promotions'
                                    ? 'Promotion rules'
                                    : 'Flash sale campaigns'
                            }}
                        </h2>
                        <p>
                            {{
                                tab === 'promotions'
                                    ? 'Define discount logic, eligibility and campaign windows.'
                                    : 'Schedule storefront campaigns with item-level sale pricing and stock limits.'
                            }}
                        </p>
                    </div>
                    <div class="filters">
                        <label class="search"
                            ><Icon name="search" :size="16" /><input
                                v-model="search"
                                placeholder="Search name or code…" /></label
                        ><select v-model="statusFilter">
                            <option value="all">All statuses</option>
                            <option
                                v-for="s in [
                                    'draft',
                                    'active',
                                    'paused',
                                    'ended',
                                ]"
                                :key="s"
                                :value="s"
                            >
                                {{ pretty(s) }}
                            </option></select
                        ><button class="btn ghost" @click="load">
                            <Icon name="refresh-cw" :size="15" /> Refresh
                        </button>
                    </div>
                </header>
                <div v-if="loading" class="empty">Loading pricing data…</div>
                <div
                    v-else-if="tab === 'promotions' && promotions.length"
                    class="table-wrap"
                >
                    <table>
                        <thead>
                            <tr>
                                <th>Promotion</th>
                                <th>Discount</th>
                                <th>Scope</th>
                                <th>Schedule</th>
                                <th>Priority</th>
                                <th>Usage</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="p in promotions" :key="p.id">
                                <td>
                                    <strong>{{ p.name }}</strong
                                    ><small>{{
                                        p.code || 'No coupon code'
                                    }}</small>
                                </td>
                                <td>
                                    <strong>{{
                                        p.discount_type === 'percent'
                                            ? `${p.discount_value}%`
                                            : money(p.discount_value)
                                    }}</strong>
                                </td>
                                <td>
                                    {{ pretty(p.scope)
                                    }}<small>{{
                                        p.variant?.sku ||
                                        p.product?.name ||
                                        p.category?.name ||
                                        'Cart-wide rule'
                                    }}</small>
                                </td>
                                <td>
                                    {{
                                        p.starts_at
                                            ? new Date(
                                                  p.starts_at,
                                              ).toLocaleDateString()
                                            : 'No start'
                                    }}<small
                                        >Until
                                        {{
                                            p.ends_at
                                                ? new Date(
                                                      p.ends_at,
                                                  ).toLocaleDateString()
                                                : 'indefinite'
                                        }}</small
                                    >
                                </td>
                                <td>{{ p.priority ?? 100 }}</td>
                                <td>
                                    {{ p.usage_count }} /
                                    {{ p.usage_limit ?? '∞' }}
                                </td>
                                <td>
                                    <span class="status" :class="p.status">{{
                                        pretty(p.status)
                                    }}</span>
                                </td>
                                <td class="actions">
                                    <button class="icon-btn" title="View details" @click="showDetails(p)"><Icon name="eye" :size="16" /></button>
                                    <button
                                        class="icon-btn"
                                        title="Edit"
                                        @click="editPromo(p)"
                                    >
                                        <Icon
                                            name="pencil"
                                            :size="16"
                                        /></button
                                    ><button
                                        class="icon-btn danger"
                                        title="Delete"
                                        @click="askRemove('promotions', p.id, p.name)"
                                    >
                                        <Icon name="trash-2" :size="16" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div
                    v-else-if="tab === 'flash' && sales.length"
                    class="table-wrap"
                >
                    <table>
                        <thead>
                            <tr>
                                <th>Campaign</th>
                                <th>Products</th>
                                <th>Schedule</th>
                                <th>Storefront</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="s in sales" :key="s.id">
                                <td>
                                    <strong>{{ s.title }}</strong
                                    ><small
                                        >/shop/flash-sales · {{ s.slug }}</small
                                    >
                                </td>
                                <td>{{ s.items.length }} products</td>
                                <td>
                                    {{ new Date(s.starts_at).toLocaleString()
                                    }}<small
                                        >Until
                                        {{
                                            new Date(s.ends_at).toLocaleString()
                                        }}</small
                                    >
                                </td>
                                <td>
                                    <span
                                        class="status"
                                        :class="
                                            s.show_on_storefront
                                                ? 'active'
                                                : 'paused'
                                        "
                                        >{{
                                            s.show_on_storefront
                                                ? 'Visible'
                                                : 'Hidden'
                                        }}</span
                                    >
                                </td>
                                <td>
                                    <span class="status" :class="s.status">{{
                                        pretty(s.status)
                                    }}</span>
                                </td>
                                <td class="actions">
                                    <button class="icon-btn" title="View details" @click="showDetails(s)"><Icon name="eye" :size="16" /></button>
                                    <button
                                        class="icon-btn"
                                        title="Edit"
                                        @click="editFlash(s)"
                                    >
                                        <Icon
                                            name="pencil"
                                            :size="16"
                                        /></button
                                    ><button
                                        class="icon-btn danger"
                                        title="Delete"
                                        @click="askRemove('flash-sales', s.id, s.title)"
                                    >
                                        <Icon name="trash-2" :size="16" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <footer v-if="!loading && totalRecords > 0" class="table-pagination">
                    <span>Showing {{ (currentPage - 1) * perPage + 1 }}–{{ Math.min(currentPage * perPage, totalRecords) }} of {{ totalRecords }} records</span>
                    <div class="pagination-actions">
                        <label>Rows <select v-model.number="perPage"><option :value="10">10</option><option :value="20">20</option><option :value="50">50</option></select></label>
                        <button class="btn ghost" :disabled="currentPage <= 1" @click="changePage(currentPage - 1)">Previous</button>
                        <span>Page {{ currentPage }} / {{ lastPage }}</span>
                        <button class="btn ghost" :disabled="currentPage >= lastPage" @click="changePage(currentPage + 1)">Next</button>
                    </div>
                </footer>
                <div v-else class="empty">
                    <span class="empty-icon"
                        ><Icon name="layers" :size="22" /></span
                    ><strong
                        >No
                        {{
                            tab === 'promotions' ? 'promotions' : 'flash sales'
                        }}
                        found</strong
                    >
                    <p>
                        Create your first record to start managing commercial
                        offers.
                    </p>
                    <button
                        class="btn primary"
                        @click="
                            tab === 'promotions' ? resetPromo() : resetFlash()
                        "
                    >
                        <Icon name="plus" :size="15" /> Create
                        {{ tab === 'promotions' ? 'promotion' : 'flash sale' }}
                    </button>
                </div>
            </section>
        </div>
        <div v-if="promoModal" class="overlay" @click.self="promoModal = false">
            <section class="modal" role="dialog" aria-modal="true" aria-labelledby="promotion-modal-title">
                <header>
                    <div>
                        <span class="eyebrow">PRICING RULE</span>
                        <h2 id="promotion-modal-title">
                            {{
                                promoEdit
                                    ? 'Edit promotion'
                                    : 'Create promotion'
                            }}
                        </h2>
                    </div>
                    <button class="icon-btn" type="button" aria-label="Close promotion form" :disabled="saving" @click="promoModal = false">
                        <Icon name="x" :size="18" />
                    </button>
                </header>
                <form @submit.prevent="savePromo">
                    <div class="form-grid">
                        <label class="wide"
                            >Promotion name<input
                                v-model="promo.name"
                                required
                                maxlength="160" /></label
                        ><label
                            >Coupon code<input
                                v-model="promo.code"
                                placeholder="Optional; e.g. WHOLESALE10" /></label
                        ><label
                            >Status<select v-model="promo.status">
                                <option
                                    v-for="s in [
                                        'draft',
                                        'active',
                                        'paused',
                                        'ended',
                                    ]"
                                    :key="s"
                                    :value="s"
                                >
                                    {{ pretty(s) }}
                                </option>
                            </select></label
                        ><label
                            >Discount type<select v-model="promo.discount_type">
                                <option value="percent">Percentage</option>
                                <option value="fixed">
                                    Fixed amount (BDT)
                                </option>
                            </select></label
                        ><label
                            >Discount value<input
                                v-model.number="promo.discount_value"
                                type="number"
                                min="0.01"
                                :max="
                                    promo.discount_type === 'percent'
                                        ? 100
                                        : 100000000
                                "
                                step="0.01"
                                required /></label
                        ><label
                            >Applies to<select v-model="promo.scope">
                                <option value="order">Entire order</option>
                                <option value="product">Product</option>
                                <option value="variant">Variant</option>
                                <option value="category">Category</option>
                            </select></label
                        ><label v-if="promo.scope === 'product'"
                            >Product<select v-model="promo.product_id" required>
                                <option :value="null">Choose product</option>
                                <option
                                    v-for="p in products"
                                    :key="p.id"
                                    :value="p.id"
                                >
                                    {{ p.name }}
                                </option>
                            </select></label
                        ><label v-if="promo.scope === 'variant'"
                            >Variant<select
                                v-model="promo.product_variant_id"
                                required
                            >
                                <option :value="null">Choose variant</option>
                                <option
                                    v-for="v in variants"
                                    :key="v.id"
                                    :value="v.id"
                                >
                                    {{ (v as any).label }}
                                </option>
                            </select></label
                        ><label v-if="promo.scope === 'category'"
                            >Category<select
                                v-model="promo.product_category_id"
                                required
                            >
                                <option :value="null">Choose category</option>
                                <option
                                    v-for="c in categories"
                                    :key="c.id"
                                    :value="c.id"
                                >
                                    {{ c.name }}
                                </option>
                            </select></label
                        ><label
                            >Minimum order (BDT)<input
                                v-model.number="promo.minimum_order_amount"
                                type="number"
                                min="0"
                                step="0.01" /></label
                        ><label
                            >Minimum quantity<input
                                v-model.number="promo.minimum_quantity"
                                type="number"
                                min="0.001"
                                step="0.001" /></label
                        ><label
                            >Usage limit<input
                                v-model.number="promo.usage_limit"
                                type="number"
                                min="1"
                                placeholder="Unlimited" /></label
                        ><label
                            >Per-customer limit<input
                                v-model.number="promo.per_customer_limit"
                                type="number"
                                min="1"
                                placeholder="Unlimited" /></label
                        ><label
                            >Priority (lower runs first)<input
                                v-model.number="promo.priority"
                                type="number"
                                min="0"
                                max="100000"
                                step="1" /></label
                        ><label
                            >Starts at<input
                                v-model="promo.starts_at"
                                type="datetime-local" /></label
                        ><label
                            >Ends at<input
                                v-model="promo.ends_at"
                                type="datetime-local" /></label
                        ><label class="check"
                            ><input v-model="promo.stackable" type="checkbox" />
                            Can stack with other promotions</label
                        ><label class="check"
                            ><input
                                v-model="promo.publicly_visible"
                                type="checkbox"
                            />
                            Show publicly on storefront</label
                        ><label class="wide"
                            >Description<textarea
                                v-model="promo.description"
                                rows="2"
                            />
                        </label>
                    </div>
                    <footer>
                        <button
                            type="button"
                            class="btn ghost"
                            @click="promoModal = false"
                        >
                            Cancel</button
                        ><button class="btn primary" :disabled="saving">
                            {{ saving ? 'Saving…' : 'Save promotion' }}
                        </button>
                    </footer>
                </form>
            </section>
        </div>
        <div v-if="flashModal" class="overlay" @click.self="flashModal = false">
            <section class="modal large" role="dialog" aria-modal="true" aria-labelledby="flash-modal-title">
                <header>
                    <div>
                        <span class="eyebrow">LIMITED-TIME CAMPAIGN</span>
                        <h2 id="flash-modal-title">
                            {{
                                flashEdit
                                    ? 'Edit flash sale'
                                    : 'Create flash sale'
                            }}
                        </h2>
                    </div>
                    <button class="icon-btn" type="button" aria-label="Close flash sale form" :disabled="saving" @click="flashModal = false">
                        <Icon name="x" :size="18" />
                    </button>
                </header>
                <form @submit.prevent="saveFlash">
                    <div class="form-grid">
                        <label
                            >Campaign title<input
                                v-model="flash.title"
                                required
                                maxlength="160" /></label
                        ><label
                            >Slug<input
                                v-model="flash.slug"
                                placeholder="Auto-generated if empty" /></label
                        ><label class="wide"
                            >Tagline<input
                                v-model="flash.tagline"
                                placeholder="A short storefront headline" /></label
                        ><label
                            >Status<select v-model="flash.status">
                                <option
                                    v-for="s in [
                                        'draft',
                                        'active',
                                        'paused',
                                        'ended',
                                    ]"
                                    :key="s"
                                    :value="s"
                                >
                                    {{ pretty(s) }}
                                </option>
                            </select></label
                        ><label
                            >Accent color<input
                                v-model="flash.accent_color"
                                type="color" /></label
                        ><label
                            >Starts at<input
                                v-model="flash.starts_at"
                                type="datetime-local"
                                required /></label
                        ><label
                            >Ends at<input
                                v-model="flash.ends_at"
                                type="datetime-local"
                                required /></label
                        ><label
                            >Priority (lower first)<input
                                v-model.number="flash.priority"
                                type="number"
                                min="0" /></label
                        ><label
                            >Banner image URL<input
                                v-model="flash.banner_image"
                                type="url"
                                placeholder="Optional https://…" /></label
                        ><label class="check"
                            ><input
                                v-model="flash.show_on_storefront"
                                type="checkbox"
                            />
                            Publish on storefront while live</label
                        ><label class="wide"
                            >Description<textarea
                                v-model="flash.description"
                                rows="2"
                            />
                        </label>
                    </div>
                    <div class="items-head">
                        <h3>Flash sale products</h3>
                        <button
                            type="button"
                            class="btn soft"
                            @click="addFlashItem"
                        >
                            <Icon name="plus" :size="15" /> Add product
                        </button>
                    </div>
                    <div
                        v-for="(item, i) in flash.items"
                        :key="i"
                        class="item-row"
                    >
                        <label
                            >Variant<select
                                v-model.number="item.product_variant_id"
                                required
                                @change="
                                    () => {
                                        const v = variants.find(
                                            (v) =>
                                                v.id ===
                                                item.product_variant_id,
                                        );
                                        if (v) {
                                            item.regular_price =
                                                Number(v.selling_price) || 0;
                                            if (!item.sale_price)
                                                item.sale_price = Math.max(
                                                    0,
                                                    item.regular_price * 0.9,
                                                );
                                        }
                                    }
                                "
                            >
                                <option :value="0">Choose variant</option>
                                <option
                                    v-for="v in variants"
                                    :key="v.id"
                                    :value="v.id"
                                >
                                    {{ (v as any).label }}
                                </option>
                            </select></label
                        ><label
                            >Regular price<input
                                v-model.number="item.regular_price"
                                type="number"
                                min="0.01"
                                step="0.01"
                                required /></label
                        ><label
                            >Sale price<input
                                v-model.number="item.sale_price"
                                type="number"
                                min="0.01"
                                step="0.01"
                                required /></label
                        ><label
                            >Stock cap<input
                                v-model.number="item.quantity_limit"
                                type="number"
                                min="1"
                                placeholder="Unlimited" /></label
                        ><button
                            v-if="flash.items.length > 1"
                            type="button"
                            class="icon-btn danger"
                            @click="flash.items.splice(i, 1)"
                        >
                            <Icon name="trash-2" :size="16" />
                        </button>
                    </div>
                    <footer>
                        <button
                            type="button"
                            class="btn ghost"
                            @click="flashModal = false"
                        >
                            Cancel</button
                        ><button class="btn primary" :disabled="saving">
                            {{ saving ? 'Saving…' : 'Save flash sale' }}
                        </button>
                    </footer>
                </form>
            </section>
        </div>
        <div v-if="detailTarget" class="overlay" @click.self="detailTarget = null" @keydown.esc="detailTarget = null">
            <section class="modal large detail-modal" role="dialog" aria-modal="true" aria-labelledby="pricing-detail-title">
                <header>
                    <div>
                        <span class="eyebrow">{{ 'discount_type' in detailTarget ? 'RECORD DETAILS' : 'LIMITED-TIME CAMPAIGN' }}</span>
                        <h2 id="pricing-detail-title">{{ 'name' in detailTarget ? detailTarget.name : detailTarget.title }}</h2>
                    </div>
                    <button class="icon-btn" type="button" aria-label="Close details" @click="detailTarget = null"><Icon name="x" :size="18" /></button>
                </header>
                <div class="detail-content">
                    <div v-if="'discount_type' in detailTarget" class="detail-grid">
                        <div><small>Coupon code</small><strong>{{ detailTarget.code || 'No coupon code' }}</strong></div>
                        <div><small>Discount</small><strong>{{ discountLabel(detailTarget) }}</strong></div>
                        <div><small>Applies to</small><strong>{{ pretty(detailTarget.scope) }}</strong></div>
                        <div><small>Status</small><strong><span class="status" :class="detailTarget.status">{{ pretty(detailTarget.status) }}</span></strong></div>
                        <div><small>Target</small><strong>{{ detailTarget.product?.name || detailTarget.variant?.name || detailTarget.category?.name || 'Entire order' }}</strong></div>
                        <div><small>Usage</small><strong>{{ detailTarget.usage_count }} / {{ detailTarget.usage_limit ?? 'Unlimited' }}</strong></div>
                        <div><small>Per-customer limit</small><strong>{{ (detailTarget as any).per_customer_limit ?? 'Unlimited' }}</strong></div>
                        <div><small>Priority</small><strong>{{ detailTarget.priority }}</strong></div>
                        <div><small>Starts</small><strong>{{ detailTarget.starts_at ? new Date(detailTarget.starts_at).toLocaleString() : 'No start date' }}</strong></div>
                        <div><small>Ends</small><strong>{{ detailTarget.ends_at ? new Date(detailTarget.ends_at).toLocaleString() : 'No end date' }}</strong></div>
                        <div><small>Minimum order</small><strong>{{ money((detailTarget as any).minimum_order_amount ?? 0) }}</strong></div>
                        <div><small>Minimum quantity</small><strong>{{ (detailTarget as any).minimum_quantity ?? 1 }}</strong></div>
                        <div><small>Stackable</small><strong>{{ (detailTarget as any).stackable ? 'Yes' : 'No' }}</strong></div>
                        <div><small>Publicly visible</small><strong>{{ (detailTarget as any).publicly_visible ? 'Yes' : 'No' }}</strong></div>
                        <div class="wide"><small>Description</small><p>{{ (detailTarget as any).description || 'No description provided.' }}</p></div>
                    </div>
                    <div v-else class="flash-detail-layout">
                        <section class="detail-section" aria-labelledby="flash-overview-heading">
                            <div class="detail-section-heading"><div><span class="detail-kicker">CAMPAIGN SUMMARY</span><h3 id="flash-overview-heading">Campaign overview</h3></div><span class="status" :class="detailTarget.status">{{ pretty(detailTarget.status) }}</span></div>
                            <div class="detail-grid">
                                <div><small>Campaign slug</small><strong>{{ detailTarget.slug || '—' }}</strong></div>
                                <div><small>Campaign status</small><strong><span class="status" :class="detailTarget.status">{{ pretty(detailTarget.status) }}</span></strong></div>
                                <div><small>Total products</small><strong>{{ detailTarget.items?.length ?? 0 }}</strong></div>
                                <div><small>Storefront visibility</small><strong>{{ detailTarget.show_on_storefront ? 'Visible' : 'Hidden' }}</strong></div>
                            </div>
                        </section>
                        <section class="detail-section" aria-labelledby="flash-schedule-heading">
                            <div class="detail-section-heading"><div><span class="detail-kicker">TIMING & DISPLAY</span><h3 id="flash-schedule-heading">Schedule & priority</h3></div></div>
                            <div class="detail-grid">
                                <div><small>Starts at</small><strong>{{ detailTarget.starts_at ? new Date(detailTarget.starts_at).toLocaleString() : 'No start date' }}</strong></div>
                                <div><small>Ends at</small><strong>{{ detailTarget.ends_at ? new Date(detailTarget.ends_at).toLocaleString() : 'No end date' }}</strong></div>
                                <div><small>Display priority</small><strong>{{ detailTarget.priority }}</strong></div>
                                <div><small>Storefront tagline</small><strong>{{ detailTarget.tagline || 'No tagline provided' }}</strong></div>
                            </div>
                        </section>
                        <section class="detail-section" aria-labelledby="flash-products-heading">
                            <div class="detail-section-heading"><div><span class="detail-kicker">PRODUCT CONFIGURATION</span><h3 id="flash-products-heading">Campaign products & pricing</h3></div><span class="detail-count">{{ detailTarget.items?.length ?? 0 }} {{ (detailTarget.items?.length ?? 0) === 1 ? 'product' : 'products' }}</span></div>
                            <div v-if="detailTarget.items?.length" class="detail-items">
                                <article v-for="(item, index) in detailTarget.items" :key="item.id ?? index" class="detail-product-card">
                                    <div class="detail-product-main"><span class="detail-product-index">{{ String(index + 1).padStart(2, '0') }}</span><div><strong>{{ item.variant?.product?.name || item.variant?.name || 'Product variant' }}</strong><span>{{ item.variant?.name || 'Standard variant' }}<template v-if="item.variant?.sku"> · SKU {{ item.variant.sku }}</template></span></div></div>
                                    <div class="detail-product-pricing"><small>Regular price</small><strong>{{ money(item.regular_price) }}</strong><small>Flash sale price</small><strong class="sale-price">{{ money(item.sale_price) }}</strong></div>
                                    <div class="detail-product-stock"><small>Quantity sold</small><strong>{{ item.quantity_sold ?? 0 }} <span>/ {{ item.quantity_limit ?? 'Unlimited' }}</span></strong><span class="stock-caption">{{ item.quantity_limit ? 'Stock cap' : 'No stock cap' }}</span></div>
                                </article>
                            </div>
                            <div v-else class="detail-empty"><Icon name="package" :size="18" /><span>No products have been added to this campaign.</span></div>
                        </section>
                        <section class="detail-section" aria-labelledby="flash-description-heading">
                            <div class="detail-section-heading"><div><span class="detail-kicker">ADDITIONAL INFORMATION</span><h3 id="flash-description-heading">Description</h3></div></div>
                            <p class="detail-description">{{ detailTarget.description || 'No description provided.' }}</p>
                        </section>
                    </div>
                </div>
                <footer><button type="button" class="btn ghost" @click="detailTarget = null">Close</button><button type="button" class="btn primary" @click="'discount_type' in detailTarget ? (editPromo(detailTarget), detailTarget = null) : (editFlash(detailTarget), detailTarget = null)">Edit record</button></footer>
            </section>
        </div>
        <div v-if="deleteTarget" class="overlay confirm-overlay" @click.self="deleteTarget = null">
            <section class="modal confirm-modal" role="alertdialog" aria-modal="true" aria-labelledby="delete-pricing-title">
                <div class="confirm-icon"><Icon name="alert-triangle" :size="22" /></div>
                <h2 id="delete-pricing-title">Delete this record?</h2>
                <p><strong>{{ deleteTarget.name }}</strong> will be permanently deleted. This action cannot be undone. Records with redemption or order allocation history may be protected.</p>
                <footer><button class="btn ghost" :disabled="saving" @click="deleteTarget = null">Cancel</button><button class="btn danger-solid" :disabled="saving" @click="confirmRemove">{{ saving ? 'Deleting…' : 'Delete record' }}</button></footer>
            </section>
        </div>
    </ErpLayout>
</template>

<style scoped>
.pricing-page {
    width: 100%;
    max-width: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 16px;
    color: var(--foreground, #172033);
    box-sizing: border-box;
}
.pricing-hero {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
.pricing-hero-main {
    min-width: 0;
}
.pricing-breadcrumb {
    display: flex;
    align-items: center;
    gap: 7px;
    color: var(--muted-foreground, #788397);
    font-size: 11px;
    margin-bottom: 10px;
}
.pricing-breadcrumb a {
    color: inherit;
    text-decoration: none;
}
.pricing-breadcrumb a:hover {
    color: #047857;
}
.pricing-title {
    display: flex;
    align-items: center;
    gap: 12px;
}
.pricing-title-icon {
    display: grid;
    place-items: center;
    flex: 0 0 44px;
    width: 44px;
    height: 44px;
    border-radius: 13px;
    background: #ecfdf5;
    color: #047857;
    border: 1px solid #d1fae5;
}
.pricing-title h1 {
    font-size: 20px;
    line-height: 1.3;
    font-weight: 700;
    margin: 0 0 4px;
    letter-spacing: -0.025em;
}
.pricing-title p,
.directory-head p {
    color: var(--muted-foreground, #718096);
    font-size: 12px;
    margin: 0;
    line-height: 1.5;
}
.eyebrow {
    font-size: 10px;
    letter-spacing: 0.12em;
    font-weight: 700;
    color: #059669;
}
.head-actions,
.filters,
.tabs {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border: 1px solid #dce4e8;
    border-radius: 9px;
    padding: 8px 11px;
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
    text-decoration: none;
    white-space: nowrap;
    transition:
        background 0.15s,
        border-color 0.15s,
        color 0.15s,
        box-shadow 0.15s;
}
.btn:focus-visible,
.tabs button:focus-visible,
.icon-btn:focus-visible {
    outline: 2px solid #059669;
    outline-offset: 2px;
}
.btn.primary {
    background: #059669;
    color: #fff;
    border-color: #059669;
    box-shadow: 0 1px 2px #064e3b14;
}
.btn.primary:hover {
    background: #047857;
    border-color: #047857;
}
.btn.soft {
    background: #ecfdf5;
    color: #047857;
    border-color: #a7f3d0;
}
.btn.soft:hover {
    background: #d1fae5;
    border-color: #6ee7b7;
}
.btn.ghost {
    background: #fff;
    color: #475569;
}
.btn.ghost:hover {
    background: #f8fafc;
}
.tabs {
    border-bottom: 1px solid #e2e8f0;
    gap: 4px;
}
.tabs button {
    display: flex;
    align-items: center;
    gap: 7px;
    background: transparent;
    border: 0;
    border-bottom: 2px solid transparent;
    padding: 10px 13px;
    color: #64748b;
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
    transition:
        color 0.15s,
        background 0.15s;
}
.tabs button:hover {
    color: #047857;
    background: #f0fdf4;
}
.tabs button.active {
    color: #047857;
    border-color: #059669;
    background: #ecfdf5;
    border-radius: 8px 8px 0 0;
}
.stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
}
.stats article,
.directory {
    background: #fff;
    border: 1px solid #e5eaf0;
    border-radius: 14px;
    box-shadow: 0 1px 3px #0f172a05;
}
.stats article {
    padding: 14px;
    display: grid;
    gap: 5px;
}
.stats span {
    color: #718096;
    font-size: 11px;
}
.stats strong {
    font-size: 23px;
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -0.025em;
}
.stats small,
.table-wrap small {
    display: block;
    color: #94a3b8;
    font-size: 10px;
    margin-top: 3px;
}
.directory {
    padding: 15px;
}
.directory-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding-bottom: 13px;
    border-bottom: 1px solid #edf1f5;
}
.directory-head h2 {
    font-size: 14px;
    margin: 0 0 4px;
    font-weight: 700;
    letter-spacing: -0.01em;
}
.filters {
    justify-content: flex-end;
}
.search {
    display: flex;
    align-items: center;
    gap: 7px;
    border: 1px solid #dbe3eb;
    border-radius: 9px;
    padding: 0 9px;
    color: #94a3b8;
    background: #fff;
}
.search:focus-within {
    border-color: #6ee7b7;
    box-shadow: 0 0 0 3px #ecfdf5;
}
.search input {
    height: 35px;
    width: 190px;
    border: 0;
    outline: 0;
    font-size: 11px;
    background: transparent;
    color: #334155;
}
.filters select,
.form-grid input,
.form-grid select,
.form-grid textarea,
.item-row input,
.item-row select {
    border: 1px solid #dbe3eb;
    border-radius: 9px;
    background: #fff;
    padding: 8px 9px;
    font: inherit;
    font-size: 11px;
    min-width: 0;
    color: #334155;
}
.filters select {
    height: 37px;
    color: #475569;
}
.table-wrap {
    overflow: auto;
}
table {
    border-collapse: collapse;
    width: 100%;
    font-size: 11px;
}
th {
    text-align: left;
    background: #f8fafc;
    color: #64748b;
    font-size: 9px;
    letter-spacing: 0.045em;
    font-weight: 700;
    padding: 10px 9px;
}
td {
    padding: 11px 9px;
    border-bottom: 1px solid #edf1f5;
    white-space: nowrap;
}
td strong {
    font-size: 11px;
}
.status {
    display: inline-flex;
    border-radius: 6px;
    padding: 4px 7px;
    font-size: 9px;
    font-weight: 700;
    background: #f1f5f9;
    color: #64748b;
}
.status.active {
    background: #dcfce7;
    color: #047857;
}
.status.paused {
    background: #fff7ed;
    color: #c2410c;
}
.status.ended {
    background: #f1f5f9;
    color: #64748b;
}
.status.draft {
    background: #eff6ff;
    color: #1d4ed8;
}
.actions {
    display: flex;
    gap: 5px;
}
.icon-btn {
    display: inline-grid;
    place-items: center;
    width: 30px;
    height: 30px;
    border: 1px solid #dbe3eb;
    border-radius: 8px;
    background: #fff;
    color: #64748b;
    cursor: pointer;
}
.icon-btn:hover {
    border-color: #6ee7b7;
    color: #047857;
    background: #f0fdf4;
}
.icon-btn.danger:hover {
    color: #dc2626;
    border-color: #fecaca;
    background: #fef2f2;
}
.empty {
    min-height: 165px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 7px;
    color: #64748b;
    font-size: 11px;
}
.empty strong {
    color: #0f172a;
    font-size: 13px;
}
.empty p {
    margin: 0 0 5px;
}
.empty-icon {
    display: grid;
    place-items: center;
    background: #ecfdf5;
    color: #059669;
    width: 40px;
    height: 40px;
    border-radius: 12px;
}
.notice {
    border-radius: 9px;
    padding: 9px 12px;
    font-size: 11px;
}
.notice.success {
    background: #ecfdf5;
    color: #047857;
}
.notice.error {
    background: #fef2f2;
    color: #b91c1c;
}
.overlay {
    position: fixed;
    inset: 0;
    background: #0f172a80;
    z-index: 1000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
}
.modal {
    background: #fff;
    width: min(760px, 100%);
    max-height: 92vh;
    overflow: auto;
    border-radius: 16px;
    padding: 20px;
    box-shadow: 0 24px 70px #0f172a40;
}
.modal.large {
    width: min(960px, 100%);
}
.modal > header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
}
.modal h2 {
    font-size: 18px;
    margin: 4px 0;
}
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 11px;
}
.form-grid label,
.item-row label {
    display: grid;
    gap: 5px;
    color: #475569;
    font-size: 10px;
    font-weight: 650;
}
.form-grid .wide {
    grid-column: 1/-1;
}
.form-grid .check {
    display: flex;
    align-items: center;
    gap: 8px;
}
.form-grid .check input {
    min-width: auto;
}
.modal footer {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 18px;
    padding-top: 13px;
    border-top: 1px solid #edf1f5;
}
.items-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 17px 0 9px;
}
.items-head h3 {
    font-size: 13px;
}
.item-row {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr 1fr auto;
    gap: 8px;
    align-items: end;
    padding: 9px 0;
    border-bottom: 1px solid #edf1f5;
}
.item-row select {
    width: 100%;
}

.table-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 2px 0;
    color: #64748b;
    font-size: 11px;
}
.pagination-actions { display: flex; align-items: center; gap: 8px; }
.pagination-actions label { display: flex; align-items: center; gap: 6px; }
.pagination-actions select { border: 1px solid #dbe3eb; border-radius: 8px; padding: 7px; background: #fff; color: #334155; }
.btn:disabled { opacity: .5; cursor: not-allowed; }
.btn.danger-solid { background: #dc2626; border-color: #dc2626; color: #fff; }
.btn.danger-solid:hover { background: #b91c1c; }
.modal { display: flex; flex-direction: column; }
.modal > header { position: sticky; top: -20px; z-index: 2; background: #fff; padding: 2px 0 12px; border-bottom: 1px solid #edf1f5; }
.modal > form { min-height: 0; }
.modal footer { position: sticky; bottom: -20px; z-index: 2; background: #fff; padding: 13px 0 2px; }
.detail-modal { width: min(960px, 100%); max-width: 960px; max-height: min(92vh, 900px); overflow: hidden; padding: 24px; }
.detail-modal > header { flex: 0 0 auto; margin: 0 0 16px; padding: 2px 0 16px; position: static; }
.detail-content { min-height: 0; flex: 1 1 auto; overflow-y: auto; overscroll-behavior: contain; padding: 1px 4px 12px 1px; scrollbar-gutter: stable; }
.detail-modal > footer { flex: 0 0 auto; margin: 0; padding: 14px 0 0; position: static; }
.detail-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.detail-grid > div { min-width: 0; padding: 14px 15px; border: 1px solid #e8edf2; border-radius: 12px; background: #fbfdff; }
.detail-grid small { display: block; color: #94a3b8; font-size: 11px; font-weight: 550; margin-bottom: 6px; }
.detail-grid strong { display: block; color: #334155; font-size: 13px; font-weight: 650; overflow-wrap: anywhere; }
.detail-grid p { margin: 0; color: #475569; font-size: 13px; line-height: 1.65; white-space: pre-wrap; }
.detail-grid .wide { grid-column: 1 / -1; }
.flash-detail-layout { display: grid; gap: 18px; }
.detail-section { min-width: 0; }
.detail-section-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin: 0 0 10px; }
.detail-section-heading h3 { margin: 3px 0 0; color: #172033; font-size: 14px; font-weight: 700; }
.detail-kicker { color: #059669; font-size: 9px; font-weight: 750; letter-spacing: .09em; }
.detail-count { flex: 0 0 auto; padding: 5px 9px; border-radius: 999px; background: #ecfdf5; color: #047857; font-size: 10px; font-weight: 700; }
.flash-detail-layout .detail-grid > div { background: #fbfcfe; }
.detail-items { display: grid; gap: 9px; }
.detail-product-card { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(170px, 1fr) minmax(110px, .65fr); align-items: center; gap: 16px; padding: 14px; border: 1px solid #e8edf2; border-radius: 12px; background: #fff; }
.detail-product-main { display: flex; align-items: flex-start; gap: 11px; min-width: 0; }
.detail-product-index { display: grid; place-items: center; flex: 0 0 30px; width: 30px; height: 30px; border-radius: 9px; background: #ecfdf5; color: #047857; font-size: 10px; font-weight: 750; }
.detail-product-main > div { display: grid; gap: 5px; min-width: 0; }
.detail-product-main strong { color: #263449; font-size: 12px; line-height: 1.45; overflow-wrap: anywhere; }
.detail-product-main span:not(.detail-product-index) { color: #94a3b8; font-size: 10px; overflow-wrap: anywhere; }
.detail-product-pricing { display: grid; grid-template-columns: 1fr 1fr; gap: 5px 12px; min-width: 0; }
.detail-product-pricing small, .detail-product-stock small { color: #94a3b8; font-size: 9px; }
.detail-product-pricing strong { color: #475569; font-size: 11px; }
.detail-product-pricing .sale-price { color: #059669; }
.detail-product-stock { display: grid; gap: 5px; justify-items: start; }
.detail-product-stock strong { color: #263449; font-size: 12px; }
.detail-product-stock strong span { color: #94a3b8; font-weight: 500; }
.stock-caption { color: #94a3b8; font-size: 9px; }
.detail-empty { display: flex; align-items: center; gap: 9px; padding: 18px; border: 1px dashed #dbe3eb; border-radius: 12px; color: #64748b; font-size: 12px; }
.detail-description { margin: 0; padding: 14px 15px; border: 1px solid #e8edf2; border-radius: 12px; background: #fbfdff; color: #475569; font-size: 12px; line-height: 1.7; white-space: pre-wrap; }
.confirm-modal { width: min(440px, 100%); text-align: center; align-items: center; }
.confirm-modal h2 { margin: 7px 0; font-size: 17px; }
.confirm-modal p { margin: 0; color: #64748b; font-size: 12px; line-height: 1.65; }
.confirm-icon { display: grid; place-items: center; width: 44px; height: 44px; border-radius: 14px; background: #fff7ed; color: #c2410c; }
.confirm-modal footer { width: 100%; justify-content: center; }

@media (max-width: 1000px) {
    .pricing-hero,
    .directory-head {
        align-items: flex-start;
        flex-direction: column;
    }
    .filters {
        justify-content: flex-start;
    }
    .stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .search input {
        width: 160px;
    }
}
@media (max-width: 640px) {
    .pricing-page {
        gap: 13px;
    }
    .stats {
        grid-template-columns: 1fr 1fr;
    }
    .directory {
        padding: 11px;
    }
    .form-grid {
        grid-template-columns: 1fr;
    }
    .form-grid .wide {
        grid-column: auto;
    }
    .item-row {
        grid-template-columns: 1fr 1fr;
    }
    .table-pagination, .pagination-actions { align-items: flex-start; flex-wrap: wrap; }
    .table-pagination { flex-direction: column; }
    .detail-modal { padding: 18px; max-height: 94vh; }
    .detail-grid { grid-template-columns: 1fr; }
    .detail-grid .wide { grid-column: auto; }
    .detail-product-card { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 12px; }
    .detail-product-main { grid-column: 1 / -1; }
    .detail-product-pricing { grid-template-columns: 1fr 1fr; }
    .item-row label:first-child {
        grid-column: 1/-1;
    }
    .head-actions {
        width: 100%;
    }
    .head-actions .btn {
        flex: 1;
    }
    .pricing-title {
        gap: 10px;
    }
    .pricing-title-icon {
        width: 40px;
        height: 40px;
        flex-basis: 40px;
    }
    .pricing-title p {
        max-width: 100%;
    }
}

@media (max-width: 480px) {
    .detail-modal { padding: 15px; border-radius: 15px; }
    .detail-modal > header { padding-bottom: 12px; margin-bottom: 12px; }
    .detail-modal h2 { max-width: calc(100% - 42px); font-size: 16px; line-height: 1.35; overflow-wrap: anywhere; }
    .detail-product-card { grid-template-columns: 1fr; padding: 12px; }
    .detail-product-main { grid-column: auto; }
    .detail-product-pricing { grid-template-columns: 1fr 1fr; }
    .detail-modal > footer { gap: 8px; }
    .detail-modal > footer .btn { flex: 1; }
}



/* Shared modal system: consistent sizing, scrolling and responsive actions. */
.overlay {
    z-index: 1200;
    padding: clamp(12px, 2.5vw, 30px);
    overflow-y: auto;
    overscroll-behavior: contain;
    background: rgba(15, 23, 42, 0.56);
    backdrop-filter: blur(5px);
    -webkit-backdrop-filter: blur(5px);
}
.modal {
    display: flex;
    flex-direction: column;
    width: min(760px, 100%);
    max-height: min(92dvh, 900px);
    min-height: 0;
    overflow: hidden;
    padding: 24px;
    border: 1px solid rgba(226, 232, 240, 0.9);
    border-radius: 22px;
    box-shadow: 0 28px 90px rgba(15, 23, 42, 0.24);
}
.modal.large,
.detail-modal {
    width: min(960px, 100%);
    max-width: 960px;
}
.modal > header {
    position: relative;
    top: auto;
    z-index: 2;
    flex: 0 0 auto;
    align-items: center;
    gap: 18px;
    margin: 0 0 18px;
    padding: 2px 0 16px;
    border-bottom: 1px solid #edf1f5;
    background: #fff;
}
.modal > header > div {
    min-width: 0;
}
.modal > header h2 {
    margin: 5px 0 0;
    color: #172033;
    font-size: clamp(17px, 2vw, 20px);
    line-height: 1.3;
    font-weight: 720;
    overflow-wrap: anywhere;
}
.modal > form {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    min-height: 0;
    overflow-y: auto;
    overflow-x: hidden;
    overscroll-behavior: contain;
    padding: 1px 4px 0 1px;
    scrollbar-gutter: stable;
}
.modal > form > .form-grid {
    flex: 0 0 auto;
    gap: 14px;
}
.modal > form > .items-head {
    flex: 0 0 auto;
}
.modal > form > .item-row {
    flex: 0 0 auto;
}
.modal > form > footer,
.modal > footer {
    position: sticky;
    bottom: 0;
    z-index: 3;
    flex: 0 0 auto;
    margin: 18px 0 0;
    padding: 14px 0 2px;
    border-top: 1px solid #edf1f5;
    background: #fff;
}
.modal .icon-btn:disabled {
    opacity: 0.45;
    cursor: not-allowed;
}
.detail-modal {
    max-height: min(92dvh, 900px);
}
.detail-modal > header {
    position: relative;
    margin: 0 0 16px;
}
.detail-modal > footer {
    margin: 0;
}
.confirm-overlay {
    z-index: 1210;
}
.confirm-modal {
    width: min(460px, 100%);
    max-height: min(90dvh, 560px);
    align-items: center;
    padding: 28px;
    overflow-y: auto;
    text-align: center;
}
.confirm-modal footer {
    position: static;
    display: flex;
    justify-content: flex-end;
    margin-top: 20px;
    padding-top: 16px;
}
.notice {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    border: 1px solid transparent;
    border-radius: 12px;
    padding: 11px 14px;
    font-size: 12px;
    line-height: 1.5;
}
.notice.success {
    border-color: #bbf7d0;
}
.notice.error {
    border-color: #fecaca;
}
@media (max-width: 640px) {
    .overlay {
        align-items: flex-start;
        padding: 10px;
    }
    .modal,
    .modal.large,
    .detail-modal {
        width: 100%;
        max-width: none;
        max-height: calc(100dvh - 20px);
        padding: 18px;
        border-radius: 18px;
    }
    .modal > header {
        margin-bottom: 14px;
        padding-bottom: 13px;
    }
    .modal > form > footer,
    .modal > footer {
        gap: 9px;
        margin-top: 14px;
        padding-top: 12px;
    }
    .modal > form > footer .btn,
    .modal > footer .btn,
    .confirm-modal footer .btn {
        min-height: 42px;
        flex: 1 1 0;
        justify-content: center;
    }
    .confirm-modal {
        align-self: center;
        padding: 24px 18px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .overlay,
    .modal {
        scroll-behavior: auto;
        transition: none !important;
        animation: none !important;
    }
}

</style>
