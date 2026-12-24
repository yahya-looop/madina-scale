<script setup lang="ts">
import { watch, computed, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import InventoryToastStack from '@/components/inventory/InventoryToastStack.vue';
import { notifyInventory } from '@/composables/inventoryToast';
import RestockTransferModal from '@/components/inventory/RestockTransferModal.vue';

interface Props {
    userName?: string;
    userEmail?: string;
}
interface StockRecord {
    id: number;
    product_id?: number | null;
    product_variant_id?: number | null;
    variant_id?: number | null;
    location_id?: number | null;
    quantity: string | number;
    reserved_quantity: string | number;
    available_quantity?: string | number;
    low_stock_threshold: string | number;
    is_low_stock?: boolean;
    product?: { id: number; name: string; sku?: string | null } | null;
    variant?: { id: number; name: string; sku?: string | null } | null;
    location?: { id: number; name: string; code?: string | null } | null;
}
interface ApiResponse<T> {
    data?: T[];
    current_page?: number;
    last_page?: number;
    per_page?: number;
    total?: number;
    from?: number | null;
    to?: number | null;
    message?: string;
}
const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
});
const records = ref<StockRecord[]>([]);
const loading = ref(false);
const error = ref('');
const search = ref('');
const page = ref(1);
const perPage = ref(10);
const lastPage = ref(1);
const total = ref(0);
const restockOpen = ref(false);
const restockSuccess = ref('');
const restockStock = ref<StockRecord | null>(null);
let requestSequence = 0;

