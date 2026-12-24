<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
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

interface InventoryStock {
    id: number;
    product_id?: number;
    variant_id?: number | null;
    product_variant_id?: number | null;
    location_id?: number;
    quantity: string | number;
    reserved_quantity: string | number;
    available_quantity?: string | number;
    low_stock_threshold: string | number;
    is_low_stock?: boolean;
    latest_movement?: {
        movement_type?: string;
        quantity_delta?: string | number;
        reason?: string | null;
        created_at?: string | null;
        ip_address?: string | null;
        creator?: { name?: string | null; email?: string | null } | null;
    } | null;
    created_at?: string | null;
    updated_at?: string | null;
    product?: {
        id: number;
        name: string;
        sku?: string | null;
        product_type?: string;
        primary_media?: {
            id: number;
            path: string;
            alt_text?: string | null;
            is_primary?: boolean;
        } | null;
    } | null;
    variant?: {
        id: number;
        product_id: number;
        name: string;
        sku?: string | null;
        status?: string;
    } | null;
    location?: {
        id: number;
        name: string;
        code?: string | null;
        type?: string;
    } | null;
}

interface StockResponse {
    data?: InventoryStock[];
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

const stocks = ref<InventoryStock[]>([]);
const isLoading = ref(false);
const errorMessage = ref('');
const search = ref('');
const currentPage = ref(1);
const perPage = ref(10);
const lastPage = ref(1);
const total = ref(0);
const from = ref<number | null>(null);
const to = ref<number | null>(null);
const selectedStock = ref<InventoryStock | null>(null);
const thresholdDraft = ref('');
const thresholdSaving = ref(false);
const thresholdError = ref('');
const thresholdMessage = ref('');

const restockOpen = ref(false);
const restockStock = ref<InventoryStock | null>(null);
const restockSuccess = ref('');

const reservationOpen = ref(false);
const reservationSaving = ref(false);
const reservationError = ref('');
const reservationSuccess = ref('');
const reservationQuantity = ref('1');
interface ReservationPurposeOption {
    id: number;
    key: string;
    label: string;
}
const reservationPurposes = ref<ReservationPurposeOption[]>([]);
const reservationPurposesLoading = ref(false);
const reservationPurpose = ref('customer_order');
const reservationPurposesError = ref('');
const reservationMinExpiry = computed(() =>
    new Date(Date.now() + 60_000).toISOString().slice(0, 16),
);
const reservationReferenceType = ref('');
const reservationReferenceId = ref('');
const reservationReason = ref('');
const reservationExpiresAt = ref('');
const reservationStock = ref<InventoryStock | null>(null);

async function loadReservationPurposes(): Promise<void> {
    reservationPurposesLoading.value = true;
    reservationPurposesError.value = '';
    try {
        const response = await fetch(
            '/api/v1/backend/inventory/reservation-purposes',
            {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );
        const payload = await response.json();
        if (!response.ok)
            throw new Error(
                payload.message || 'Unable to load reservation purposes.',
            );
        const options = Array.isArray(payload.data) ? payload.data : [];
        reservationPurposes.value = options.filter(
            (item: ReservationPurposeOption) => item && item.key && item.label,
        );
        if (
            !reservationPurposes.value.some(
                (item) => item.key === reservationPurpose.value,
            )
        ) {
            reservationPurpose.value = reservationPurposes.value[0]?.key ?? '';
        }
    } catch (error) {
        reservationPurposesError.value =
            error instanceof Error
                ? error.message
                : 'Unable to load reservation purposes.';
    } finally {
        reservationPurposesLoading.value = false;
    }
}

function toLocalDateTimeInput(date: Date): string {
    const local = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);
    return local.toISOString().slice(0, 16);
}

function defaultReservationExpiry(): string {
    return toLocalDateTimeInput(new Date(Date.now() + 72 * 60 * 60 * 1000));
}

function openReservation(stock: InventoryStock): void {
    if (
        availableQuantity(stock) <= 0 ||
        (!stock.product_id && !stock.product_variant_id && !stock.variant_id)
    )
        return;
    reservationStock.value = stock;
    reservationQuantity.value = '1';
    if (
        !reservationPurposes.value.some(
            (item) => item.key === reservationPurpose.value,
        )
    ) {
        reservationPurpose.value = reservationPurposes.value[0]?.key ?? '';
    }
    reservationReferenceType.value = '';
    reservationReferenceId.value = '';
    reservationReason.value = '';
    reservationExpiresAt.value = defaultReservationExpiry();
    reservationError.value = '';
    reservationSuccess.value = '';
    reservationOpen.value = true;
}

function closeReservation(): void {
    if (reservationSaving.value) return;
    reservationOpen.value = false;
    reservationStock.value = null;
    reservationError.value = '';
}

async function submitReservation(): Promise<void> {
    const stock = reservationStock.value;
    if (!stock) return;
    const quantity = Number(reservationQuantity.value);
    if (!Number.isFinite(quantity) || quantity <= 0) {
        reservationError.value = 'Enter a quantity greater than zero.';
        return;
    }
    if (
        !reservationPurpose.value ||
        !reservationPurposes.value.some(
            (item) => item.key === reservationPurpose.value,
        )
    ) {
        reservationError.value = 'Choose an active reservation purpose.';
        return;
    }
    if (quantity > availableQuantity(stock)) {
        reservationError.value = `Quantity cannot exceed available stock (${formatQuantity(
            availableQuantity(stock),
        )}).`;
        return;
    }
    if (
        reservationExpiresAt.value &&
        new Date(reservationExpiresAt.value).getTime() <= Date.now()
    ) {
        reservationError.value = 'Expiry date/time must be in the future.';
        return;
    }
    if (!stock.location_id) {
        reservationError.value = 'This stock record has no linked location.';
        return;
    }
    if (!stock.product_id && !(stock.product_variant_id ?? stock.variant_id)) {
        reservationError.value =
            'This stock record has no linked product or variant.';
        return;
    }

    reservationSaving.value = true;
    reservationError.value = '';
    try {
        const body: Record<string, unknown> = {
            location_id: stock.location_id,
            quantity: reservationQuantity.value,
            purpose: reservationPurpose.value,
        };
        if (stock.product_id) body.product_id = stock.product_id;
        else
            body.product_variant_id =
                stock.product_variant_id ?? stock.variant_id;
        if (reservationReferenceType.value.trim())
            body.reference_type = reservationReferenceType.value.trim();
        if (reservationReferenceId.value.trim())
            body.reference_id = reservationReferenceId.value.trim();
        if (reservationReason.value.trim())
            body.reason = reservationReason.value.trim();
        // If cleared, still submit the 72-hour default (never silently create a no-expiry reservation).
        const expiryInput =
            reservationExpiresAt.value || defaultReservationExpiry();
        body.expires_at = new Date(expiryInput).toISOString();

        const response = await fetch('/api/v1/backend/inventory/reservations', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN':
                    document.querySelector<HTMLMetaElement>(
                        'meta[name="csrf-token"]',
                    )?.content ?? '',
            },
            body: JSON.stringify(body),
        });
        const payload = await response.json();
        if (!response.ok) {
            const firstError = payload.errors
                ? Object.values(payload.errors).flat()[0]
                : null;
            throw new Error(
                String(
                    firstError ||
                        payload.message ||
                        `Unable to reserve stock (HTTP ${response.status}).`,
                ),
            );
        }
        reservationOpen.value = false;
        reservationStock.value = null;
        await loadStocks(currentPage.value);
        reservationSuccess.value =
            payload.message || 'Stock reserved successfully.';
        window.setTimeout(() => {
            reservationSuccess.value = '';
        }, 5000);
    } catch (error) {
        reservationError.value =
            error instanceof Error ? error.message : 'Unable to reserve stock.';
    } finally {
        reservationSaving.value = false;
    }
}

let activeRequest = 0;

const visibleStocks = computed(() => {
    const query = search.value.trim().toLowerCase();

    if (!query) return stocks.value;

    return stocks.value.filter((stock) => {
        const values = [
            stock.product?.name,
            stock.product?.sku,
            stock.variant?.name,
            stock.variant?.sku,
            stock.location?.name,
            stock.location?.code,
        ];

        return values.some((value) =>
            String(value ?? '')
                .toLowerCase()
                .includes(query),
        );
    });
});

const pageAvailableQuantity = computed(() =>
    stocks.value.reduce((sum, stock) => sum + availableQuantity(stock), 0),
);

const pageLowStockCount = computed(
    () => stocks.value.filter((stock) => isLowStock(stock)).length,
);

const pageReservedQuantity = computed(() =>
    stocks.value.reduce(
        (sum, stock) => sum + numeric(stock.reserved_quantity),
        0,
    ),
);

const showingFrom = computed(() =>
    total.value === 0
        ? 0
        : (from.value ?? (currentPage.value - 1) * perPage.value + 1),
);

const showingTo = computed(() =>
    total.value === 0
        ? 0
        : (to.value ??
          Math.min(currentPage.value * perPage.value, total.value)),
);

function numeric(value: string | number | null | undefined): number {
    const parsed = Number(value ?? 0);
    return Number.isFinite(parsed) ? parsed : 0;
}

function availableQuantity(stock: InventoryStock): number {
    if (stock.available_quantity !== undefined) {
        return numeric(stock.available_quantity);
    }

    return numeric(stock.quantity) - numeric(stock.reserved_quantity);
}

