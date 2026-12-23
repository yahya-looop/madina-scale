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
    canViewOrders: boolean;
    canViewCustomers: boolean;
    canViewProducts: boolean;
    canViewInventory: boolean;
    canViewFinance: boolean;
    canViewProcurement: boolean;
    canViewMarketing: boolean;
    canViewAnalytics: boolean;
    canViewReturns: boolean;
    canViewShipping: boolean;
    canCreateProducts: boolean;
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
const dashboardKpis = computed<Kpi[]>(() => {
    const m = dashboardData.value.summary;
    const rows: Kpi[] = [];
    if (props.capabilities.canViewOrders) {
        rows.push(
            { label: 'Gross Sales', value: money(m.revenue), change: m.revenue_change === null ? 'New' : `${Math.abs(m.revenue_change)}%`, positive: m.revenue_change === null || m.revenue_change >= 0, icon: 'revenue', tone: 'green', spark: [] },
            { label: 'Valid Orders', value: Number(m.orders).toLocaleString('en-BD'), change: m.orders_change === null ? 'New' : `${Math.abs(m.orders_change)}%`, positive: m.orders_change === null || m.orders_change >= 0, icon: 'orders', tone: 'blue', spark: [] },
            { label: 'Customers', value: Number(m.customers).toLocaleString('en-BD'), change: m.customers_change === null ? 'New' : `${Math.abs(m.customers_change)}%`, positive: m.customers_change === null || m.customers_change >= 0, icon: 'customers', tone: 'purple', spark: [] },
            { label: 'Average Order Value', value: money(m.average_order_value), change: m.aov_change === null ? 'New' : `${Math.abs(m.aov_change)}%`, positive: m.aov_change === null || m.aov_change >= 0, icon: 'conversion', tone: 'orange', spark: [] },
            { label: 'Fulfillment Rate', value: `${Number(dashboardData.value.fulfillment?.rate || 0).toFixed(1)}%`, change: `${Number(dashboardData.value.fulfillment?.delivered || 0)} delivered`, comparisonLabel: 'selected period', positive: Number(dashboardData.value.fulfillment?.rate || 0) >= 90, icon: 'check-circle', tone: 'green', spark: [] },
            { label: 'Pending Order Value', value: money(dashboardData.value.fulfillment?.pending_value || 0), change: `${Number(dashboardData.value.fulfillment?.pending || 0)} pending orders`, comparisonLabel: 'current order pipeline', positive: Number(dashboardData.value.fulfillment?.pending_value || 0) === 0, icon: 'orders', tone: 'orange', spark: [] },
            { label: 'Returning Customers', value: Number(dashboardData.value.returning_customers || 0).toLocaleString('en-BD'), change: 'In selected period', comparisonLabel: 'repeat purchase history', positive: true, icon: 'customers', tone: 'purple', spark: [] },
        );
        const cost = dashboardData.value.cost_analytics || {};
        if (Number(cost.costed_lines || 0) > 0) {
            rows.push({ label: 'Gross Profit*', value: money(cost.gross_profit), change: cost.gross_margin === null ? 'Costed lines only' : `${cost.gross_margin}% margin`, comparisonLabel: 'costed fulfilled lines', positive: Number(cost.gross_profit) >= 0, icon: 'analytics', tone: 'blue', spark: [] });
        }
    }
    if (props.capabilities.canViewProducts) {
        rows.push({ label: 'Catalog Products', value: Number(dashboardData.value.inventory.products || 0).toLocaleString('en-BD'), change: 'Current catalogue', comparisonLabel: 'active records', positive: true, icon: 'products', tone: 'blue', spark: [] });
    }
    if (props.capabilities.canViewInventory) {
        rows.push({ label: 'Low Stock Alerts', value: Number(dashboardData.value.inventory.low_stock || 0).toLocaleString('en-BD'), change: `${Number(dashboardData.value.inventory.out_of_stock || 0)} out of stock`, comparisonLabel: 'current stock status', positive: Number(dashboardData.value.inventory.low_stock || 0) === 0 && Number(dashboardData.value.inventory.out_of_stock || 0) === 0, icon: 'inventory', tone: 'orange', spark: [] });
    }
    if (props.capabilities.canViewCustomers) {
        const growth = dashboardData.value.customer_growth || {};
        rows.push({ label: 'New Customers', value: Number(growth.total || 0).toLocaleString('en-BD'), change: growth.change === null ? 'No baseline' : `${Math.abs(Number(growth.change))}%`, comparisonLabel: 'vs previous 30 days', positive: growth.change === null || Number(growth.change) >= 0, icon: 'customers', tone: 'purple', spark: [] });
    }
    if (props.capabilities.canViewFinance && dashboardData.value.finance?.cash_balance !== null) {
        rows.push({ label: 'Cash & Bank Balance', value: money(dashboardData.value.finance.cash_balance), change: 'Posted ledger balance', comparisonLabel: 'current balance', positive: Number(dashboardData.value.finance.cash_balance) >= 0, icon: 'revenue', tone: 'green', spark: [] });
    }
    if (props.capabilities.canViewProcurement) {
        rows.push({ label: 'Open Purchase Orders', value: Number(dashboardData.value.procurement?.open_purchase_orders || 0).toLocaleString('en-BD'), change: money(dashboardData.value.procurement?.open_commitment || 0), comparisonLabel: 'open commitments', positive: true, icon: 'inventory', tone: 'orange', spark: [] });
    }
    if (props.capabilities.canViewShipping) {
        rows.push({ label: 'Active Shipments', value: Number(dashboardData.value.shipping?.active_shipments || 0).toLocaleString('en-BD'), change: `${Number(dashboardData.value.shipping?.failed_shipments || 0)} exceptions`, comparisonLabel: 'current delivery pipeline', positive: Number(dashboardData.value.shipping?.failed_shipments || 0) === 0, icon: 'orders', tone: 'blue', spark: [] });
    }
    if (props.capabilities.canViewReturns) {
        const returnCount = Number(dashboardData.value.returns?.count || 0);
        const refundValue = Number(dashboardData.value.returns?.refund_amount || 0);
        rows.push(
            { label: 'Return Requests', value: returnCount.toLocaleString('en-BD'), change: `${Number(dashboardData.value.returns?.open || 0)} open`, comparisonLabel: 'selected period', positive: Number(dashboardData.value.returns?.open || 0) === 0, icon: 'orders', tone: 'orange', spark: [] },
            { label: 'Refund Value', value: money(refundValue), change: 'Recorded refunds', comparisonLabel: 'selected period', positive: true, icon: 'revenue', tone: 'orange', spark: [] },
        );

        // Return rate is only meaningful when the current user can also see
        // the valid-order denominator. Do not expose a misleading zero rate.
        if (props.capabilities.canViewOrders) {
            const validOrders = Number(dashboardData.value.summary?.orders || 0);
            const returnRate = validOrders > 0 ? (returnCount / validOrders) * 100 : 0;
            rows.push({
                label: 'Return Rate',
                value: `${returnRate.toFixed(1)}%`,
                change: `${returnCount.toLocaleString('en-BD')} returns`,
                comparisonLabel: validOrders > 0 ? `of ${validOrders.toLocaleString('en-BD')} valid orders` : 'no valid orders in selected period',
                positive: true,
                icon: 'analytics',
                tone: 'purple',
                spark: [],
            });
        }
    }
    return rows;
});
const orderStatus = computed(() => { const total = dashboardData.value.order_status.reduce((n: number, x: any) => n + x.value, 0); return dashboardData.value.order_status.map((x: any) => ({...x, percent: total ? `${(x.value / total * 100).toFixed(1)}%` : '0.0%'})); });
const orderStatusSegments = computed(() => orderStatus.value.map((item: { value: number; tone: string }) => ({ value: Number(item.value), tone: item.tone })));
const orderStatusTotal = computed(() => orderStatus.value.reduce((sum: number, item: any) => sum + Number(item.value || 0), 0));
const inventoryStatus = computed(() => { const i = dashboardData.value.inventory; const rows = [{label:'In Stock',value:Math.max(0,i.stock_records-i.low_stock-i.out_of_stock),tone:'success'},{label:'Low Stock',value:i.low_stock,tone:'warning'},{label:'Out of Stock',value:i.out_of_stock,tone:'danger'}]; const total=rows.reduce((n,x)=>n+x.value,0); return rows.map(x=>({...x,percent:total?`${(x.value/total*100).toFixed(1)}%`:'0.0%'})); });
const topProducts = computed(() => dashboardData.value.top_products.map((x: any) => [x.name, Number(x.sold).toLocaleString('en-BD'), money(x.revenue), '—']));
const recentOrders = computed(() => dashboardData.value.recent_orders.map((x: any) => [x.number, x.customer, money(x.amount), x.status.replaceAll('_',' '), new Date(x.created_at).toLocaleString()]));

