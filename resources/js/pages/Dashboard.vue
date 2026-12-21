<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import KpiCard from '@/components/dashboard/KpiCard.vue';
import DonutChart from '@/components/dashboard/DonutChart.vue';
import type { Kpi } from '@/config/dashboard';

interface User {
    id: number;
    name: string;
    email: string;
}

interface Role {
    id: number;
    name: string;
    slug: string;
}

interface Capabilities {
    canManageUsers: boolean;
    canManageRoles: boolean;
    canViewReports: boolean;
}

interface Props {
    user: User;
    roles: Role[];
    capabilities: Capabilities;
    dashboard: any;
}

const props = defineProps<Props>();
const dashboardData = computed(() => props.dashboard);
const money = (value: number) => '৳ ' + Number(value || 0).toLocaleString('en-BD', { maximumFractionDigits: 2 });
const dashboardKpis = computed<Kpi[]>(() => { const m = dashboardData.value.summary; return [
 { label: 'Total Revenue', value: money(m.revenue), change: m.revenue_change === null ? 'New' : `${Math.abs(m.revenue_change)}%`, positive: m.revenue_change === null || m.revenue_change >= 0, icon: 'revenue', tone: 'green', spark: [] },
 { label: 'Total Orders', value: Number(m.orders).toLocaleString('en-BD'), change: m.orders_change === null ? 'New' : `${Math.abs(m.orders_change)}%`, positive: m.orders_change === null || m.orders_change >= 0, icon: 'orders', tone: 'blue', spark: [] },
 { label: 'Customers', value: Number(m.customers).toLocaleString('en-BD'), change: m.customers_change === null ? 'New' : `${Math.abs(m.customers_change)}%`, positive: m.customers_change === null || m.customers_change >= 0, icon: 'customers', tone: 'purple', spark: [] },
 { label: 'Average Order Value', value: money(m.average_order_value), change: m.aov_change === null ? 'New' : `${Math.abs(m.aov_change)}%`, positive: m.aov_change === null || m.aov_change >= 0, icon: 'conversion', tone: 'orange', spark: [] },
]; });
const orderStatus = computed(() => { const total = dashboardData.value.order_status.reduce((n: number, x: any) => n + x.value, 0); return dashboardData.value.order_status.map((x: any) => ({...x, percent: total ? `${(x.value / total * 100).toFixed(1)}%` : '0.0%'})); });
const orderStatusSegments = computed(() => orderStatus.value.map((item: { value: number; tone: string }) => ({ value: Number(item.value), tone: item.tone })));
const orderStatusTotal = computed(() => orderStatus.value.reduce((sum: number, item: any) => sum + Number(item.value || 0), 0));
const inventoryStatus = computed(() => { const i = dashboardData.value.inventory; const rows = [{label:'In Stock',value:Math.max(0,i.stock_records-i.low_stock-i.out_of_stock),tone:'success'},{label:'Low Stock',value:i.low_stock,tone:'warning'},{label:'Out of Stock',value:i.out_of_stock,tone:'danger'}]; const total=rows.reduce((n,x)=>n+x.value,0); return rows.map(x=>({...x,percent:total?`${(x.value/total*100).toFixed(1)}%`:'0.0%'})); });
const topProducts = computed(() => dashboardData.value.top_products.map((x: any) => [x.name, Number(x.sold).toLocaleString('en-BD'), money(x.revenue), '—']));
const recentOrders = computed(() => dashboardData.value.recent_orders.map((x: any) => [x.number, x.customer, money(x.amount), x.status.replaceAll('_',' '), new Date(x.created_at).toLocaleString()]));

const activeAnalyticsTab = ref('Revenue');
const selectedRange = ref((() => {
    const key = dashboardData.value.range.key;
    if (key === '7') return 'Last 7 Days';
    if (key === '30') return 'Last 30 Days';
    if (key === '90') return 'Last 90 Days';
    if (key === 'year') return 'This Year';
    return 'Custom Range';
})());
const rangeOpen = ref(false);
const completedTasks = ref<string[]>([]);

const analyticsTabs = [
    { label: 'Revenue', icon: 'revenue' },
    { label: 'Orders', icon: 'orders' },
    { label: 'Customers', icon: 'customers' },
    { label: 'Product Views', icon: 'products' },
    { label: 'Conversion', icon: 'conversion' },
];

const ranges = ['Last 7 Days', 'Last 30 Days', 'Last 90 Days', 'This Year'];

const quickActions = [
    { label: 'Add Product', icon: 'products', tone: 'green', href: '/backend/products/create' },
    { label: 'View Orders', icon: 'orders', tone: 'blue', href: '/backend/orders' },
    { label: 'Manage Customers', icon: 'customers', tone: 'purple', href: '/backend/customers' },
    { label: 'Manage Inventory', icon: 'inventory', tone: 'blue', href: '/backend/inventory' },
    { label: 'View Analytics', icon: 'analytics', tone: 'orange', href: '/backend/analytics' },
    { label: 'Open Calendar', icon: 'calendar', tone: 'green', action: 'calendar' },
];

const chartMetric = computed(() => {
    if (activeAnalyticsTab.value === 'Orders') return 'orders';
    if (activeAnalyticsTab.value === 'Customers') return 'customers';
    if (activeAnalyticsTab.value === 'Revenue') return 'revenue';
    return null;
});

const chartMetricLabel = computed(() => {
    if (activeAnalyticsTab.value === 'Orders') return 'Orders';
    if (activeAnalyticsTab.value === 'Customers') return 'Customers';
    if (activeAnalyticsTab.value === 'Revenue') return 'Revenue';
    return activeAnalyticsTab.value === 'Product Views' ? 'Product views' : 'Conversions';
});

const chartSeries = computed(() => {
    const metric = chartMetric.value;
    if (!metric) return [];
    const rows = dashboardData.value.daily || [];
    if (rows.length <= 30) return rows.map((row: any) => ({
        date: row.date,
        value: Number(row[metric] || 0),
        revenue: Number(row.revenue || 0),
        orders: Number(row.orders || 0),
        customers: Number(row.customers || 0),
    }));

    // Keep long-range charts readable while preserving totals.
    const bucketSize = Math.ceil(rows.length / 30);
    const buckets: any[] = [];
    for (let index = 0; index < rows.length; index += bucketSize) {
        const chunk = rows.slice(index, index + bucketSize);
        buckets.push({
            date: chunk[0].date,
            endDate: chunk[chunk.length - 1].date,
            value: chunk.reduce((sum: number, row: any) => sum + Number(row[metric] || 0), 0),
            revenue: chunk.reduce((sum: number, row: any) => sum + Number(row.revenue || 0), 0),
            orders: chunk.reduce((sum: number, row: any) => sum + Number(row.orders || 0), 0),
            customers: chunk.reduce((sum: number, row: any) => sum + Number(row.customers || 0), 0),
        });
    }
    return buckets;
});