function isLowStock(stock: InventoryStock): boolean {
    if (stock.is_low_stock !== undefined) return stock.is_low_stock;

    const threshold = numeric(stock.low_stock_threshold);

    return threshold > 0 && availableQuantity(stock) <= threshold;
}

function formatQuantity(value: number | string): string {
    return new Intl.NumberFormat('en-BD', {
        maximumFractionDigits: 4,
    }).format(numeric(value));
}

function productName(stock: InventoryStock): string {
    return (
        stock.product?.name?.trim() ||
        (stock.product_id
            ? `Product #${stock.product_id}`
            : 'Product not linked')
    );
}

function productImageUrl(stock: InventoryStock): string | null {
    const path = stock.product?.primary_media?.path?.trim();
    if (!path) return null;
    if (/^https?:\/\//i.test(path)) return path;
    return `/storage/${path.replace(/^\/+/, '')}`;
}

function productSku(stock: InventoryStock): string {
    return stock.variant?.sku || stock.product?.sku || 'No SKU';
}

function variantName(stock: InventoryStock): string {
    return stock.variant?.name || '';
}

function locationName(stock: InventoryStock): string {
    return (
        stock.location?.name?.trim() ||
        (stock.location_id
            ? `Location #${stock.location_id}`
            : 'Location not linked')
    );
}

function locationCode(stock: InventoryStock): string {
    return stock.location?.code || '';
}

function openStockDetails(stock: InventoryStock): void {
    selectedStock.value = stock;
    // Only show a saved threshold when it is a valid whole number >= 20.
    // Empty/legacy DECIMAL values (e.g. "0.0000") must leave the field blank.
    const rawThreshold = stock.low_stock_threshold;
    const existingThreshold =
        rawThreshold === null ||
        rawThreshold === undefined ||
        rawThreshold === ''
            ? 0
            : Number(rawThreshold);
    thresholdDraft.value =
        Number.isSafeInteger(existingThreshold) && existingThreshold >= 20
            ? String(existingThreshold)
            : '';
    thresholdError.value = '';
    thresholdMessage.value = '';
}

function openRestock(stock: InventoryStock): void {
    if (
        !stock.location_id ||
        (!stock.product_id && !(stock.product_variant_id ?? stock.variant_id))
    )
        return;
    restockStock.value = stock;
    restockOpen.value = true;
}

function closeRestock(): void {
    restockOpen.value = false;
    restockStock.value = null;
}

async function handleRestockCompleted(message: string): Promise<void> {
    const stockId = restockStock.value?.id;
    closeRestock();
    restockSuccess.value = message;
    await loadStocks(currentPage.value);
    const refreshed = stocks.value.find((item) => item.id === stockId);
    if (refreshed) selectedStock.value = { ...refreshed };
    window.setTimeout(() => {
        restockSuccess.value = '';
    }, 6000);
}

function closeStockDetails(): void {
    if (thresholdSaving.value) return;
    selectedStock.value = null;
    thresholdError.value = '';
    thresholdMessage.value = '';
}

function formatDate(value?: string | null): string {
    if (!value) return 'Not available';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return value;
    return new Intl.DateTimeFormat('en-BD', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(date);
}

async function saveThreshold(): Promise<void> {
    const stock = selectedStock.value;
    const threshold = thresholdDraft.value.trim();
    if (!stock) return;
    if (
        !/^\d+$/.test(threshold) ||
        Number(threshold) < 20 ||
        !Number.isSafeInteger(Number(threshold))
    ) {
        thresholdError.value =
            'Threshold must be a whole number of at least 20.';
        return;
    }

    thresholdSaving.value = true;
    thresholdError.value = '';
    thresholdMessage.value = '';
    try {
        const response = await fetch(
            `/api/v1/backend/inventory/stocks/${stock.id}/threshold`,
            {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN':
                        document.querySelector<HTMLMetaElement>(
                            'meta[name="csrf-token"]',
                        )?.content ?? '',
                },
                body: JSON.stringify({ low_stock_threshold: threshold }),
            },
        );
        const payload = await response.json();
        if (!response.ok) {
            const validation = payload.errors?.low_stock_threshold?.[0];
            throw new Error(
                validation ||
                    payload.message ||
                    `Unable to update threshold (HTTP ${response.status}).`,
            );
        }
        const updated = payload.data as InventoryStock;
        const index = stocks.value.findIndex((item) => item.id === updated.id);
        if (index >= 0)
            stocks.value[index] = { ...stocks.value[index], ...updated };
        selectedStock.value = { ...stock, ...updated };
        thresholdDraft.value = String(
            Number(updated.low_stock_threshold ?? threshold),
        );
        thresholdMessage.value = 'Low-stock threshold saved.';
    } catch (error) {
        thresholdError.value =
            error instanceof Error
                ? error.message
                : 'Unable to save threshold.';
    } finally {
        thresholdSaving.value = false;
    }
}

function getErrorMessage(error: unknown): string {
    return error instanceof Error
        ? error.message
        : 'Unable to load inventory stocks. Please try again.';
}

async function loadStocks(page = currentPage.value): Promise<void> {
    const requestId = ++activeRequest;
    isLoading.value = true;
    errorMessage.value = '';

    try {
        const params = new URLSearchParams({
            page: String(page),
            per_page: String(perPage.value),
        });

        const response = await fetch(
            `/api/v1/backend/inventory/stocks?${params.toString()}`,
            {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );

        const payload = (await response.json()) as StockResponse;

        if (!response.ok) {
            throw new Error(
                payload.message ||
                    `Unable to load stocks (HTTP ${response.status}).`,
            );
        }

        if (requestId !== activeRequest) return;

        stocks.value = Array.isArray(payload.data) ? payload.data : [];
        currentPage.value = payload.current_page ?? page;
        lastPage.value = Math.max(1, payload.last_page ?? 1);
        perPage.value = payload.per_page ?? perPage.value;
        total.value = payload.total ?? stocks.value.length;
        from.value = payload.from ?? null;
        to.value = payload.to ?? null;
    } catch (error) {
        if (requestId !== activeRequest) return;

        errorMessage.value = getErrorMessage(error);
        stocks.value = [];
        from.value = null;
        to.value = null;
    } finally {
        if (requestId === activeRequest) isLoading.value = false;
    }
}

function refresh(): void {
    void loadStocks(currentPage.value);
}

function goToPage(page: number): void {
    const target = Math.max(1, Math.min(page, lastPage.value));

    if (target === currentPage.value || isLoading.value) return;

    currentPage.value = target;
    void loadStocks(target);
}

onMounted(() => {
    void loadReservationPurposes();
});

watch(perPage, () => {
    currentPage.value = 1;
    void loadStocks(1);
});

onMounted(() => {
    void loadReservationPurposes();
    void loadStocks(1);
});

// Route all operation feedback through the shared top-right inventory notification layer.
if (typeof errorMessage !== 'undefined') watch(errorMessage, (message) => { if (message) { notifyInventory('error', message, 'Stock overview could not be loaded'); errorMessage.value = ''; } }, { flush: 'sync' });
if (typeof thresholdError !== 'undefined') watch(thresholdError, (message) => { if (message) { notifyInventory('error', message, 'Low-stock threshold save failed'); thresholdError.value = ''; } }, { flush: 'sync' });
if (typeof thresholdMessage !== 'undefined') watch(thresholdMessage, (message) => { if (message) { notifyInventory('success', message, 'Low-stock threshold saved'); thresholdMessage.value = ''; } }, { flush: 'sync' });
if (typeof restockSuccess !== 'undefined') watch(restockSuccess, (message) => { if (message) { notifyInventory('success', message, 'Restock completed'); restockSuccess.value = ''; } }, { flush: 'sync' });
if (typeof reservationError !== 'undefined') watch(reservationError, (message) => { if (message) { notifyInventory('error', message, 'Reservation action failed'); reservationError.value = ''; } }, { flush: 'sync' });
if (typeof reservationSuccess !== 'undefined') watch(reservationSuccess, (message) => { if (message) { notifyInventory('success', message, 'Reservation updated'); reservationSuccess.value = ''; } }, { flush: 'sync' });
if (typeof reservationPurposesError !== 'undefined') watch(reservationPurposesError, (message) => { if (message) { notifyInventory('error', message, 'Reservation purpose update failed'); reservationPurposesError.value = ''; } }, { flush: 'sync' });
</script>

<template>
    <Head title="Stock Overview" />

    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <div class="inventory-page order-master-page">
            <!-- Page header -->
            <header class="page-header inventory-order-heading">
                <div class="page-heading">
                    <div class="breadcrumb inventory-order-breadcrumb">
                        <a href="/backend/dashboard">Workspace</a>
                        <Icon name="chevron-right" :size="13" />
                        <span>Inventory</span>
                        <Icon name="chevron-right" :size="13" />
                        <strong>Stock Overview</strong>
                    </div>

                    <div class="title-row inventory-order-title">
                        <div class="page-title-icon">
                            <Icon name="boxes" :size="21" />
                        </div>

                        <div class="title-copy">
                            <h1>Stock Overview</h1>
                            <p>
                                Monitor stock levels, available quantities and
                                inventory across your locations.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="header-actions">
                    <a
                        class="button button-secondary"
                        href="/backend/inventory/reservations"
                    >
                        <Icon name="calendar-check" :size="15" />
                        Reservations
                    </a>
                    <a
                        class="button button-secondary"
                        href="/backend/inventory/operations"
                    >
                        <Icon name="settings-2" :size="15" />
                        Stock Operations
                    </a>
                    <button
                        type="button"
                        class="button button-secondary"
                        :disabled="isLoading"
                        @click="refresh"
                    >
                        <Icon
                            name="refresh-cw"
                            :size="15"
                            :class="{ spin: isLoading }"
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

            <!-- Context strip -->
            <section class="context-strip" aria-label="Inventory information">
                <div class="context-item">
                    <span class="context-dot active"></span>
                    <div>
                        <strong>Stock control</strong>
                        <span>Current inventory balances</span>
                    </div>
                </div>

                <div class="context-divider"></div>

                <div class="context-item">
                    <span class="context-number">02</span>
                    <div>
                        <strong>Stock movements</strong>
                        <span>Receive, issue and transfer</span>
                    </div>
                </div>

                <div class="context-divider"></div>

                <div class="context-item">
                    <span class="context-number">03</span>
                    <div>
                        <strong>Low stock monitoring</strong>
                        <span>Threshold-based alerts</span>
                    </div>
                </div>
            </section>

            <!-- Summary cards -->
            <section class="stats-grid" aria-label="Stock summary">
                <article class="stat-card">
                    <div class="stat-top">
                        <span class="stat-icon blue">
                            <Icon name="boxes" :size="19" />
                        </span>
                        <span class="stat-caption">All pages</span>
                    </div>

                    <div class="stat-value">{{ formatQuantity(total) }}</div>
                    <div class="stat-label">Stock records</div>
                    <p class="stat-description">
                        Total records matching the API result.
                    </p>
                </article>

                <article class="stat-card">
                    <div class="stat-top">
                        <span class="stat-icon green">
                            <Icon name="circle-check" :size="19" />
                        </span>
                        <span class="stat-caption">Current page</span>
                    </div>

                    <div class="stat-value">
                        {{ formatQuantity(pageAvailableQuantity) }}
                    </div>
                    <div class="stat-label">Available quantity</div>
                    <p class="stat-description">
                        Sum of available stock on this page.
                    </p>
                </article>

                <article class="stat-card">
                    <div class="stat-top">
                        <span class="stat-icon amber">
                            <Icon name="alert-triangle" :size="19" />
                        </span>
                        <span class="stat-caption">Current page</span>
                    </div>

                    <div class="stat-value">
                        {{ formatQuantity(pageLowStockCount) }}
                    </div>
                    <div class="stat-label">Low stock records</div>
                    <p class="stat-description">
                        Records at or below their threshold.
                    </p>
                </article>

                <article class="stat-card">
                    <div class="stat-top">
                        <span class="stat-icon violet">
                            <Icon name="calendar-check" :size="19" />
                        </span>
                        <span class="stat-caption">Current page</span>
                    </div>

                    <div class="stat-value">
                        {{ formatQuantity(pageReservedQuantity) }}
                    </div>
                    <div class="stat-label">Reserved quantity</div>
                    <p class="stat-description">
                        Quantity reserved on this page.
                    </p>
                </article>
            </section>

            <div
                v-if="reservationSuccess"
                class="reservation-toast"
                role="status"
            >
                <Icon name="check-circle" :size="17" /> {{ reservationSuccess }}
                <a href="/backend/inventory/reservations">View reservations</a>
                <button
                    type="button"
                    aria-label="Dismiss notification"
                    @click="reservationSuccess = ''"
                >
                    <Icon name="x" :size="15" />
                </button>
            </div>

            <!-- Stock table -->
            <section class="card stock-card">
                <div class="section-heading">
                    <div class="section-icon">
                        <Icon name="package" :size="18" />
                    </div>

                    <div class="section-heading-copy">
                        <h2>Inventory records</h2>
                        <p>
                            Review product stock, reservations and location
                            balances. Select any row to view full details and
                            edit its low-stock threshold.
                        </p>
                    </div>

                    <span class="record-badge">
                        {{ formatQuantity(total) }} records
                    </span>
                </div>

                <div class="table-toolbar">
                    <div class="search-box">
                        <Icon name="search" :size="16" />
                        <input
                            v-model="search"
                            type="search"
                            aria-label="Search visible stock records"
                            placeholder="Search product, SKU or location..."
                        />
                        <button
                            v-if="search"
                            type="button"
                            class="clear-search"
                            aria-label="Clear search"
                            @click="search = ''"
                        >
                            <Icon name="x" :size="14" />
                        </button>
                    </div>

                    <div class="toolbar-right">
                        <label class="rows-label" for="inventory-per-page"
                            >Rows</label
                        >
                        <div class="select-wrap">
                            <select
                                id="inventory-per-page"
                                v-model.number="perPage"
                            >
                                <option :value="10">10</option>
                                <option :value="25">25</option>
                                <option :value="50">50</option>
                                <option :value="100">100</option>
                            </select>
                            <Icon name="chevron-down" :size="14" />
                        </div>
                    </div>
                </div>

                <div
                    v-if="errorMessage"
                    class="state-panel error-panel"
                    role="alert"
                >
                    <div class="state-icon error-icon">
                        <Icon name="alert-circle" :size="22" />
                    </div>
                    <h3>Unable to load inventory</h3>
                    <p>{{ errorMessage }}</p>
                    <button
                        type="button"
                        class="button button-secondary"
                        @click="refresh"
                    >
                        <Icon name="refresh-cw" :size="14" />
                        Try again
                    </button>
                </div>

                <div
                    v-else-if="isLoading && stocks.length === 0"
                    class="state-panel"
                >
                    <div class="loading-icon">
                        <Icon name="loader-2" :size="25" class="spin" />
                    </div>
                    <h3>Loading inventory</h3>
                    <p>Retrieving your current stock records...</p>
                </div>

                <div
                    v-else-if="!isLoading && stocks.length === 0"
                    class="state-panel"
                >
                    <div class="state-icon">
                        <Icon name="package-open" :size="23" />
                    </div>
                    <h3>No stock records yet</h3>
                    <p>
                        Inventory records will appear here when stock exists in
                        your locations.
                    </p>
                    <button
                        type="button"
                        class="button button-secondary"
                        @click="refresh"
                    >
                        <Icon name="refresh-cw" :size="14" />
                        Refresh records
                    </button>
                </div>

                <div
                    v-else-if="visibleStocks.length === 0"
                    class="state-panel compact-state"
                >
                    <div class="state-icon">
                        <Icon name="search" :size="21" />
                    </div>
                    <h3>No matching records</h3>
                    <p>Try another product name, SKU or location.</p>
                    <button
                        type="button"
                        class="text-button"
                        @click="search = ''"
                    >
                        Clear search
                    </button>
                </div>

                <div
                    v-else
                    class="table-container"
                    :class="{ 'is-refreshing': isLoading }"
                >
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Product</th>
                                <th scope="col">Location</th>
                                <th scope="col" class="numeric-cell">
                                    On hand
                                </th>
                                <th scope="col" class="numeric-cell">
                                    Reserved
                                </th>
                                <th scope="col" class="numeric-cell">
                                    Available
                                </th>
                                <th scope="col" class="numeric-cell">
                                    Threshold
                                </th>
                                <th scope="col">Stock status</th>
                                <th scope="col" class="action-heading">
                                    Action
                                </th>
                            </tr>
                        </thead>

                        <tbody>
                            <tr
                                v-for="stock in visibleStocks"
                                :key="stock.id"
                                class="clickable-stock-row"
                                tabindex="0"
                                :aria-label="`View details for ${productName(stock)}`"
                                @click="openStockDetails(stock)"
                                @keydown.enter="openStockDetails(stock)"
                                @keydown.space.prevent="openStockDetails(stock)"
                            >
                                <td>
                                    <div class="product-cell">
                                        <div class="product-avatar">
                                            <img
                                                v-if="productImageUrl(stock)"
                                                :src="productImageUrl(stock)!"
                                                :alt="
                                                    stock.product?.primary_media
                                                        ?.alt_text ||
                                                    productName(stock)
                                                "
                                                loading="lazy"
                                            />
                                            <Icon
                                                v-else
                                                name="package"
                                                :size="17"
                                            />
                                        </div>

                                        <div class="product-details">
                                            <strong>{{
                                                productName(stock)
                                            }}</strong>
                                            <span>{{ productSku(stock) }}</span>
                                            <small v-if="variantName(stock)">
                                                {{ variantName(stock) }}
                                            </small>
                                        </div>
                                    </div>
                                </td>

                                <td>
                                    <div class="location-cell">
                                        <strong>{{
                                            locationName(stock)
                                        }}</strong>
                                        <span v-if="locationCode(stock)">
                                            {{ locationCode(stock) }}
                                        </span>
                                    </div>
                                </td>

                                <td class="numeric-cell quantity-cell">
                                    {{ formatQuantity(stock.quantity) }}
                                </td>

                                <td class="numeric-cell muted-number">
                                    {{
                                        formatQuantity(stock.reserved_quantity)
                                    }}
                                </td>

                                <td class="numeric-cell available-cell">
                                    {{
                                        formatQuantity(availableQuantity(stock))
                                    }}
                                </td>

                                <td class="numeric-cell muted-number">
                                    {{
                                        numeric(stock.low_stock_threshold) > 0
                                            ? formatQuantity(
                                                  stock.low_stock_threshold,
                                              )
                                            : '—'
                                    }}
                                </td>

                                <td>
                                    <span
                                        class="status-badge"
                                        :class="
                                            isLowStock(stock)
                                                ? 'status-low'
                                                : 'status-normal'
                                        "
                                    >
                                        <span class="status-dot"></span>
                                        {{
                                            isLowStock(stock)
                                                ? 'Low stock'
                                                : 'In stock'
                                        }}
                                    </span>
                                </td>
                                <td class="stock-action-cell" @click.stop>
                                    <button
                                        type="button"
                                        class="button button-primary reserve-row-button"
                                        :disabled="
                                            availableQuantity(stock) <= 0 ||
                                            (!stock.product_id &&
                                                !(
                                                    stock.product_variant_id ??
                                                    stock.variant_id
                                                ))
                                        "
                                        :title="
                                            availableQuantity(stock) <= 0
                                                ? 'No available stock to reserve'
                                                : !stock.product_id &&
                                                    !(
                                                        stock.product_variant_id ??
                                                        stock.variant_id
                                                    )
                                                  ? 'This stock record is not linked to a product or variant'
                                                  : 'Reserve this product'
                                        "
                                        :aria-label="`Reserve ${productName(stock)}`"
                                        @click.stop="openReservation(stock)"
                                    >
                                        <Icon
                                            name="calendar-check"
                                            :size="14"
                                        />
                                        <span>Reserve</span>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Create reservation modal -->
                <Teleport to="body">
                    <div
                        v-if="reservationOpen && reservationStock"
                        class="reservation-backdrop"
                        @click.self="closeReservation"
                        @keydown.esc="closeReservation"
                    >
                        <section
                            class="reservation-modal"
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="reservation-modal-title"
                        >
                            <header class="reservation-modal-header">
                                <div class="reservation-modal-heading-icon">
                                    <Icon name="calendar-check" :size="22" />
                                </div>
                                <div class="reservation-modal-heading-copy">
                                    <span>INVENTORY · RESERVE STOCK</span>
                                    <h2 id="reservation-modal-title">
                                        Reserve product
                                    </h2>
                                    <p>
                                        {{ productName(reservationStock) }} ·
                                        {{ locationName(reservationStock) }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="reservation-close"
                                    aria-label="Close reservation form"
                                    :disabled="reservationSaving"
                                    @click="closeReservation"
                                >
                                    <Icon name="x" :size="19" />
                                </button>
                            </header>
                            <form
                                class="reservation-form"
                                @submit.prevent="submitReservation"
                            >
                                <div class="reservation-availability">
                                    <div>
                                        <span>On hand</span
                                        ><strong>{{
                                            formatQuantity(
                                                reservationStock.quantity,
                                            )
                                        }}</strong>
                                    </div>
                                    <div>
                                        <span>Already reserved</span
                                        ><strong>{{
                                            formatQuantity(
                                                reservationStock.reserved_quantity,
                                            )
                                        }}</strong>
                                    </div>
                                    <div>
                                        <span>Available now</span
                                        ><strong>{{
                                            formatQuantity(
                                                availableQuantity(
                                                    reservationStock,
                                                ),
                                            )
                                        }}</strong>
                                    </div>
                                </div>
                                <div class="reservation-form-grid">
                                    <label
                                        class="reservation-field reservation-field-full"
                                    >
                                        <span
                                            >Reservation purpose <b>*</b></span
                                        >
                                        <select
                                            v-model="reservationPurpose"
                                            required
                                            :disabled="
                                                reservationPurposesLoading ||
                                                reservationPurposes.length === 0
                                            "
                                        >
                                            <option value="" disabled>
                                                {{
                                                    reservationPurposesLoading
                                                        ? 'Loading purposes…'
                                                        : 'Choose a purpose'
                                                }}
                                            </option>
                                            <option
                                                v-for="purpose in reservationPurposes"
                                                :key="purpose.id"
                                                :value="purpose.key"
                                            >
                                                {{ purpose.label }}
                                            </option>
                                        </select>
                                        <small
                                            v-if="reservationPurposesError"
                                            class="reservation-field-error"
                                            role="alert"
                                        >
                                            {{ reservationPurposesError }}
                                        </small>
                                    </label>
                                    <label class="reservation-field">
                                        <span
                                            >Quantity to reserve <b>*</b></span
                                        >
                                        <input
                                            v-model="reservationQuantity"
                                            type="number"
                                            min="0.0001"
                                            step="0.0001"
                                            :max="
                                                availableQuantity(
                                                    reservationStock,
                                                )
                                            "
                                            required
                                        />
                                        <small
                                            >Maximum available:
                                            {{
                                                formatQuantity(
                                                    availableQuantity(
                                                        reservationStock,
                                                    ),
                                                )
                                            }}</small
                                        >
                                    </label>
                                    <label class="reservation-field">
                                        <span
                                            >Expiry date &amp; time
                                            <small
                                                >(default: 72 hours)</small
                                            ></span
                                        >
                                        <input
                                            v-model="reservationExpiresAt"
                                            type="datetime-local"
                                            :min="reservationMinExpiry"
                                        />
                                        <small
                                            >Leave blank for no automatic
                                            expiry.</small
                                        >
                                    </label>
                                    <label class="reservation-field">
                                        <span
                                            >Reference type
                                            <small>(optional)</small></span
                                        >
                                        <input
                                            v-model="reservationReferenceType"
                                            type="text"
                                            maxlength="80"
                                            placeholder="e.g. sales_order"
                                        />
                                    </label>
                                    <label class="reservation-field">
                                        <span
                                            >Reference ID
                                            <small>(optional)</small></span
                                        >
                                        <input
                                            v-model="reservationReferenceId"
                                            type="text"
                                            maxlength="120"
                                            placeholder="Order number or internal ref"
                                        />
                                    </label>
                                    <label
                                        class="reservation-field reservation-field-full"
                                    >
                                        <span
                                            >Reason / notes
                                            <small>(optional)</small></span
                                        >
                                        <textarea
                                            v-model="reservationReason"
                                            rows="3"
                                            maxlength="2000"
                                            placeholder="Add a short note for the stock ledger..."
                                        />
                                    </label>
                                </div>
                                <p
                                    v-if="reservationError"
                                    class="reservation-error"
                                    role="alert"
                                >
                                    <Icon name="alert-circle" :size="16" />
                                    {{ reservationError }}
                                </p>
                                <footer class="reservation-modal-footer">
                                    <a
                                        href="/backend/inventory/reservations"
                                        class="reservation-history-link"
                                        >Manage existing reservations</a
                                    >
                                    <div>
                                        <button
                                            type="button"
                                            class="button button-secondary"
                                            :disabled="reservationSaving"
                                            @click="closeReservation"
                                        >
                                            Cancel</button
                                        ><button
                                            type="submit"
                                            class="button button-primary"
                                            :disabled="
                                                reservationSaving ||
                                                availableQuantity(
                                                    reservationStock,
                                                ) <= 0
                                            "
                                        >
                                            <Icon
                                                v-if="reservationSaving"
                                                name="loader-2"
                                                :size="15"
                                                class="spin"
                                            /><Icon
                                                v-else
                                                name="check"
                                                :size="15"
                                            />
                                            {{
                                                reservationSaving
                                                    ? 'Reserving…'
                                                    : 'Confirm reservation'
                                            }}
                                        </button>
                                    </div>
                                </footer>
                            </form>
                        </section>
                    </div>
                </Teleport>

                <!-- Stock details modal -->
                <Teleport to="body">
                    <div
                        v-if="selectedStock"
                        class="stock-modal-backdrop"
                        @click.self="closeStockDetails"
                        @keydown.esc="closeStockDetails"
                    >
                        <section
                            class="stock-modal"
                            role="dialog"
                            aria-modal="true"
                            aria-labelledby="stock-modal-title"
                        >
                            <header class="stock-modal-header">
                                <div class="stock-modal-title-wrap">
                                    <div class="stock-modal-icon">
                                        <img
                                            v-if="
                                                productImageUrl(selectedStock)
                                            "
                                            :src="
                                                productImageUrl(selectedStock)!
                                            "
                                            :alt="
                                                selectedStock.product
                                                    ?.primary_media?.alt_text ||
                                                productName(selectedStock)
                                            "
                                        />
                                        <Icon
                                            v-else
                                            name="package"
                                            :size="25"
                                        />
                                    </div>
                                    <div class="stock-modal-heading">
                                        <p class="stock-modal-eyebrow">
                                            INVENTORY RECORD #{{
                                                selectedStock.id
                                            }}
                                        </p>
                                        <h2 id="stock-modal-title">
                                            {{ productName(selectedStock) }}
                                        </h2>
                                        <div class="stock-modal-subtitle">
                                            <span>{{
                                                productSku(selectedStock)
                                            }}</span>
                                            <span
                                                v-if="
                                                    variantName(selectedStock)
                                                "
                                                class="subtitle-separator"
                                                >·</span
                                            >
                                            <span
                                                v-if="
                                                    variantName(selectedStock)
                                                "
                                                >{{
                                                    variantName(selectedStock)
                                                }}</span
                                            >
                                            <span
                                                v-if="!selectedStock.product"
                                                class="record-status unlinked"
                                                >Product not linked</span
                                            >
                                        </div>
                                    </div>
                                </div>

                                <div class="stock-modal-header-meta">
                                    <span
                                        class="stock-status-pill"
                                        :class="
                                            isLowStock(selectedStock)
                                                ? 'status-low'
                                                : 'status-good'
                                        "
                                    >
                                        <span class="status-dot"></span>
                                        {{
                                            isLowStock(selectedStock)
                                                ? 'Low stock'
                                                : 'In stock'
                                        }}
                                    </span>
                                    <div class="updated-meta">
                                        <Icon name="clock" :size="16" />
                                        <span
                                            ><small>Last updated</small
                                            ><strong>{{
                                                formatDate(
                                                    selectedStock.updated_at,
                                                )
                                            }}</strong></span
                                        >
                                    </div>
                                    <button
                                        type="button"
                                        class="stock-modal-close"
                                        aria-label="Close details"
                                        @click="closeStockDetails"
                                    >
                                        <Icon name="x" :size="19" />
                                    </button>
                                </div>
                            </header>

                            <div class="stock-modal-body">
                                <div class="stock-modal-main">
                                    <section class="stock-detail-section">
                                        <div class="stock-section-heading">
                                            <div class="stock-section-icon">
                                                <Icon
                                                    name="clipboard-list"
                                                    :size="17"
                                                />
                                            </div>
                                            <div>
                                                <h3>Basic information</h3>
                                                <p>
                                                    Product, variant and storage
                                                    location
                                                </p>
                                            </div>
                                        </div>
                                        <dl
                                            class="stock-detail-list basic-info-list"
                                        >
                                            <div>
                                                <dt>Product ID</dt>
                                                <dd>
                                                    {{
                                                        selectedStock.product
                                                            ?.id ??
                                                        selectedStock.product_id ??
                                                        'Not linked'
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Product type</dt>
                                                <dd>
                                                    {{
                                                        selectedStock.product
                                                            ?.product_type ||
                                                        'Not specified'
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Variant</dt>
                                                <dd>
                                                    {{
                                                        variantName(
                                                            selectedStock,
                                                        ) || 'No variant'
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Location</dt>
                                                <dd>
                                                    {{
                                                        locationName(
                                                            selectedStock,
                                                        )
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Location code</dt>
                                                <dd>
                                                    {{
                                                        locationCode(
                                                            selectedStock,
                                                        ) || '—'
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Location ID</dt>
                                                <dd>
                                                    {{
                                                        selectedStock.location
                                                            ?.id ??
                                                        selectedStock.location_id ??
                                                        '—'
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Created at</dt>
                                                <dd>
                                                    {{
                                                        formatDate(
                                                            selectedStock.created_at,
                                                        )
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Updated at</dt>
                                                <dd>
                                                    {{
                                                        formatDate(
                                                            selectedStock.updated_at,
                                                        )
                                                    }}
                                                </dd>
                                            </div>
                                        </dl>
                                    </section>

                                    <section class="stock-detail-section">
                                        <div class="stock-section-heading">
                                            <div class="stock-section-icon">
                                                <Icon
                                                    name="layers"
                                                    :size="17"
                                                />
                                            </div>
                                            <div>
                                                <h3>Stock information</h3>
                                                <p>
                                                    Current balance for this
                                                    location
                                                </p>
                                            </div>
                                        </div>
                                        <div class="stock-detail-grid">
                                            <article
                                                class="stock-detail-tile quantity-on-hand"
                                            >
                                                <span>Current quantity</span>
                                                <strong>{{
                                                    formatQuantity(
                                                        selectedStock.quantity,
                                                    )
                                                }}</strong>
                                                <small>Units on hand</small>
                                            </article>
                                            <article
                                                class="stock-detail-tile quantity-reserved"
                                            >
                                                <span>Reserved quantity</span>
                                                <strong>{{
                                                    formatQuantity(
                                                        selectedStock.reserved_quantity,
                                                    )
                                                }}</strong>
                                                <small>Units reserved</small>
                                            </article>
                                            <article
                                                class="stock-detail-tile quantity-available"
                                            >
                                                <span>Available quantity</span>
                                                <strong>{{
                                                    formatQuantity(
                                                        availableQuantity(
                                                            selectedStock,
                                                        ),
                                                    )
                                                }}</strong>
                                                <small>Ready to use</small>
                                            </article>
                                        </div>
                                        <div class="stock-inline-summary">
                                            <div>
                                                <span class="summary-label"
                                                    >Stock status</span
                                                >
                                                <strong
                                                    :class="
                                                        isLowStock(
                                                            selectedStock,
                                                        )
                                                            ? 'detail-low'
                                                            : 'detail-normal'
                                                    "
                                                >
                                                    <span
                                                        class="status-dot"
                                                    ></span
                                                    >{{
                                                        isLowStock(
                                                            selectedStock,
                                                        )
                                                            ? 'Low stock'
                                                            : 'In stock'
                                                    }}
                                                </strong>
                                            </div>
                                            <div>
                                                <span class="summary-label"
                                                    >Last movement</span
                                                >
                                                <strong>{{
                                                    selectedStock
                                                        .latest_movement
                                                        ?.movement_type ||
                                                    'No movement recorded'
                                                }}</strong>
                                                <small>{{
                                                    selectedStock
                                                        .latest_movement
                                                        ?.created_at
                                                        ? formatDate(
                                                              selectedStock
                                                                  .latest_movement
                                                                  .created_at,
                                                          )
                                                        : 'No stock activity recorded yet'
                                                }}</small>
                                            </div>
                                        </div>
                                    </section>

                                    <section
                                        class="stock-detail-section threshold-editor"
                                    >
                                        <div class="stock-section-heading">
                                            <div
                                                class="stock-section-icon threshold-icon"
                                            >
                                                <Icon
                                                    name="alert-triangle"
                                                    :size="17"
                                                />
                                            </div>
                                            <div>
                                                <h3>
                                                    Low-stock alert threshold
                                                </h3>
                                                <p>
                                                    Get alerted when available
                                                    stock reaches this level.
                                                </p>
                                            </div>
                                        </div>
                                        <form
                                            class="threshold-form"
                                            @submit.prevent="saveThreshold"
                                        >
                                            <label
                                                class="sr-only"
                                                for="stock-threshold-input"
                                                >Low-stock threshold</label
                                            >
                                            <input
                                                id="stock-threshold-input"
                                                v-model="thresholdDraft"
                                                type="text"
                                                inputmode="numeric"
                                                pattern="[0-9]*"
                                                placeholder="20"
                                                autocomplete="off"
                                                aria-describedby="stock-threshold-help"
                                            />
                                            <button
                                                type="submit"
                                                class="button button-primary threshold-save-button"
                                                :disabled="thresholdSaving"
                                            >
                                                <Icon name="check" :size="15" />
                                                {{
                                                    thresholdSaving
                                                        ? 'Saving…'
                                                        : 'Save threshold'
                                                }}
                                            </button>
                                        </form>
                                        <p
                                            id="stock-threshold-help"
                                            class="threshold-help"
                                        >
                                            Use a whole number of 20 or more.
                                            Decimals and negative values are not
                                            allowed.
                                        </p>
                                        <p
                                            v-if="thresholdError"
                                            class="threshold-feedback threshold-error"
                                            role="alert"
                                        >
                                            {{ thresholdError }}
                                        </p>
                                        <p
                                            v-if="thresholdMessage"
                                            class="threshold-feedback threshold-success"
                                            role="status"
                                        >
                                            <Icon
                                                name="check-circle"
                                                :size="14"
                                            />
                                            {{ thresholdMessage }}
                                        </p>
                                    </section>
                                </div>

                                <aside class="stock-modal-sidebar">
                                    <section
                                        class="stock-detail-section quick-actions-section"
                                    >
                                        <div class="stock-section-heading">
                                            <div class="stock-section-icon">
                                                <Icon
                                                    name="activity"
                                                    :size="17"
                                                />
                                            </div>
                                            <div>
                                                <h3>Quick actions</h3>
                                                <p>Manage this stock record</p>
                                            </div>
                                        </div>
                                        <a
                                            class="stock-operation-link"
                                            href="/backend/inventory/operations"
                                        >
                                            <span class="operation-link-icon"
                                                ><Icon
                                                    name="settings"
                                                    :size="17"
                                            /></span>
                                            <span
                                                ><strong
                                                    >Open stock
                                                    operations</strong
                                                ><small
                                                    >Receive, issue, adjust or
                                                    transfer stock</small
                                                ></span
                                            >
                                            <Icon
                                                name="chevron-right"
                                                :size="16"
                                            />
                                        </a>
                                    </section>

                                    <section
                                        class="stock-detail-section audit-section"
                                    >
                                        <div class="stock-section-heading">
                                            <div class="stock-section-icon">
                                                <Icon
                                                    name="shield-check"
                                                    :size="17"
                                                />
                                            </div>
                                            <div>
                                                <h3>Audit information</h3>
                                                <p>
                                                    Latest recorded stock
                                                    activity
                                                </p>
                                            </div>
                                        </div>
                                        <dl class="audit-detail-list">
                                            <div>
                                                <dt>Activity</dt>
                                                <dd>
                                                    {{
                                                        selectedStock
                                                            .latest_movement
                                                            ?.movement_type ||
                                                        'No movement recorded'
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Performed by</dt>
                                                <dd>
                                                    {{
                                                        selectedStock
                                                            .latest_movement
                                                            ?.creator?.name ||
                                                        'Not recorded'
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Actor email</dt>
                                                <dd>
                                                    {{
                                                        selectedStock
                                                            .latest_movement
                                                            ?.creator?.email ||
                                                        'Not recorded'
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Request IP</dt>
                                                <dd>
                                                    {{
                                                        selectedStock
                                                            .latest_movement
                                                            ?.ip_address ||
                                                        'Not available'
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Activity time</dt>
                                                <dd>
                                                    {{
                                                        selectedStock
                                                            .latest_movement
                                                            ?.created_at
                                                            ? formatDate(
                                                                  selectedStock
                                                                      .latest_movement
                                                                      .created_at,
                                                              )
                                                            : 'Not available'
                                                    }}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>Reason</dt>
                                                <dd>
                                                    {{
                                                        selectedStock
                                                            .latest_movement
                                                            ?.reason || '—'
                                                    }}
                                                </dd>
                                            </div>
                                        </dl>
                                        <p class="audit-note">
                                            Historical movements may not contain
                                            an IP address if tracking was not
                                            enabled when they were recorded.
                                        </p>
                                    </section>
                                </aside>
                            </div>

                            <footer class="stock-modal-footer">
                                <span
                                    ><Icon name="info-circle" :size="14" />
                                    Inventory record #{{
                                        selectedStock.id
                                    }}</span
                                >
                                <div class="stock-modal-footer-actions">
                                    <button
                                        type="button"
                                        class="button button-primary"
                                        @click="openRestock(selectedStock)"
                                    >
                                        <Icon name="repeat-once" :size="15" />
                                        Restock
                                    </button>
                                    <button
                                        type="button"
                                        class="button button-secondary"
                                        @click="closeStockDetails"
                                    >
                                        Close details
                                    </button>
                                </div>
                            </footer>
                        </section>
                    </div>
                </Teleport>

                <RestockTransferModal
                    v-if="restockOpen && restockStock"
                    :stock="restockStock"
                    @close="closeRestock"
                    @completed="handleRestockCompleted"
                />

                <!-- Pagination -->
                <footer v-if="total > 0" class="table-footer">
                    <p class="pagination-summary">
                        Showing <strong>{{ showingFrom }}</strong
                        >–<strong>{{ showingTo }}</strong> of
                        <strong>{{ formatQuantity(total) }}</strong> records
                        <span v-if="search" class="filtered-note">
                            · {{ visibleStocks.length }} visible on this page
                        </span>
                    </p>

                    <nav class="pagination" aria-label="Inventory pagination">
                        <button
                            type="button"
                            class="pagination-button"
                            :disabled="currentPage <= 1 || isLoading"
                            aria-label="Previous page"
                            @click="goToPage(currentPage - 1)"
                        >
                            <Icon name="chevron-left" :size="16" />
                        </button>

                        <span class="page-indicator">
                            Page <strong>{{ currentPage }}</strong> of
                            <strong>{{ lastPage }}</strong>
                        </span>

                        <button
                            type="button"
                            class="pagination-button"
                            :disabled="currentPage >= lastPage || isLoading"
                            aria-label="Next page"
                            @click="goToPage(currentPage + 1)"
                        >
                            <Icon name="chevron-right" :size="16" />
                        </button>
                    </nav>
                </footer>
            </section>

            <p class="page-footnote">
                <Icon name="info-circle" :size="14" />
                Summary quantities are calculated from the current page. Total
                records come from the server paginator.
            </p>
        </div>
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

.button-primary {
    border: 1px solid var(--primary, #059669);
    background: var(--primary, #059669);
    color: var(--primary-foreground, #fff);
}
.button-primary:hover {
    filter: brightness(0.92);
}
.button-primary:disabled {
    opacity: 0.6;
    cursor: wait;
}
\n.clickable-stock-row {
    cursor: pointer;
}
.clickable-stock-row:focus-visible {
    outline: 2px solid var(--primary, #6366f1);
    outline-offset: -2px;
}
.clickable-stock-row:hover {
    background: rgba(99, 102, 241, 0.045);
}
.stock-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1200;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 22px;
    background: rgb(15 23 42 / 54%);
    backdrop-filter: blur(7px);
    animation: stock-backdrop-in 0.18s ease-out;
}
.stock-modal {
    --modal-primary: var(--primary, #2563eb);
    --modal-border: var(--border, #e7ebf2);
    --modal-muted: var(--muted-foreground, #667085);
    width: min(1120px, 100%);
    max-height: min(92vh, 940px);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid rgb(255 255 255 / 75%);
    border-radius: 20px;
    background: var(--card, #fff);
    color: var(--foreground, #111827);
    box-shadow: 0 30px 100px rgb(15 23 42 / 30%);
    animation: stock-modal-in 0.22s ease-out;
}
.stock-modal-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    padding: 23px 26px;
    border-bottom: 1px solid var(--modal-border);
    background: linear-gradient(135deg, #fff 0%, #fbfcff 100%);
}
.stock-modal-title-wrap {
    display: flex;
    align-items: center;
    gap: 16px;
    min-width: 0;
}
.stock-modal-icon img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: inherit;
}
.product-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: inherit;
}

.stock-modal-icon {
    display: grid;
    width: 58px;
    height: 58px;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid rgb(37 99 235 / 9%);
    border-radius: 17px;
    background: rgb(37 99 235 / 7%);
    color: var(--modal-primary);
}
.stock-modal-heading {
    min-width: 0;
}
.stock-modal-eyebrow {
    margin: 0 0 5px;
    color: var(--modal-primary);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.12em;
}
.stock-modal-header h2 {
    margin: 0;
    overflow-wrap: anywhere;
    color: var(--foreground, #111827);
    font-size: 24px;
    line-height: 1.25;
    font-weight: 760;
    letter-spacing: -0.035em;
}
.stock-modal-subtitle {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 7px;
    margin-top: 7px;
    color: var(--modal-muted);
    font-size: 12px;
}
.subtitle-separator {
    color: #c0c7d3;
}
.record-status {
    padding: 3px 8px;
    border-radius: 999px;
    font-size: 10px;
    font-weight: 700;
}
.record-status.unlinked {
    background: #fff4e5;
    color: #b45309;
}
.stock-modal-header-meta {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    gap: 17px;
}
.stock-status-pill {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 9px 12px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 750;
    white-space: nowrap;
}
.status-good {
    background: #eaf8ef;
    color: #15803d;
}
.status-low {
    background: #fff1f0;
    color: #c2413b;
}
.status-dot {
    display: inline-block;
    width: 7px;
    height: 7px;
    flex: 0 0 auto;
    border-radius: 50%;
    background: currentColor;
}
.updated-meta {
    display: flex;
    align-items: center;
    gap: 9px;
    padding-left: 16px;
    border-left: 1px solid var(--modal-border);
    color: var(--modal-muted);
}
.updated-meta span {
    display: flex;
    flex-direction: column;
    gap: 3px;
}
.updated-meta small {
    font-size: 10px;
}
.updated-meta strong {
    max-width: 180px;
    font-size: 11px;
    font-weight: 650;
    color: var(--foreground, #111827);
}
.stock-modal-close {
    display: grid;
    width: 36px;
    height: 36px;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid var(--modal-border);
    border-radius: 10px;
    background: #fff;
    color: #344054;
    cursor: pointer;
    transition:
        background 0.15s ease,
        border-color 0.15s ease,
        transform 0.15s ease;
}
.stock-modal-close:hover {
    border-color: #cbd5e1;
    background: #f8fafc;
    transform: rotate(3deg);
}
.stock-modal-body {
    display: grid;
    grid-template-columns: minmax(0, 1.7fr) minmax(270px, 0.92fr);
    align-items: start;
    gap: 16px;
    overflow-y: auto;
    padding: 20px 24px;
    background: #fcfdff;
}
.stock-modal-main,
.stock-modal-sidebar {
    display: grid;
    min-width: 0;
    gap: 15px;
}
.stock-detail-section {
    min-width: 0;
    padding: 17px;
    border: 1px solid var(--modal-border);
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 2px 7px rgb(16 24 40 / 2%);
}
.stock-section-heading {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
}
.stock-section-icon {
    display: grid;
    width: 34px;
    height: 34px;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid rgb(37 99 235 / 8%);
    border-radius: 10px;
    background: rgb(37 99 235 / 6%);
    color: var(--modal-primary);
}
.stock-section-heading h3 {
    margin: 0;
    font-size: 13px;
    line-height: 1.35;
    font-weight: 760;
}
.stock-section-heading p {
    margin: 3px 0 0;
    color: var(--modal-muted);
    font-size: 10px;
    line-height: 1.45;
}
.stock-detail-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 20px;
    margin: 0;
}
.stock-detail-list > div {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 10px;
    min-width: 0;
    padding: 10px 0;
    border-bottom: 1px solid #eef1f5;
}
.stock-detail-list > div:nth-last-child(-n + 2) {
    border-bottom: 0;
}
.stock-detail-list dt {
    flex: 0 0 auto;
    color: var(--modal-muted);
    font-size: 10px;
}
.stock-detail-list dd {
    margin: 0;
    text-align: right;
    overflow-wrap: anywhere;
    color: var(--foreground, #111827);
    font-size: 10px;
    font-weight: 680;
}
.stock-detail-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
}
.stock-detail-tile {
    min-width: 0;
    padding: 13px;
    border: 1px solid transparent;
    border-radius: 12px;
}
.stock-detail-tile span {
    display: block;
    margin-bottom: 9px;
    color: #475467;
    font-size: 10px;
    font-weight: 600;
}
.stock-detail-tile strong {
    display: block;
    overflow-wrap: anywhere;
    color: #101828;
    font-size: 24px;
    line-height: 1.1;
    font-weight: 780;
    letter-spacing: -0.035em;
    font-variant-numeric: tabular-nums;
}
.stock-detail-tile small {
    display: block;
    margin-top: 6px;
    color: var(--modal-muted);
    font-size: 10px;
}
.quantity-on-hand {
    border-color: #d8f0e3;
    background: #f0faf5;
}
.quantity-reserved {
    border-color: #fbe3d6;
    background: #fff7f2;
}
.quantity-available {
    border-color: #dceafe;
    background: #f2f7ff;
}
.stock-inline-summary {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
    margin-top: 12px;
}
.stock-inline-summary > div {
    display: flex;
    min-width: 0;
    flex-direction: column;
    align-items: flex-start;
    gap: 6px;
    padding: 12px;
    border: 1px solid #edf0f5;
    border-radius: 11px;
}
.summary-label {
    color: var(--modal-muted);
    font-size: 10px;
}
.stock-inline-summary strong {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    overflow-wrap: anywhere;
    font-size: 11px;
    font-weight: 730;
}
.stock-inline-summary small {
    color: var(--modal-muted);
    font-size: 10px;
    line-height: 1.45;
}
.detail-low {
    color: #c2413b;
}
.detail-normal {
    color: #15803d;
}
.threshold-icon {
    background: #f1efff;
    color: #6654e8;
}
.threshold-form {
    display: flex;
    align-items: stretch;
    gap: 9px;
}
.threshold-form input {
    width: 0;
    min-width: 0;
    flex: 1;
    height: 42px;
    padding: 0 12px;
    border: 1px solid #dce2eb;
    border-radius: 10px;
    outline: none;
    background: #fff;
    color: var(--foreground, #111827);
    font: inherit;
    font-size: 13px;
    transition:
        border-color 0.15s ease,
        box-shadow 0.15s ease;
}
.threshold-form input:focus {
    border-color: var(--modal-primary);
    box-shadow: 0 0 0 3px
        color-mix(in srgb, var(--modal-primary) 12%, transparent);
}
.threshold-form input::placeholder {
    color: #98a2b3;
}
.threshold-save-button {
    min-height: 42px;
    white-space: nowrap;
}
.threshold-help {
    margin: 9px 0 0;
    color: var(--modal-muted);
    font-size: 10px;
    line-height: 1.5;
}
.threshold-feedback {
    display: flex;
    align-items: center;
    gap: 5px;
    margin: 10px 0 0;
    font-size: 11px;
}
.threshold-error {
    color: #dc2626;
}
.threshold-success {
    color: #15803d;
}
.stock-operation-link {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px;
    border: 1px solid #e8edf4;
    border-radius: 11px;
    color: inherit;
    text-decoration: none;
    transition:
        border-color 0.15s ease,
        background 0.15s ease;
}
.stock-operation-link:hover {
    border-color: #c8d8f5;
    background: #f8faff;
}
.operation-link-icon {
    display: grid;
    width: 36px;
    height: 36px;
    flex: 0 0 auto;
    place-items: center;
    border-radius: 10px;
    background: #edf4ff;
    color: #2563eb;
}
.stock-operation-link > span:nth-child(2) {
    display: flex;
    min-width: 0;
    flex: 1;
    flex-direction: column;
    gap: 4px;
}
.stock-operation-link strong {
    font-size: 10px;
    font-weight: 750;
}
.stock-operation-link small {
    color: var(--modal-muted);
    font-size: 9px;
    line-height: 1.4;
}
.stock-operation-link > .icon {
    color: var(--modal-muted);
}
.audit-detail-list {
    margin: 0;
}
.audit-detail-list > div {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 9px 0;
    border-bottom: 1px solid #eef1f5;
}
.audit-detail-list > div:last-child {
    border-bottom: 0;
}
.audit-detail-list dt {
    color: var(--modal-muted);
    font-size: 10px;
}
.audit-detail-list dd {
    max-width: 62%;
    margin: 0;
    text-align: right;
    overflow-wrap: anywhere;
    color: var(--foreground, #111827);
    font-size: 10px;
    font-weight: 650;
}
.audit-note {
    margin: 10px 0 0;
    padding: 10px;
    border-radius: 9px;
    background: #f4f7fc;
    color: var(--modal-muted);
    font-size: 9px;
    line-height: 1.5;
}
.stock-modal-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 13px 24px;
    border-top: 1px solid var(--modal-border);
    background: #fff;
}
.stock-modal-footer > span {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    color: var(--modal-muted);
    font-size: 10px;
}
@keyframes stock-backdrop-in {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}
@keyframes stock-modal-in {
    from {
        opacity: 0;
        transform: translateY(8px) scale(0.99);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}
@media (max-width: 900px) {
    .stock-modal {
        width: min(760px, 100%);
    }
    .stock-modal-body {
        grid-template-columns: minmax(0, 1fr);
    }
    .stock-modal-sidebar {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        align-items: start;
    }
}
@media (max-width: 640px) {
    .stock-modal-backdrop {
        align-items: flex-end;
        padding: 7px;
    }
    .stock-modal {
        max-height: 96vh;
        border-radius: 17px 17px 12px 12px;
    }
    .stock-modal-header {
        align-items: flex-start;
        padding: 15px;
        gap: 10px;
    }
    .stock-modal-title-wrap {
        gap: 10px;
    }
    .stock-modal-icon {
        width: 42px;
        height: 42px;
        border-radius: 12px;
    }
    .stock-modal-header h2 {
        font-size: 18px;
    }
    .stock-modal-eyebrow {
        font-size: 9px;
    }
    .stock-modal-header-meta {
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 7px;
    }
    .updated-meta {
        display: none;
    }
    .stock-status-pill {
        padding: 7px 8px;
        font-size: 9px;
    }
    .stock-modal-body {
        padding: 12px;
        gap: 12px;
    }
    .stock-modal-main,
    .stock-modal-sidebar {
        gap: 12px;
    }
    .stock-modal-sidebar {
        grid-template-columns: minmax(0, 1fr);
    }
    .stock-detail-section {
        padding: 13px;
        border-radius: 12px;
    }
    .stock-section-heading {
        margin-bottom: 12px;
    }
    .stock-detail-list {
        grid-template-columns: minmax(0, 1fr);
    }
    .stock-detail-list > div:nth-last-child(2) {
        border-bottom: 1px solid #eef1f5;
    }
    .stock-detail-list > div:last-child {
        border-bottom: 0;
    }
    .stock-detail-grid {
        gap: 6px;
    }
    .stock-detail-tile {
        padding: 10px 8px;
    }
    .stock-detail-tile strong {
        font-size: 19px;
    }
    .stock-detail-tile span,
    .stock-detail-tile small {
        font-size: 9px;
    }
    .stock-inline-summary {
        grid-template-columns: minmax(0, 1fr);
    }
    .threshold-form {
        flex-direction: column;
    }
    .threshold-form input {
        width: 100%;
        flex: auto;
    }
    .threshold-save-button {
        width: 100%;
    }
    .stock-modal-footer {
        padding: 10px 13px;
    }
}

/* Inventory reservation UI */
.action-heading {
    min-width: 125px;
}
.stock-action-cell {
    white-space: nowrap;
}
.reserve-row-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 36px;
    min-width: 96px;
    padding: 0 12px;
    font-size: 11px;
    white-space: nowrap;
}
.reserve-row-button:disabled {
    cursor: not-allowed;
    opacity: 0.45;
}
.reservation-toast {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0 0 15px;
    padding: 12px 14px;
    border: 1px solid #bbf7d0;
    border-radius: 11px;
    background: #f0fdf4;
    color: #166534;
    font-size: 12px;
}
.reservation-toast a {
    margin-left: auto;
    color: #166534;
    font-weight: 700;
    text-decoration: underline;
}
.reservation-toast button {
    display: grid;
    place-items: center;
    border: 0;
    background: transparent;
    color: inherit;
    cursor: pointer;
}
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
    animation: stock-backdrop-in 0.16s ease-out;
}
.reservation-modal {
    width: min(650px, 100%);
    max-height: min(90vh, 900px);
    overflow: auto;
    border: 1px solid #e6eaf0;
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 24px 80px rgb(15 23 42 / 28%);
    animation: stock-modal-in 0.18s ease-out;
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
.reservation-field select,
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
.reservation-field select:focus,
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
    text-decoration: none;
}
.reservation-history-link:hover {
    color: #3159c9;
    text-decoration: underline;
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
    .reservation-toast {
        flex-wrap: wrap;
    }
    .reservation-toast a {
        margin-left: 0;
    }
}

/* Keep reservation button text readable on hover */
.reserve-row-button:hover:not(:disabled),
.reserve-row-button:focus-visible:not(:disabled) {
    color: var(--primary-foreground, #ffffff);
}

.reserve-row-button:hover:not(:disabled) span,
.reserve-row-button:hover:not(:disabled) svg,
.reserve-row-button:focus-visible:not(:disabled) span,
.reserve-row-button:focus-visible:not(:disabled) svg {
    color: inherit;
}

.stock-modal-footer-actions {
    display: flex;
    align-items: center;
    gap: 0.625rem;
}

.reservation-success {
    margin: 0;
    padding: 0.75rem 0.875rem;
    border: 1px solid #86efac;
    border-radius: 0.75rem;
    background: #f0fdf4;
    color: #166534;
    font-size: 0.875rem;
}
/* Reservation modal — refined enterprise styling */
.reservation-backdrop {
    padding: clamp(12px, 2.4vw, 28px);
    background: rgb(7 15 31 / 68%);
    backdrop-filter: blur(8px) saturate(115%);
}
.reservation-modal {
    display: flex;
    flex-direction: column;
    width: min(760px, 100%);
    max-height: min(88dvh, 920px);
    overflow: hidden;
    border: 1px solid color-mix(in srgb, var(--border, #e4e9f1) 78%, #8aa5ff);
    border-radius: 22px;
    background: var(--card, #fff);
    color: var(--foreground, #101828);
    box-shadow:
        0 34px 100px rgb(2 8 23 / 36%),
        0 0 0 1px rgb(255 255 255 / 35%) inset;
}
.reservation-modal-header {
    flex: 0 0 auto;
    padding: 22px 26px;
    background: linear-gradient(
        125deg,
        color-mix(in srgb, var(--card, #fff) 94%, #dce8ff),
        var(--card, #fff) 64%
    );
}
.reservation-modal-heading-icon {
    width: 50px;
    height: 50px;
    border: 1px solid #dbe6ff;
    border-radius: 15px;
    background: linear-gradient(145deg, #eff5ff, #e7efff);
    color: #2858cc;
    box-shadow: 0 5px 14px rgb(49 89 201 / 9%);
}
.reservation-modal-heading-copy > span {
    font-size: 10px;
    letter-spacing: 0.13em;
}
.reservation-modal-heading-copy h2 {
    font-size: clamp(21px, 2vw, 25px);
    line-height: 1.2;
}
.reservation-modal-heading-copy p {
    margin-top: 5px;
    font-size: 12px;
    line-height: 1.5;
}
.reservation-close {
    width: 38px;
    height: 38px;
    border-radius: 12px;
    background: var(--card, #fff);
    transition:
        background 0.16s ease,
        border-color 0.16s ease,
        transform 0.16s ease;
}
.reservation-close:hover:not(:disabled) {
    border-color: #c7d5f7;
    background: #f3f6ff;
    transform: rotate(4deg);
}
.reservation-form {
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 22px 26px 0;
    scrollbar-gutter: stable;
}
.reservation-availability {
    gap: 12px;
    margin-bottom: 23px;
}
.reservation-availability > div {
    position: relative;
    gap: 9px;
    min-height: 92px;
    padding: 15px 16px;
    border-color: var(--border, #e7edf5);
    border-radius: 14px;
    background: var(--muted, #f8fafc);
}
.reservation-availability span {
    font-size: 11px;
    font-weight: 550;
}
.reservation-availability strong {
    font-size: clamp(20px, 2vw, 25px);
    letter-spacing: -0.035em;
}
.reservation-availability > div:last-child {
    border-color: #cbdcff;
    background: linear-gradient(145deg, #f0f5ff, #f8faff);
}
.reservation-availability > div:last-child::after {
    position: absolute;
    top: 13px;
    right: 13px;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #16a36a;
    box-shadow: 0 0 0 4px rgb(22 163 106 / 10%);
    content: '';
}
.reservation-form-grid {
    gap: 18px 16px;
}
.reservation-field {
    gap: 8px;
    font-size: 12px;
}
.reservation-field input,
.reservation-field select,
.reservation-field textarea {
    min-height: 45px;
    padding: 11px 13px;
    border-color: var(--input, #d6deea);
    border-radius: 11px;
    background: var(--background, #fff);
    color: var(--foreground, #101828);
    font-size: 13px;
    transition:
        border-color 0.15s ease,
        box-shadow 0.15s ease,
        background 0.15s ease;
}
.reservation-field textarea {
    min-height: 94px;
    line-height: 1.55;
}
.reservation-field input:hover,
.reservation-field select:hover,
.reservation-field textarea:hover {
    border-color: #b9c8e4;
}
.reservation-field input:focus-visible,
.reservation-field select:focus-visible,
.reservation-field textarea:focus-visible {
    border-color: #6a8cff;
    box-shadow: 0 0 0 4px rgb(79 110 220 / 13%);
}
.reservation-field > small {
    line-height: 1.45;
}
.reservation-field-error {
    color: #b42318 !important;
}
.reservation-error {
    margin: 17px 0 0;
    padding: 12px 14px;
    border-radius: 11px;
    font-size: 12px;
}
.reservation-modal-footer {
    position: sticky;
    bottom: 0;
    z-index: 2;
    flex: 0 0 auto;
    margin: 22px -26px 0;
    padding: 16px 26px;
    border-top-color: var(--border, #edf0f5);
    background: color-mix(in srgb, var(--card, #fff) 92%, transparent);
    backdrop-filter: blur(14px);
}
.reservation-history-link {
    font-size: 11px;
}
.reservation-modal-footer > div button {
    min-height: 42px;
    border-radius: 11px;
    padding-inline: 16px;
}
@media (prefers-reduced-motion: reduce) {
    .reservation-modal,
    .reservation-backdrop,
    .reservation-close,
    .reservation-field input,
    .reservation-field select,
    .reservation-field textarea {
        animation: none !important;
        transition: none !important;
    }
}
@media (max-width: 600px) {
    .reservation-backdrop {
        align-items: flex-end;
        padding: 7px;
    }
    .reservation-modal {
        width: 100%;
        max-height: 96dvh;
        border-radius: 20px 20px 12px 12px;
    }
    .reservation-modal-header {
        padding: 16px;
    }
    .reservation-form {
        padding: 16px 15px 0;
    }
    .reservation-availability {
        gap: 7px;
        margin-bottom: 19px;
    }
    .reservation-availability > div {
        min-height: 78px;
        padding: 10px 8px;
    }
    .reservation-availability strong {
        font-size: 16px;
        overflow-wrap: anywhere;
    }
    .reservation-form-grid {
        grid-template-columns: minmax(0, 1fr);
        gap: 15px;
    }
    .reservation-field-full {
        grid-column: auto;
    }
    .reservation-modal-footer {
        margin: 17px -15px 0;
        padding: 12px 15px max(12px, env(safe-area-inset-bottom));
    }
}

/* Reservation expiry picker: clearer, accessible native date/time control */
.reservation-field input[type='datetime-local'] {
    min-height: 48px;
    width: 100%;
    padding: 11px 13px;
    border: 1px solid var(--input, #d6deea);
    border-radius: 12px;
    background: linear-gradient(
        180deg,
        var(--background, #fff),
        color-mix(in srgb, var(--muted, #f8fafc) 55%, var(--background, #fff))
    );
    color: var(--foreground, #101828);
    font-variant-numeric: tabular-nums;
    color-scheme: light;
    transition:
        border-color 0.16s ease,
        box-shadow 0.16s ease,
        background 0.16s ease;
}
.reservation-field input[type='datetime-local']:hover {
    border-color: #aebfe0;
    background: var(--background, #fff);
}
.reservation-field input[type='datetime-local']:focus-visible {
    outline: none;
    border-color: #5d80f5;
    box-shadow: 0 0 0 4px rgb(59 97 224 / 13%);
}
.reservation-field
    input[type='datetime-local']::-webkit-calendar-picker-indicator {
    width: 19px;
    height: 19px;
    margin-left: 8px;
    padding: 5px;
    border-radius: 7px;
    cursor: pointer;
    opacity: 0.78;
    transition:
        background 0.15s ease,
        opacity 0.15s ease;
}
.reservation-field
    input[type='datetime-local']::-webkit-calendar-picker-indicator:hover {
    background: rgb(76 110 220 / 12%);
    opacity: 1;
}

/* Inventory modal stack follows Orders/Product Management layering. */
reservation-backdrop { position: fixed !important; inset: 0 !important; z-index: 1000 !important; isolation: isolate !important; }
stock-modal-backdrop { position: fixed !important; inset: 0 !important; z-index: 1000 !important; isolation: isolate !important; }
@media(max-width:640px){
reservation-backdrop { padding: 10px !important; }
stock-modal-backdrop { padding: 10px !important; }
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
.stock-modal {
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
stock-modal-backdrop {
    background: #080f1e94 !important;
    -webkit-backdrop-filter: blur(12px) saturate(.78) !important;
    backdrop-filter: blur(12px) saturate(.78) !important;
  }
@media(max-width:640px){
.reservation-modal { width: calc(100vw - 20px) !important; max-height: calc(100dvh - 20px) !important; border-radius: 15px !important; }
.stock-modal { width: calc(100vw - 20px) !important; max-height: calc(100dvh - 20px) !important; border-radius: 15px !important; }
}

/* Correctly scoped modal layering: primary dialogs below confirmations. */
.reservation-backdrop, .stock-modal-backdrop { z-index: 1000 !important; isolation: isolate !important; }
.reservation-backdrop, .stock-modal-backdrop { background: rgb(8 15 30 / 58%) !important; backdrop-filter: blur(10px) saturate(.82) !important; }
.reservation-modal, .stock-modal { max-height: min(92dvh, 1100px) !important; overflow: auto !important; overscroll-behavior: contain; }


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
