<script setup lang="ts">
import {
    computed,
    defineComponent,
    h,
    onMounted,
    ref,
    type PropType,
} from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import { Head, usePage } from '@inertiajs/vue3';

type LocationOption = {
    id: number;
    name: string;
    access_level: string;
};

type Row = Record<string, string | number | null>;

type Report = {
    meta: {
        from: string;
        to: string;
        location_id: number | null;
        currency: string;
        generated_at: string;
    };
    kpis: {
        orders: number;
        gross_sales: number;
        average_order_value: number;
        cancelled_orders: number;
        posted_income: number;
        posted_expense: number;
        net_operating_result: number;
        returns_count: number;
        refund_total: number;
    };
    daily_sales: Row[];
    top_products: Row[];
    order_status: Row[];
    finance: Row[];
    inventory: Row[];
    delivery: Row[];
    returns: Row[];
    customers: Row[];
};

const props = defineProps<{
    locations: LocationOption[];
    canExport: boolean;
    defaultFrom: string;
    defaultTo: string;
}>();

// Authenticated user information for ErpLayout.
const page = usePage();

const authUser = computed(() => {
    const pageProps = page.props as {
        auth?: {
            user?: {
                name?: string | null;
                email?: string | null;
            } | null;
        };
    };

    return pageProps.auth?.user;
});

const userName = computed(() => authUser.value?.name ?? '');
const userEmail = computed(() => authUser.value?.email ?? '');

const from = ref(props.defaultFrom);
const to = ref(props.defaultTo);
const locationId = ref('');
const activeTab = ref('overview');
const selectedRange = ref<'7d' | '30d' | 'month' | '90d'>('30d');
const report = ref<Report | null>(null);
const loading = ref(false);
const error = ref('');

const tabs = [
    { key: 'overview', label: 'Overview' },
    { key: 'sales', label: 'Sales' },
    { key: 'finance', label: 'Finance' },
    { key: 'inventory', label: 'Inventory' },
    { key: 'delivery', label: 'Delivery' },
    { key: 'customers', label: 'Customers' },
];

const money = (value: unknown): string =>
    new Intl.NumberFormat('en-BD', {
        style: 'currency',
        currency: 'BDT',
        maximumFractionDigits: 2,
    }).format(Number(value ?? 0));

const number = (value: unknown): string =>
    new Intl.NumberFormat('en-BD', {
        maximumFractionDigits: 2,
    }).format(Number(value ?? 0));

const dailyMax = computed(() =>
    Math.max(
        1,
        ...(report.value?.daily_sales.map((row) => Number(row.sales ?? 0)) ?? [
            1,
        ]),
    ),
);

const dailyBars = computed(() => report.value?.daily_sales.slice(-31) ?? []);

const reportDayCount = computed(() => {
    if (!report.value) return 1;
    const start = new Date(`${report.value.meta.from}T00:00:00`);
    const end = new Date(`${report.value.meta.to}T00:00:00`);
    return Math.max(1, Math.floor((end.getTime() - start.getTime()) / 86400000) + 1);
});

const totalOrderRecords = computed(() =>
    (report.value?.order_status ?? []).reduce((sum, row) => sum + Number(row.orders ?? 0), 0),
);
const cancellationRate = computed(() =>
    totalOrderRecords.value ? Number(report.value?.kpis.cancelled_orders ?? 0) / totalOrderRecords.value * 100 : 0,
);
const returnRate = computed(() =>
    Number(report.value?.kpis.orders ?? 0) ? Number(report.value?.kpis.returns_count ?? 0) / Number(report.value?.kpis.orders ?? 0) * 100 : 0,
);
const dailyAverage = computed(() =>
    Number(report.value?.kpis.gross_sales ?? 0) / reportDayCount.value,
);
const totalOnHand = computed(() =>
    (report.value?.inventory ?? []).reduce((sum, row) => sum + Number(row.on_hand ?? 0), 0),
);
const totalReserved = computed(() =>
    (report.value?.inventory ?? []).reduce((sum, row) => sum + Number(row.reserved ?? 0), 0),
);
const totalAvailable = computed(() =>
    (report.value?.inventory ?? []).reduce((sum, row) => sum + Number(row.available ?? 0), 0),
);
const totalCod = computed(() =>
    (report.value?.delivery ?? []).reduce((sum, row) => sum + Number(row.cod ?? 0), 0),
);
const deliveredShipments = computed(() =>
    (report.value?.delivery ?? []).filter(row => /deliver|complete|received/i.test(String(row.status ?? '')))
        .reduce((sum, row) => sum + Number(row.shipments ?? 0), 0),
);
const pendingShipments = computed(() =>
    (report.value?.delivery ?? []).filter(row => /pending|processing|transit|pickup|booked/i.test(String(row.status ?? '')))
        .reduce((sum, row) => sum + Number(row.shipments ?? 0), 0),
);
const maxProductSales = computed(() =>
    Math.max(1, ...(report.value?.top_products.slice(0, 5).map(row => Number(row.sales ?? 0)) ?? [1])),
);
const salesChartPoints = computed(() => {
    const rows = dailyBars.value;
    if (!rows.length) return [];
    const values = rows.map(row => Number(row.sales ?? 0));
    const max = Math.max(1, ...values);
    const min = Math.min(0, ...values);
    const span = Math.max(1, max - min);
    return rows.map((row, index) => ({
        ...row,
        x: rows.length === 1 ? 350 : 26 + index / (rows.length - 1) * 648,
        y: 174 - (Number(row.sales ?? 0) - min) / span * 142,
    }));
});
const salesLinePath = computed(() =>
    salesChartPoints.value.map((point, index) => `${index ? 'L' : 'M'} ${point.x} ${point.y}`).join(' '),
);
const salesAreaPath = computed(() => {
    const points = salesChartPoints.value;
    if (!points.length) return '';
    return `${salesLinePath.value} L ${points[points.length - 1].x} 184 L ${points[0].x} 184 Z`;
});
const orderStatusSegments = computed(() => {
    const rows = (report.value?.order_status ?? []).filter(row => Number(row.orders ?? 0) > 0);
    const total = rows.reduce((sum, row) => sum + Number(row.orders ?? 0), 0);
    const palette = ['#079b70', '#f0ad3d', '#3982ed', '#8b5cf6', '#e56b7a', '#8492a6'];
    let offset = 0;
    return rows.map((row, index) => {
        const value = Number(row.orders ?? 0);
        const length = total ? value / total * 100 : 0;
        const segment = { ...row, color: palette[index % palette.length], length, offset };
        offset += length;
        return segment;
    });
});
const financeBars = computed(() => {
    const income = Number(report.value?.kpis.posted_income ?? 0);
    const expense = Number(report.value?.kpis.posted_expense ?? 0);
    const max = Math.max(1, income, expense);
    return [
        { label: 'Income', value: income, width: income / max * 100, color: 'income' },
        { label: 'Expenses', value: expense, width: expense / max * 100, color: 'expense' },
    ];
});
const financeMixSegments = computed(() => {
    const rows = [
        { label: 'Income', value: Number(report.value?.kpis.posted_income ?? 0), color: '#079b70' },
        { label: 'Expenses', value: Number(report.value?.kpis.posted_expense ?? 0), color: '#e87979' },
    ];
    const total = rows.reduce((sum, row) => sum + row.value, 0);
    let offset = 0;
    return rows.filter(row => row.value > 0).map(row => {
        const length = total ? row.value / total * 100 : 0;
        const segment = { ...row, length, offset };
        offset += length;
        return segment;
    });
});
const returnMethodSegments = computed(() => {
    const rows = (report.value?.returns ?? []).filter(row => Number(row.returns ?? 0) > 0);
    const total = rows.reduce((sum, row) => sum + Number(row.returns ?? 0), 0);
    const palette = ['#079b70', '#3982ed', '#f0ad3d', '#8b5cf6', '#e56b7a', '#8492a6'];
    let offset = 0;
    return rows.map((row, index) => {
        const value = Number(row.returns ?? 0);
        const length = total ? value / total * 100 : 0;
        const segment = { ...row, color: palette[index % palette.length], length, offset };
        offset += length;
        return segment;
    });
});