const selectedChartIndex = ref<number | null>(null);
function selectChartIndex(index: string | number): void { selectedChartIndex.value = Number(index); }
const chartMax = computed(() => Math.max(1, ...chartSeries.value.map((point: any) => point.value)));
const chartBars = computed(() => chartSeries.value.map((point: any) => point.value === 0 ? 0 : Math.max(2, (point.value / chartMax.value) * 100)));
const chartLinePoints = computed(() => {
    const points = chartSeries.value;
    if (points.length < 2) return '';
    return points.map((point: any, index: number) => {
        const x = points.length === 1 ? 300 : (index / (points.length - 1)) * 600;
        const y = 160 - (point.value / chartMax.value) * 140;
        return `${x},${y}`;
    }).join(' ');
});
const selectedChartPoint = computed(() => {
    if (!chartSeries.value.length) return null;
    const index = selectedChartIndex.value === null ? chartSeries.value.length - 1 : Math.min(selectedChartIndex.value, chartSeries.value.length - 1);
    return chartSeries.value[index];
});
const activeMetricChange = computed(() => {
    const summary = dashboardData.value.summary;
    if (activeAnalyticsTab.value === 'Revenue') return summary.revenue_change;
    if (activeAnalyticsTab.value === 'Orders') return summary.orders_change;
    if (activeAnalyticsTab.value === 'Customers') return summary.customers_change;
    return null;
});
const comparisonPeriodLabel = computed(() => {
    const labels: Record<string, string> = {
        '7': 'vs previous 7 days',
        '30': 'vs previous 30 days',
        '90': 'vs previous 90 days',
        year: 'vs previous year-to-date period',
    };
    return labels[dashboardData.value.range.key] || 'vs previous period';
});
const selectedChartDateLabel = computed(() => {
    const point = selectedChartPoint.value;
    if (!point) return '';
    if (point.endDate && point.endDate !== point.date) return `${point.date} – ${point.endDate}`;
    return point.date;
});
const activeMetricPrevious = computed(() => {
    const summary = dashboardData.value.summary;
    if (activeAnalyticsTab.value === 'Revenue') return money(summary.previous_revenue);
    if (activeAnalyticsTab.value === 'Orders') return Number(summary.previous_orders || 0).toLocaleString('en-BD');
    if (activeAnalyticsTab.value === 'Customers') return Number(summary.previous_customers || 0).toLocaleString('en-BD');
    return '—';
});
const activeMetricComparison = computed(() => {
    if (activeMetricChange.value === null) return 'No previous-period baseline';
    if (activeMetricChange.value === 0) return 'No change vs previous period';
    return `${activeMetricChange.value > 0 ? '+' : ''}${activeMetricChange.value}% vs previous period`;
});
function selectAnalyticsTab(label: string): void {
    activeAnalyticsTab.value = label;
    selectedChartIndex.value = null;
}
const chartAxisLabels = computed(() => {
    const points = chartSeries.value;
    if (!points.length) return [];
    return [points[0], points[Math.floor((points.length - 1) / 2)], points[points.length - 1]]
        .filter((point: any, index: number, list: any[]) => list.findIndex((item: any) => item.date === point.date) === index)
        .map((point: any) => new Date(`${point.date}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }));
});
const activeMetricTotal = computed(() => {
    if (activeAnalyticsTab.value === 'Revenue') return money(dashboardData.value.summary.revenue);
    if (activeAnalyticsTab.value === 'Orders') return Number(dashboardData.value.summary.orders).toLocaleString('en-BD');
    if (activeAnalyticsTab.value === 'Customers') return Number(dashboardData.value.summary.customers).toLocaleString('en-BD');
    return '—';
});
const chartUnavailable = computed(() => !chartMetric.value || chartSeries.value.length === 0);
const chartValue = (value: number) => chartMetric.value === 'revenue' ? money(value) : Math.round(Number(value)).toLocaleString('en-BD');

const todayTasks = computed(() => dashboardData.value.today_tasks || []);
const completedTaskCount = computed(() => todayTasks.value.filter((task: any) => task.status === 'completed').length);
const heroTasks = computed(() => todayTasks.value.filter((task: any) => task.status !== 'completed' && task.status !== 'cancelled').slice(0, 2));
const customerGrowth = computed(() => dashboardData.value.customer_growth || { total: 0, change: null, daily: [] });
const customerGrowthMax = computed(() => Math.max(1, ...customerGrowth.value.daily.map((row: any) => Number(row.count || 0))));
const customerGrowthPoints = computed(() => {
    const rows = customerGrowth.value.daily;
    if (rows.length < 2) return '';
    return rows.map((row: any, index: number) => `${(index / (rows.length - 1)) * 400},${105 - (Number(row.count || 0) / customerGrowthMax.value) * 90}`).join(' ');
});
const customerGrowthArea = computed(() => customerGrowthPoints.value ? `0,120 ${customerGrowthPoints.value} 400,120` : '');
let dashboardRefreshTimer: ReturnType<typeof setInterval> | null = null;
async function csrfToken(): Promise<string> {
    const response = await fetch('/api/v1/storefront/csrf-token', { credentials: 'same-origin' });
    if (!response.ok) throw new Error('Session expired. Refresh and try again.');
    return (await response.json()).token as string;
}
async function toggleTask(task: any): Promise<void> {
    const nextStatus = task.status === 'completed' ? 'pending' : 'completed';
    try {
        const token = await csrfToken();
        const response = await fetch(`/api/v1/backend/workspace/calendar/${task.id}`, {
            method: 'PATCH', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, Accept: 'application/json' },
            body: JSON.stringify({ status: nextStatus }),
        });
        if (!response.ok) throw new Error('Task could not be updated.');
        router.reload({ only: ['dashboard'] });
    } catch (error) { console.error(error); }
}
function runQuickAction(action: any): void {
    if (action.action === 'calendar') { window.dispatchEvent(new Event('workspace:open-calendar')); return; }
    if (action.href) window.location.href = action.href;
}
function openCalendar(): void { window.dispatchEvent(new Event('workspace:open-calendar')); }
function openAnalytics(): void { window.location.href = '/backend/analytics'; }
function openSettings(): void { window.location.href = '/backend/settings/system'; }
function focusQuickActions(): void { document.querySelector('#dashboard-quick-actions')?.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
function refreshDashboard(): void { router.reload({ only: ['dashboard'] }); }
onMounted(() => { dashboardRefreshTimer = setInterval(refreshDashboard, 60000); });
onBeforeUnmount(() => { if (dashboardRefreshTimer) clearInterval(dashboardRefreshTimer); });

function selectRange(range: string): void {
    selectedRange.value = range; rangeOpen.value = false;
    const value = range === 'Last 7 Days' ? '7' : range === 'Last 90 Days' ? '90' : range === 'This Year' ? 'year' : '30';
    router.get('/backend/dashboard', { range: value }, { preserveState: false, preserveScroll: true, replace: true });
}

function logout(): void {
    router.post('/backend/logout');
}

function viewStore(): void {
    window.location.href = '/';
}
</script>

<template>
    <ErpLayout :user-name="user.name" :user-email="user.email">
        <div class="dashboard-page order-master-page">
            <!-- Focus-first welcome hero -->
            <section class="dashboard-hero dashboard-hero-focus">
                <div class="hero-copy">
                    <span class="hero-eyebrow">YOUR WORKSPACE</span>
                    <h1>{{ user.name }} <span aria-hidden="true">👋</span></h1>
                    <p>Your business overview and priorities for today.</p>
                    <div class="hero-actions">
                        <button type="button" class="hero-primary" @click="viewStore">
                            <Icon name="cart" :size="16" /><span>Storefront</span><Icon name="chevron-right" :size="14" />
                        </button>
                        <button type="button" class="hero-action" aria-label="Open settings" title="Settings" @click="openSettings"><Icon name="settings" :size="17" /></button>
                        <button type="button" class="hero-action" aria-label="Open analytics" title="Analytics" @click="openAnalytics"><Icon name="analytics" :size="17" /></button>
                        <button type="button" class="hero-action" aria-label="Focus quick actions" title="Quick actions" @click="focusQuickActions"><Icon name="zap" :size="17" /></button>
                    </div>
                </div>
                <div class="hero-focus">
                    <div class="hero-focus-head">
                        <div><span class="hero-focus-eyebrow">FOCUS FOR TODAY</span><h2>Top priorities</h2></div>
                        <button type="button" class="hero-focus-link" @click="openCalendar">Open calendar <Icon name="arrow-up-right" :size="13" /></button>
                    </div>
                    <div v-if="heroTasks.length" class="hero-focus-list">
                        <div v-for="task in heroTasks" :key="task.id" class="hero-focus-task">
                            <span class="hero-task-priority" :class="`priority-${task.priority}`"></span>
                            <div class="hero-task-copy"><strong>{{ task.title }}</strong><small>{{ task.time_label }}<template v-if="task.assignee_name"> · {{ task.assignee_name }}</template></small></div>
                            <button type="button" class="hero-task-done" :aria-label="`Complete ${task.title}`" @click="toggleTask(task)"><Icon name="check" :size="14" /></button>
                        </div>
                    </div>
                    <div v-else class="hero-focus-empty"><Icon name="check-circle" :size="21" /><div><strong>You're clear for now</strong><small>No pending priorities scheduled for today.</small></div></div>
                </div>
            </section>

            <!-- KPI overview -->
            <section class="kpi-grid" aria-label="Key performance indicators">
                <KpiCard
                    v-for="kpi in dashboardKpis"
                    :key="kpi.label"
                    :kpi="kpi"
                    :comparison-label="comparisonPeriodLabel"
                    @select="selectAnalyticsTab(kpi.label === 'Total Orders' ? 'Orders' : kpi.label === 'Customers' ? 'Customers' : 'Revenue')"
                />
            </section>

            <!-- Main analytics row -->
            <section class="dashboard-grid main-grid">
                <article class="panel analytics-panel">
                    <div class="panel-head analytics-head">
                        <div>
                            <div class="section-title-row">
                                <h2>Sales &amp; Order Analytics</h2>
                                <span class="live-dot">Database</span>
                            </div>

                            <div class="tabs" role="tablist">
                                <button
                                    v-for="tab in analyticsTabs"
                                    :key="tab.label"
                                    type="button"
                                    :class="{
                                        active:
                                            activeAnalyticsTab === tab.label,
                                    }"
                                    role="tab"
                                    :aria-selected="
                                        activeAnalyticsTab === tab.label
                                    "
                                    @click="selectAnalyticsTab(tab.label)"
                                >
                                    <Icon :name="tab.icon" :size="13" />
                                    <span>{{ tab.label }}</span>
                                </button>
                            </div>
                        </div>

                        <div class="range-wrap">
                            <button
                                type="button"
                                class="range"
                                @click="rangeOpen = !rangeOpen"
                            >
                                {{ selectedRange }}
                                <Icon name="chevron-down" :size="13" />
                            </button>

                            <div v-if="rangeOpen" class="range-menu">
                                <button
                                    v-for="range in ranges"
                                    :key="range"
                                    type="button"
                                    :class="{
                                        selected: selectedRange === range,
                                    }"
                                    @click="selectRange(range)"
                                >
                                    {{ range }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="analytics-stats">
                        <div class="analytics-stat-primary">
                            <strong>{{ activeMetricTotal }}</strong>
                            <span>{{ chartMetricLabel }} in selected period</span>
                        </div>
                        <div>
                            <strong>{{ money(dashboardData.summary.revenue) }}</strong>
                            <span>Sales revenue</span>
                        </div>
                        <div>
                            <strong>{{ dashboardData.summary.orders.toLocaleString('en-BD') }}</strong>
                            <span>Valid orders</span>
                        </div>
                        <div>
                            <strong>{{ dashboardData.summary.customers.toLocaleString('en-BD') }}</strong>
                            <span>Unique customers</span>
                        </div>
                    </div>
                    <div class="analytics-comparison" v-if="chartMetric">
                        <div>
                            <span class="comparison-label">Period comparison</span>
                            <strong :class="{ positive: activeMetricChange !== null && activeMetricChange > 0, negative: activeMetricChange !== null && activeMetricChange < 0 }">{{ activeMetricComparison }}</strong>
                        </div>
                        <div>
                            <span class="comparison-label">Previous period</span>
                            <strong>{{ activeMetricPrevious }}</strong>
                        </div>
                        <div v-if="selectedChartPoint">
                            <span class="comparison-label">Selected period · {{ selectedChartDateLabel }}</span>
                            <strong>{{ chartValue(selectedChartPoint.value) }} {{ chartMetricLabel.toLowerCase() }}</strong>
                        </div>
                    </div>

                    <div class="chart-area">
                        <template v-if="!chartUnavailable">
                            <div class="y-axis">
                                <span>{{ chartValue(chartMax) }}</span>
                                <span>{{ chartValue(chartMax * 0.75) }}</span>
                                <span>{{ chartValue(chartMax * 0.5) }}</span>
                                <span>{{ chartValue(chartMax * 0.25) }}</span>
                                <span>{{ chartValue(0) }}</span>
                            </div>
                            <div class="chart-canvas">
                                <div class="grid-lines"><i v-for="n in 5" :key="n"></i></div>
                                <div class="bars">
                                    <span
                                        v-for="(bar, index) in chartBars"
                                        :key="chartSeries[index].date"
                                        :style="{ height: `${bar}%` }"
                                        :title="`${chartSeries[index].date}: ${chartValue(chartSeries[index].value)}`"
                                        :class="{ 'is-selected': selectedChartIndex === index || (selectedChartIndex === null && index === chartSeries.length - 1) }"
                                        @mouseenter="selectChartIndex(index)"
                                        @focus="selectChartIndex(index)"
                                        @click="selectChartIndex(index)"
                                        tabindex="0"
                                        role="button"
                                        :aria-label="`${chartSeries[index].date}: ${chartValue(chartSeries[index].value)} ${chartMetricLabel}`"
                                    ></span>
                                </div>
                                <svg viewBox="0 0 600 180" preserveAspectRatio="none" class="line-chart" aria-hidden="true">
                                    <polyline :points="chartLinePoints" fill="none" stroke="currentColor" stroke-width="3" vector-effect="non-scaling-stroke" />
                                </svg>
                                <div class="x-axis">
                                    <span v-for="label in chartAxisLabels" :key="label">{{ label }}</span>
                                </div>
                            </div>
                        </template>
                        <div v-else class="analytics-empty-state">
                            <span class="analytics-empty-icon"><Icon name="chart-bar" :size="22" /></span>
                            <strong>{{ activeAnalyticsTab }} analytics unavailable</strong>
                            <p v-if="activeAnalyticsTab === 'Product Views'">Product-view event tracking has not been configured yet.</p>
                            <p v-else-if="activeAnalyticsTab === 'Conversion'">A reliable visitor/session conversion source is not configured yet.</p>
                            <p v-else>There is no recorded activity for this metric in the selected date range.</p>
                        </div>
                    </div>
                </article>

                <article class="panel">
                    <div class="panel-head">
                        <div>
                            <h2>Order Status</h2>
                            <small>Order distribution in selected period</small>
                        </div>
                        <a href="/backend/orders" class="panel-link">
                            View orders
                            <Icon name="chevron-right" :size="12" />
                        </a>
                    </div>

                    <div class="donut-row donut-stack order-status-stack">
                        <DonutChart
                            :total="orderStatusTotal.toLocaleString('en-BD')"
                            center-label="All Orders"
                            :segments="
                                orderStatusSegments
                            "
                        />

                        <div class="legend-list">
                            <div v-for="item in orderStatus" :key="item.label">
                                <i :class="`legend-${item.tone}`"></i>
                                <span>{{ item.label }}</span>
                                <strong>{{ item.value }}</strong>
                                <small>({{ item.percent }})</small>
                            </div>
                        </div>
                    </div>
                </article>
            </section>

            <!-- Operational tables -->
            <section class="dashboard-grid secondary-grid">
                <article class="panel table-panel">
                    <div class="panel-head">
                        <div>
                            <h2>Top Selling Products</h2>
                            <small>Best performing products</small>
                        </div>
                        <a href="/backend/products" class="panel-link">
                            View products
                            <Icon name="chevron-right" :size="12" />
                        </a>
                    </div>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Product</th>
                                    <th>Sold</th>
                                    <th>Revenue</th>
                                    <th>Growth</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(item, index) in topProducts"
                                    :key="item[0]"
                                >
                                    <td>
                                        <span class="rank">{{
                                            Number(index) + 1
                                        }}</span>
                                    </td>
                                    <td>
                                        <strong>{{ item[0] }}</strong>
                                    </td>
                                    <td>{{ item[1] }}</td>
                                    <td>{{ item[2] }}</td>
                                    <td class="positive">↗ {{ item[3] }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="panel table-panel">
                    <div class="panel-head">
                        <div>
                            <h2>Recent Orders</h2>
                            <small>Latest order activity</small>
                        </div>
                        <a href="/backend/orders" class="panel-link">
                            View orders
                            <Icon name="chevron-right" :size="12" />
                        </a>
                    </div>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Customer</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="item in recentOrders" :key="item[0]">
                                    <td>
                                        <button
                                            type="button"
                                            class="order-link"
                                        >
                                            {{ item[0] }}
                                        </button>
                                    </td>
                                    <td>{{ item[1] }}</td>
                                    <td>{{ item[2] }}</td>
                                    <td>
                                        <span
                                            class="status-pill"
                                            :class="
                                                item[3]
                                                    .toLowerCase()
                                                    .replace(/\s+/g, '-')
                                            "
                                        >
                                            {{ item[3] }}
                                        </span>
                                    </td>
                                    <td>{{ item[4] }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="panel">
                    <div class="panel-head">
                        <div>
                            <h2>Inventory Status</h2>
                            <small>Current stock health</small>
                        </div>
                        <a href="/backend/inventory" class="panel-link">
                            Manage stock
                            <Icon name="chevron-right" :size="12" />
                        </a>
                    </div>

                    <div class="donut-row donut-stack inventory">
                        <DonutChart
                            :total="dashboardData.inventory.stock_records.toLocaleString('en-BD')"
                            center-label="Stock Records"
                            :segments="
                                inventoryStatus.map((item) => ({
                                    value: item.value,
                                    tone: item.tone,
                                }))
                            "
                        />

                        <div class="legend-list">
                            <div
                                v-for="item in inventoryStatus"
                                :key="item.label"
                            >
                                <i :class="`legend-${item.tone}`"></i>
                                <span>{{ item.label }}</span>
                                <strong>{{ item.value }}</strong>
                                <small>({{ item.percent }})</small>
                            </div>
                        </div>
                    </div>
                </article>
            </section>

            <!-- Marketing / traffic / customer analytics -->
            <section class="dashboard-grid lower-grid">
                <article class="panel">
                    <div class="panel-head">
                        <div>
                            <h2>Traffic Sources</h2>
                            <small>Last 30 days</small>
                        </div>
                        <a href="/backend/analytics/website" class="panel-link">
                            Setup tracking
                            <Icon name="chevron-right" :size="12" />
                        </a>
                    </div>

                    <div class="tracking-state">
                        <span class="tracking-state-icon"><Icon name="analytics" :size="22" /></span>
                        <div>
                            <strong>Traffic tracking is not connected</strong>
                            <p>Connect storefront analytics to see real visits, source attribution and channel performance. No estimated or sample traffic is shown.</p>
                            <a href="/backend/analytics/website">Configure website analytics <Icon name="arrow-up-right" :size="12" /></a>
                        </div>
                    </div>
                </article>

                <article class="panel">
                    <div class="panel-head">
                        <div>
                            <h2>Marketing Performance</h2>
                            <small>Spend, revenue and ROAS</small>
                        </div>
                        <button type="button" class="panel-link">
                            Reports
                            <Icon name="chevron-right" :size="12" />
                        </button>
                    </div>

                    <div class="tracking-state marketing-state">
                        <span class="tracking-state-icon"><Icon name="megaphone" :size="22" /></span>
                        <div>
                            <strong>No marketing channels connected</strong>
                            <p>Connect campaign sources and spend data to monitor cost, attributed revenue and return on ad spend.</p>
                            <a href="/backend/marketing">Manage marketing channels <Icon name="arrow-up-right" :size="12" /></a>
                        </div>
                    </div>
                </article>

                <article class="panel">
                    <div class="panel-head">
                        <div>
                            <h2>Customer Growth</h2>
                            <small>New customers · Last 30 days</small>
                        </div>
                        <span v-if="customerGrowth.change !== null" class="growth-chip" :class="{ 'growth-down': customerGrowth.change < 0 }">{{ customerGrowth.change > 0 ? '↗ ' : customerGrowth.change < 0 ? '↘ ' : '' }}{{ Math.abs(customerGrowth.change) }}%</span>
                        <span v-else class="growth-chip">Live data</span>
                    </div>

                    <div class="customer-growth">
                        <strong>{{ Number(customerGrowth.total || 0).toLocaleString('en-BD') }} <span>New Customers</span></strong>
                        <span v-if="customerGrowth.change !== null" class="growth-period" :class="{ positive: customerGrowth.change >= 0, negative: customerGrowth.change < 0 }">{{ customerGrowth.change > 0 ? '+' : '' }}{{ customerGrowth.change }}% vs previous period</span>
                        <span v-else class="growth-period">No previous-period baseline</span>
                        <svg viewBox="0 0 400 120" preserveAspectRatio="none" aria-label="Daily new customer registrations">
                            <path v-if="customerGrowthArea" :d="`M${customerGrowthArea}Z`" fill="currentColor" opacity=".1" />
                            <polyline v-if="customerGrowthPoints" :points="customerGrowthPoints" fill="none" stroke="currentColor" stroke-width="3" vector-effect="non-scaling-stroke" />
                            <text v-if="!customerGrowthPoints" x="200" y="65" text-anchor="middle" fill="currentColor" opacity=".55" font-size="12">No registrations in this period</text>
                        </svg>
                        <div class="x-axis">
                            <span>{{ customerGrowth.daily?.[0]?.label || 'Start' }}</span>
                            <span>{{ customerGrowth.daily?.[Math.floor((customerGrowth.daily.length - 1) / 2)]?.label || '—' }}</span>
                            <span>{{ customerGrowth.daily?.[customerGrowth.daily.length - 1]?.label || 'Today' }}</span>
                        </div>
                    </div>
                </article>
            </section>

            <!-- Desktop right rail -->
            <aside class="dashboard-right-rail">
                <section id="dashboard-quick-actions" class="quick-card">
                    <div class="panel-head">
                        <div>
                            <h2>Quick Actions</h2>
                            <small>Common tasks</small>
                        </div>
                        <button type="button" class="panel-link" @click="refreshDashboard">
                            Refresh
                        </button>
                    </div>

                    <div class="quick-grid">
                        <button
                            v-for="action in quickActions"
                            :key="action.label"
                            type="button"
                            @click="runQuickAction(action)"
                        >
                            <span
                                class="quick-icon"
                                :class="`quick-${action.tone}`"
                            >
                                <Icon :name="action.icon" :size="16" />
                            </span>
                            <span>{{ action.label }}</span>
                        </button>
                    </div>
                </section>

                <section class="tasks-card">
                    <div class="panel-head">
                        <div>
                            <h2>Today's Tasks</h2>
                            <small>{{ completedTaskCount }} completed</small>
                        </div>
                        <button type="button" class="panel-link" @click="openCalendar">
                            View All
                        </button>
                    </div>

                    <div v-if="todayTasks.length" class="task-list">
                        <label v-for="task in todayTasks" :key="task.id" class="task-row" :class="{ completed: task.status === 'completed' }">
                            <input type="checkbox" :checked="task.status === 'completed'" @change="toggleTask(task)" />
                            <span>{{ task.title }}<small v-if="task.customer_name"> · {{ task.customer_name }}</small></span>
                            <small>{{ task.time_label }}</small>
                        </label>
                    </div>
                    <div v-else class="tasks-empty">
                        <Icon name="calendar-check" :size="22" />
                        <strong>No tasks scheduled for today</strong>
                        <span>Create a task or customer follow-up from Calendar.</span>
                    </div>
                </section>
            </aside>


            <footer class="dashboard-footer">
                <span>
                    {{ roles.length }} active
                    {{ roles.length === 1 ? 'role' : 'roles' }}
                </span>

                <div class="footer-meta">
                    <span>{{
                        capabilities.canViewReports
                            ? 'Reports enabled'
                            : 'Reports restricted'
                    }}</span>
                    <button type="button" @click="logout">Sign out</button>
                </div>
            </footer>
        </div>
    </ErpLayout>
</template>

<style scoped>
/* -------------------------------------------------------------------------- */
/* Dashboard-specific visual layer. It intentionally lives in this page so   */
/* this file can be replaced as a single unit without editing another file.   */
/* -------------------------------------------------------------------------- */

.dashboard-page {
    --dash-radius: 14px;
    --dash-shadow:
        0 10px 32px rgba(18, 40, 67, 0.055), 0 1px 2px rgba(18, 40, 67, 0.035);
    position: relative;
    min-width: 0;
    padding-bottom: 34px;
}

.dashboard-page button {
    -webkit-tap-highlight-color: transparent;
}

.dashboard-hero {
    position: relative;
    min-height: 192px;
    display: flex;
    align-items: stretch;
    justify-content: space-between;
    gap: 24px;
    overflow: hidden;
    margin-bottom: 12px;
    padding: 28px 30px;
    border: 1px solid color-mix(in srgb, var(--border) 86%, #8fb2d1);
    border-radius: var(--dash-radius);
    background:
        radial-gradient(
            circle at 64% 45%,
            rgba(255, 255, 255, 0.92),
            transparent 38%
        ),
        linear-gradient(110deg, #eef5fb 0%, #e9f1f8 46%, #dce8f2 100%);
    box-shadow: var(--dash-shadow);
}

.dashboard-hero::before {
    content: '';
    position: absolute;
    width: 420px;
    height: 420px;
    right: 20%;
    top: -250px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.35);
    filter: blur(2px);
}

.hero-copy {
    position: relative;
    z-index: 2;
    display: flex;
    flex-direction: column;
    justify-content: center;
    min-width: 330px;
}

.hero-eyebrow {
    color: #6e7f93;
    font-size: 15px;
    font-weight: 500;
}

.hero-copy h1 {
    margin: 2px 0 5px;
    color: #132033;
    font-size: clamp(28px, 3vw, 38px);
    line-height: 1;
    letter-spacing: -1.4px;
    font-weight: 700;
}

.hero-copy h1 span {
    display: inline-block;
    margin-left: 5px;
    font-size: 28px;
    transform: translateY(-2px);
}

.hero-copy p {
    margin: 0;
    color: #63748a;
    font-size: 13px;
}

.hero-actions {
    display: flex;
    gap: 8px;
    margin-top: 18px;
}

.hero-primary,
.hero-action {
    min-height: 38px;
    border: 1px solid transparent;
    border-radius: 9px;
    cursor: pointer;
    transition:
        transform 0.16s ease,
        box-shadow 0.16s ease,
        background 0.16s ease;
}

.hero-primary {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 0 14px;
    color: #fff;
    background: linear-gradient(135deg, #10bd78, #07875b);
    box-shadow: 0 8px 18px rgba(7, 145, 93, 0.18);
    font-size: 11px;
    font-weight: 700;
}

.hero-action {
    width: 38px;
    display: grid;
    place-items: center;
    color: #5f7187;
    border-color: rgba(133, 157, 181, 0.32);
    background: rgba(255, 255, 255, 0.62);
}

.hero-primary:hover,
.hero-action:hover {
    transform: translateY(-1px);
}

.hero-primary:hover {
    box-shadow: 0 11px 24px rgba(7, 145, 93, 0.23);
}

.hero-art {
    position: relative;
    z-index: 1;
    flex: 1;
    min-width: 500px;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 16px;
}

.hero-art-glow {
    position: absolute;
    width: 500px;
    height: 170px;
    right: 90px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.55);
    filter: blur(22px);
}

.hero-scale-image {
    position: relative;
    width: min(42%, 390px);
    min-width: 270px;
    height: auto;
    filter: drop-shadow(0 16px 18px rgba(46, 70, 93, 0.15));
}

.hero-store-copy {
    position: relative;
    display: flex;
    flex-direction: column;
    min-width: 125px;
}

.hero-store-copy strong {
    color: #1b2b3c;
    font-size: 14px;
    line-height: 1.25;
}

.hero-store-copy > span {
    margin-top: 3px;
    color: #708196;
    font-size: 10px;
}

.hero-store-copy button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    width: fit-content;
    margin-top: 12px;
    padding: 8px 11px;
    border: 0;
    border-radius: 7px;
    color: #fff;
    background: #465365;
    cursor: pointer;
    font-size: 10px;
    font-weight: 600;
}

.hero-weather {
    position: relative;
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 80px;
    padding-left: 10px;
}

.weather-icon {
    font-size: 31px;
}

.hero-weather strong {
    display: block;
    color: #27384b;
    font-size: 20px;
    line-height: 1;
}

.hero-weather small {
    display: block;
    margin-top: 5px;
    color: #75869a;
    font-size: 9px;
}

.kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 12px;
}

.dashboard-grid {
    display: grid;
    gap: 12px;
    margin-bottom: 12px;
}

.main-grid {
    grid-template-columns: minmax(0, 2.1fr) minmax(320px, 0.86fr);
}

.secondary-grid {
    grid-template-columns: 1.15fr 1.15fr 0.9fr;
}

.lower-grid {
    grid-template-columns: 1fr 1.1fr 1fr;
}

.panel,
.quick-card,
.tasks-card {
    min-width: 0;
    border: 1px solid var(--border);
    border-radius: var(--dash-radius);
    background: var(--surface);
    box-shadow: var(--dash-shadow);
}

.panel {
    overflow: hidden;
    padding: 16px;
}

.panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin-bottom: 12px;
}

.panel-head h2 {
    margin: 0;
    color: var(--text-primary);
    font-size: 14px;
    line-height: 1.25;
    letter-spacing: -0.2px;
}

.panel-head small {
    display: block;
    margin-top: 3px;
    color: var(--text-muted);
    font-size: 9px;
}

.section-title-row {
    display: flex;
    align-items: center;
    gap: 7px;
}

.live-dot {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 6px;
    border-radius: 999px;
    color: var(--success);
    background: color-mix(in srgb, var(--success) 10%, transparent);
    font-size: 8px;
    font-weight: 700;
}

.live-dot::before {
    content: '';
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: currentColor;
    box-shadow: 0 0 0 3px color-mix(in srgb, currentColor 12%, transparent);
}

.panel-link {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    border: 0;
    background: transparent;
    color: #1269ed;
    cursor: pointer;
    font-size: 9px;
    font-weight: 600;
}

.range-wrap {
    position: relative;
}

.range {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 10px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface);
    color: var(--text-secondary);
    cursor: pointer;
    font-size: 9px;
}

.range:hover {
    border-color: var(--border-strong);
}

.range-menu {
    position: absolute;
    top: calc(100% + 6px);
    right: 0;
    z-index: 15;
    min-width: 145px;
    padding: 5px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface);
    box-shadow: 0 12px 30px rgba(20, 43, 70, 0.13);
}

.range-menu button {
    width: 100%;
    padding: 8px 9px;
    border: 0;
    border-radius: 6px;
    color: var(--text-secondary);
    background: transparent;
    text-align: left;
    cursor: pointer;
    font-size: 10px;
}

.range-menu button:hover,
.range-menu button.selected {
    color: var(--text-primary);
    background: var(--surface-muted);
}

.tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin-top: 11px;
}

.tabs button {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 7px 9px;
    border: 0;
    border-radius: 7px;
    color: var(--text-secondary);
    background: transparent;
    cursor: pointer;
    font-size: 9px;
    transition:
        background 0.16s ease,
        color 0.16s ease;
}

.tabs button:hover {
    background: var(--surface-muted);
}

.tabs button.active {
    color: #fff;
    background: linear-gradient(135deg, #153d76, #1b4f95);
    box-shadow: 0 5px 12px rgba(24, 65, 125, 0.17);
}

.analytics-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    margin-top: 10px;
    padding: 11px 0;
    border-top: 1px solid var(--border);
    border-bottom: 1px solid var(--border);
}

.analytics-stats > div {
    min-width: 0;
    padding: 0 12px;
    border-right: 1px solid var(--border);
}

.analytics-stats > div:first-child {
    padding-left: 0;
}

.analytics-stats > div:last-child {
    border-right: 0;
}

.analytics-stats strong {
    display: block;
    color: var(--text-primary);
    font-size: 17px;
    line-height: 1.2;
    letter-spacing: -0.45px;
}

.analytics-stats span {
    display: block;
    margin-top: 4px;
    color: var(--text-muted);
    font-size: 8px;
}

.analytics-stats em {
    margin-left: 3px;
    color: var(--success);
    font-style: normal;
    font-weight: 700;
}

.chart-area {
    display: flex;
    height: 235px;
    margin-top: 10px;
}

.y-axis {
    width: 50px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    padding: 10px 7px 28px 0;
    color: var(--text-muted);
    font-size: 8px;
    text-align: right;
}

.chart-canvas {
    position: relative;
    flex: 1;
    min-width: 0;
    overflow: hidden;
}

.grid-lines {
    position: absolute;
    inset: 10px 0 30px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.grid-lines i {
    display: block;
    border-top: 1px dashed color-mix(in srgb, var(--border) 95%, transparent);
}

.bars {
    position: absolute;
    inset: 14px 0 33px;
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 3px;
    opacity: 0.72;
}

.bars span {
    width: 2.5%;
    min-width: 3px;
    border-radius: 4px 4px 0 0;
    background: linear-gradient(180deg, #4c83e8, #9db9ea);
}

.line-chart {
    position: absolute;
    inset: 10px 0 30px;
    width: 100%;
    height: calc(100% - 40px);
    color: #0cab70;
    overflow: visible;
}

.chart-tooltip {
    position: absolute;
    right: 16%;
    top: 18%;
    z-index: 3;
    display: grid;
    gap: 4px;
    min-width: 145px;
    padding: 9px 10px;
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 9px;
    color: #fff;
    background: #162233;
    box-shadow: 0 12px 24px rgba(10, 23, 38, 0.2);
    font-size: 8px;
}

.chart-tooltip small {
    color: #b8c5d4;
    font-size: 7px;
}

.chart-tooltip span {
    display: flex;
    align-items: center;
    gap: 5px;
}

.chart-tooltip i {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: #4d86ee;
}

.chart-tooltip i.tooltip-order {
    background: #15b678;
}

.chart-tooltip b {
    margin-left: auto;
    font-size: 8px;
}

.x-axis {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    display: flex;
    justify-content: space-between;
    color: var(--text-muted);
    font-size: 8px;
}

.donut-row {
    display: flex;
    align-items: center;
    gap: 16px;
    min-height: 190px;
}

.donut-row.inventory,
.donut-row.traffic {
    min-height: 174px;
}

.donut-row :deep(.donut-wrap) {
    width: 148px;
    height: 148px;
    flex: 0 0 148px;
}

.donut-row :deep(.donut-center strong) {
    font-size: 18px;
}

.donut-row :deep(.donut-center span) {
    font-size: 8px;
}

.legend-list {
    flex: 1;
    min-width: 0;
}

.legend-list > div {
    display: grid;
    grid-template-columns: 9px 1fr auto auto;
    gap: 6px;
    align-items: center;
    padding: 6px 0;
    color: var(--text-secondary);
    font-size: 9px;
}

.legend-list i {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: currentColor;
}

.legend-list strong {
    color: var(--text-primary);
    font-size: 10px;
}

.legend-list small {
    color: var(--text-muted);
    font-size: 8px;
}

/* Status cards: chart first, readable breakdown underneath. */
.donut-stack {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    justify-content: flex-start;
    gap: 16px;
    min-height: 0;
    padding: 12px 0 4px;
}

.donut-stack :deep(.donut-wrap) {
    width: 164px;
    height: 164px;
    flex: 0 0 164px;
    margin: 0 auto;
}

.donut-stack :deep(.donut-center strong) {
    font-size: 21px;
    font-weight: 750;
}

.donut-stack :deep(.donut-center span) {
    font-size: 9px;
}

.donut-stack .legend-list {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
    width: 100%;
}

.donut-stack .legend-list > div {
    grid-template-columns: 9px minmax(0, 1fr);
    grid-template-rows: auto auto;
    column-gap: 7px;
    row-gap: 5px;
    align-content: center;
    min-height: 58px;
    padding: 10px 11px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: var(--surface-subtle, var(--surface));
    font-size: 10px;
}

.donut-stack .legend-list i {
    grid-column: 1;
    grid-row: 1;
    width: 8px;
    height: 8px;
    margin-top: 2px;
}

.donut-stack .legend-list span {
    grid-column: 2;
    grid-row: 1;
    min-width: 0;
    line-height: 1.3;
}

.donut-stack .legend-list strong {
    grid-column: 2;
    grid-row: 2;
    font-size: 14px;
    font-weight: 750;
}

.donut-stack .legend-list small {
    display: none;
}

.table-panel {
    padding-bottom: 8px;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 440px;
    border-collapse: collapse;
}

th {
    padding: 7px 5px;
    border-bottom: 1px solid var(--border);
    color: var(--text-muted);
    font-size: 8px;
    font-weight: 600;
    text-align: left;
}

td {
    padding: 9px 5px;
    border-bottom: 1px solid var(--border);
    color: var(--text-secondary);
    font-size: 9px;
    white-space: nowrap;
}

tbody tr:last-child td {
    border-bottom: 0;
}

td strong {
    color: var(--text-primary);
    font-weight: 600;
}

.rank {
    width: 20px;
    height: 20px;
    display: inline-grid;
    place-items: center;
    border: 1px solid var(--border);
    border-radius: 50%;
    color: var(--text-secondary);
    background: var(--surface-muted);
    font-size: 8px;
    font-weight: 700;
}

.positive {
    color: var(--success);
    font-weight: 700;
}

.order-link {
    padding: 0;
    border: 0;
    color: #1468ff;
    background: transparent;
    cursor: pointer;
    font-size: 9px;
    font-weight: 600;
}

.status-pill {
    display: inline-flex;
    align-items: center;
    padding: 4px 7px;
    border-radius: 999px;
    font-size: 8px;
    font-weight: 700;
}

.status-pill.pending {
    color: #9b6a00;
    background: #fff2c8;
}

.status-pill.processing {
    color: #1762c0;
    background: #dcecff;
}

.status-pill.shipped {
    color: #1678b7;
    background: #dff5ff;
}

.status-pill.delivered {
    color: #12804f;
    background: #dff8ea;
}

.status-pill.cancelled {
    color: #c83b50;
    background: #ffe3e8;
}

.marketing-list {
    display: grid;
    gap: 1px;
}

.marketing-list > div {
    display: grid;
    grid-template-columns: 28px minmax(100px, 1.2fr) 75px 85px 32px;
    gap: 6px;
    align-items: center;
    min-height: 39px;
    border-bottom: 1px solid var(--border);
}

.marketing-list > div:last-child {
    border-bottom: 0;
}

.marketing-list strong,
.marketing-list > span {
    color: var(--text-secondary);
    font-size: 9px;
}

.marketing-list strong {
    overflow: hidden;
    color: var(--text-primary);
    text-overflow: ellipsis;
    white-space: nowrap;
}

.marketing-list b {
    color: var(--success);
    font-size: 9px;
    text-align: right;
}

.channel-icon {
    width: 26px;
    height: 26px;
    display: grid;
    place-items: center;
    border-radius: 7px;
    color: #1668e8;
    background: #e9f1ff;
}

.growth-chip {
    padding: 4px 7px;
    border-radius: 999px;
    color: var(--success);
    background: color-mix(in srgb, var(--success) 9%, transparent);
    font-size: 8px;
    font-weight: 700;
}

.customer-growth {
    position: relative;
    height: 168px;
    padding-top: 5px;
}

.customer-growth > strong {
    display: flex;
    align-items: baseline;
    gap: 7px;
    color: var(--text-primary);
    font-size: 23px;
    letter-spacing: -0.5px;
}

.customer-growth > strong span {
    color: var(--text-secondary);
    font-size: 9px;
    font-weight: 500;
    letter-spacing: 0;
}

.customer-growth > svg {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 23px;
    width: 100%;
    height: 105px;
    color: #2477f5;
}

.customer-growth .x-axis {
    bottom: 0;
}

/* Right rail: it occupies the reserved desktop dashboard area from app.css. */
.dashboard-right-rail {
    position: absolute;
    top: 0;
    right: 0;
    width: 258px;
    display: grid;
    gap: 12px;
}

.quick-card,
.tasks-card {
    padding: 14px;
}

.quick-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 7px;
}

.quick-grid button {
    min-height: 58px;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    justify-content: center;
    gap: 6px;
    padding: 8px;
    border: 1px solid var(--border);
    border-radius: 9px;
    color: var(--text-secondary);
    background: var(--surface-muted);
    cursor: pointer;
    text-align: left;
    transition:
        border-color 0.16s ease,
        transform 0.16s ease,
        background 0.16s ease;
}

.quick-grid button:hover {
    transform: translateY(-1px);
    border-color: var(--border-strong);
    background: var(--surface);
}

.quick-grid button > span:last-child {
    font-size: 8px;
    line-height: 1.2;
}

.quick-icon {
    width: 27px;
    height: 27px;
    display: grid;
    place-items: center;
    border-radius: 7px;
}

.quick-green {
    color: #0a9c67;
    background: #dff8ec;
}

.quick-blue {
    color: #246fe7;
    background: #e5efff;
}

.quick-purple {
    color: #8346dd;
    background: #eee5ff;
}

.quick-orange {
    color: #e08a00;
    background: #fff1d7;
}

.task-row {
    display: grid;
    grid-template-columns: 17px 1fr auto;
    gap: 7px;
    align-items: center;
    min-height: 39px;
    border-bottom: 1px solid var(--border);
    cursor: pointer;
}

.task-row:last-child {
    border-bottom: 0;
}

.task-row input {
    width: 16px;
    height: 16px;
    accent-color: var(--primary);
}

.task-row > span {
    min-width: 0;
    color: var(--text-secondary);
    font-size: 9px;
    line-height: 1.25;
}

.task-row small {
    color: var(--text-muted);
    font-size: 7px;
    white-space: nowrap;
}

.task-row.completed > span {
    color: var(--text-muted);
    text-decoration: line-through;
}

.dashboard-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 14px;
    padding: 8px 3px 0;
    color: var(--text-muted);
    font-size: 9px;
}

.footer-meta {
    display: flex;
    align-items: center;
    gap: 12px;
}

.dashboard-footer button {
    border: 0;
    color: var(--text-secondary);
    background: transparent;
    cursor: pointer;
    font-size: 9px;
}
/* -------------------------------------------------------------------------- */
/* Dark theme                                                                 */
/* -------------------------------------------------------------------------- */

:global(:root[data-theme='dark']) .dashboard-hero {
    border-color: #26384b;
    background:
        radial-gradient(
            circle at 64% 45%,
            rgba(49, 72, 96, 0.72),
            transparent 38%
        ),
        linear-gradient(110deg, #172332 0%, #172736 48%, #13202d 100%);
}

:global(:root[data-theme='dark']) .hero-copy h1,
:global(:root[data-theme='dark']) .hero-store-copy strong,
:global(:root[data-theme='dark']) .hero-weather strong {
    color: #f3f7fb;
}

:global(:root[data-theme='dark']) .hero-eyebrow,
:global(:root[data-theme='dark']) .hero-copy p,
:global(:root[data-theme='dark']) .hero-store-copy > span,
:global(:root[data-theme='dark']) .hero-weather small {
    color: #9aabbe;
}

:global(:root[data-theme='dark']) .hero-action {
    color: #b6c4d4;
    border-color: #304357;
    background: rgba(17, 28, 40, 0.72);
}

:global(:root[data-theme='dark']) .hero-art-glow {
    background: rgba(86, 116, 145, 0.18);
}

:global(:root[data-theme='dark']) .quick-green {
    color: #4edb9b;
    background: rgba(20, 178, 113, 0.12);
}

:global(:root[data-theme='dark']) .quick-blue {
    color: #72a8ff;
    background: rgba(53, 121, 245, 0.13);
}

:global(:root[data-theme='dark']) .quick-purple {
    color: #b28bff;
    background: rgba(132, 70, 225, 0.13);
}

:global(:root[data-theme='dark']) .quick-orange {
    color: #ffbd52;
    background: rgba(224, 138, 0, 0.13);
}

:global(:root[data-theme='dark']) .status-pill.pending {
    color: #ffd56a;
    background: rgba(247, 183, 49, 0.14);
}

:global(:root[data-theme='dark']) .status-pill.processing {
    color: #8dbaff;
    background: rgba(36, 119, 245, 0.14);
}

:global(:root[data-theme='dark']) .status-pill.shipped {
    color: #7dd7ff;
    background: rgba(75, 180, 247, 0.14);
}

:global(:root[data-theme='dark']) .status-pill.delivered {
    color: #6ee4a7;
    background: rgba(73, 203, 130, 0.14);
}

:global(:root[data-theme='dark']) .status-pill.cancelled {
    color: #ff8393;
    background: rgba(240, 76, 97, 0.14);
}

:global(:root[data-theme='dark']) .channel-icon {
    color: #78a8ff;
    background: rgba(36, 119, 245, 0.14);
}

/* -------------------------------------------------------------------------- */
/* Responsive                                                                 */
/* -------------------------------------------------------------------------- */

@media (min-width: 1450px) {
    .dashboard-page {
        padding-right: 270px;
    }
}

@media (max-width: 1449px) {
    .dashboard-right-rail {
        position: static;
        width: auto;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        margin-bottom: 12px;
    }

    .dashboard-page {
        padding-right: 0;
    }

    .quick-card,
    .tasks-card {
        min-height: 100%;
    }
}

@media (max-width: 1180px) {
    .hero-art {
        min-width: 390px;
    }

    .hero-scale-image {
        min-width: 220px;
    }

    .secondary-grid,
    .lower-grid {
        grid-template-columns: 1fr 1fr;
    }

    .secondary-grid > :last-child,
    .lower-grid > :last-child {
        grid-column: 1 / -1;
    }
}

@media (max-width: 900px) {
    .dashboard-hero {
        min-height: 180px;
        padding: 23px;
    }

    .hero-art {
        display: none;
    }

    .hero-copy {
        min-width: 0;
    }

    .kpi-grid {
        grid-template-columns: 1fr 1fr;
    }

    .main-grid,
    .secondary-grid,
    .lower-grid {
        grid-template-columns: 1fr;
    }

    .secondary-grid > :last-child,
    .lower-grid > :last-child {
        grid-column: auto;
    }

    .analytics-stats {
        grid-template-columns: 1fr 1fr;
        row-gap: 10px;
    }

    .analytics-stats > div:nth-child(2) {
        border-right: 0;
    }

    .dashboard-right-rail {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
    .dashboard-hero {
        min-height: 165px;
        padding: 20px;
        border-radius: 12px;
    }

    .hero-copy h1 {
        font-size: 28px;
    }

    .hero-copy p {
        max-width: 300px;
    }

    .kpi-grid {
        grid-template-columns: 1fr;
    }

    .panel {
        padding: 12px;
    }

    .tabs {
        flex-wrap: nowrap;
        overflow-x: auto;
        padding-bottom: 2px;
    }

    .tabs button {
        white-space: nowrap;
    }

    .analytics-head {
        align-items: flex-start;
    }

    .analytics-stats {
        grid-template-columns: 1fr 1fr;
    }

    .analytics-stats > div {
        padding: 0 8px;
        border-right: 0;
    }

    .analytics-stats > div:nth-child(odd) {
        border-right: 1px solid var(--border);
    }

    .chart-area {
        height: 190px;
    }

    .y-axis {
        width: 42px;
    }

    .donut-row {
        flex-direction: column;
        align-items: stretch;
        min-height: auto;
        padding: 8px 0 4px;
    }

    .donut-row :deep(.donut-wrap) {
        margin: 0 auto;
    }

    .legend-list {
        width: 100%;
    }

    .donut-stack .legend-list {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .marketing-list > div {
        grid-template-columns: 28px minmax(90px, 1fr) 65px 75px 30px;
    }

    .dashboard-footer {
        align-items: flex-start;
        flex-direction: column;
    }

    .footer-meta {
        width: 100%;
        justify-content: space-between;
    }
}

@media (max-width: 420px) {
    .hero-actions {
        gap: 6px;
    }

    .hero-primary {
        padding: 0 10px;
    }

    .hero-action {
        width: 34px;
    }

    .analytics-stats strong {
        font-size: 14px;
    }

    .analytics-stats span {
        line-height: 1.25;
    }

    .quick-grid {
        grid-template-columns: 1fr 1fr;
    }
}


.analytics-stat-primary {
    position: relative;
}
.analytics-stat-primary strong {
    color: #0f766e;
}
.analytics-empty-state {
    min-height: 250px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 9px;
    padding: 28px;
    text-align: center;
    color: #64748b;
}
.analytics-empty-state strong {
    color: #1e293b;
    font-size: 14px;
}
.analytics-empty-state p {
    max-width: 360px;
    font-size: 12px;
    line-height: 1.6;
}
.analytics-empty-icon {
    display: grid;
    width: 46px;
    height: 46px;
    place-items: center;
    border-radius: 14px;
    background: #eff6ff;
    color: #2563eb;
}
.chart-canvas .bars span {
    cursor: crosshair;
    transition: height .25s ease, opacity .2s ease;
}
.chart-canvas .bars span:hover {
    opacity: .72;
}



.analytics-comparison {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    padding: 12px 0 14px;
    border-bottom: 1px solid var(--border-color, #e2e8f0);
}
.analytics-comparison > div { display: flex; flex-direction: column; gap: 5px; min-width: 0; }
.comparison-label { color: #94a3b8; font-size: 10px; line-height: 1.4; }
.analytics-comparison strong { color: #334155; font-size: 12px; font-weight: 650; overflow-wrap: anywhere; }
.analytics-comparison strong.positive { color: #059669; }
.analytics-comparison strong.negative { color: #e11d48; }
.chart-canvas .bars span { cursor: crosshair; transition: height .2s ease, opacity .2s ease; }
.chart-canvas .bars span:hover, .chart-canvas .bars span.is-selected { opacity: .82; outline: 2px solid rgba(15, 118, 110, .22); outline-offset: 2px; }
.kpi-card { cursor: pointer; }
.kpi-card:focus-visible { outline: 2px solid #0d9488; outline-offset: 3px; }
@media (max-width: 640px) {
    .analytics-comparison { grid-template-columns: 1fr 1fr; }
    .analytics-comparison > div:last-child { grid-column: 1 / -1; }
}


/* Focus-first dashboard enhancements */
.dashboard-hero-focus { display:grid; grid-template-columns:minmax(280px, .95fr) minmax(360px, 1.05fr); align-items:center; gap:32px; padding:30px 36px; min-height:218px; }
.hero-focus { min-width:0; padding:18px 20px; border:1px solid rgba(148,163,184,.22); border-radius:18px; background:rgba(255,255,255,.62); box-shadow:0 8px 24px rgba(15,23,42,.045); }
.hero-focus-head { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:12px; }
.hero-focus-eyebrow { color:#07834b; font-size:10px; font-weight:800; letter-spacing:.12em; }
.hero-focus-head h2 { margin:3px 0 0; font-size:17px; font-weight:750; color:#142033; }
.hero-focus-link { display:inline-flex; align-items:center; gap:5px; color:#07834b; font-size:11px; font-weight:700; background:transparent; border:0; cursor:pointer; white-space:nowrap; }
.hero-focus-list { display:grid; gap:8px; }
.hero-focus-task { display:flex; align-items:center; gap:10px; min-width:0; padding:10px 11px; border-radius:12px; background:#fff; border:1px solid #e8eef4; }
.hero-task-priority { width:7px; height:30px; border-radius:8px; background:#94a3b8; flex:none; }
.hero-task-priority.priority-urgent { background:#ef4444; }
.hero-task-priority.priority-high { background:#f59e0b; }
.hero-task-priority.priority-normal { background:#0d9b61; }
.hero-task-priority.priority-low { background:#60a5fa; }
.hero-task-copy { display:grid; gap:3px; min-width:0; flex:1; }
.hero-task-copy strong { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:12px; color:#172337; }
.hero-task-copy small { color:#8290a3; font-size:10px; }
.hero-task-done { width:29px; height:29px; display:grid; place-items:center; border:1px solid #dce8e1; border-radius:9px; background:#f3fbf6; color:#07834b; cursor:pointer; }
.hero-focus-empty { display:flex; align-items:center; gap:12px; padding:14px 8px; color:#0a9660; }
.hero-focus-empty div { display:grid; gap:3px; }
.hero-focus-empty strong { color:#172337; font-size:13px; }
.hero-focus-empty small { color:#8491a3; font-size:11px; }
.tracking-state { display:flex; align-items:flex-start; gap:14px; min-height:210px; padding:32px 22px; }
.tracking-state-icon { width:42px; height:42px; display:grid; place-items:center; border-radius:13px; background:#eef5ff; color:#3978df; flex:none; }
.tracking-state strong { display:block; color:#172337; font-size:14px; margin:2px 0 7px; }
.tracking-state p { max-width:340px; margin:0 0 12px; color:#7e8da2; font-size:11px; line-height:1.65; }
.tracking-state a { display:inline-flex; align-items:center; gap:5px; color:#1768d3; font-size:11px; font-weight:700; text-decoration:none; }
.growth-period { display:block; margin-top:7px; color:#8794a7; font-size:10px; }
.growth-period.positive { color:#0b9b62; }
.growth-period.negative { color:#dc5151; }
.growth-chip.growth-down { background:#fff1f1; color:#dc5151; }
.tasks-empty { display:grid; justify-items:center; gap:7px; padding:25px 12px; color:#8a98aa; text-align:center; }
.tasks-empty strong { color:#334155; font-size:12px; }
.tasks-empty span { font-size:10px; }
.task-row.completed span { text-decoration:line-through; opacity:.55; }
@media (max-width: 900px) { .dashboard-hero-focus { grid-template-columns:1fr; gap:18px; } }
@media (max-width: 560px) { .dashboard-hero-focus { padding:22px 18px; } .hero-focus { padding:14px; } .hero-focus-head { align-items:flex-start; } }
</style>