const activeAnalyticsTab = ref('Gross Sales');
const completedTasks = ref<string[]>([]);

const analyticsTabs = [
    { label: 'Gross Sales', icon: 'revenue' },
    { label: 'Orders', icon: 'orders' },
    { label: 'Customers', icon: 'customers' },
    { label: 'Product Views', icon: 'products' },
    { label: 'Conversion', icon: 'conversion' },
];


const quickActions = [
    { label: 'Add Product', icon: 'products', tone: 'green', href: '/backend/products/create', permission: 'products' },
    { label: 'View Orders', icon: 'orders', tone: 'blue', href: '/backend/orders', permission: 'orders' },
    { label: 'Manage Customers', icon: 'customers', tone: 'purple', href: '/backend/customers', permission: 'customers' },
    { label: 'Manage Inventory', icon: 'inventory', tone: 'blue', href: '/backend/inventory', permission: 'inventory' },
    { label: 'View Analytics', icon: 'analytics', tone: 'orange', href: '/backend/analytics', permission: 'analytics' },
    { label: 'View Reports', icon: 'analytics', tone: 'blue', href: '/backend/reports', permission: 'reports' },
    { label: 'Finance Overview', icon: 'revenue', tone: 'green', href: '/backend/finance', permission: 'finance' },
    { label: 'Procurement', icon: 'inventory', tone: 'orange', href: '/backend/procurement', permission: 'procurement' },
    { label: 'Shipping & Delivery', icon: 'orders', tone: 'blue', href: '/backend/shipping-delivery', permission: 'shipping' },
    { label: 'Sales Returns', icon: 'orders', tone: 'purple', href: '/backend/sales-returns', permission: 'returns' },
    { label: 'Open Calendar', icon: 'calendar', tone: 'green', action: 'calendar' },
];

const chartMetric = computed(() => {
    if (activeAnalyticsTab.value === 'Orders') return 'orders';
    if (activeAnalyticsTab.value === 'Customers') return 'customers';
    if (activeAnalyticsTab.value === 'Gross Sales') return 'revenue';
    return null;
});