const shipmentCount = computed(() =>
    (report.value?.delivery ?? []).reduce(
        (total, row) => total + Number(row.shipments ?? 0),
        0,
    ),
);

const dateLabel = (value: unknown): string => {
    const date = new Date(`${String(value)}T00:00:00`);

    if (Number.isNaN(date.getTime())) {
        return String(value ?? '');
    }

    return date.toLocaleDateString('en-GB', {
        day: '2-digit',
        month: 'short',
    });
};

async function load(): Promise<void> {
    if (!from.value || !to.value) {
        error.value = 'Please select both a start date and an end date.';
        return;
    }

    if (to.value < from.value) {
        error.value = 'The end date cannot be earlier than the start date.';
        return;
    }

    loading.value = true;
    error.value = '';

    const params = new URLSearchParams({
        from: from.value,
        to: to.value,
    });

    if (locationId.value) {
        params.set('location_id', locationId.value);
    }

    try {
        const response = await fetch(
            `/api/v1/backend/reports/data?${params.toString()}`,
            {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );

        const data = await response.json().catch(() => null);

        if (!response.ok) {
            throw new Error(
                data?.message ??
                    `Unable to load reports. Server returned status ${response.status}.`,
            );
        }

        if (!data || typeof data !== 'object') {
            throw new Error('The server returned an invalid report response.');
        }

        report.value = data as Report;
    } catch (exception: unknown) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Unable to load reports. Check your date range and location access.';
    } finally {
        loading.value = false;
    }
}

function exportReport(dataset: string): void {
    if (!props.canExport) {
        return;
    }

    const params = new URLSearchParams({
        from: from.value,
        to: to.value,
        dataset,
    });

    if (locationId.value) {
        params.set('location_id', locationId.value);
    }

    const reportWindow = window.open(`/api/v1/backend/reports/export?${params.toString()}`, '_blank', 'noopener,noreferrer');
    if (!reportWindow) {
        error.value = 'The report window was blocked. Allow pop-ups for this site and try again.';
    }
}

function currentExportDataset(): string {
    const datasets: Record<string, string> = {
        overview: 'daily_sales',
        sales: 'top_products',
        finance: 'finance',
        inventory: 'inventory',
        delivery: 'delivery',
        customers: 'customers',
    };

    return datasets[activeTab.value] ?? 'daily_sales';
}

function setRange(range: '7d' | '30d' | 'month' | '90d'): void {
    selectedRange.value = range;
    const end = new Date();
    const start = new Date();

    if (range === 'month') {
        start.setDate(1);
    } else {
        const days = range === '7d' ? 6 : range === '30d' ? 29 : 89;
        start.setDate(start.getDate() - days);
    }

    const localDate = (date: Date): string => {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');

        return `${year}-${month}-${day}`;
    };

    from.value = localDate(start);
    to.value = localDate(end);

    void load();
}

// Reusable table component for report datasets.
const DataTable = defineComponent({
    name: 'ReportDataTable',

    props: {
        rows: {
            type: Array as PropType<Row[]>,
            required: true,
        },
        money: {
            type: Function as PropType<(value: unknown) => string>,
            required: false,
        },
    },

    setup(tableProps) {
        return () => {
            const rows = tableProps.rows;

            if (!rows.length) {
                return h(
                    'p',
                    {
                        class: 'py-8 text-center text-sm text-slate-400',
                    },
                    'No records for this period.',
                );
            }

            const keys = Object.keys(rows[0]);

            const moneyColumns = [
                'sales',
                'debit',
                'credit',
                'net',
                'refund',
                'cod',
                'refund_total',
            ];

            return h('div', { class: 'mt-4 overflow-x-auto' }, [
                h('table', { class: 'w-full text-left text-sm' }, [
                    h('thead', { class: 'text-xs uppercase text-slate-500' }, [
                        h(
                            'tr',
                            keys.map((key) =>
                                h(
                                    'th',
                                    {
                                        class: 'whitespace-nowrap py-2 pr-4',
                                    },
                                    key.replaceAll('_', ' '),
                                ),
                            ),
                        ),
                    ]),

                    h(
                        'tbody',
                        rows.map((row, index) =>
                            h(
                                'tr',
                                {
                                    class: 'border-t border-slate-100 dark:border-slate-800',
                                    key: index,
                                },
                                keys.map((key) => {
                                    const value = row[key];

                                    const formattedValue =
                                        typeof value === 'number' &&
                                        moneyColumns.includes(key) &&
                                        tableProps.money
                                            ? tableProps.money(value)
                                            : String(value ?? '—');

                                    return h(
                                        'td',
                                        {
                                            class: 'whitespace-nowrap py-3 pr-4',
                                        },
                                        formattedValue,
                                    );
                                }),
                            ),
                        ),
                    ),
                ]),
            ]);
        };
    },
});

onMounted(() => {
    void load();
});
</script>