const filteredRecords = computed(() => {
    const term = search.value.trim().toLowerCase();
    if (!term) return records.value;
    return records.value.filter((row) =>
        [
            row.product?.name,
            row.product?.sku,
            row.variant?.name,
            row.variant?.sku,
            row.location?.name,
            row.location?.code,
        ].some((value) =>
            String(value ?? '')
                .toLowerCase()
                .includes(term),
        ),
    );
});
function num(value: string | number | null | undefined): number {
    const result = Number(value ?? 0);
    return Number.isFinite(result) ? result : 0;
}
function available(row: StockRecord): number {
    return row.available_quantity !== undefined
        ? num(row.available_quantity)
        : num(row.quantity) - num(row.reserved_quantity);
}
function low(row: StockRecord): boolean {
    return (
        row.is_low_stock ??
        (num(row.low_stock_threshold) > 0 &&
            available(row) <= num(row.low_stock_threshold))
    );
}
function qty(value: number | string): string {
    return new Intl.NumberFormat('en-BD', { maximumFractionDigits: 4 }).format(
        num(value),
    );
}
function messageOf(errorValue: unknown): string {
    return errorValue instanceof Error
        ? errorValue.message
        : 'Unable to load inventory data. Please try again.';
}
async function load(targetPage = page.value): Promise<void> {
    const requestId = ++requestSequence;
    loading.value = true;
    error.value = '';
    try {
        const params = new URLSearchParams({
            page: String(targetPage),
            per_page: String(perPage.value),
        });
        const response = await fetch(
            `/api/v1/backend/inventory/low-stock?${params}`,
            {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );
        const payload = (await response.json()) as ApiResponse<StockRecord>;
        if (!response.ok)
            throw new Error(
                payload.message || `Request failed (HTTP ${response.status}).`,
            );
        if (requestId !== requestSequence) return;
        records.value = Array.isArray(payload.data) ? payload.data : [];
        page.value = payload.current_page ?? targetPage;
        lastPage.value = Math.max(1, payload.last_page ?? 1);
        perPage.value = payload.per_page ?? perPage.value;
        total.value = payload.total ?? records.value.length;
    } catch (err) {
        if (requestId !== requestSequence) return;
        error.value = messageOf(err);
        records.value = [];
        total.value = 0;
    } finally {
        if (requestId === requestSequence) loading.value = false;
    }
}
function changePage(target: number): void {
    const next = Math.max(1, Math.min(target, lastPage.value));
    if (next === page.value || loading.value) return;
    page.value = next;
    void load(next);
}
function openRestock(row: StockRecord): void {
    restockStock.value = row;
    restockOpen.value = true;
}
function closeRestock(): void {
    restockOpen.value = false;
    restockStock.value = null;
}
async function handleRestockCompleted(message: string): Promise<void> {
    closeRestock();
    restockSuccess.value = message;
    await load(page.value);
    window.setTimeout(() => {
        restockSuccess.value = '';
    }, 6000);
}
onMounted(() => void load(1));

// Route all operation feedback through the shared top-right inventory notification layer.
if (typeof error !== 'undefined') watch(error, (message) => { if (message) { notifyInventory('error', message, 'Low-stock records could not be loaded'); error.value = ''; } }, { flush: 'sync' });
if (typeof restockSuccess !== 'undefined') watch(restockSuccess, (message) => { if (message) { notifyInventory('success', message, 'Restock completed'); restockSuccess.value = ''; } }, { flush: 'sync' });
</script>

<template>
    <Head title="Low Stock" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <main class="inventory-page order-master-page">
            <header class="page-header inventory-order-heading">
                <div class="page-heading">
                    <div class="breadcrumb inventory-order-breadcrumb">
                        <a href="/backend/dashboard">Workspace</a>
                        <Icon name="chevron-right" :size="13" />
                        <a href="/backend/inventory">Inventory</a
                        ><Icon name="chevron-right" :size="13" /><strong
                            >Low Stock</strong
                        >
                    </div>
                    <div class="title-row inventory-order-title">
                        <div class="page-title-icon warning">
                            <Icon name="alert-triangle" :size="21" />
                        </div>
                        <div class="title-copy">
                            <h1>Low Stock</h1>
                            <p>
                                Monitor stock balances at or below their
                                configured threshold.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="header-actions">
                    <button
                        class="button"
                        type="button"
                        :disabled="loading"
                        @click="load(page)"
                    >
                        <Icon
                            name="refresh-cw"
                            :size="15"
                            :class="{ spin: loading }"
                        />
                        Refresh
                    </button>
                </div>
            </header>

            <p
                v-if="restockSuccess"
                class="reservation-success page-restock-success"
                role="status"
            >
                <Icon name="circle-check" :size="17" /> {{ restockSuccess }}
            </p>

            <section class="stats-grid" aria-label="Low stock summary">
                <article class="stat-card">
                    <div class="stat-top">
                        <span class="stat-icon amber"
                            ><Icon name="alert-triangle" :size="19" /></span
                        ><span class="stat-caption">All pages</span>
                    </div>
                    <div class="stat-value">{{ qty(total) }}</div>
                    <div class="stat-label">Low-stock records</div>
                    <p class="stat-description">
                        Stock balances meeting the threshold rule.
                    </p>
                </article>
                <article class="stat-card">
                    <div class="stat-top">
                        <span class="stat-icon blue"
                            ><Icon name="clipboard-list" :size="19" /></span
                        ><span class="stat-caption">Current page</span>
                    </div>
                    <div class="stat-value">{{ qty(records.length) }}</div>
                    <div class="stat-label">Records displayed</div>
                    <p class="stat-description">
                        Matching low-stock rows on this page.
                    </p>
                </article>
                <article class="stat-card">
                    <div class="stat-top">
                        <span class="stat-icon green"
                            ><Icon name="circle-check" :size="19" /></span
                        ><span class="stat-caption">Current page</span>
                    </div>
                    <div class="stat-value">
                        {{
                            qty(
                                records.reduce(
                                    (sum, row) => sum + available(row),
                                    0,
                                ),
                            )
                        }}
                    </div>
                    <div class="stat-label">Available quantity</div>
                    <p class="stat-description">
                        Available quantity across displayed records.
                    </p>
                </article>
                <article class="stat-card">
                    <div class="stat-top">
                        <span class="stat-icon violet"
                            ><Icon name="map-pin" :size="19" /></span
                        ><span class="stat-caption">Current page</span>
                    </div>
                    <div class="stat-value">
                        {{
                            qty(
                                new Set(
                                    records
                                        .map((row) => row.location?.id)
                                        .filter(Boolean),
                                ).size,
                            )
                        }}
                    </div>
                    <div class="stat-label">Locations affected</div>
                    <p class="stat-description">
                        Distinct locations in these results.
                    </p>
                </article>
            </section>

            <section class="card">
                <div class="section-heading">
                    <div class="section-icon warning">
                        <Icon name="alert-triangle" :size="18" />
                    </div>
                    <div class="section-heading-copy">
                        <h2>Low-stock records</h2>
                        <p>
                            Stock balances at or below their configured
                            threshold.
                        </p>
                    </div>
                    <span class="record-badge">{{ qty(total) }} records</span>
                </div>
                <div class="table-toolbar">
                    <label class="search-box"
                        ><Icon name="search" :size="16" /><input
                            v-model="search"
                            type="search"
                            placeholder="Search product, SKU or location..."
                            aria-label="Search low-stock records" /><button
                            v-if="search"
                            class="clear-search"
                            type="button"
                            aria-label="Clear search"
                            @click="search = ''"
                        >
                            <Icon name="x" :size="14" /></button
                    ></label>
                    <div class="toolbar-right">
                        <label for="low-stock-rows" class="rows-label"
                            >Rows</label
                        >
                        <div class="select-wrap">
                            <select
                                id="low-stock-rows"
                                v-model.number="perPage"
                                @change="
                                    page = 1;
                                    load(1);
                                "
                            >
                                <option :value="10">10</option>
                                <option :value="25">25</option>
                                <option :value="50">50</option>
                                <option :value="100">100</option></select
                            ><Icon name="chevron-down" :size="14" />
                        </div>
                    </div>
                </div>

                <div v-if="error" class="state-panel" role="alert">
                    <div class="state-icon error">
                        <Icon name="alert-circle" :size="22" />
                    </div>
                    <h3>Unable to load low-stock records</h3>
                    <p>{{ error }}</p>
                    <button class="button" type="button" @click="load(page)">
                        Try again
                    </button>
                </div>
                <div
                    v-else-if="loading && records.length === 0"
                    class="state-panel"
                >
                    <div class="state-icon">
                        <Icon name="loader-2" :size="22" class="spin" />
                    </div>
                    <h3>Loading low-stock records</h3>
                    <p>Retrieving current stock thresholds...</p>
                </div>
                <div
                    v-else-if="filteredRecords.length === 0"
                    class="state-panel compact-state"
                >
                    <div class="state-icon">
                        <Icon
                            :name="search ? 'search' : 'check-circle-2'"
                            :size="22"
                        />
                    </div>
                    <h3>
                        {{
                            search
                                ? 'No matching records'
                                : 'No low-stock records'
                        }}
                    </h3>
                    <p>
                        {{
                            search
                                ? 'Try a different product, SKU or location.'
                                : 'When a stock balance reaches its configured threshold, it will appear here.'
                        }}
                    </p>
                    <button
                        v-if="search"
                        class="text-button"
                        type="button"
                        @click="search = ''"
                    >
                        Clear search
                    </button>
                    <button
                        v-else
                        class="text-button"
                        type="button"
                        @click="load(page)"
                    >
                        Refresh records
                    </button>
                </div>
                <div
                    v-else
                    class="table-container"
                    :class="{ 'is-refreshing': loading }"
                >
                    <table>
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Location</th>
                                <th class="numeric">On hand</th>
                                <th class="numeric">Reserved</th>
                                <th class="numeric">Available</th>
                                <th class="numeric">Threshold</th>
                                <th>Status</th>
                                <th class="actions-heading">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in filteredRecords" :key="row.id">
                                <td>
                                    <div class="product-cell">
                                        <span class="product-avatar"
                                            ><Icon
                                                name="package"
                                                :size="17" /></span
                                        ><span class="product-details"
                                            ><strong>{{
                                                row.product?.name ??
                                                'Unknown product'
                                            }}</strong
                                            ><small>{{
                                                row.variant?.sku ||
                                                row.product?.sku ||
                                                'No SKU'
                                            }}</small
                                            ><small v-if="row.variant?.name">{{
                                                row.variant.name
                                            }}</small></span
                                        >
                                    </div>
                                </td>
                                <td>
                                    <span class="location-cell"
                                        ><strong>{{
                                            row.location?.name ??
                                            'Unknown location'
                                        }}</strong
                                        ><small>{{
                                            row.location?.code || ''
                                        }}</small></span
                                    >
                                </td>
                                <td class="numeric">{{ qty(row.quantity) }}</td>
                                <td class="numeric muted">
                                    {{ qty(row.reserved_quantity) }}
                                </td>
                                <td class="numeric available">
                                    {{ qty(available(row)) }}
                                </td>
                                <td class="numeric muted">
                                    {{ qty(row.low_stock_threshold) }}
                                </td>
                                <td>
                                    <span class="status-badge"
                                        ><span class="status-dot"></span>Low
                                        stock</span
                                    >
                                </td>
                                <td class="actions-cell">
                                    <button
                                        class="button button-primary restock-row-button"
                                        type="button"
                                        :disabled="
                                            loading ||
                                            !row.location_id ||
                                            (!row.product_id &&
                                                !(
                                                    row.product_variant_id ??
                                                    row.variant_id
                                                ))
                                        "
                                        @click="openRestock(row)"
                                    >
                                        <Icon name="repeat-once" :size="14" />
                                        Restock
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <footer v-if="total > 0" class="table-footer">
                    <p>
                        Showing <strong>{{ (page - 1) * perPage + 1 }}</strong
                        >–<strong>{{ Math.min(page * perPage, total) }}</strong>
                        of <strong>{{ qty(total) }}</strong> records
                        <span v-if="search"
                            >· {{ filteredRecords.length }} visible on this
                            page</span
                        >
                    </p>
                    <nav class="pagination" aria-label="Low-stock pagination">
                        <button
                            class="pagination-button"
                            type="button"
                            :disabled="page <= 1 || loading"
                            aria-label="Previous page"
                            @click="changePage(page - 1)"
                        >
                            <Icon name="chevron-left" :size="16" /></button
                        ><span
                            >Page <strong>{{ page }}</strong> of
                            <strong>{{ lastPage }}</strong></span
                        ><button
                            class="pagination-button"
                            type="button"
                            :disabled="page >= lastPage || loading"
                            aria-label="Next page"
                            @click="changePage(page + 1)"
                        >
                            <Icon name="chevron-right" :size="16" />
                        </button>
                    </nav>
                </footer>
            </section>

            <RestockTransferModal
                v-if="restockOpen && restockStock"
                :stock="restockStock"
                @close="closeRestock"
                @completed="handleRestockCompleted"
            />
        </main>
    </ErpLayout>
    <InventoryToastStack />
</template>

<style scoped>
.inventory-page {
    --page-bg: var(--background, #f6f8fb);
    --surface-color: var(--surface, #ffffff);
    --border-color: var(--border, #e5e7eb);
    --text-primary-color: var(--text-primary, #111827);
    --text-secondary-color: var(--text-secondary, #667085);
    --text-tertiary-color: var(--text-tertiary, #98a2b3);
    --primary-color: var(--primary, #2563eb);

    min-width: 0;
    min-height: 100%;
    padding: 0;
    color: var(--text-primary-color);
    background: var(--page-bg);
    font-size: 12px;
}

.inventory-page *,
.inventory-page *::before,
.inventory-page *::after {
    box-sizing: border-box;
}

.page-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 24px;
    max-width: 1480px;
    margin: 0 auto 18px;
}

.page-heading,
.title-copy,
.section-heading-copy {
    min-width: 0;
}

.breadcrumb {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 9px;
    color: var(--text-tertiary-color);
    font-size: 12px;
}

.breadcrumb strong {
    color: var(--text-secondary-color);
    font-weight: 600;
}

.title-row {
    display: flex;
    align-items: flex-start;
    gap: 12px;
}

.page-title-icon,
.section-icon,
.stat-icon {
    display: grid;
    flex: 0 0 auto;
    place-items: center;
}

.page-title-icon {
    width: 42px;
    height: 42px;
    margin-top: 2px;
    border: 1px solid rgb(37 99 235 / 11%);
    border-radius: 12px;
    background: rgb(37 99 235 / 8%);
    color: var(--primary-color);
}

h1 {
    margin: 0;
    color: var(--text-primary-color);
    font-size: 26px;
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -0.03em;
}

.page-header p {
    max-width: 680px;
    margin: 6px 0 0;
    color: var(--text-secondary-color);
    font-size: 13px;
    line-height: 1.5;
}

.header-actions {
    display: flex;
    align-items: center;
    gap: 9px;
    padding-top: 25px;
}

.button {
    display: inline-flex;
    min-height: 38px;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 0 13px;
    border: 1px solid var(--border-color);
    border-radius: 9px;
    background: var(--surface-color);
    color: var(--text-secondary-color);
    font: inherit;
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
    transition:
        border-color 0.2s ease,
        background 0.2s ease,
        color 0.2s ease,
        transform 0.2s ease,
        box-shadow 0.2s ease;
}

.button:hover:not(:disabled) {
    border-color: var(--primary-color);
    color: var(--primary-color);
}

.button:disabled {
    cursor: not-allowed;
    opacity: 0.55;
}

.context-strip {
    display: flex;
    align-items: center;
    gap: 17px;
    max-width: 1480px;
    margin: 0 auto 20px;
    padding: 12px 15px;
    border: 1px solid var(--border-color);
    border-radius: 12px;
    background: var(--surface-color);
    box-shadow: 0 2px 8px rgb(16 24 40 / 2%);
}

.context-item {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: 9px;
}

.context-item > div {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 2px;
}

.context-item strong {
    color: var(--text-primary-color);
    font-size: 11px;
    font-weight: 700;
}

.context-item div span {
    color: var(--text-tertiary-color);
    font-size: 10px;
}

.context-dot,
.context-number {
    display: grid;
    flex: 0 0 auto;
    width: 27px;
    height: 27px;
    place-items: center;
    border-radius: 8px;
}

.context-dot {
    background: rgb(37 99 235 / 9%);
}

.context-dot::after {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--primary-color);
    content: '';
}

.context-number {
    border: 1px solid var(--border-color);
    background: #fafbfc;
    color: var(--text-tertiary-color);
    font-size: 9px;
    font-weight: 700;
}

.context-divider {
    width: 1px;
    height: 27px;
    flex: 0 0 auto;
    background: var(--border-color);
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    max-width: 1480px;
    margin: 0 auto 20px;
}

.stat-card {
    min-width: 0;
    padding: 17px 18px;
    border: 1px solid var(--border-color);
    border-radius: 14px;
    background: var(--surface-color);
    box-shadow: 0 2px 10px rgb(16 24 40 / 2.5%);
    transition:
        transform 0.2s ease,
        border-color 0.2s ease,
        box-shadow 0.2s ease;
    animation: card-enter 0.35s ease both;
}

.stat-card:hover {
    transform: translateY(-2px);
    border-color: #d7deeb;
    box-shadow: 0 7px 18px rgb(16 24 40 / 5%);
}

.stat-card:nth-child(2) {
    animation-delay: 40ms;
}

.stat-card:nth-child(3) {
    animation-delay: 80ms;
}

.stat-card:nth-child(4) {
    animation-delay: 120ms;
}

.stat-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 13px;
}

.stat-icon {
    width: 38px;
    height: 38px;
    border: 1px solid transparent;
    border-radius: 11px;
}

.stat-icon.blue {
    border-color: rgb(37 99 235 / 10%);
    background: rgb(37 99 235 / 8%);
    color: #2563eb;
}

.stat-icon.green {
    border-color: rgb(22 163 74 / 10%);
    background: rgb(22 163 74 / 8%);
    color: #16a34a;
}

.stat-icon.amber {
    border-color: rgb(217 119 6 / 12%);
    background: rgb(217 119 6 / 9%);
    color: #b7791f;
}

.stat-icon.violet {
    border-color: rgb(124 58 237 / 10%);
    background: rgb(124 58 237 / 8%);
    color: #7c3aed;
}

.stat-caption {
    color: var(--text-tertiary-color);
    font-size: 10px;
    font-weight: 600;
}

.stat-value {
    overflow-wrap: anywhere;
    color: var(--text-primary-color);
    font-size: 25px;
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -0.035em;
    font-variant-numeric: tabular-nums;
}

.stat-label {
    margin-top: 5px;
    color: var(--text-primary-color);
    font-size: 12px;
    font-weight: 650;
}

.stat-description {
    margin: 7px 0 0;
    color: var(--text-tertiary-color);
    font-size: 10px;
    line-height: 1.5;
}

.card {
    max-width: 1480px;
    margin: 0 auto;
    border: 1px solid var(--border-color);
    border-radius: 14px;
    background: var(--surface-color);
    box-shadow: 0 2px 10px rgb(16 24 40 / 2.5%);
}

.stock-card {
    overflow: hidden;
}

.section-heading {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 21px 21px 0;
}

.section-icon {
    width: 37px;
    height: 37px;
    border: 1px solid rgb(37 99 235 / 10%);
    border-radius: 10px;
    background: rgb(37 99 235 / 7%);
    color: var(--primary-color);
}

.section-heading h2 {
    margin: 1px 0 3px;
    color: var(--text-primary-color);
    font-size: 14px;
    font-weight: 700;
}

.section-heading p {
    margin: 0;
    color: var(--text-secondary-color);
    font-size: 11px;
    line-height: 1.5;
}

.record-badge {
    flex: 0 0 auto;
    margin-left: auto;
    padding: 6px 9px;
    border: 1px solid var(--border-color);
    border-radius: 7px;
    background: #fafbfc;
    color: var(--text-secondary-color);
    font-size: 10px;
    font-weight: 650;
    font-variant-numeric: tabular-nums;
}

.table-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 18px 21px;
}

.search-box {
    display: flex;
    width: min(100%, 390px);
    min-width: 0;
    height: 39px;
    align-items: center;
    gap: 9px;
    padding: 0 11px;
    border: 1px solid var(--border-color);
    border-radius: 9px;
    background: var(--surface-color);
    color: var(--text-tertiary-color);
    transition:
        border-color 0.18s ease,
        box-shadow 0.18s ease;
}

.search-box:focus-within {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px rgb(37 99 235 / 8%);
}

.search-box input {
    width: 100%;
    min-width: 0;
    height: 100%;
    padding: 0;
    border: 0;
    outline: 0;
    background: transparent;
    color: var(--text-primary-color);
    font: inherit;
    font-size: 11px;
}

.search-box input::placeholder {
    color: var(--text-tertiary-color);
}

.clear-search {
    display: grid;
    flex: 0 0 auto;
    width: 25px;
    height: 25px;
    place-items: center;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--text-tertiary-color);
    cursor: pointer;
}

.clear-search:hover {
    background: #f3f4f6;
    color: var(--text-primary-color);
}

.toolbar-right {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    gap: 8px;
}

.rows-label {
    color: var(--text-secondary-color);
    font-size: 11px;
    font-weight: 600;
}

.select-wrap {
    position: relative;
    display: flex;
    min-width: 70px;
    height: 35px;
    align-items: center;
}

.select-wrap select {
    width: 100%;
    height: 100%;
    padding: 0 28px 0 10px;
    appearance: none;
    border: 1px solid var(--border-color);
    border-radius: 8px;
    outline: none;
    background: var(--surface-color);
    color: var(--text-primary-color);
    font: inherit;
    font-size: 11px;
    cursor: pointer;
}

.select-wrap select:focus-visible {
    border-color: var(--primary-color);
    box-shadow: 0 0 0 3px rgb(37 99 235 / 8%);
}

.select-wrap > svg {
    position: absolute;
    right: 9px;
    pointer-events: none;
    color: var(--text-tertiary-color);
}

.table-container {
    width: 100%;
    overflow-x: auto;
    border-top: 1px solid var(--border-color);
    transition: opacity 0.18s ease;
}

.table-container.is-refreshing {
    opacity: 0.65;
}

table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    text-align: left;
    white-space: nowrap;
}

thead {
    background: #f8fafc;
}

th {
    padding: 12px 15px;
    border-bottom: 1px solid var(--border-color);
    color: var(--text-secondary-color);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.025em;
}

th:first-child,
td:first-child {
    padding-left: 21px;
}

th:last-child,
td:last-child {
    padding-right: 21px;
}

td {
    padding: 13px 15px;
    border-bottom: 1px solid #eef0f4;
    color: var(--text-secondary-color);
    font-size: 11px;
    vertical-align: middle;
}

tbody tr {
    transition: background 0.16s ease;
}

tbody tr:hover {
    background: #fafcff;
}

tbody tr:last-child td {
    border-bottom: 0;
}

.numeric-cell {
    text-align: right;
    font-variant-numeric: tabular-nums;
}

.quantity-cell,
.available-cell {
    color: var(--text-primary-color);
    font-weight: 700;
}

.muted-number {
    color: var(--text-secondary-color);
    font-variant-numeric: tabular-nums;
}

.product-cell {
    display: flex;
    min-width: 180px;
    align-items: center;
    gap: 10px;
}

.product-avatar {
    display: grid;
    width: 35px;
    height: 35px;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid var(--border-color);
    border-radius: 9px;
    background: #f8fafc;
    color: #64748b;
}

.product-details,
.location-cell {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 4px;
}

.product-details strong,
.location-cell strong {
    max-width: 240px;
    overflow: hidden;
    color: var(--text-primary-color);
    font-size: 11px;
    font-weight: 650;
    text-overflow: ellipsis;
}

.product-details span,
.location-cell span {
    color: var(--text-tertiary-color);
    font-size: 10px;
}

.product-details small {
    color: var(--text-secondary-color);
    font-size: 10px;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 8px;
    border: 1px solid transparent;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 650;
}

.status-dot {
    width: 6px;
    height: 6px;
    flex: 0 0 auto;
    border-radius: 50%;
    background: currentColor;
}

.status-normal {
    border-color: #bbf7d0;
    background: #f0fdf4;
    color: #15803d;
}

.status-low {
    border-color: #fed7aa;
    background: #fff7ed;
    color: #c2410c;
}

.state-panel {
    display: flex;
    min-height: 245px;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 30px 22px;
    text-align: center;
}

.state-panel h3 {
    margin: 12px 0 5px;
    color: var(--text-primary-color);
    font-size: 13px;
    font-weight: 700;
}

.state-panel p {
    max-width: 410px;
    margin: 0 0 16px;
    color: var(--text-secondary-color);
    font-size: 11px;
    line-height: 1.6;
}

.state-icon,
.loading-icon {
    display: grid;
    width: 48px;
    height: 48px;
    place-items: center;
    border: 1px solid var(--border-color);
    border-radius: 13px;
    background: #f8fafc;
    color: #64748b;
}

.error-icon {
    border-color: #fecaca;
    background: #fef2f2;
    color: #dc2626;
}

.loading-icon {
    border-color: rgb(37 99 235 / 12%);
    background: rgb(37 99 235 / 7%);
    color: var(--primary-color);
}

.compact-state {
    min-height: 205px;
}

.text-button {
    padding: 5px;
    border: 0;
    background: transparent;
    color: var(--primary-color);
    font: inherit;
    font-size: 11px;
    font-weight: 650;
    cursor: pointer;
}

.text-button:hover {
    text-decoration: underline;
}

.table-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 15px 21px;
    border-top: 1px solid var(--border-color);
}

.pagination-summary {
    margin: 0;
    color: var(--text-secondary-color);
    font-size: 10px;
    line-height: 1.6;
}

.pagination-summary strong,
.page-indicator strong {
    color: var(--text-primary-color);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.filtered-note {
    color: var(--text-tertiary-color);
}

.pagination {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    gap: 10px;
}

.pagination-button {
    display: grid;
    width: 32px;
    height: 32px;
    place-items: center;
    border: 1px solid var(--border-color);
    border-radius: 8px;
    background: var(--surface-color);
    color: var(--text-secondary-color);
    cursor: pointer;
    transition:
        border-color 0.18s ease,
        background 0.18s ease,
        color 0.18s ease;
}

.pagination-button:hover:not(:disabled) {
    border-color: var(--primary-color);
    background: rgb(37 99 235 / 5%);
    color: var(--primary-color);
}

.pagination-button:disabled {
    cursor: not-allowed;
    opacity: 0.4;
}

.page-indicator {
    color: var(--text-secondary-color);
    font-size: 10px;
    white-space: nowrap;
}

.page-footnote {
    display: flex;
    align-items: flex-start;
    gap: 7px;
    margin: 14px 2px 0;
    color: var(--text-tertiary-color);
    font-size: 10px;
    line-height: 1.6;
}

.page-footnote svg {
    flex: 0 0 auto;
    margin-top: 1px;
}

.spin {
    animation: spin 0.9s linear infinite;
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}

@keyframes card-enter {
    from {
        opacity: 0;
        transform: translateY(5px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@media (max-width: 1100px) {
    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .context-strip {
        gap: 11px;
    }

    .context-item div span {
        max-width: 180px;
    }
}

@media (max-width: 760px) {
    .page-header {
        flex-direction: column;
        gap: 12px;
    }

    .header-actions {
        padding-top: 0;
    }

    h1 {
        font-size: 23px;
    }

    .page-header p {
        font-size: 12px;
    }

    .context-strip {
        align-items: stretch;
        flex-direction: column;
        gap: 12px;
        padding: 13px;
    }

    .context-divider {
        width: 100%;
        height: 1px;
    }

    .context-item div span {
        max-width: none;
    }

    .stats-grid {
        gap: 11px;
    }

    .stat-card {
        padding: 14px;
    }

    .stat-value {
        font-size: 22px;
    }

    .section-heading {
        padding: 16px 15px 0;
    }

    .table-toolbar {
        align-items: stretch;
        flex-direction: column;
        padding: 15px;
    }

    .search-box {
        width: 100%;
    }

    .toolbar-right {
        justify-content: flex-end;
    }

    th:first-child,
    td:first-child {
        padding-left: 15px;
    }

    th:last-child,
    td:last-child {
        padding-right: 15px;
    }

    .table-footer {
        align-items: flex-start;
        flex-direction: column;
        padding: 14px 15px;
    }

    .pagination {
        align-self: flex-end;
    }

    .record-badge {
        font-size: 9px;
    }
}

@media (max-width: 430px) {
    .stats-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .stat-card {
        padding: 15px;
    }

    .record-badge {
        max-width: 90px;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .section-heading p {
        max-width: 240px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .inventory-page *,
    .inventory-page *::before,
    .inventory-page *::after {
        scroll-behavior: auto !important;
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
    }
}

/* Compact typography refinement aligned with Settings > Activity Logs. */
.inventory-page {
    font-size: 12px;
}
.breadcrumb {
    font-size: 10px;
}
.title-copy h1 {
    font-size: 20px;
}
.title-copy p {
    font-size: 11px;
}
.stat-value {
    font-size: 21px;
}
.stat-label {
    font-size: 11px;
}
.stat-description {
    font-size: 10px;
}
.section-heading-copy h2 {
    font-size: 13px;
}
.section-heading-copy p {
    font-size: 10px;
}
.button,
.text-button {
    font-size: 11px;
}
.table-toolbar input,
.table-toolbar select,
.rows-label {
    font-size: 10px;
}
table {
    font-size: 11px;
}
table th {
    font-size: 9px;
}
.product-details strong,
.location-cell strong {
    font-size: 11px;
}
.product-details small,
.location-cell small {
    font-size: 9px;
}
.table-footer,
.pagination {
    font-size: 10px;
}
.state-panel h3 {
    font-size: 12px;
}
.state-panel p {
    font-size: 10px;
}
@media (max-width: 720px) {
    .title-copy h1 {
        font-size: 18px;
    }
    .stat-value {
        font-size: 19px;
    }
}

/* Shared Inventory table variants */
.numeric {
    text-align: right;
    font-variant-numeric: tabular-nums;
}
.muted {
    color: var(--text-secondary-color);
    font-variant-numeric: tabular-nums;
}
.available {
    color: var(--text-primary-color);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.quantity {
    color: var(--text-primary-color);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.reference-cell {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 4px;
}
.reference-cell strong {
    max-width: 260px;
    overflow: hidden;
    color: var(--text-primary-color);
    font-size: 11px;
    font-weight: 650;
    text-overflow: ellipsis;
}
.reference-cell small {
    max-width: 260px;
    overflow: hidden;
    color: var(--text-tertiary-color);
    font-size: 10px;
    text-overflow: ellipsis;
}
.date-cell {
    color: var(--text-secondary-color);
    font-size: 10px;
    white-space: nowrap;
}
.movement-kind {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    width: fit-content;
    padding: 6px 9px;
    border: 1px solid var(--border-color);
    border-radius: 8px;
    background: #f8fafc;
    color: var(--text-secondary-color);
    font-size: 10px;
    font-weight: 650;
}
.movement-kind.kind-receive {
    border-color: #bbf7d0;
    background: #f0fdf4;
    color: #15803d;
}
.movement-kind.kind-issue {
    border-color: #fecaca;
    background: #fef2f2;
    color: #b91c1c;
}
.movement-kind.kind-transfer {
    border-color: #bfdbfe;
    background: #eff6ff;
    color: #1d4ed8;
}
.movement-kind.kind-adjust {
    border-color: #fed7aa;
    background: #fff7ed;
    color: #b45309;
}
.page-title-icon.warning {
    border-color: #fed7aa;
    background: #fff7ed;
    color: #d97706;
}
.section-icon.warning {
    border-color: #fed7aa;
    background: #fff7ed;
    color: #d97706;
}

/* Restock modal shared with the Inventory page workflow. */
.reservation-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1200;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgb(15 23 42 / 58%);
    backdrop-filter: blur(3px);
}
.reservation-modal {
    width: min(650px, 100%);
    max-height: min(90vh, 900px);
    overflow: auto;
    border: 1px solid #e6eaf0;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 24px 80px rgb(15 23 42 / 28%);
}
.reservation-modal-header {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 22px 24px;
    border-bottom: 1px solid #edf0f5;
}
.reservation-modal-heading-icon {
    display: grid;
    width: 46px;
    height: 46px;
    flex: 0 0 auto;
    place-items: center;
    border-radius: 13px;
    background: #eef4ff;
    color: #3159c9;
}
.reservation-modal-heading-copy {
    min-width: 0;
    flex: 1;
}
.reservation-modal-heading-copy > span {
    color: #64748b;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 0.1em;
}
.reservation-modal-heading-copy h2 {
    margin: 4px 0 3px;
    color: #101828;
    font-size: 21px;
    font-weight: 780;
    letter-spacing: -0.03em;
}
.reservation-modal-heading-copy p {
    margin: 0;
    color: #667085;
    font-size: 11px;
    overflow-wrap: anywhere;
}
.reservation-close {
    display: grid;
    width: 35px;
    height: 35px;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    background: #fff;
    color: #667085;
    cursor: pointer;
}
.reservation-form {
    padding: 20px 24px 0;
}
.reservation-availability {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 9px;
    margin-bottom: 20px;
}
.reservation-availability > div {
    display: flex;
    flex-direction: column;
    gap: 7px;
    padding: 12px;
    border: 1px solid #e7edf5;
    border-radius: 11px;
    background: #f8fafc;
}
.reservation-availability span {
    color: #667085;
    font-size: 10px;
}
.reservation-availability strong {
    color: #101828;
    font-size: 20px;
    font-variant-numeric: tabular-nums;
}
.reservation-availability > div:last-child {
    border-color: #cfe0ff;
    background: #f1f6ff;
}
.reservation-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px 13px;
}
.reservation-field {
    display: flex;
    min-width: 0;
    flex-direction: column;
    gap: 7px;
    color: #344054;
    font-size: 11px;
    font-weight: 700;
}
.reservation-field-full {
    grid-column: 1 / -1;
}
.reservation-field b {
    color: #dc2626;
}
.reservation-field span small {
    color: #98a2b3;
    font-size: 10px;
    font-weight: 500;
}
.reservation-field input,
.reservation-field textarea {
    width: 100%;
    min-width: 0;
    border: 1px solid #d0d5dd;
    border-radius: 9px;
    padding: 10px 11px;
    outline: none;
    background: #fff;
    color: #101828;
    font: inherit;
    font-size: 12px;
    font-weight: 500;
}
.reservation-field textarea {
    resize: vertical;
}
.reservation-field input:focus,
.reservation-field textarea:focus {
    border-color: #6485e8;
    box-shadow: 0 0 0 3px rgb(79 110 220 / 12%);
}
.reservation-field > small {
    color: #98a2b3;
    font-size: 10px;
    font-weight: 500;
}
.reservation-error {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin: 15px 0 0;
    padding: 11px 12px;
    border: 1px solid #fecaca;
    border-radius: 9px;
    background: #fef2f2;
    color: #b91c1c;
    font-size: 11px;
    line-height: 1.5;
}
.reservation-error svg {
    flex: 0 0 auto;
    margin-top: 1px;
}
.reservation-success {
    margin: 15px 0 0;
    padding: 11px 12px;
    border: 1px solid #86efac;
    border-radius: 9px;
    background: #f0fdf4;
    color: #166534;
    font-size: 11px;
    line-height: 1.5;
}
.reservation-modal-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin: 20px -24px 0;
    padding: 15px 24px;
    border-top: 1px solid #edf0f5;
    background: #fbfcfe;
}
.reservation-modal-footer > div {
    display: flex;
    gap: 8px;
}
.reservation-history-link {
    color: #475467;
    font-size: 10px;
    font-weight: 650;
}
.actions-heading,
.actions-cell {
    text-align: right;
    white-space: nowrap;
}
.restock-row-button {
    min-height: 31px;
    padding: 0 9px;
    font-size: 11px;
}
.button-primary {
    border-color: #3159c9;
    background: #3159c9;
    color: #fff;
}
.button-primary:hover:not(:disabled) {
    border-color: #2547a7;
    background: #2547a7;
    color: #fff;
}
@media (max-width: 700px) {
    .actions-heading,
    .actions-cell {
        text-align: left;
    }
}
@media (max-width: 600px) {
    .reservation-backdrop {
        align-items: flex-end;
        padding: 7px;
    }
    .reservation-modal {
        max-height: 96vh;
        border-radius: 17px 17px 12px 12px;
    }
    .reservation-modal-header {
        padding: 15px;
    }
    .reservation-form {
        padding: 15px 14px 0;
    }
    .reservation-modal-heading-copy h2 {
        font-size: 18px;
    }
    .reservation-availability {
        gap: 6px;
    }
    .reservation-availability > div {
        padding: 9px 7px;
    }
    .reservation-availability strong {
        font-size: 17px;
    }
    .reservation-availability span {
        font-size: 9px;
    }
    .reservation-form-grid {
        grid-template-columns: minmax(0, 1fr);
    }
    .reservation-field-full {
        grid-column: auto;
    }
    .reservation-modal-footer {
        align-items: stretch;
        flex-direction: column-reverse;
        margin: 16px -14px 0;
        padding: 12px 14px;
    }
    .reservation-modal-footer > div {
        width: 100%;
    }
    .reservation-modal-footer > div button {
        flex: 1;
    }
    .reservation-history-link {
        text-align: center;
    }
}

/* Inventory modal stack follows Orders/Product Management layering. */
reservation-backdrop { position: fixed !important; inset: 0 !important; z-index: 1000 !important; isolation: isolate !important; }
@media(max-width:640px){
reservation-backdrop { padding: 10px !important; }
}

/* Premium dialog shell and responsive behavior aligned with Order Management. */
.reservation-modal {
    max-height: min(92dvh, 1100px) !important;
    overflow: hidden !important;
    border: 1px solid #e4eaf0 !important;
    border-radius: 18px !important;
    background: #fff !important;
    box-shadow: 0 30px 100px rgb(2 8 23 / 30%) !important;
  }
reservation-backdrop {
    background: #080f1e94 !important;
    -webkit-backdrop-filter: blur(12px) saturate(.78) !important;
    backdrop-filter: blur(12px) saturate(.78) !important;
  }
@media(max-width:640px){
.reservation-modal { width: calc(100vw - 20px) !important; max-height: calc(100dvh - 20px) !important; border-radius: 15px !important; }
}

/* Correctly scoped primary modal layer. */
.reservation-backdrop { z-index: 1000 !important; isolation: isolate !important; background: rgb(8 15 30 / 58%) !important; backdrop-filter: blur(10px) saturate(.82) !important; }
.reservation-modal { max-height: min(92dvh, 1100px) !important; overflow: auto !important; overscroll-behavior: contain; }


/* Orders Management-inspired page heading */
.inventory-order-heading {
    align-items: flex-end !important;
    gap: 20px !important;
    margin-bottom: 28px !important;
}
.inventory-order-heading .inventory-order-breadcrumb,
.inventory-order-heading .breadcrumb,
.inventory-order-heading .reservation-breadcrumb {
    align-items: center;
    gap: 8px;
    margin-bottom: 14px !important;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
    line-height: 1.3;
}
.inventory-order-heading .inventory-order-breadcrumb a,
.inventory-order-heading .breadcrumb a,
.inventory-order-heading .reservation-breadcrumb a {
    color: inherit;
    text-decoration: none;
}
.inventory-order-heading .inventory-order-title,
.inventory-order-heading .title-row,
.inventory-order-heading .reservation-title-row {
    align-items: center !important;
    gap: 14px !important;
}
.inventory-order-heading .page-title-icon,
.inventory-order-heading .reservation-page-icon {
    width: 50px !important;
    height: 50px !important;
    min-width: 50px;
    margin-top: 0 !important;
    border-radius: 16px !important;
}
.inventory-order-heading .title-copy h1,
.inventory-order-heading .reservation-title-row h1 {
    font-size: clamp(24px, 2.2vw, 32px) !important;
    line-height: 1.15 !important;
    font-weight: 750 !important;
    letter-spacing: -0.04em !important;
}
.inventory-order-heading .title-copy p,
.inventory-order-heading .reservation-title-row p {
    max-width: 680px;
    margin: 5px 0 0 !important;
    color: var(--muted-foreground, #788397);
    font-size: 13px !important;
    line-height: 1.5;
}
.inventory-order-heading .header-actions,
.inventory-order-heading .reservation-page-actions {
    align-items: center !important;
    padding-top: 0 !important;
    padding-bottom: 1px;
}
@media (max-width: 760px) {
    .inventory-order-heading {
        align-items: flex-start !important;
        flex-direction: column;
        gap: 16px !important;
        margin-bottom: 22px !important;
    }
    .inventory-order-heading .header-actions,
    .inventory-order-heading .reservation-page-actions {
        width: 100%;
        flex-wrap: wrap;
    }
}



/* Inventory page hero: mirror the Orders Management heading hierarchy. */
.inventory-page .page-header.inventory-order-heading {
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    gap: 24px !important;
    width: 100%;
    margin: 0 auto 22px !important;
}
.inventory-page .page-header.inventory-order-heading > .page-heading {
    display: flex !important;
    flex: 1 1 auto;
    flex-direction: column !important;
    align-items: flex-start !important;
    gap: 0 !important;
    min-width: 0;
}
.inventory-page .page-header.inventory-order-heading .breadcrumb.inventory-order-breadcrumb {
    display: flex !important;
    order: 0 !important;
    align-items: center !important;
    flex-wrap: wrap;
    gap: 8px !important;
    margin: 0 0 14px !important;
    font-size: 12px !important;
    line-height: 1.4 !important;
}
.inventory-page .page-header.inventory-order-heading .title-row.inventory-order-title {
    display: flex !important;
    order: 1 !important;
    align-items: center !important;
    gap: 14px !important;
    min-width: 0;
}
.inventory-page .page-header.inventory-order-heading .page-title-icon {
    width: 50px !important;
    height: 50px !important;
    min-width: 50px !important;
    margin: 0 !important;
    border-radius: 14px !important;
}
.inventory-page .page-header.inventory-order-heading .title-copy h1 {
    margin: 0 !important;
    font-size: 30px !important;
    line-height: 1.2 !important;
    font-weight: 750 !important;
    letter-spacing: -0.035em !important;
}
.inventory-page .page-header.inventory-order-heading .title-copy p {
    margin: 6px 0 0 !important;
    font-size: 14px !important;
    line-height: 1.5 !important;
}
.inventory-page .page-header.inventory-order-heading > :not(.page-heading) {
    flex: 0 0 auto;
}
@media (max-width: 760px) {
    .inventory-page .page-header.inventory-order-heading {
        align-items: flex-start !important;
        flex-direction: column !important;
        gap: 14px !important;
    }
    .inventory-page .page-header.inventory-order-heading .title-row.inventory-order-title {
        align-items: flex-start !important;
    }
    .inventory-page .page-header.inventory-order-heading .title-copy h1 {
        font-size: 25px !important;
    }
    .inventory-page .page-header.inventory-order-heading > :not(.page-heading) {
        align-self: flex-end;
    }
}

</style>