const chartMetricLabel = computed(() => {
    if (activeAnalyticsTab.value === 'Orders') return 'Orders';
    if (activeAnalyticsTab.value === 'Customers') return 'Customers';
    if (activeAnalyticsTab.value === 'Gross Sales') return 'Gross Sales';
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
    if (activeAnalyticsTab.value === 'Gross Sales') return summary.revenue_change;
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
    if (activeAnalyticsTab.value === 'Gross Sales') return money(summary.previous_revenue);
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
    if (activeAnalyticsTab.value === 'Gross Sales') return money(dashboardData.value.summary.revenue);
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
const businessHistory = computed(() => dashboardData.value.business_history || {});
const fulfillmentMetrics = computed(() => dashboardData.value.fulfillment || {});
const costMetrics = computed(() => dashboardData.value.cost_analytics || {});
const financeMetrics = computed(() => dashboardData.value.finance || {});
const procurementMetrics = computed(() => dashboardData.value.procurement || {});
const shippingMetrics = computed(() => dashboardData.value.shipping || {});
const deliveryFilter = ref<'all' | 'attention' | 'moving' | 'delivered'>('all');
const deliveryRecentShipments = computed(() => {
    const rows = (shippingMetrics.value.recent_shipments || []) as any[];
    if (deliveryFilter.value === 'attention') return rows.filter((row) => ['failed', 'exception', 'delivery_failed'].includes(row.status) || Boolean(row.is_delayed));
    if (deliveryFilter.value === 'moving') return rows.filter((row) => ['in_transit', 'partially_delivered', 'out_for_delivery'].includes(row.status));
    if (deliveryFilter.value === 'delivered') return rows.filter((row) => row.status === 'delivered');
    return rows;
});
const deliveryStatusRows = computed(() => {
    const rows = (shippingMetrics.value.status_breakdown || []) as any[];
    const total = rows.reduce((sum, row) => sum + Number(row.total || 0), 0);
    return rows.map((row) => ({
        ...row,
        label: deliveryStatusLabel(row.status),
        percent: total > 0 ? (Number(row.total || 0) / total) * 100 : 0,
    }));
});
const deliveryCourierRows = computed(() => (shippingMetrics.value.courier_performance || []) as any[]);
const deliveryLocationRows = computed(() => (shippingMetrics.value.location_performance || []) as any[]);
function deliveryStatusLabel(status: string): string {
    const labels: Record<string, string> = {
        queued: 'Queued', booking: 'Booking', booked: 'Booked', in_transit: 'In transit',
        partially_delivered: 'Partially delivered', out_for_delivery: 'Out for delivery',
        delivered: 'Delivered', delivery_failed: 'Delivery failed', failed: 'Failed',
        exception: 'Exception', returned: 'Returned', cancelled: 'Cancelled',
    };
    return labels[status] || status.replaceAll('_', ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}
function deliveryDate(value: string | null): string {
    if (!value) return '—';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString('en-GB', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
}
function deliveryStatusTone(status: string): string {
    if (['delivered', 'completed'].includes(status)) return 'success';
    if (['failed', 'exception', 'delivery_failed'].includes(status)) return 'danger';
    if (['returned', 'cancelled'].includes(status)) return 'muted';
    if (['in_transit', 'partially_delivered', 'out_for_delivery'].includes(status)) return 'info';
    return 'warning';
}
const returnMetrics = computed(() => dashboardData.value.returns || {});
const salesChannels = computed(() => dashboardData.value.sales_channels || []);
const salesChannelMax = computed(() => Math.max(1, ...salesChannels.value.map((row: any) => Number(row.revenue || 0))));
const roleSummary = computed(() => props.roles.map((role) => role.name).join(' · '));
const hasDashboardModules = computed(() => Object.entries(props.capabilities).some(([key, value]) => key.startsWith('canView') && value));
const visibleQuickActions = computed(() => quickActions.filter((action: any) => {
    if (action.permission === 'products') return props.capabilities.canCreateProducts;
    if (action.permission === 'orders') return props.capabilities.canViewOrders;
    if (action.permission === 'customers') return props.capabilities.canViewCustomers;
    if (action.permission === 'inventory') return props.capabilities.canViewInventory;
    if (action.permission === 'analytics') return props.capabilities.canViewAnalytics;
    if (action.permission === 'reports') return props.capabilities.canViewReports;
    if (action.permission === 'finance') return props.capabilities.canViewFinance;
    if (action.permission === 'procurement') return props.capabilities.canViewProcurement;
    if (action.permission === 'shipping') return props.capabilities.canViewShipping;
    if (action.permission === 'returns') return props.capabilities.canViewReturns;
    return true;
}));
const rangeValue = computed(() => dashboardData.value.range.key);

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
function openSettings(): void { window.location.href = props.capabilities.canManageRoles ? '/backend/settings/roles-permissions' : '/backend/users'; }
function focusQuickActions(): void { document.querySelector('#dashboard-quick-actions')?.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
function refreshDashboard(): void { router.reload({ only: ['dashboard'] }); }
onMounted(() => { dashboardRefreshTimer = setInterval(refreshDashboard, 60000); });
onBeforeUnmount(() => { if (dashboardRefreshTimer) clearInterval(dashboardRefreshTimer); });

function selectRange(range: string): void {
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
            <header class="dashboard-heading">
                <div>
                    <span class="dashboard-heading-eyebrow">MADINA SCALE · BUSINESS INTELLIGENCE</span>
                    <h1>Business Overview</h1>
                    <p>Live operational performance, financial signals and business history.</p>
                </div>
                <div class="dashboard-heading-actions">
                    <label class="range-select-label" for="dashboard-period">Reporting period</label>
                    <select id="dashboard-period" :value="rangeValue" @change="selectRange(($event.target as HTMLSelectElement).value === '7' ? 'Last 7 Days' : ($event.target as HTMLSelectElement).value === '90' ? 'Last 90 Days' : ($event.target as HTMLSelectElement).value === 'year' ? 'This Year' : 'Last 30 Days')">
                        <option value="7">Last 7 days</option>
                        <option value="30">Last 30 days</option>
                        <option value="90">Last 90 days</option>
                        <option value="year">Year to date</option>
                    </select>
                    <button type="button" class="dashboard-refresh" @click="refreshDashboard"><Icon name="refresh" :size="15" /> Refresh</button>
                </div>
            </header>
            <!-- Focus-first welcome hero -->
            <section class="dashboard-hero dashboard-hero-focus">
                <div class="hero-copy">
                    <span class="hero-eyebrow">YOUR WORKSPACE</span>
                    <h1>{{ user.name }} <span aria-hidden="true">👋</span></h1>
                    <p>Your business overview and priorities for today.</p>
                    <div v-if="roleSummary" class="hero-role-line"><Icon name="shield-check" :size="13" /> {{ roleSummary }}</div>
                    <div class="hero-actions">
                        <button type="button" class="hero-primary" @click="viewStore">
                            <Icon name="cart" :size="16" /><span>Storefront</span><Icon name="chevron-right" :size="14" />
                        </button>
                        <button v-if="capabilities.canManageUsers || capabilities.canManageRoles" type="button" class="hero-action" aria-label="Open settings" title="Settings" @click="openSettings"><Icon name="settings" :size="17" /></button>
                        <button v-if="capabilities.canViewAnalytics" type="button" class="hero-action" aria-label="Open analytics" title="Analytics" @click="openAnalytics"><Icon name="analytics" :size="17" /></button>
                        <button type="button" class="hero-action" aria-label="Focus quick actions" title="Quick actions" @click="focusQuickActions"><Icon name="zap" :size="17" /></button>
                    </div>
                </div>
                <div class="hero-focus">
                    <div class="hero-focus-head">
                        <div><span class="hero-focus-eyebrow">FOCUS FOR TODAY</span><h2>Top priorities</h2></div>
                        <button type="button" class="hero-focus-link" @click="openCalendar">Open calendar <Icon name="external-link" :size="13" /></button>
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
            <section v-if="dashboardKpis.length" class="kpi-grid" aria-label="Key performance indicators">
                <KpiCard
                    v-for="kpi in dashboardKpis"
                    :key="kpi.label"
                    :kpi="kpi"
                    :comparison-label="comparisonPeriodLabel"
                    @select="selectAnalyticsTab(kpi.label === 'Total Orders' ? 'Orders' : kpi.label === 'Customers' ? 'Customers' : 'Gross Sales')"
                />
            </section>

            <div v-if="!hasDashboardModules" class="dashboard-access-empty">
                <Icon name="shield-check" :size="22" />
                <div><strong>Your dashboard is ready</strong><span>Ask an administrator to assign the ERP module permissions needed to display your business metrics.</span></div>
            </div>

            <!-- Main analytics row -->
            <section v-if="capabilities.canViewOrders" class="dashboard-grid main-grid">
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

                        <span class="analytics-period-label">{{ dashboardData.range.from }} – {{ dashboardData.range.to }}</span>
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
            <section v-if="capabilities.canViewOrders || capabilities.canViewInventory" class="dashboard-grid secondary-grid">
                <article v-if="capabilities.canViewOrders && capabilities.canViewProducts" class="panel table-panel">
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
                                    <th>Sales value</th>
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

                <article v-if="capabilities.canViewOrders" class="panel table-panel">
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

                <article v-if="capabilities.canViewInventory" class="panel">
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
            <section v-if="capabilities.canViewMarketing || capabilities.canViewCustomers" class="dashboard-grid lower-grid">
                <article v-if="capabilities.canViewMarketing" class="panel">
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
                            <a href="/backend/analytics/website">Configure website analytics <Icon name="external-link" :size="12" /></a>
                        </div>
                    </div>
                </article>

                <article v-if="capabilities.canViewMarketing" class="panel">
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
                            <a href="/backend/marketing">Manage marketing channels <Icon name="external-link" :size="12" /></a>
                        </div>
                    </div>
                </article>

                <article v-if="capabilities.canViewCustomers" class="panel">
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


            <!-- Business intelligence and operational health -->
            <section v-if="capabilities.canViewOrders || capabilities.canViewFinance || capabilities.canViewProcurement || capabilities.canViewShipping || capabilities.canViewReturns" class="dashboard-grid intelligence-grid">
                <article v-if="capabilities.canViewOrders" class="panel intelligence-panel history-panel">
                    <div class="panel-head">
                        <div><h2>Business at a glance</h2><small>Lifetime performance · all recorded history</small></div>
                        <span class="intelligence-badge"><Icon name="history" :size="13" /> Historical</span>
                    </div>
                    <div class="history-metrics">
                        <div><span>Lifetime gross sales</span><strong>{{ money(businessHistory.lifetime_revenue || 0) }}</strong></div>
                        <div><span>Valid orders</span><strong>{{ Number(businessHistory.lifetime_orders || 0).toLocaleString('en-BD') }}</strong></div>
                        <div><span>Unique customers</span><strong>{{ Number(businessHistory.lifetime_customers || 0).toLocaleString('en-BD') }}</strong></div>
                    </div>
                    <p class="history-footnote">First recorded order: {{ businessHistory.first_order_at ? new Date(businessHistory.first_order_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : 'No order history yet' }}</p>
                </article>

                <article v-if="capabilities.canViewOrders" class="panel intelligence-panel">
                    <div class="panel-head"><div><h2>Order fulfillment health</h2><small>Order lifecycle · selected period</small></div><a href="/backend/orders" class="panel-link">Open orders <Icon name="chevron-right" :size="12" /></a></div>
                    <div class="ops-metric-grid">
                        <div><strong>{{ Number(fulfillmentMetrics.delivered || 0).toLocaleString('en-BD') }}</strong><span>Delivered / completed</span></div>
                        <div><strong>{{ Number(fulfillmentMetrics.pending || 0).toLocaleString('en-BD') }}</strong><span>Pending pipeline</span></div>
                        <div><strong>{{ Number(fulfillmentMetrics.cancelled || 0).toLocaleString('en-BD') }}</strong><span>Cancelled / rejected</span></div>
                        <div><strong>{{ money(fulfillmentMetrics.pending_value || 0) }}</strong><span>Pending order value</span></div>
                    </div>
                </article>

                <article v-if="capabilities.canViewOrders && salesChannels.length" class="panel intelligence-panel">
                    <div class="panel-head"><div><h2>Sales channel performance</h2><small>Sales contribution · selected period</small></div></div>
                    <div class="channel-list">
                        <div v-for="channel in salesChannels" :key="channel.channel" class="channel-row">
                            <div class="channel-row-head"><strong>{{ channel.channel.replaceAll('_', ' ') }}</strong><span>{{ money(channel.revenue) }}</span></div>
                            <div class="channel-track"><i :style="{ width: `${Math.max(0, Math.min(100, Number(channel.revenue) / salesChannelMax * 100))}%` }"></i></div>
                            <small>{{ Number(channel.orders).toLocaleString('en-BD') }} orders</small>
                        </div>
                    </div>
                </article>

                <article v-if="capabilities.canViewOrders && Number(costMetrics.costed_lines || 0) > 0" class="panel intelligence-panel">
                    <div class="panel-head"><div><h2>Fulfilled product economics</h2><small>Only lines with recorded fulfillment cost</small></div><span class="intelligence-badge">Verified cost</span></div>
                    <div class="economics-grid">
                        <div><span>Costed sales value</span><strong>{{ money(costMetrics.costed_revenue) }}</strong></div>
                        <div><span>Fulfilled COGS</span><strong>{{ money(costMetrics.fulfilled_cogs) }}</strong></div>
                        <div><span>Gross profit*</span><strong :class="{ 'text-negative': Number(costMetrics.gross_profit) < 0 }">{{ money(costMetrics.gross_profit) }}</strong></div>
                        <div><span>Gross margin*</span><strong>{{ costMetrics.gross_margin === null ? '—' : `${costMetrics.gross_margin}%` }}</strong></div>
                    </div>
                    <p class="history-footnote">*Calculated from costed fulfilled order lines, not a full-period accounting profit statement.</p>
                </article>

                <article v-if="capabilities.canViewFinance" class="panel intelligence-panel">
                    <div class="panel-head"><div><h2>Finance snapshot</h2><small>Posted general-ledger balances</small></div><a href="/backend/finance" class="panel-link">Open finance <Icon name="chevron-right" :size="12" /></a></div>
                    <div class="finance-list">
                        <div><span><i class="finance-dot cash"></i> Cash &amp; bank</span><strong>{{ financeMetrics.cash_balance === null ? 'Not available' : money(financeMetrics.cash_balance) }}</strong></div>
                        <div><span><i class="finance-dot receivable"></i> Accounts receivable</span><strong>{{ financeMetrics.receivables === null ? 'Not available' : money(financeMetrics.receivables) }}</strong></div>
                        <div><span><i class="finance-dot payable"></i> Accounts payable</span><strong>{{ financeMetrics.payables === null ? 'Not available' : money(financeMetrics.payables) }}</strong></div>
                    </div>
                </article>

                <article v-if="capabilities.canViewProcurement" class="panel intelligence-panel">
                    <div class="panel-head"><div><h2>Procurement &amp; supplier health</h2><small>Open commitments and supplier invoices</small></div><a href="/backend/procurement" class="panel-link">Manage <Icon name="chevron-right" :size="12" /></a></div>
                    <div class="ops-metric-grid">
                        <div><strong>{{ Number(procurementMetrics.open_purchase_orders || 0).toLocaleString('en-BD') }}</strong><span>Open purchase orders</span></div>
                        <div><strong>{{ money(procurementMetrics.open_commitment || 0) }}</strong><span>Open commitments</span></div>
                        <div><strong>{{ Number(procurementMetrics.overdue_invoices || 0).toLocaleString('en-BD') }}</strong><span>Overdue invoices</span></div>
                        <div><strong>{{ money(procurementMetrics.payables_outstanding || 0) }}</strong><span>Supplier outstanding</span></div>
                    </div>
                </article>

                <article v-if="capabilities.canViewReturns" class="panel intelligence-panel">
                    <div class="panel-head"><div><h2>Sales returns &amp; refunds</h2><small>Return activity · selected period</small></div><a href="/backend/sales-returns" class="panel-link">Review returns <Icon name="chevron-right" :size="12" /></a></div>
                    <div class="ops-metric-grid three">
                        <div><strong>{{ Number(returnMetrics.count || 0).toLocaleString('en-BD') }}</strong><span>Return requests</span></div>
                        <div><strong>{{ money(returnMetrics.refund_amount || 0) }}</strong><span>Refund value</span></div>
                        <div><strong :class="{ 'text-negative': Number(returnMetrics.open || 0) > 0 }">{{ Number(returnMetrics.open || 0).toLocaleString('en-BD') }}</strong><span>Open returns</span></div>
                    </div>
                </article>

            </section>

            <!-- Full-width delivery operations command center -->
            <section v-if="capabilities.canViewShipping" class="delivery-operations-panel" aria-label="Delivery operations">
                <div class="delivery-heading">
                    <div class="delivery-title">
                        <span class="delivery-heading-icon"><Icon name="truck" :size="19" /></span>
                        <div>
                            <h2>Delivery operations</h2>
                            <p>Live shipment health, courier performance and location-level delivery activity.</p>
                        </div>
                    </div>
                    <div class="delivery-heading-actions">
                        <span class="delivery-live"><i></i> Auto-refresh · 60 sec</span>
                        <a href="/backend/shipping-delivery" class="delivery-open-link">Open delivery workspace <Icon name="external-link" :size="13" /></a>
                    </div>
                </div>

                <div class="delivery-kpi-grid">
                    <article class="delivery-kpi delivery-kpi-primary"><span class="delivery-kpi-icon"><Icon name="package" :size="16" /></span><small>Active shipments</small><strong>{{ Number(shippingMetrics.active_shipments || 0).toLocaleString('en-BD') }}</strong><em>Current pipeline</em></article>
                    <article class="delivery-kpi"><span class="delivery-kpi-icon tone-amber"><Icon name="clipboard-list" :size="16" /></span><small>Pending dispatch</small><strong>{{ Number(shippingMetrics.pending_dispatch || 0).toLocaleString('en-BD') }}</strong><em>Queued · booking · booked</em></article>
                    <article class="delivery-kpi"><span class="delivery-kpi-icon tone-blue"><Icon name="truck" :size="16" /></span><small>In transit</small><strong>{{ Number(shippingMetrics.in_transit || 0).toLocaleString('en-BD') }}</strong><em>Moving through courier</em></article>
                    <article class="delivery-kpi"><span class="delivery-kpi-icon tone-violet"><Icon name="map-pin" :size="16" /></span><small>Out for delivery</small><strong>{{ Number(shippingMetrics.out_for_delivery || 0).toLocaleString('en-BD') }}</strong><em>Last-mile delivery</em></article>
                    <article class="delivery-kpi"><span class="delivery-kpi-icon tone-green"><Icon name="check-circle" :size="16" /></span><small>Delivered in period</small><strong>{{ Number(shippingMetrics.delivered_in_period || 0).toLocaleString('en-BD') }}</strong><em>{{ Number(shippingMetrics.delivered_today || 0).toLocaleString('en-BD') }} delivered today</em></article>
                    <article class="delivery-kpi"><span class="delivery-kpi-icon tone-red"><Icon name="alert-triangle" :size="16" /></span><small>Failed / exception</small><strong :class="{ 'delivery-negative': Number(shippingMetrics.failed_shipments || 0) > 0 }">{{ Number(shippingMetrics.failed_shipments || 0).toLocaleString('en-BD') }}</strong><em>Needs operational review</em></article>
                    <article class="delivery-kpi"><span class="delivery-kpi-icon tone-teal"><Icon name="gauge" :size="16" /></span><small>Delivery success rate</small><strong>{{ shippingMetrics.delivery_success_rate === null || shippingMetrics.delivery_success_rate === undefined ? '—' : `${Number(shippingMetrics.delivery_success_rate).toFixed(1)}%` }}</strong><em>Delivered ÷ completed outcomes</em></article>
                    <article class="delivery-kpi"><span class="delivery-kpi-icon tone-slate"><Icon name="clock" :size="16" /></span><small>Average delivery time</small><strong>{{ shippingMetrics.average_delivery_hours === null || shippingMetrics.average_delivery_hours === undefined ? '—' : `${Number(shippingMetrics.average_delivery_hours).toFixed(1)}h` }}</strong><em>Booked to delivered</em></article>
                </div>

                <div class="delivery-alert-strip" :class="{ 'has-alerts': Number(shippingMetrics.delayed_shipments || 0) > 0 || Number(shippingMetrics.failed_shipments || 0) > 0 }">
                    <div class="delivery-alert-icon"><Icon :name="Number(shippingMetrics.delayed_shipments || 0) > 0 || Number(shippingMetrics.failed_shipments || 0) > 0 ? 'alert-circle' : 'shield-check'" :size="17" /></div>
                    <div><strong>{{ Number(shippingMetrics.delayed_shipments || 0) > 0 || Number(shippingMetrics.failed_shipments || 0) > 0 ? 'Operational attention required' : 'Delivery pipeline looks healthy' }}</strong><span>{{ Number(shippingMetrics.delayed_shipments || 0).toLocaleString('en-BD') }} shipments have been open for more than 48 hours · {{ Number(shippingMetrics.failed_shipments || 0).toLocaleString('en-BD') }} failed or exception records in the selected period.</span></div>
                    <a href="/backend/shipping-delivery" class="delivery-alert-action">Review shipments <Icon name="chevron-right" :size="12" /></a>
                </div>

                <div class="delivery-detail-grid">
                    <article class="delivery-detail-card">
                        <div class="delivery-card-heading"><div><h3>Shipment status mix</h3><p>Current status of shipments created in the selected period</p></div><span>{{ Number(shippingMetrics.total_in_period || 0).toLocaleString('en-BD') }} total</span></div>
                        <div v-if="deliveryStatusRows.length" class="delivery-status-list">
                            <div v-for="row in deliveryStatusRows" :key="row.status" class="delivery-status-row">
                                <div class="delivery-status-label"><span class="delivery-status-dot" :class="`tone-${deliveryStatusTone(row.status)}`"></span><strong>{{ row.label }}</strong><b>{{ Number(row.total).toLocaleString('en-BD') }}</b></div>
                                <div class="delivery-progress"><i :class="`tone-${deliveryStatusTone(row.status)}`" :style="{ width: `${row.percent}%` }"></i></div>
                            </div>
                        </div>
                        <div v-else class="delivery-empty"><Icon name="package" :size="22" /><strong>No shipment activity in this period</strong><span>Shipment status distribution will appear when delivery records are created.</span></div>
                    </article>

                    <article class="delivery-detail-card">
                        <div class="delivery-card-heading"><div><h3>Courier performance</h3><p>Volume and successful delivery by provider</p></div><Icon name="route" :size="17" /></div>
                        <div v-if="deliveryCourierRows.length" class="delivery-performance-list">
                            <div v-for="row in deliveryCourierRows" :key="row.provider" class="delivery-performance-row">
                                <div class="delivery-performance-head"><strong>{{ row.provider.replaceAll('_', ' ') }}</strong><span>{{ Number(row.delivered).toLocaleString('en-BD') }}/{{ Number(row.total).toLocaleString('en-BD') }} delivered</span></div>
                                <div class="delivery-progress"><i class="tone-green" :style="{ width: `${Number(row.success_rate || 0)}%` }"></i></div>
                                <small>{{ Number(row.success_rate || 0).toFixed(1) }}% delivered · {{ Number(row.exceptions || 0) }} exceptions</small>
                            </div>
                        </div>
                        <div v-else class="delivery-empty"><Icon name="truck" :size="22" /><strong>No courier activity yet</strong><span>Provider performance will be calculated from shipment records.</span></div>
                    </article>

                    <article class="delivery-detail-card">
                        <div class="delivery-card-heading"><div><h3>Location performance</h3><p>Shipment volume across accessible locations</p></div><Icon name="map-pin" :size="17" /></div>
                        <div v-if="deliveryLocationRows.length" class="delivery-location-list">
                            <div v-for="row in deliveryLocationRows" :key="row.location_id" class="delivery-location-row">
                                <div><strong>{{ row.location }}</strong><span>{{ Number(row.total).toLocaleString('en-BD') }} shipments</span></div>
                                <div class="delivery-location-stats"><b>{{ Number(row.delivered).toLocaleString('en-BD') }} delivered</b><em v-if="Number(row.exceptions) > 0">{{ Number(row.exceptions) }} exceptions</em></div>
                            </div>
                        </div>
                        <div v-else class="delivery-empty"><Icon name="map-pin" :size="22" /><strong>No location data available</strong><span>Location comparison appears when shipments exist in your accessible branches.</span></div>
                    </article>
                </div>

                <article class="delivery-recent-card">
                    <div class="delivery-card-heading delivery-recent-heading">
                        <div><h3>Recent shipments</h3><p>Latest shipment records within the selected reporting period</p></div>
                        <div class="delivery-filter-tabs" role="group" aria-label="Filter recent shipments">
                            <button type="button" :class="{ active: deliveryFilter === 'all' }" @click="deliveryFilter = 'all'">All</button>
                            <button type="button" :class="{ active: deliveryFilter === 'attention' }" @click="deliveryFilter = 'attention'">Needs attention</button>
                            <button type="button" :class="{ active: deliveryFilter === 'moving' }" @click="deliveryFilter = 'moving'">In progress</button>
                            <button type="button" :class="{ active: deliveryFilter === 'delivered' }" @click="deliveryFilter = 'delivered'">Delivered</button>
                        </div>
                    </div>
                    <div v-if="deliveryRecentShipments.length" class="delivery-table-wrap">
                        <table class="delivery-table">
                            <thead><tr><th>Order / tracking</th><th>Customer</th><th>Courier</th><th>Location</th><th>Status</th><th>Created</th></tr></thead>
                            <tbody>
                                <tr v-for="shipment in deliveryRecentShipments" :key="shipment.id">
                                    <td><strong>{{ shipment.order_number }}</strong><small>{{ shipment.tracking_code || `Shipment #${shipment.id}` }}</small></td>
                                    <td>{{ shipment.customer_name || shipment.recipient_name }}</td>
                                    <td class="delivery-capitalize">{{ shipment.provider.replaceAll('_', ' ') }}</td>
                                    <td>{{ shipment.location }}</td>
                                    <td><span class="delivery-status-pill" :class="`pill-${deliveryStatusTone(shipment.status)}`">{{ deliveryStatusLabel(shipment.status) }}</span></td>
                                    <td>{{ deliveryDate(shipment.created_at) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-else class="delivery-empty delivery-table-empty"><Icon name="message-circle" :size="22" /><strong>{{ deliveryRecentShipments.length === 0 && (shippingMetrics.recent_shipments || []).length ? 'No shipments match this filter' : 'No recent shipments' }}</strong><span>Try another filter or change the reporting period above.</span></div>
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
                            v-for="action in visibleQuickActions"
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

/* Executive dashboard refinement */

.dashboard-access-empty { display:flex; align-items:center; gap:13px; margin:0 0 16px; padding:17px 19px; border:1px solid #e4ece9; border-radius:14px; background:#f8fcfa; color:#0b9671; }
.dashboard-access-empty div { display:grid; gap:4px; }
.dashboard-access-empty strong { color:#253448; font-size:12px; }
.dashboard-access-empty span { color:#8290a0; font-size:11px; line-height:1.5; }

.dashboard-heading { display:flex; justify-content:space-between; align-items:flex-end; gap:20px; margin:0 0 18px; }
.dashboard-heading-eyebrow { display:block; color:#0a9871; font-size:10px; font-weight:800; letter-spacing:.14em; margin-bottom:7px; }
.dashboard-heading h1 { margin:0; color:#182437; font-size:26px; line-height:1.15; letter-spacing:-.04em; font-weight:800; }
.dashboard-heading p { margin:7px 0 0; color:#7b8798; font-size:12px; }
.dashboard-heading-actions { display:flex; align-items:center; gap:9px; flex-wrap:wrap; }
.range-select-label { color:#8792a2; font-size:10px; font-weight:700; }
.dashboard-heading-actions select { min-width:138px; height:38px; padding:0 30px 0 12px; border:1px solid #e2e8ef; border-radius:11px; background:#fff; color:#344256; font-size:11px; font-weight:700; }
.dashboard-refresh { height:38px; display:inline-flex; align-items:center; gap:7px; padding:0 13px; border:1px solid #dce8e4; border-radius:11px; background:#f3fbf8; color:#078b68; font-size:11px; font-weight:800; transition:all .2s ease; }
.dashboard-refresh:hover { background:#078b68; border-color:#078b68; color:#fff; transform:translateY(-1px); box-shadow:0 7px 18px #078b6825; }
.hero-role-line { display:flex; align-items:center; gap:6px; margin-top:9px; color:#668276; font-size:10px; font-weight:700; }
.intelligence-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:16px; margin-top:16px; }
.intelligence-panel { min-width:0; padding:19px 20px; border:1px solid #e8edf2; border-radius:17px; background:linear-gradient(145deg,#fff 0%,#fbfdfd 100%); box-shadow:0 7px 24px rgba(24,39,58,.035); }\n.delivery-operations-panel { grid-column:1 / -1; }
.intelligence-panel .panel-head { margin-bottom:17px; }
.intelligence-panel .panel-head h2 { color:#1d293b; font-size:14px; font-weight:800; letter-spacing:-.02em; }
.intelligence-panel .panel-head small { display:block; margin-top:5px; color:#8b96a5; font-size:10px; }
.intelligence-badge { display:inline-flex; align-items:center; gap:5px; padding:6px 9px; border-radius:20px; background:#edf8f4; color:#078b68; font-size:9px; font-weight:800; }
.history-metrics { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:10px; }
.history-metrics > div,.economics-grid > div { min-width:0; padding:13px; border:1px solid #edf1f4; border-radius:12px; background:#fff; }
.history-metrics span,.economics-grid span { display:block; margin-bottom:7px; color:#8a95a4; font-size:10px; font-weight:600; }
.history-metrics strong,.economics-grid strong { display:block; color:#1b293b; font-size:16px; font-weight:800; letter-spacing:-.03em; overflow-wrap:anywhere; }
.history-footnote { margin:12px 0 0; color:#929dab; font-size:10px; line-height:1.6; }
.channel-list { display:grid; gap:13px; }
.channel-row-head { display:flex; align-items:center; justify-content:space-between; gap:10px; color:#465568; font-size:11px; }
.channel-row-head strong { text-transform:capitalize; font-weight:800; }
.channel-row-head span { color:#1d293b; font-weight:800; }
.channel-row small { display:block; margin-top:4px; color:#9aa4b1; font-size:9px; }
.channel-track { height:6px; margin-top:7px; overflow:hidden; border-radius:8px; background:#edf2f4; }
.channel-track i { display:block; height:100%; border-radius:8px; background:linear-gradient(90deg,#0aa678,#56c9a4); }
.economics-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:9px; }
.economics-grid strong { font-size:15px; }
.text-negative { color:#d94b5b !important; }
.finance-list { display:grid; gap:0; }
.finance-list > div { display:flex; justify-content:space-between; align-items:center; gap:12px; padding:12px 2px; border-bottom:1px solid #edf1f4; font-size:11px; }
.finance-list > div:last-child { border-bottom:0; }
.finance-list span { display:flex; align-items:center; gap:8px; color:#748092; }
.finance-list strong { color:#253246; font-weight:800; text-align:right; }
.finance-dot { width:8px; height:8px; border-radius:50%; background:#0da77b; }
.finance-dot.receivable { background:#3987e8; }
.finance-dot.payable { background:#e7a63a; }
.ops-metric-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:9px; }
.ops-metric-grid.three { grid-template-columns:repeat(3,minmax(0,1fr)); }
.ops-metric-grid > div { padding:13px; border:1px solid #edf1f4; border-radius:12px; background:#fff; min-width:0; }
.ops-metric-grid strong { display:block; color:#1c2a3b; font-size:17px; font-weight:800; overflow-wrap:anywhere; }
.ops-metric-grid span { display:block; margin-top:5px; color:#8994a3; font-size:9px; line-height:1.4; }
@media (max-width: 900px) { .dashboard-heading { align-items:flex-start; flex-direction:column; } .dashboard-heading-actions { width:100%; } .intelligence-grid { grid-template-columns:1fr; } }
@media (max-width: 560px) { .dashboard-heading h1 { font-size:22px; } .range-select-label { width:100%; } .history-metrics { grid-template-columns:1fr; } .ops-metric-grid.three { grid-template-columns:1fr; } }

.analytics-period-label { color:#8792a2; font-size:10px; font-weight:700; white-space:nowrap; }

/* Delivery operations command centre */
.delivery-operations-panel {
    width: 100%;
    min-width: 0;
    margin: 16px 0 18px;
    padding: 22px;
    border: 1px solid #e2eaf0;
    border-radius: 19px;
    background: linear-gradient(145deg, #ffffff 0%, #fbfdfd 72%, #f7fbfa 100%);
    box-shadow: 0 9px 30px rgba(24, 39, 58, .045);
}
.delivery-heading { display:flex; align-items:center; justify-content:space-between; gap:18px; margin-bottom:19px; }
.delivery-title { display:flex; align-items:center; gap:12px; min-width:0; }
.delivery-heading-icon { display:grid; place-items:center; width:42px; height:42px; flex:0 0 42px; border-radius:13px; color:#078b68; background:#eaf8f2; border:1px solid #d8f0e6; }
.delivery-title h2 { margin:0; color:#172437; font-size:17px; font-weight:800; letter-spacing:-.035em; }
.delivery-title p { margin:5px 0 0; color:#8995a4; font-size:11px; line-height:1.45; }
.delivery-heading-actions { display:flex; align-items:center; gap:14px; }
.delivery-live { display:inline-flex; align-items:center; gap:7px; color:#7b8997; font-size:10px; font-weight:700; white-space:nowrap; }
.delivery-live i { width:7px; height:7px; border-radius:50%; background:#10a779; box-shadow:0 0 0 4px #e5f7ef; }
.delivery-open-link,.delivery-alert-action { display:inline-flex; align-items:center; gap:6px; color:#087e60; font-size:11px; font-weight:800; text-decoration:none; white-space:nowrap; }
.delivery-open-link:hover,.delivery-alert-action:hover { color:#045f49; }
.delivery-kpi-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:11px; }
.delivery-kpi { position:relative; min-width:0; min-height:122px; padding:14px 15px 13px; border:1px solid #e9eef2; border-radius:14px; background:#fff; transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease; }
.delivery-kpi:hover { transform:translateY(-2px); border-color:#cce9dd; box-shadow:0 8px 20px rgba(15,118,91,.07); }
.delivery-kpi-primary { border-color:#ccebdd; background:linear-gradient(135deg,#f7fdf9,#fff); }
.delivery-kpi-icon { display:grid; place-items:center; width:29px; height:29px; margin-bottom:10px; border-radius:9px; color:#078b68; background:#eaf8f2; }
.delivery-kpi-icon.tone-amber { color:#b7791f; background:#fff6e5; }
.delivery-kpi-icon.tone-blue { color:#2563eb; background:#edf4ff; }
.delivery-kpi-icon.tone-violet { color:#7c3aed; background:#f3edff; }
.delivery-kpi-icon.tone-green { color:#059669; background:#e8f8f0; }
.delivery-kpi-icon.tone-red { color:#dc5656; background:#fff0ef; }
.delivery-kpi-icon.tone-teal { color:#0f8c8b; background:#e8f8f7; }
.delivery-kpi-icon.tone-slate { color:#64748b; background:#f0f3f7; }
.delivery-kpi small { display:block; color:#7e8a99; font-size:10px; font-weight:700; }
.delivery-kpi strong { display:block; margin-top:4px; color:#1d293b; font-size:23px; line-height:1.15; font-weight:850; letter-spacing:-.045em; overflow-wrap:anywhere; }
.delivery-kpi em { display:block; margin-top:6px; color:#a0a9b4; font-size:9px; font-style:normal; line-height:1.35; }
.delivery-kpi .delivery-negative { color:#d34d4d; }
.delivery-alert-strip { display:flex; align-items:center; gap:12px; margin-top:14px; padding:12px 14px; border:1px solid #dcefe5; border-radius:13px; background:#f5fbf7; }
.delivery-alert-strip.has-alerts { border-color:#f2dfbd; background:#fffbf2; }
.delivery-alert-icon { display:grid; place-items:center; width:32px; height:32px; flex:0 0 32px; border-radius:10px; color:#078b68; background:#e3f5eb; }
.delivery-alert-strip.has-alerts .delivery-alert-icon { color:#b7791f; background:#fff0d2; }
.delivery-alert-strip > div:nth-child(2) { display:grid; gap:3px; min-width:0; flex:1; }
.delivery-alert-strip strong { color:#344256; font-size:11px; font-weight:800; }
.delivery-alert-strip span { color:#8994a2; font-size:10px; line-height:1.45; }
.delivery-alert-action { margin-left:auto; }
.delivery-detail-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; margin-top:14px; }
.delivery-detail-card,.delivery-recent-card { min-width:0; padding:16px; border:1px solid #e9eef2; border-radius:14px; background:#fff; }
.delivery-card-heading { display:flex; align-items:flex-start; justify-content:space-between; gap:10px; margin-bottom:15px; }
.delivery-card-heading h3 { margin:0; color:#233146; font-size:12px; font-weight:800; letter-spacing:-.015em; }
.delivery-card-heading p { margin:4px 0 0; color:#9aa4b0; font-size:9px; line-height:1.45; }
.delivery-card-heading > span { padding:5px 8px; border-radius:20px; color:#607082; background:#f3f6f8; font-size:9px; font-weight:800; white-space:nowrap; }
.delivery-card-heading > svg { color:#93a1af; }
.delivery-status-list,.delivery-performance-list,.delivery-location-list { display:grid; gap:12px; }
.delivery-status-label { display:flex; align-items:center; gap:7px; margin-bottom:6px; }
.delivery-status-label strong { flex:1; color:#5b6878; font-size:10px; font-weight:700; }
.delivery-status-label b { color:#243246; font-size:10px; font-weight:800; }
.delivery-status-dot { width:7px; height:7px; border-radius:50%; background:#94a3b8; }
.delivery-progress { height:6px; overflow:hidden; border-radius:20px; background:#f0f3f5; }
.delivery-progress i { display:block; height:100%; min-width:0; border-radius:20px; background:#94a3b8; transition:width .3s ease; }
.delivery-status-dot.tone-success,.delivery-progress i.tone-success { background:#16a779; }
.delivery-status-dot.tone-danger,.delivery-progress i.tone-danger { background:#e06464; }
.delivery-status-dot.tone-warning,.delivery-progress i.tone-warning { background:#e6a43b; }
.delivery-status-dot.tone-info,.delivery-progress i.tone-info { background:#4c8de8; }
.delivery-status-dot.tone-muted,.delivery-progress i.tone-muted { background:#94a3b8; }
.delivery-performance-row { display:grid; gap:6px; }
.delivery-performance-head { display:flex; align-items:center; justify-content:space-between; gap:8px; }
.delivery-performance-head strong { color:#4b596b; font-size:10px; font-weight:800; text-transform:capitalize; }
.delivery-performance-head span,.delivery-performance-row small { color:#98a2af; font-size:9px; }
.delivery-performance-row small { line-height:1.3; }
.delivery-progress i.tone-green { background:linear-gradient(90deg,#0ca678,#48c69a); }
.delivery-location-row { display:flex; align-items:center; justify-content:space-between; gap:8px; padding-bottom:10px; border-bottom:1px solid #f0f3f5; }
.delivery-location-row:last-child { padding-bottom:0; border-bottom:0; }
.delivery-location-row > div:first-child { display:grid; gap:4px; min-width:0; }
.delivery-location-row strong { color:#4b596b; font-size:10px; font-weight:800; overflow-wrap:anywhere; }
.delivery-location-row span { color:#9aa4b0; font-size:9px; }
.delivery-location-stats { display:grid; justify-items:end; gap:4px; white-space:nowrap; }
.delivery-location-stats b { color:#168766; font-size:9px; }
.delivery-location-stats em { color:#d35a5a; font-size:9px; font-style:normal; }
.delivery-empty { min-height:140px; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:7px; padding:16px; color:#a0acb8; text-align:center; }
.delivery-empty strong { color:#536174; font-size:10px; }
.delivery-empty span { max-width:240px; color:#9aa4b0; font-size:9px; line-height:1.5; }
.delivery-recent-card { margin-top:14px; }
.delivery-recent-heading { align-items:center; margin-bottom:12px; }
.delivery-filter-tabs { display:flex; align-items:center; gap:4px; padding:3px; border:1px solid #edf1f4; border-radius:10px; background:#f8fafb; }
.delivery-filter-tabs button { padding:7px 9px; border:0; border-radius:7px; color:#7e8a99; background:transparent; font-size:9px; font-weight:700; cursor:pointer; white-space:nowrap; }
.delivery-filter-tabs button.active { color:#087c5d; background:#fff; box-shadow:0 1px 4px rgba(20,40,60,.09); }
.delivery-table-wrap { width:100%; overflow-x:auto; }
.delivery-table { width:100%; border-collapse:collapse; text-align:left; white-space:nowrap; }
.delivery-table th { padding:10px 11px; color:#8b97a5; background:#f7f9fb; font-size:9px; font-weight:800; letter-spacing:.04em; text-transform:uppercase; }
.delivery-table th:first-child { border-radius:8px 0 0 8px; }
.delivery-table th:last-child { border-radius:0 8px 8px 0; }
.delivery-table td { padding:11px; border-bottom:1px solid #f0f3f5; color:#5f6c7c; font-size:10px; }
.delivery-table tbody tr:last-child td { border-bottom:0; }
.delivery-table tbody tr:hover { background:#fbfdfc; }
.delivery-table td:first-child { display:table-cell; }
.delivery-table td:first-child strong,.delivery-table td:first-child small { display:block; }
.delivery-table td:first-child strong { color:#2465bd; font-size:10px; font-weight:800; }
.delivery-table td:first-child small { margin-top:4px; color:#9aa4b0; font-size:9px; }
.delivery-capitalize { text-transform:capitalize; }
.delivery-status-pill { display:inline-flex; padding:5px 8px; border-radius:20px; font-size:9px; font-weight:800; }
.delivery-status-pill.pill-success { color:#087b58; background:#e9f8f0; }
.delivery-status-pill.pill-danger { color:#c64c4c; background:#fff0ef; }
.delivery-status-pill.pill-warning { color:#a36b14; background:#fff6e5; }
.delivery-status-pill.pill-info { color:#2866bf; background:#edf4ff; }
.delivery-status-pill.pill-muted { color:#667487; background:#f0f3f6; }
.delivery-table-empty { min-height:170px; }
@media (max-width: 1180px) {
    .delivery-kpi-grid { grid-template-columns:repeat(4,minmax(0,1fr)); }
    .delivery-detail-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .delivery-detail-card:last-child { grid-column:1 / -1; }
}
@media (max-width: 760px) {
    .delivery-operations-panel { padding:16px; }
    .delivery-heading { align-items:flex-start; flex-direction:column; }
    .delivery-heading-actions { width:100%; justify-content:space-between; }
    .delivery-kpi-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .delivery-detail-grid { grid-template-columns:1fr; }
    .delivery-detail-card:last-child { grid-column:auto; }
    .delivery-recent-heading { align-items:flex-start; flex-direction:column; }
    .delivery-filter-tabs { max-width:100%; overflow-x:auto; }
}
@media (max-width: 460px) {
    .delivery-kpi-grid { gap:8px; }
    .delivery-kpi { min-height:112px; padding:11px; }
    .delivery-kpi strong { font-size:20px; }
    .delivery-alert-strip { align-items:flex-start; flex-wrap:wrap; }
    .delivery-alert-action { margin-left:44px; }
    .delivery-filter-tabs button { padding:7px; }
}

</style>