<template>
    <Head title="Reports & Analytics" />

    <ErpLayout :user-name="userName" :user-email="userEmail">
        <div class="reports-page space-y-5 order-master-page">
            <div
                class="reports-content mx-auto w-full max-w-[1600px] space-y-5"
            >
                <!-- Page header follows the shared Orders / Products layout. -->
                <header class="reports-header">
                    <div class="reports-heading-block">
                        <nav class="reports-breadcrumb" aria-label="Breadcrumb">
                            <a href="/backend/dashboard">Workspace</a>
                            <span aria-hidden="true">›</span>
                            <span>Analytics</span>
                            <span aria-hidden="true">›</span>
                            <strong>Reports</strong>
                        </nav>

                        <div class="reports-title-row">
                            <span class="reports-title-icon">
                                <Icon name="reports" :size="23" />
                            </span>
                            <div class="reports-title-copy">
                                <p class="reports-title-eyebrow">Intelligence workspace</p>
                                <h1>Reports &amp; Analytics</h1>
                                <p class="reports-title-description">
                                    A clear view of commercial performance, financial outcomes and operational health.
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="reports-range-actions" role="group" aria-label="Quick date range">
                        <button
                            v-for="range in [
                                { key: '7d', label: '7 days' },
                                { key: '30d', label: '30 days' },
                                { key: 'month', label: 'This month' },
                                { key: '90d', label: '90 days' },
                            ]"
                            :key="range.key"
                            type="button"
                            @click="setRange(range.key as '7d' | '30d' | 'month' | '90d')"
                            class="reports-range-button"
                            :class="selectedRange === range.key ? 'is-active' : ''"
                            :aria-pressed="selectedRange === range.key"
                        >
                            {{ range.label }}
                        </button>
                    </div>
                </header>

                <!-- Filters -->
                <section
                    class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm md:flex-row md:items-end dark:border-slate-800 dark:bg-slate-900"
                >
                    <label class="flex-1 text-xs font-semibold text-slate-500">
                        From date
                        <input
                            v-model="from"
                            type="date"
                            class="mt-1.5 w-full rounded-xl border-slate-200 text-sm dark:border-slate-700 dark:bg-slate-950"
                        />
                    </label>

                    <label class="flex-1 text-xs font-semibold text-slate-500">
                        To date
                        <input
                            v-model="to"
                            type="date"
                            :min="from"
                            class="mt-1.5 w-full rounded-xl border-slate-200 text-sm dark:border-slate-700 dark:bg-slate-950"
                        />
                    </label>

                    <label class="flex-1 text-xs font-semibold text-slate-500">
                        Location
                        <select
                            v-model="locationId"
                            class="mt-1.5 w-full rounded-xl border-slate-200 text-sm dark:border-slate-700 dark:bg-slate-950"
                        >
                            <option value="">All accessible locations</option>
                            <option
                                v-for="location in locations"
                                :key="location.id"
                                :value="String(location.id)"
                            >
                                {{ location.name }}
                            </option>
                        </select>
                    </label>

                    <button
                        type="button"
                        @click="load"
                        :disabled="loading || !from || !to || to < from"
                        class="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-emerald-700 disabled:opacity-50"
                    >
                        {{ loading ? 'Loading…' : 'Apply filters' }}
                    </button>

                    <button
                        v-if="canExport"
                        type="button"
                        @click="exportReport(currentExportDataset())"
                        :disabled="!report || loading"
                        class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        Export Report
                    </button>
                </section>

                <!-- Error -->
                <div
                    v-if="error"
                    class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300"
                >
                    {{ error }}
                </div>

                <!-- Report content -->
                <div v-if="report" class="space-y-5">
                    <!-- Tabs -->
                    <nav
                        class="flex gap-1 overflow-x-auto rounded-2xl border border-slate-200 bg-white p-1.5 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                    >
                        <button
                            v-for="tab in tabs"
                            :key="tab.key"
                            type="button"
                            @click="activeTab = tab.key"
                            class="rounded-xl px-4 py-2.5 text-sm font-semibold whitespace-nowrap transition"
                            :class="
                                activeTab === tab.key
                                    ? 'bg-emerald-600 text-white shadow'
                                    : 'text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800'
                            "
                        >
                            {{ tab.label }}
                        </button>
                    </nav>

                    <!-- OVERVIEW -->
                    <template v-if="activeTab === 'overview'">
                        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <article
                                v-for="card in [
                                    { label: 'Gross sales', value: money(report.kpis.gross_sales), hint: `${number(report.kpis.orders)} successful orders`, tone: 'green', icon: 'cash' },
                                    { label: 'Total orders', value: number(totalOrderRecords), hint: `${number(report.kpis.cancelled_orders)} cancelled`, tone: 'blue', icon: 'receipt' },
                                    { label: 'Average order value', value: money(report.kpis.average_order_value), hint: 'Revenue per successful order', tone: 'violet', icon: 'chart' },
                                    { label: 'Daily sales average', value: money(dailyAverage), hint: `${number(reportDayCount)} selected days`, tone: 'cyan', icon: 'calendar' },
                                    { label: 'Posted income', value: money(report.kpis.posted_income), hint: 'Posted ledger entries', tone: 'green', icon: 'wallet' },
                                    { label: 'Operating result', value: money(report.kpis.net_operating_result), hint: `Expenses ${money(report.kpis.posted_expense)}`, tone: 'amber', icon: 'wallet' },
                                    { label: 'Refund value', value: money(report.kpis.refund_total), hint: `${number(report.kpis.returns_count)} return records`, tone: 'rose', icon: 'refresh' },
                                    { label: 'Cancellation rate', value: `${number(cancellationRate)}%`, hint: `${number(report.kpis.cancelled_orders)} cancelled orders`, tone: 'slate', icon: 'activity' },
                                ]"
                                :key="card.label"
                                class="analytics-kpi-card"
                            >
                                <div class="flex items-start justify-between gap-3">
                                    <p class="analytics-kpi-label">{{ card.label }}</p>
                                    <span class="analytics-kpi-icon" :data-tone="card.tone"><Icon :name="card.icon" :size="18" /></span>
                                </div>
                                <p class="analytics-kpi-value">{{ card.value }}</p>
                                <p class="analytics-kpi-hint">{{ card.hint }}</p>
                                <span class="analytics-kpi-accent" :data-tone="card.tone"></span>
                            </article>
                        </div>

                        <div class="grid gap-5 xl:grid-cols-[1.6fr_1fr]">
                            <!-- Sales trend -->
                            <section
                                class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                            >
                                <div class="flex items-center justify-between">
                                    <div>
                                        <h2
                                            class="font-bold text-slate-900 dark:text-white"
                                        >
                                            Sales momentum
                                        </h2>
                                        <p class="mt-1 text-xs text-slate-500">
                                            Order value by day · BDT
                                        </p>
                                    </div>

                                    <span
                                        class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-700 dark:bg-blue-950 dark:text-blue-300"
                                    >
                                        Daily trend
                                    </span>
                                </div>

                                <div v-if="dailyBars.length" class="analytics-chart mt-5">
                                    <div class="mb-2 flex items-center justify-between text-[11px] text-slate-500">
                                        <span>Sales value · BDT</span>
                                        <span>{{ dailyBars.length }} daily data points</span>
                                    </div>
                                    <svg class="analytics-line-chart" viewBox="0 0 700 220" role="img" aria-label="Daily sales trend">
                                        <defs>
                                            <linearGradient id="salesAreaFill" x1="0" x2="0" y1="0" y2="1">
                                                <stop offset="0%" stop-color="#079b70" stop-opacity=".2" />
                                                <stop offset="100%" stop-color="#079b70" stop-opacity="0" />
                                            </linearGradient>
                                        </defs>
                                        <g class="analytics-grid-lines">
                                            <line v-for="y in [32, 82, 132, 184]" :key="y" x1="26" :y1="y" x2="674" :y2="y" />
                                        </g>
                                        <path :d="salesAreaPath" fill="url(#salesAreaFill)" />
                                        <path :d="salesLinePath" class="analytics-line-path" />
                                        <g v-for="point in salesChartPoints" :key="String(point.date)">
                                            <circle :cx="point.x" :cy="point.y" r="4" class="analytics-line-point">
                                                <title>{{ dateLabel(point.date) }} · {{ money(point.sales) }} · {{ number(point.orders) }} orders</title>
                                            </circle>
                                        </g>
                                    </svg>
                                    <div class="flex justify-between text-[10px] text-slate-400">
                                        <span>{{ dateLabel(dailyBars[0]?.date) }}</span>
                                        <span>{{ dateLabel(dailyBars[dailyBars.length - 1]?.date) }}</span>
                                    </div>
                                    <div class="mt-4 grid grid-cols-2 gap-3 border-t border-slate-100 pt-3 dark:border-slate-800 sm:grid-cols-3">
                                        <div><p class="text-[10px] text-slate-500">Peak day sales</p><p class="mt-1 text-sm font-bold">{{ money(Math.max(0, ...dailyBars.map(row => Number(row.sales ?? 0)))) }}</p></div>
                                        <div><p class="text-[10px] text-slate-500">Active sales days</p><p class="mt-1 text-sm font-bold">{{ number(dailyBars.length) }}</p></div>
                                        <div class="col-span-2 sm:col-span-1"><p class="text-[10px] text-slate-500">Avg. active day</p><p class="mt-1 text-sm font-bold">{{ money(dailyBars.reduce((sum, row) => sum + Number(row.sales ?? 0), 0) / Math.max(1, dailyBars.length)) }}</p></div>
                                    </div>
                                </div>

                                <div
                                    v-else
                                    class="grid h-56 place-items-center text-sm text-slate-400"
                                >
                                    No sales activity in this period.
                                </div>
                            </section>

                            <!-- Order health -->
                            <section
                                class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                            >
                                <h2
                                    class="font-bold text-slate-900 dark:text-white"
                                >
                                    Order health
                                </h2>

                                <p class="mt-1 text-xs text-slate-500">
                                    Order lifecycle distribution
                                </p>

                                <div class="mt-5 grid grid-cols-[minmax(120px,0.9fr)_1.1fr] items-center gap-3 sm:gap-5">
                                    <div class="relative mx-auto aspect-square w-full max-w-[190px]">
                                        <svg viewBox="0 0 120 120" class="h-full w-full -rotate-90" role="img" aria-label="Order status distribution">
                                            <circle cx="60" cy="60" r="43" fill="none" stroke="currentColor" class="text-slate-100 dark:text-slate-800" stroke-width="13" />
                                            <circle
                                                v-for="(segment, index) in orderStatusSegments"
                                                :key="String(segment.status)"
                                                cx="60" cy="60" r="43" fill="none"
                                                :stroke="segment.color"
                                                stroke-width="13"
                                                stroke-linecap="butt"
                                                :stroke-dasharray="`${segment.length * 2.7018} ${270.18 - segment.length * 2.7018}`"
                                                :stroke-dashoffset="`${-segment.offset * 2.7018}`"
                                            />
                                        </svg>
                                        <div class="absolute inset-0 flex flex-col items-center justify-center">
                                            <strong class="text-2xl font-bold tracking-tight">{{ number(totalOrderRecords) }}</strong>
                                            <span class="text-[10px] text-slate-500">Total orders</span>
                                        </div>
                                    </div>
                                    <div class="min-w-0 space-y-3">
                                        <div v-for="segment in orderStatusSegments" :key="String(segment.status)" class="flex items-center justify-between gap-2 text-xs">
                                            <span class="flex min-w-0 items-center gap-2">
                                                <i class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ backgroundColor: segment.color }"></i>
                                                <span class="truncate capitalize text-slate-600 dark:text-slate-300">{{ String(segment.status).replaceAll('_', ' ') }}</span>
                                            </span>
                                            <strong class="shrink-0 tabular-nums">{{ number(segment.orders) }}</strong>
                                        </div>
                                        <p v-if="!orderStatusSegments.length" class="text-xs text-slate-400">No order status data.</p>
                                    </div>
                                </div>

                                <div
                                    class="mt-6 grid grid-cols-2 gap-3 border-t border-slate-100 pt-4 dark:border-slate-800"
                                >
                                    <div>
                                        <p class="text-xs text-slate-500">
                                            Cancelled orders
                                        </p>
                                        <p class="mt-1 text-xl font-bold">
                                            {{
                                                number(
                                                    report.kpis
                                                        .cancelled_orders,
                                                )
                                            }}
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-xs text-slate-500">
                                            Refund total
                                        </p>
                                        <p class="mt-1 text-xl font-bold">
                                            {{
                                                money(report.kpis.refund_total)
                                            }}
                                        </p>
                                    </div>
                                </div>
                            </section>
                        </div>

                        <div class="grid gap-4 xl:grid-cols-3">
                            <section class="analytics-insight-card">
                                <div class="flex items-start justify-between gap-3">
                                    <div><h2>Income vs expenses</h2><p class="mt-1 text-xs text-slate-500">Posted journal totals · BDT</p></div>
                                    <span class="analytics-mini-icon"><Icon name="wallet" :size="17" /></span>
                                </div>
                                <div class="mt-5 space-y-5">
                                    <div v-for="bar in financeBars" :key="bar.label">
                                        <div class="mb-2 flex justify-between gap-3 text-xs"><span class="font-medium text-slate-600 dark:text-slate-300">{{ bar.label }}</span><strong>{{ money(bar.value) }}</strong></div>
                                        <div class="h-2.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full" :class="bar.color === 'income' ? 'bg-emerald-500' : 'bg-rose-400'" :style="{ width: `${bar.width}%` }"></div></div>
                                    </div>
                                </div>
                                <div class="mt-5 border-t border-slate-100 pt-3 dark:border-slate-800"><p class="text-[10px] text-slate-500">Net operating result</p><p class="mt-1 text-lg font-bold">{{ money(report.kpis.net_operating_result) }}</p></div>
                            </section>
                            <section class="analytics-insight-card">
                                <div class="flex items-start justify-between gap-3">
                                    <div><h2>Inventory availability</h2><p class="mt-1 text-xs text-slate-500">Current accessible stock quantities</p></div>
                                    <span class="analytics-mini-icon"><Icon name="package" :size="17" /></span>
                                </div>
                                <div class="mt-5 grid grid-cols-3 gap-2">
                                    <div><p class="text-[10px] text-slate-500">On hand</p><p class="mt-1 text-lg font-bold">{{ number(totalOnHand) }}</p></div>
                                    <div><p class="text-[10px] text-slate-500">Reserved</p><p class="mt-1 text-lg font-bold">{{ number(totalReserved) }}</p></div>
                                    <div><p class="text-[10px] text-slate-500">Available</p><p class="mt-1 text-lg font-bold text-emerald-600">{{ number(totalAvailable) }}</p></div>
                                </div>
                                <div class="mt-4 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full bg-emerald-500" :style="{ width: `${totalOnHand > 0 ? Math.min(100, totalAvailable / totalOnHand * 100) : 0}%` }"></div></div>
                                <p class="mt-2 text-[10px] text-slate-500">Available stock as a share of on-hand stock.</p>
                            </section>
                            <section class="analytics-insight-card">
                                <div class="flex items-start justify-between gap-3">
                                    <div><h2>Delivery performance</h2><p class="mt-1 text-xs text-slate-500">Shipment status and COD exposure</p></div>
                                    <span class="analytics-mini-icon"><Icon name="truck" :size="17" /></span>
                                </div>
                                <div class="mt-5 flex items-end justify-between gap-3">
                                    <div><p class="text-[10px] text-slate-500">Shipments</p><p class="mt-1 text-2xl font-bold">{{ number(shipmentCount) }}</p></div>
                                    <div class="text-right"><p class="text-[10px] text-slate-500">COD amount</p><p class="mt-1 text-lg font-bold">{{ money(totalCod) }}</p></div>
                                </div>
                                <div class="mt-4 grid grid-cols-2 gap-2">
                                    <div class="rounded-xl bg-emerald-50 p-3 dark:bg-emerald-950/30"><p class="text-[10px] text-emerald-700 dark:text-emerald-300">Delivered</p><p class="mt-1 text-lg font-bold text-emerald-700 dark:text-emerald-300">{{ number(deliveredShipments) }}</p></div>
                                    <div class="rounded-xl bg-amber-50 p-3 dark:bg-amber-950/30"><p class="text-[10px] text-amber-700 dark:text-amber-300">In progress</p><p class="mt-1 text-lg font-bold text-amber-700 dark:text-amber-300">{{ number(pendingShipments) }}</p></div>
                                </div>
                            </section>
                        </div>

                        <div class="grid gap-4 xl:grid-cols-2">
                            <section class="analytics-insight-card">
                                <div class="flex items-start justify-between gap-3">
                                    <div><h2>Financial mix</h2><p class="mt-1 text-xs text-slate-500">Share of posted income and expenses</p></div>
                                    <span class="analytics-mini-icon"><Icon name="chart-pie" :size="17" /></span>
                                </div>
                                <div class="mt-4 grid grid-cols-[130px_minmax(0,1fr)] items-center gap-4 sm:grid-cols-[155px_minmax(0,1fr)]">
                                    <div class="relative aspect-square w-full">
                                        <svg viewBox="0 0 120 120" class="h-full w-full -rotate-90" role="img" aria-label="Financial mix pie chart">
                                            <circle cx="60" cy="60" r="43" fill="none" stroke="currentColor" class="text-slate-100 dark:text-slate-800" stroke-width="14" />
                                            <circle v-for="segment in financeMixSegments" :key="segment.label" cx="60" cy="60" r="43" fill="none" :stroke="segment.color" stroke-width="14" :stroke-dasharray="`${segment.length * 2.7018} ${270.18 - segment.length * 2.7018}`" :stroke-dashoffset="`${-segment.offset * 2.7018}`" />
                                        </svg>
                                        <div class="absolute inset-0 flex flex-col items-center justify-center"><span class="text-[9px] text-slate-500">Income + expense</span><strong class="mt-1 text-sm font-bold">{{ money(Number(report.kpis.posted_income) + Number(report.kpis.posted_expense)) }}</strong></div>
                                    </div>
                                    <div class="space-y-4">
                                        <div v-for="segment in financeMixSegments" :key="segment.label" class="flex items-center justify-between gap-3 text-xs">
                                            <span class="flex items-center gap-2"><i class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: segment.color }"></i><span class="text-slate-600 dark:text-slate-300">{{ segment.label }}</span></span>
                                            <strong>{{ number(segment.length) }}%</strong>
                                        </div>
                                        <p v-if="!financeMixSegments.length" class="text-xs text-slate-400">No posted finance entries in this period.</p>
                                    </div>
                                </div>
                            </section>
                            <section class="analytics-insight-card">
                                <div class="flex items-start justify-between gap-3">
                                    <div><h2>Refund method mix</h2><p class="mt-1 text-xs text-slate-500">Return count by refund method</p></div>
                                    <span class="analytics-mini-icon"><Icon name="chart-pie" :size="17" /></span>
                                </div>
                                <div class="mt-4 grid grid-cols-[130px_minmax(0,1fr)] items-center gap-4 sm:grid-cols-[155px_minmax(0,1fr)]">
                                    <div class="relative aspect-square w-full">
                                        <svg viewBox="0 0 120 120" class="h-full w-full -rotate-90" role="img" aria-label="Refund method pie chart">
                                            <circle cx="60" cy="60" r="43" fill="none" stroke="currentColor" class="text-slate-100 dark:text-slate-800" stroke-width="14" />
                                            <circle v-for="segment in returnMethodSegments" :key="String(segment.method)" cx="60" cy="60" r="43" fill="none" :stroke="segment.color" stroke-width="14" :stroke-dasharray="`${segment.length * 2.7018} ${270.18 - segment.length * 2.7018}`" :stroke-dashoffset="`${-segment.offset * 2.7018}`" />
                                        </svg>
                                        <div class="absolute inset-0 flex flex-col items-center justify-center"><strong class="text-2xl font-bold">{{ number(report.kpis.returns_count) }}</strong><span class="text-[10px] text-slate-500">Returns</span></div>
                                    </div>
                                    <div class="space-y-3">
                                        <div v-for="segment in returnMethodSegments" :key="String(segment.method)" class="flex items-center justify-between gap-3 text-xs">
                                            <span class="flex min-w-0 items-center gap-2"><i class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ backgroundColor: segment.color }"></i><span class="truncate text-slate-600 dark:text-slate-300">{{ segment.method || 'Unspecified' }}</span></span>
                                            <strong>{{ number(segment.returns) }}</strong>
                                        </div>
                                        <p v-if="!returnMethodSegments.length" class="text-xs text-slate-400">No return records in this period.</p>
                                    </div>
                                </div>
                            </section>
                        </div>

                        <div class="grid gap-5 xl:grid-cols-2">
                            <!-- Top products -->
                            <section
                                class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                            >
                                <h2 class="font-bold">Top products</h2>

                                <div
                                    class="mt-4 divide-y divide-slate-100 dark:divide-slate-800"
                                >
                                    <div
                                        v-for="(
                                            row, index
                                        ) in report.top_products.slice(0, 5)"
                                        :key="index"
                                        class="flex items-center justify-between gap-4 py-3"
                                    >
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center justify-between gap-3">
                                                <p class="truncate text-sm font-semibold">{{ row.product }}</p>
                                                <p class="shrink-0 text-xs font-bold">{{ money(row.sales) }}</p>
                                            </div>
                                            <p class="mt-1 text-xs text-slate-500">{{ row.sku || 'No SKU' }} · {{ number(row.quantity) }} units sold</p>
                                            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full bg-emerald-500" :style="{ width: `${Math.min(100, Number(row.sales ?? 0) / maxProductSales * 100)}%` }"></div></div>
                                        </div>
                                    </div>

                                    <p
                                        v-if="!report.top_products.length"
                                        class="py-8 text-center text-sm text-slate-400"
                                    >
                                        No product sales.
                                    </p>
                                </div>
                            </section>

                            <!-- Operational signals -->
                            <section
                                class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900"
                            >
                                <h2 class="font-bold">Operational signals</h2>

                                <div class="mt-4 grid grid-cols-2 gap-3">
                                    <div
                                        class="rounded-xl bg-slate-50 p-4 dark:bg-slate-800"
                                    >
                                        <p class="text-xs text-slate-500">
                                            Returns processed
                                        </p>
                                        <p class="mt-1 text-2xl font-bold">
                                            {{
                                                number(
                                                    report.kpis.returns_count,
                                                )
                                            }}
                                        </p>
                                    </div>

                                    <div
                                        class="rounded-xl bg-slate-50 p-4 dark:bg-slate-800"
                                    >
                                        <p class="text-xs text-slate-500">
                                            Refund value
                                        </p>
                                        <p class="mt-1 text-xl font-bold">
                                            {{
                                                money(report.kpis.refund_total)
                                            }}
                                        </p>
                                    </div>

                                    <div
                                        class="rounded-xl bg-slate-50 p-4 dark:bg-slate-800"
                                    >
                                        <p class="text-xs text-slate-500">
                                            Shipments
                                        </p>
                                        <p class="mt-1 text-2xl font-bold">
                                            {{ number(shipmentCount) }}
                                        </p>
                                    </div>

                                    <div
                                        class="rounded-xl bg-slate-50 p-4 dark:bg-slate-800"
                                    >
                                        <p class="text-xs text-slate-500">
                                            Inventory SKUs
                                        </p>
                                        <p class="mt-1 text-2xl font-bold">
                                            {{
                                                number(report.inventory.length)
                                            }}
                                        </p>
                                    </div>
                                </div>
                            </section>
                        </div>
                    </template>

                    <!-- SALES -->
                    <template v-else-if="activeTab === 'sales'">
                        <div class="grid gap-5 xl:grid-cols-2">
                            <section
                                class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
                            >
                                <h2 class="font-bold">Daily sales</h2>

                                <div class="mt-4 overflow-x-auto">
                                    <table class="w-full text-left text-sm">
                                        <thead
                                            class="text-xs text-slate-500 uppercase"
                                        >
                                            <tr>
                                                <th class="py-2">Date</th>
                                                <th>Orders</th>
                                                <th class="text-right">
                                                    Sales value
                                                </th>
                                            </tr>
                                        </thead>

                                        <tbody>
                                            <tr
                                                v-for="row in report.daily_sales"
                                                :key="String(row.date)"
                                                class="border-t border-slate-100 dark:border-slate-800"
                                            >
                                                <td class="py-3">
                                                    {{ row.date }}
                                                </td>
                                                <td>{{ row.orders }}</td>
                                                <td
                                                    class="text-right font-semibold"
                                                >
                                                    {{ money(row.sales) }}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>

                                    <p
                                        v-if="!report.daily_sales.length"
                                        class="py-8 text-center text-sm text-slate-400"
                                    >
                                        No daily sales records.
                                    </p>
                                </div>
                            </section>

                            <section
                                class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
                            >
                                <h2 class="font-bold">
                                    Best-performing products
                                </h2>
                                <DataTable
                                    :rows="report.top_products"
                                    :money="money"
                                />
                            </section>
                        </div>

                        <section
                            class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
                        >
                            <h2 class="font-bold">Order status breakdown</h2>
                            <DataTable :rows="report.order_status" />
                        </section>
                    </template>

                    <!-- FINANCE -->
                    <template v-else-if="activeTab === 'finance'">
                        <div class="grid gap-4 sm:grid-cols-3">
                            <div
                                class="rounded-2xl bg-emerald-50 p-5 dark:bg-emerald-950/30"
                            >
                                <p
                                    class="text-xs text-emerald-700 dark:text-emerald-300"
                                >
                                    Posted income
                                </p>
                                <p class="mt-2 text-2xl font-bold">
                                    {{ money(report.kpis.posted_income) }}
                                </p>
                            </div>

                            <div
                                class="rounded-2xl bg-rose-50 p-5 dark:bg-rose-950/30"
                            >
                                <p
                                    class="text-xs text-rose-700 dark:text-rose-300"
                                >
                                    Posted expense
                                </p>
                                <p class="mt-2 text-2xl font-bold">
                                    {{ money(report.kpis.posted_expense) }}
                                </p>
                            </div>

                            <div
                                class="rounded-2xl bg-blue-50 p-5 dark:bg-blue-950/30"
                            >
                                <p
                                    class="text-xs text-blue-700 dark:text-blue-300"
                                >
                                    Net operating result
                                </p>
                                <p class="mt-2 text-2xl font-bold">
                                    {{
                                        money(report.kpis.net_operating_result)
                                    }}
                                </p>
                            </div>
                        </div>

                        <section
                            class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
                        >
                            <h2 class="font-bold">Posted ledger by account</h2>
                            <DataTable :rows="report.finance" :money="money" />
                        </section>
                    </template>

                    <!-- INVENTORY -->
                    <template v-else-if="activeTab === 'inventory'">
                        <section
                            class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
                        >
                            <h2 class="font-bold">Inventory position</h2>

                            <p class="mt-1 text-xs text-slate-500">
                                On-hand and reserved quantities across
                                accessible locations. Values are quantities, not
                                inventory valuation.
                            </p>

                            <DataTable :rows="report.inventory" />
                        </section>
                    </template>

                    <!-- DELIVERY -->
                    <template v-else-if="activeTab === 'delivery'">
                        <section
                            class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
                        >
                            <h2 class="font-bold">Courier performance</h2>

                            <p class="mt-1 text-xs text-slate-500">
                                COD is operational collection value, not
                                recognized cash or revenue.
                            </p>

                            <DataTable :rows="report.delivery" :money="money" />
                        </section>
                    </template>

                    <!-- CUSTOMERS -->
                    <template v-else-if="activeTab === 'customers'">
                        <div class="grid gap-5 xl:grid-cols-2">
                            <section
                                class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
                            >
                                <h2 class="font-bold">
                                    Top customers by order value
                                </h2>
                                <DataTable
                                    :rows="report.customers"
                                    :money="money"
                                />
                            </section>

                            <section
                                class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
                            >
                                <h2 class="font-bold">
                                    Return and refund summary
                                </h2>
                                <DataTable
                                    :rows="report.returns"
                                    :money="money"
                                />
                            </section>
                        </div>
                    </template>

                    <!-- Footer -->
                    <footer
                        class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-400"
                    >
                        <span>
                            Generated
                            {{
                                new Date(
                                    report.meta.generated_at,
                                ).toLocaleString()
                            }}
                            · Data scoped to your accessible locations.
                        </span>

                        <span>Reporting range is limited to 367 days.</span>
                    </footer>
                </div>

                <!-- Loading state -->
                <div
                    v-else-if="loading"
                    class="rounded-2xl border border-slate-200 bg-white p-16 text-center text-sm text-slate-500 dark:border-slate-800 dark:bg-slate-900"
                >
                    Preparing your reports…
                </div>

                <!-- Empty state -->
                <div
                    v-else-if="!error"
                    class="rounded-2xl border border-slate-200 bg-white p-16 text-center text-sm text-slate-500 dark:border-slate-800 dark:bg-slate-900"
                >
                    No report data available.
                </div>
            </div>
        </div>
    </ErpLayout>
</template>


<style scoped>
.reports-page{width:100%;padding:clamp(14px,1.8vw,26px);color:#172033}
.reports-content{max-width:1600px;display:grid;gap:17px}
.reports-header{display:flex;align-items:flex-end;justify-content:space-between;gap:24px;min-width:0}
.reports-heading-block{min-width:0;flex:1 1 auto}
.reports-breadcrumb{display:flex;align-items:center;flex-wrap:wrap;gap:9px;margin:0 0 17px;color:#7c8798;font-size:12px;font-weight:550}
.reports-breadcrumb a{color:#7c8798;text-decoration:none;transition:color .18s ease}
.reports-breadcrumb a:hover{color:#079b70}
.reports-breadcrumb strong{color:#263447;font-weight:750}
.reports-breadcrumb>span[aria-hidden=true]{color:#b2bdc8;font-size:16px;line-height:1}
.reports-title-row{display:flex;align-items:center;gap:14px;min-width:0}
.reports-title-icon{display:grid;place-items:center;width:56px;height:56px;flex:0 0 56px;border:1px solid #ccefe0;border-radius:16px;background:linear-gradient(145deg,#effbf5 0%,#e5f7ee 100%);color:#079b70;box-shadow:inset 0 1px 0 rgba(255,255,255,.9),0 4px 10px rgba(7,155,112,.06)}
.reports-title-copy{min-width:0}
.reports-title-eyebrow{margin:0 0 4px;color:#079b70;font-size:10px;font-weight:800;letter-spacing:.18em;text-transform:uppercase}
.reports-title-copy h1{margin:0;color:#172033;font-size:clamp(24px,2vw,29px);font-weight:760;letter-spacing:-.045em;line-height:1.16}
.reports-title-description{margin:6px 0 0;color:#7c8798;font-size:13px;line-height:1.5}
.reports-range-actions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));width:min(100%,300px);flex:0 0 300px;gap:5px;padding:5px;border:1px solid #e5eaf0;border-radius:12px;background:#fff;box-shadow:0 2px 8px rgba(16,32,64,.025)}
.reports-page :deep(.reports-range-button){display:flex;min-width:0;min-height:36px;align-items:center;justify-content:center;border:1px solid transparent;border-radius:8px;background:transparent;color:#667386;font-size:11px;font-weight:700;white-space:nowrap;transition:background .18s ease,color .18s ease,box-shadow .18s ease}
.reports-page :deep(.reports-range-button:hover){background:#eaf8f2;color:#07845f}
.reports-page :deep(.reports-range-button.is-active){background:#079b70;border-color:#079b70;color:#fff;box-shadow:0 3px 8px rgba(7,155,112,.16)}
.reports-page :deep(.reports-range-button.is-active:hover){background:#07875f;color:#fff}
.reports-page :deep(.reports-content>section),.reports-page :deep(article.rounded-2xl),.reports-page :deep(section.rounded-2xl){border-color:#e5eaf0;border-radius:15px;background:#fff;box-shadow:0 2px 10px rgba(16,32,64,.035)}
.reports-page :deep(input[type=date]),.reports-page :deep(select){min-height:41px;padding:0 11px;border:1px solid #e5eaf0;border-radius:9px;background:#fff;color:#172033;font-size:12px;outline:none}
.reports-page :deep(input[type=date]:focus),.reports-page :deep(select:focus){border-color:#41b994;box-shadow:0 0 0 3px rgba(7,155,112,.1)}
.reports-page :deep(button.bg-emerald-600){min-height:41px;border:1px solid #079b70;border-radius:9px;background:#079b70;color:#fff;box-shadow:0 4px 10px rgba(7,155,112,.12);font-size:12px;font-weight:700}
.reports-page :deep(button.bg-emerald-600:hover){background:#07875f;color:#fff}
.reports-page :deep(button.bg-emerald-600:disabled){background:#8acdb7;border-color:#8acdb7;color:#fff;box-shadow:none}
.reports-page :deep(nav.flex.gap-1.overflow-x-auto){gap:5px;padding:5px;border-color:#e5eaf0;border-radius:12px;background:#fff}
.reports-page :deep(nav.flex.gap-1.overflow-x-auto button){min-height:36px;border-radius:8px;padding:0 15px;font-size:11px;font-weight:700}
.reports-page :deep(nav.flex.gap-1.overflow-x-auto button.bg-emerald-600){border:1px solid #079b70;background:#079b70;color:#fff;box-shadow:0 3px 8px rgba(7,155,112,.15)}
.reports-page :deep(nav.flex.gap-1.overflow-x-auto button.bg-emerald-600:hover){background:#07875f;color:#fff}
.reports-page :deep(h2){color:#172033;font-size:14px;font-weight:750;letter-spacing:-.02em}
.reports-page :deep(.text-slate-500){color:#7c8798}
.analytics-kpi-card{position:relative;min-width:0;min-height:125px;overflow:hidden;border:1px solid #e5eaf0;border-radius:14px;background:#fff;padding:15px;box-shadow:0 2px 10px rgba(16,32,64,.035);transition:transform .18s ease,box-shadow .18s ease}
.analytics-kpi-card:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(16,32,64,.07)}
.analytics-kpi-label{font-size:11px;font-weight:650;color:#778397}
.analytics-kpi-icon,.analytics-mini-icon{display:grid;place-items:center;width:34px;height:34px;flex:0 0 34px;border-radius:10px;background:#eaf8f2;color:#079b70}
.analytics-kpi-icon[data-tone=blue]{background:#eff6ff;color:#2563eb}.analytics-kpi-icon[data-tone=violet]{background:#f5f3ff;color:#7c3aed}.analytics-kpi-icon[data-tone=cyan]{background:#ecfeff;color:#0891b2}.analytics-kpi-icon[data-tone=amber]{background:#fffbeb;color:#b7791f}.analytics-kpi-icon[data-tone=rose]{background:#fff1f2;color:#e11d48}.analytics-kpi-icon[data-tone=slate]{background:#f1f5f9;color:#64748b}
.analytics-kpi-value{margin-top:11px;overflow-wrap:anywhere;color:#172033;font-size:clamp(19px,1.65vw,24px);font-weight:760;letter-spacing:-.045em;font-variant-numeric:tabular-nums}
.analytics-kpi-hint{margin-top:4px;color:#8a94a3;font-size:10px;line-height:1.45}
.analytics-kpi-accent{position:absolute;bottom:0;left:0;width:100%;height:2px;background:#079b70}
.analytics-kpi-accent[data-tone=blue]{background:#3b82f6}.analytics-kpi-accent[data-tone=violet]{background:#8b5cf6}.analytics-kpi-accent[data-tone=cyan]{background:#06b6d4}.analytics-kpi-accent[data-tone=amber]{background:#f59e0b}.analytics-kpi-accent[data-tone=rose]{background:#f43f5e}.analytics-kpi-accent[data-tone=slate]{background:#94a3b8}
.analytics-chart{width:100%;min-width:0}
.analytics-line-chart{display:block;width:100%;height:218px;overflow:visible}
.analytics-grid-lines line{stroke:#e9eef3;stroke-width:1;stroke-dasharray:4 5}
.analytics-line-path{fill:none;stroke:#079b70;stroke-width:3;stroke-linecap:round;stroke-linejoin:round;vector-effect:non-scaling-stroke}
.analytics-line-point{fill:#fff;stroke:#079b70;stroke-width:2.5;vector-effect:non-scaling-stroke}
.analytics-insight-card{min-width:0;border:1px solid #e5eaf0;border-radius:14px;background:#fff;padding:17px;box-shadow:0 2px 10px rgba(16,32,64,.035)}
.analytics-mini-icon{width:33px;height:33px}
.reports-page :deep(table){min-width:560px;border-collapse:separate;border-spacing:0}
.reports-page :deep(table thead){background:#f5f7fa}
.reports-page :deep(table th){padding:11px 12px;color:#778397;font-size:10px;font-weight:800;letter-spacing:.055em;text-transform:uppercase}
.reports-page :deep(table td){padding:12px;border-top:1px solid #edf0f4;color:#172033;font-size:11px}
.reports-page :deep(table tbody tr:hover td){background:#f8fbfa}
.reports-page :deep(.overflow-x-auto){max-width:100%;border-radius:9px}
.reports-page :deep(footer){padding:12px 2px 0;border-top:1px solid #e5eaf0;color:#8a94a3;font-size:10px;line-height:1.6}
@media(max-width:1100px){.reports-page{padding:17px}.reports-header{align-items:flex-start;gap:18px}.reports-range-actions{width:min(100%,280px);flex-basis:280px}}
@media(max-width:700px){.reports-page{padding:13px 10px 22px}.reports-content{gap:12px}.reports-header{flex-direction:column;align-items:stretch;gap:14px}.reports-breadcrumb{margin-bottom:13px;font-size:11px}.reports-title-row{align-items:flex-start;gap:11px}.reports-title-icon{width:44px;height:44px;flex-basis:44px;border-radius:13px}.reports-title-eyebrow{font-size:9px;letter-spacing:.14em}.reports-title-copy h1{font-size:21px}.reports-title-description{margin-top:5px;font-size:11px}.reports-range-actions{grid-template-columns:repeat(2,minmax(0,1fr));width:100%;max-width:none;flex-basis:auto;gap:5px}.reports-page :deep(.reports-range-button){min-height:38px;padding:0 8px;font-size:11px;white-space:nowrap}.reports-page :deep(.reports-content>section.flex.flex-col){padding:12px}.reports-page :deep(nav.flex.gap-1.overflow-x-auto button){padding:0 12px}.reports-page :deep(article.rounded-2xl),.reports-page :deep(section.rounded-2xl){border-radius:13px}.analytics-kpi-card{min-height:115px;padding:13px}.analytics-line-chart{height:185px}.reports-page :deep(table){min-width:520px}.reports-page :deep(table th),.reports-page :deep(table td){padding:10px}}
@media(max-width:390px){.reports-title-row{gap:9px}.reports-title-icon{width:40px;height:40px;flex-basis:40px}.reports-title-copy h1{font-size:19px}.reports-title-description{font-size:10px}.reports-range-actions{grid-template-columns:repeat(2,minmax(0,1fr))}.reports-page :deep(.reports-range-button){font-size:10px}}
:global(html[data-theme=dark]) .reports-page{color:#e5edf7}
:global(html[data-theme=dark]) .reports-page :deep(.erp-page-title-line h1){color:#f1f5f9}
:global(html[data-theme=dark]) .reports-page .reports-breadcrumb strong,:global(html[data-theme=dark]) .reports-page .reports-title-copy h1{color:#f1f5f9}
:global(html[data-theme=dark]) .reports-page .reports-title-description{color:#9aa8b9}
:global(html[data-theme=dark]) .reports-page .reports-title-icon{border-color:#245744;background:linear-gradient(145deg,#16372f 0%,#123128 100%);color:#4adea8}
:global(html[data-theme=dark]) .reports-page :deep(article.rounded-2xl),:global(html[data-theme=dark]) .reports-page :deep(section.rounded-2xl),:global(html[data-theme=dark]) .reports-page :deep(nav.flex.gap-1.overflow-x-auto),:global(html[data-theme=dark]) .reports-page .reports-range-actions,:global(html[data-theme=dark]) .analytics-kpi-card,:global(html[data-theme=dark]) .analytics-insight-card{background:#111827;border-color:#303b4b}
:global(html[data-theme=dark]) .reports-page :deep(.reports-range-button){color:#cbd5e1}
:global(html[data-theme=dark]) .reports-page :deep(.reports-range-button.is-active){background:#079b70;border-color:#079b70;color:#fff}
:global(html[data-theme=dark]) .reports-page :deep(nav.flex.gap-1.overflow-x-auto button.bg-emerald-600){color:#fff}
:global(html[data-theme=dark]) .reports-page :deep(input[type=date]),:global(html[data-theme=dark]) .reports-page :deep(select){background:#111827;border-color:#303b4b;color:#f1f5f9}
:global(html[data-theme=dark]) .reports-page :deep(table thead){background:#182231}
:global(html[data-theme=dark]) .reports-page :deep(table td){border-color:#303b4b;color:#e5edf7}
:global(html[data-theme=dark]) .reports-page :deep(table tbody tr:hover td){background:#1b2a36}
:global(html[data-theme=dark]) .analytics-kpi-value{color:#f1f5f9}
:global(html[data-theme=dark]) .analytics-grid-lines line{stroke:#344154}
:global(html[data-theme=dark]) .analytics-line-point{fill:#111827}
:global(html[data-theme=dark]) .analytics-kpi-icon[data-tone=blue]{background:#172554}:global(html[data-theme=dark]) .analytics-kpi-icon[data-tone=violet]{background:#2e1065}:global(html[data-theme=dark]) .analytics-kpi-icon[data-tone=cyan]{background:#083344}:global(html[data-theme=dark]) .analytics-kpi-icon[data-tone=amber]{background:#451a03}:global(html[data-theme=dark]) .analytics-kpi-icon[data-tone=rose]{background:#4c0519}:global(html[data-theme=dark]) .analytics-kpi-icon[data-tone=slate]{background:#1e293b}
</style>

