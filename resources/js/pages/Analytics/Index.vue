<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

const props = defineProps<{ view: string }>();
const data = ref<any>(null);
const error = ref('');
const loading = ref(false);
const appliedFrom = ref('');
const appliedTo = ref('');
const today = new Date();
const from = ref(
    new Date(today.getFullYear(), today.getMonth(), 1).toISOString().slice(0, 10),
);
const to = ref(today.toISOString().slice(0, 10));

const pageTitle = computed(() => {
    if (props.view === 'sales') return 'Sales Analytics';
    if (props.view === 'website') return 'Website Analytics';
    if (props.view === 'marketing') return 'Marketing Analytics';
    return 'Analytics Overview';
});
const pageDescription = computed(() => {
    if (props.view === 'sales')
        return 'Understand revenue, order volume and customer purchasing activity.';
    if (props.view === 'website')
        return 'Review storefront measurement coverage and the commerce outcomes currently available.';
    if (props.view === 'marketing')
        return 'Measure campaign engagement, attributed conversions and tracked value.';
    return 'Monitor business performance across sales, customers and marketing.';
});
const views = [
    { key: 'overview', label: 'Overview', href: '/backend/analytics' },
    { key: 'sales', label: 'Sales', href: '/backend/analytics/sales' },
    { key: 'website', label: 'Website', href: '/backend/analytics/website' },
    { key: 'marketing', label: 'Marketing', href: '/backend/analytics/marketing' },
];
const activeView = computed(() =>
    ['overview', 'sales', 'website', 'marketing'].includes(props.view)
        ? props.view
        : 'overview',
);
const summary = computed(() => data.value?.summary ?? {});
const daily = computed(() => data.value?.daily ?? []);
const orderStatuses = computed(() => data.value?.order_status ?? []);
const dailyMax = computed(() =>
    Math.max(1, ...daily.value.map((item: any) => Number(item.revenue || 0))),
);
const totalStatusOrders = computed(() =>
    orderStatuses.value.reduce(
        (sum: number, item: any) => sum + Number(item.count || 0),
        0,
    ),
);
const campaignVisibilityLimited = computed(
    () => data.value?.scope?.campaign_impressions_clicks_available === false,
);
const rangeLabel = computed(() => {
    if (!data.value?.range) return '';
    return `${data.value.range.from} to ${data.value.range.to}`;
});
const scopeLabel = computed(() => {
    const scope = data.value?.scope?.type;
    if (scope === 'global') return 'All accessible business locations';
    if (scope === 'single_location') return 'Selected location';
    if (scope === 'assigned_locations') return 'Assigned locations';
    return 'Accessible data';
});
const money = (value: unknown) =>
    `৳${Number(value || 0).toLocaleString('en-BD', { maximumFractionDigits: 2 })}`;
const number = (value: unknown) =>
    Number(value || 0).toLocaleString('en-BD');
const statusClass = (status: string) => {
    const normalized = String(status || '').toLowerCase().replaceAll(' ', '_');
    if (['completed', 'fulfilled', 'delivered', 'paid'].includes(normalized))
        return 'is-success';
    if (['cancelled', 'canceled', 'rejected', 'failed'].includes(normalized))
        return 'is-danger';
    if (['pending', 'draft', 'processing', 'confirmed'].includes(normalized))
        return 'is-pending';
    return 'is-neutral';
};
const statusWidth = (count: unknown) =>
    totalStatusOrders.value
        ? `${(Number(count || 0) / totalStatusOrders.value) * 100}%`
        : '0%';

async function load() {
    if (from.value && to.value && from.value > to.value) {
        error.value = 'The start date cannot be later than the end date.';
        return;
    }
    loading.value = true;
    error.value = '';
    try {
        const query = new URLSearchParams();
        if (from.value) query.set('from', from.value);
        if (to.value) query.set('to', to.value);
        const response = await fetch(
            `/api/v1/backend/analytics/overview?${query.toString()}`,
            {
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );
        const payload = await response.json().catch(() => ({}));
        if (!response.ok)
            throw new Error(payload.message || 'Analytics could not be loaded.');
        data.value = payload;
        appliedFrom.value = from.value;
        appliedTo.value = to.value;
    } catch (e: any) {
        error.value = e.message || 'Analytics could not be loaded.';
    } finally {
        loading.value = false;
    }
}
onMounted(load);
</script>

<template>
    <Head :title="pageTitle" />
    <ErpLayout>
        <main class="analytics-page">
            <header class="analytics-hero">
                <div class="analytics-heading-block">
                    <nav class="analytics-breadcrumb" aria-label="Breadcrumb">
                        <a href="/backend/dashboard">Workspace</a>
                        <Icon name="chevron-right" :size="13" />
                        <strong>Analytics</strong>
                    </nav>
                    <div class="analytics-title">
                        <span class="analytics-title-icon">
                            <Icon name="chart-bar" :size="23" />
                        </span>
                        <div>
                            <span class="analytics-eyebrow">BUSINESS INTELLIGENCE</span>
                            <h1>{{ pageTitle }}</h1>
                            <p>{{ pageDescription }}</p>
                        </div>
                    </div>
                </div>
                <div class="analytics-date-actions">
                    <label class="analytics-date-field">
                        <span>From</span>
                        <input v-model="from" type="date" :max="to || undefined" />
                    </label>
                    <label class="analytics-date-field">
                        <span>To</span>
                        <input v-model="to" type="date" :min="from || undefined" />
                    </label>
                    <button class="analytics-primary" type="button" :disabled="loading" @click="load">
                        <Icon name="filter" :size="16" />
                        {{ loading ? 'Applying…' : 'Apply' }}
                    </button>
                </div>
            </header>

            <nav class="analytics-tabs" aria-label="Analytics sections">
                <a
                    v-for="item in views"
                    :key="item.key"
                    :href="item.href"
                    :class="{ 'is-active': activeView === item.key }"
                    :aria-current="activeView === item.key ? 'page' : undefined"
                >
                    {{ item.label }}
                </a>
            </nav>

            <div v-if="error" class="analytics-alert" role="alert">
                <Icon name="alert-circle" :size="18" />
                <span>{{ error }}</span>
                <button type="button" aria-label="Dismiss error" @click="error = ''">×</button>
            </div>
            <div v-if="loading && !data" class="analytics-loading" role="status">
                <span class="analytics-spinner"></span>
                Loading analytics…
            </div>

            <template v-if="data">
                <div class="analytics-context-row">
                    <span><Icon name="calendar" :size="14" /> {{ rangeLabel }}</span>
                    <span><Icon name="users" :size="14" /> {{ scopeLabel }}</span>
                    <button type="button" :disabled="loading" @click="load">
                        <Icon name="refresh" :size="14" /> Refresh
                    </button>
                </div>

                <template v-if="activeView === 'overview'">
                    <section class="analytics-metrics" aria-label="Business performance summary">
                        <article class="analytics-metric metric-revenue">
                            <div class="analytics-metric-top">
                                <span>Revenue</span>
                                <span class="analytics-metric-icon"><Icon name="wallet" :size="19" /></span>
                            </div>
                            <strong>{{ money(summary.revenue) }}</strong>
                            <small>Valid sales orders in selected period</small>
                        </article>
                        <article class="analytics-metric metric-orders">
                            <div class="analytics-metric-top">
                                <span>Valid orders</span>
                                <span class="analytics-metric-icon"><Icon name="receipt" :size="19" /></span>
                            </div>
                            <strong>{{ number(summary.orders) }}</strong>
                            <small>Excludes cancelled and rejected orders</small>
                        </article>
                        <article class="analytics-metric metric-aov">
                            <div class="analytics-metric-top">
                                <span>Average order value</span>
                                <span class="analytics-metric-icon"><Icon name="chart-bar" :size="19" /></span>
                            </div>
                            <strong>{{ money(summary.average_order_value) }}</strong>
                            <small>Revenue divided by valid orders</small>
                        </article>
                        <article class="analytics-metric metric-customers">
                            <div class="analytics-metric-top">
                                <span>{{ data.scope.type === 'global' ? 'Customers (all-time)' : 'Accessible customers' }}</span>
                                <span class="analytics-metric-icon"><Icon name="users" :size="19" /></span>
                            </div>
                            <strong>{{ number(summary.customers) }}</strong>
                            <small>{{ data.scope.type === 'global' ? 'Global customer master records' : 'Customers linked to accessible orders' }}</small>
                        </article>
                    </section>

                    <section class="analytics-main-grid">
                        <article class="analytics-panel">
                            <div class="analytics-panel-head">
                                <div>
                                    <h2>Daily sales performance</h2>
                                    <p>Recorded valid sales orders by day.</p>
                                </div>
                                <span class="analytics-panel-period">{{ rangeLabel }}</span>
                            </div>
                            <div v-if="daily.length" class="daily-sales-list">
                                <div v-for="item in daily" :key="item.date" class="daily-sales-row">
                                    <span class="daily-sales-date">{{ item.date }}</span>
                                    <div class="daily-sales-track">
                                        <div class="daily-sales-fill" :style="{ width: `${(Number(item.revenue || 0) / dailyMax) * 100}%` }"></div>
                                    </div>
                                    <strong>{{ money(item.revenue) }}</strong>
                                    <small>{{ number(item.orders) }} orders</small>
                                </div>
                            </div>
                            <div v-else class="analytics-empty">
                                <Icon name="chart-bar" :size="25" />
                                <strong>No sales recorded</strong>
                                <span>There are no valid sales orders in this date range.</span>
                            </div>
                        </article>

                        <article class="analytics-panel">
                            <div class="analytics-panel-head">
                                <div>
                                    <h2>Order status distribution</h2>
                                    <p>All order statuses in the selected period.</p>
                                </div>
                                <span class="analytics-count">{{ number(totalStatusOrders) }} orders</span>
                            </div>
                            <div v-if="orderStatuses.length" class="status-distribution">
                                <div class="status-stacked-bar">
                                    <span
                                        v-for="item in orderStatuses"
                                        :key="item.status"
                                        :class="statusClass(item.status)"
                                        :style="{ width: statusWidth(item.count) }"
                                    ></span>
                                </div>
                                <div v-for="item in orderStatuses" :key="item.status" class="status-distribution-row">
                                    <span class="status-name">
                                        <i :class="statusClass(item.status)"></i>
                                        {{ String(item.status || 'Unknown').replaceAll('_', ' ') }}
                                    </span>
                                    <strong>{{ number(item.count) }}</strong>
                                    <small>{{ totalStatusOrders ? ((Number(item.count) / totalStatusOrders) * 100).toFixed(1) : '0.0' }}%</small>
                                </div>
                            </div>
                            <div v-else class="analytics-empty">
                                <Icon name="receipt" :size="25" />
                                <strong>No order status data</strong>
                                <span>Status distribution will appear when orders are recorded.</span>
                            </div>
                        </article>
                    </section>

                    <section class="analytics-panel">
                        <div class="analytics-panel-head">
                            <div>
                                <h2>Marketing contribution</h2>
                                <p>Tracked campaign events recorded during this period.</p>
                            </div>
                            <a href="/backend/analytics/marketing" class="analytics-text-link">View marketing analytics <Icon name="chevron-right" :size="13" /></a>
                        </div>
                        <div class="analytics-marketing-grid">
                            <article>
                                <span>Campaign impressions</span>
                                <strong>{{ summary.campaign_impressions === null || summary.campaign_impressions === undefined ? '—' : number(summary.campaign_impressions) }}</strong>
                            </article>
                            <article>
                                <span>Campaign clicks</span>
                                <strong>{{ summary.campaign_clicks === null || summary.campaign_clicks === undefined ? '—' : number(summary.campaign_clicks) }}</strong>
                            </article>
                            <article>
                                <span>Attributed conversions</span>
                                <strong>{{ number(summary.campaign_conversions) }}</strong>
                            </article>
                            <article>
                                <span>Tracked conversion value</span>
                                <strong>{{ money(summary.tracked_campaign_conversion_value) }}</strong>
                            </article>
                        </div>
                        <p v-if="campaignVisibilityLimited" class="analytics-info-note">
                            Impressions and clicks are not shown for location-restricted access because those events do not currently have reliable location attribution.
                        </p>
                    </section>
                </template>

                <template v-else-if="activeView === 'sales'">
                    <section class="analytics-metrics" aria-label="Sales performance summary">
                        <article class="analytics-metric metric-revenue">
                            <div class="analytics-metric-top"><span>Total revenue</span><span class="analytics-metric-icon"><Icon name="wallet" :size="19" /></span></div>
                            <strong>{{ money(summary.revenue) }}</strong>
                            <small>Valid sales orders in selected period</small>
                        </article>
                        <article class="analytics-metric metric-orders">
                            <div class="analytics-metric-top"><span>Valid orders</span><span class="analytics-metric-icon"><Icon name="receipt" :size="19" /></span></div>
                            <strong>{{ number(summary.orders) }}</strong>
                            <small>Excludes cancelled and rejected orders</small>
                        </article>
                        <article class="analytics-metric metric-aov">
                            <div class="analytics-metric-top"><span>Average order value</span><span class="analytics-metric-icon"><Icon name="chart-bar" :size="19" /></span></div>
                            <strong>{{ money(summary.average_order_value) }}</strong>
                            <small>Average revenue per valid order</small>
                        </article>
                        <article class="analytics-metric metric-customers">
                            <div class="analytics-metric-top"><span>Customers</span><span class="analytics-metric-icon"><Icon name="users" :size="19" /></span></div>
                            <strong>{{ number(summary.customers) }}</strong>
                            <small>{{ data.scope.type === 'global' ? 'All-time customer master records' : 'Customers linked to accessible orders' }}</small>
                        </article>
                    </section>
                    <section class="analytics-main-grid">
                        <article class="analytics-panel">
                            <div class="analytics-panel-head">
                                <div><h2>Daily sales register</h2><p>Revenue and order volume by date.</p></div>
                                <span class="analytics-panel-period">{{ rangeLabel }}</span>
                            </div>
                            <div v-if="daily.length" class="daily-sales-list">
                                <div v-for="item in daily" :key="item.date" class="daily-sales-row">
                                    <span class="daily-sales-date">{{ item.date }}</span>
                                    <div class="daily-sales-track"><div class="daily-sales-fill" :style="{ width: `${(Number(item.revenue || 0) / dailyMax) * 100}%` }"></div></div>
                                    <strong>{{ money(item.revenue) }}</strong>
                                    <small>{{ number(item.orders) }} orders</small>
                                </div>
                            </div>
                            <div v-else class="analytics-empty"><Icon name="chart-bar" :size="25" /><strong>No sales recorded</strong><span>Try a different date range.</span></div>
                        </article>
                        <article class="analytics-panel">
                            <div class="analytics-panel-head"><div><h2>Order status breakdown</h2><p>Current lifecycle mix for orders created in this period.</p></div><span class="analytics-count">{{ number(totalStatusOrders) }} orders</span></div>
                            <div v-if="orderStatuses.length" class="status-distribution">
                                <div class="status-stacked-bar"><span v-for="item in orderStatuses" :key="item.status" :class="statusClass(item.status)" :style="{ width: statusWidth(item.count) }"></span></div>
                                <div v-for="item in orderStatuses" :key="item.status" class="status-distribution-row">
                                    <span class="status-name"><i :class="statusClass(item.status)"></i>{{ String(item.status || 'Unknown').replaceAll('_', ' ') }}</span>
                                    <strong>{{ number(item.count) }}</strong>
                                    <small>{{ totalStatusOrders ? ((Number(item.count) / totalStatusOrders) * 100).toFixed(1) : '0.0' }}%</small>
                                </div>
                            </div>
                            <div v-else class="analytics-empty"><Icon name="receipt" :size="25" /><strong>No status data</strong><span>Order status distribution will appear here.</span></div>
                        </article>
                    </section>
                    <div class="analytics-footnote">Revenue and order totals exclude cancelled, canceled and rejected orders. Customer totals follow your accessible location scope.</div>
                </template>

                <template v-else-if="activeView === 'marketing'">
                    <section class="analytics-metrics" aria-label="Marketing performance summary">
                        <article class="analytics-metric metric-orders">
                            <div class="analytics-metric-top"><span>Tracked campaigns</span><span class="analytics-metric-icon"><Icon name="receipt" :size="19" /></span></div>
                            <strong>{{ summary.campaigns === null || summary.campaigns === undefined ? '—' : number(summary.campaigns) }}</strong>
                            <small>{{ campaignVisibilityLimited ? 'Campaigns with attributed conversions' : 'Campaign records with tracked activity' }}</small>
                        </article>
                        <article class="analytics-metric metric-impressions">
                            <div class="analytics-metric-top"><span>Impressions</span><span class="analytics-metric-icon"><Icon name="eye" :size="19" /></span></div>
                            <strong>{{ summary.campaign_impressions === null || summary.campaign_impressions === undefined ? '—' : number(summary.campaign_impressions) }}</strong>
                            <small>{{ campaignVisibilityLimited ? 'Not available for this location scope' : 'Recorded impression events' }}</small>
                        </article>
                        <article class="analytics-metric metric-clicks">
                            <div class="analytics-metric-top"><span>Clicks</span><span class="analytics-metric-icon"><Icon name="filter" :size="19" /></span></div>
                            <strong>{{ summary.campaign_clicks === null || summary.campaign_clicks === undefined ? '—' : number(summary.campaign_clicks) }}</strong>
                            <small>{{ campaignVisibilityLimited ? 'Not available for this location scope' : 'Recorded click events' }}</small>
                        </article>
                        <article class="analytics-metric metric-customers">
                            <div class="analytics-metric-top"><span>Conversions</span><span class="analytics-metric-icon"><Icon name="check-circle" :size="19" /></span></div>
                            <strong>{{ number(summary.campaign_conversions) }}</strong>
                            <small>Tracked conversion events</small>
                        </article>
                    </section>
                    <section class="analytics-panel">
                        <div class="analytics-panel-head"><div><h2>Campaign conversion performance</h2><p>Conversions attributed to sales orders and their recorded value.</p></div><span class="analytics-panel-period">{{ rangeLabel }}</span></div>
                        <div class="analytics-conversion-summary">
                            <div><span>Tracked conversion value</span><strong>{{ money(summary.tracked_campaign_conversion_value) }}</strong></div>
                            <div><span>Attributed conversions</span><strong>{{ number(summary.campaign_conversions) }}</strong></div>
                            <div><span>Average value per conversion</span><strong>{{ money(Number(summary.campaign_conversions) ? Number(summary.tracked_campaign_conversion_value || 0) / Number(summary.campaign_conversions) : 0) }}</strong></div>
                        </div>
                        <p v-if="campaignVisibilityLimited" class="analytics-info-note">Your access is restricted to assigned locations. Impression and click totals are hidden because the current event source cannot reliably attribute those events to a location. Conversion events are scoped through their linked sales orders.</p>
                        <p v-else class="analytics-info-note">These figures include only events recorded by the campaign tracking system. They may not represent all activity across external advertising platforms.</p>
                        <div class="analytics-panel-actions"><a href="/backend/marketing/campaigns" class="analytics-secondary-link">Manage campaigns</a><a href="/backend/marketing/coupons" class="analytics-secondary-link">Manage coupons</a></div>
                    </section>
                </template>

                <template v-else-if="activeView === 'website'">
                    <section class="analytics-panel website-availability-panel">
                        <div class="website-status-icon"><Icon name="eye" :size="24" /></div>
                        <div class="website-status-copy">
                            <span class="analytics-eyebrow">MEASUREMENT AVAILABILITY</span>
                            <h2>Website visitor analytics are not connected yet</h2>
                            <p>The current analytics data source does not provide privacy-aware website visitor, session or page-view events. Those metrics are intentionally not estimated from sales orders.</p>
                        </div>
                        <span class="website-status-badge"><i></i> Not available</span>
                    </section>
                    <section class="analytics-panel">
                        <div class="analytics-panel-head"><div><h2>Available storefront outcomes</h2><p>Real commerce activity recorded in the selected date range — not website traffic metrics.</p></div><span class="analytics-panel-period">{{ rangeLabel }}</span></div>
                        <div class="analytics-metrics analytics-metrics-three">
                            <article class="analytics-metric metric-orders">
                                <div class="analytics-metric-top"><span>Recorded valid orders</span><span class="analytics-metric-icon"><Icon name="receipt" :size="19" /></span></div>
                                <strong>{{ number(summary.orders) }}</strong>
                                <small>Valid sales orders across accessible locations</small>
                            </article>
                            <article class="analytics-metric metric-revenue">
                                <div class="analytics-metric-top"><span>Recorded revenue</span><span class="analytics-metric-icon"><Icon name="wallet" :size="19" /></span></div>
                                <strong>{{ money(summary.revenue) }}</strong>
                                <small>Revenue from valid sales orders</small>
                            </article>
                            <article class="analytics-metric metric-customers">
                                <div class="analytics-metric-top"><span>Average order value</span><span class="analytics-metric-icon"><Icon name="chart-bar" :size="19" /></span></div>
                                <strong>{{ money(summary.average_order_value) }}</strong>
                                <small>Average value per valid order</small>
                            </article>
                        </div>
                    </section>
                    <section class="analytics-panel">
                        <div class="analytics-panel-head"><div><h2>What is currently measured?</h2><p>Measurement coverage based on the data available to this workspace.</p></div></div>
                        <div class="website-measurement-list">
                            <div><span class="coverage-indicator is-unavailable"></span><div><strong>Visitors, sessions and page views</strong><small>No privacy-aware web analytics event source is connected.</small></div><b class="coverage-label is-muted">Unavailable</b></div>
                            <div><span class="coverage-indicator is-available"></span><div><strong>Sales orders and revenue</strong><small>Recorded from the sales order system and date-filtered.</small></div><b class="coverage-label is-good">Available</b></div>
                            <div><span class="coverage-indicator is-available"></span><div><strong>Campaign conversion events</strong><small>Tracked conversion events linked to sales orders.</small></div><b class="coverage-label is-good">Available</b></div>
                            <div><span :class="campaignVisibilityLimited ? 'coverage-indicator is-unavailable' : 'coverage-indicator is-available'"></span><div><strong>Campaign impressions and clicks</strong><small>{{ campaignVisibilityLimited ? 'Hidden for location-restricted access because location attribution is not reliable.' : 'Available for global access from recorded campaign events.' }}</small></div><b :class="campaignVisibilityLimited ? 'coverage-label is-muted' : 'coverage-label is-good'">{{ campaignVisibilityLimited ? 'Restricted' : 'Available' }}</b></div>
                        </div>
                    </section>
                </template>
            </template>
            <div v-else-if="!loading && !error" class="analytics-panel analytics-empty-state">
                <Icon name="chart-bar" :size="28" />
                <strong>Analytics data is not available</strong>
                <span>Refresh the page or choose another date range.</span>
                <button type="button" class="analytics-primary" @click="load"><Icon name="refresh" :size="15" /> Try again</button>
            </div>
        </main>
    </ErpLayout>
</template>

<style scoped>
.analytics-page {
    --analytics-accent: var(--ms-primary, #079b70);
    --analytics-accent-soft: var(--ms-primary-soft, #e9f8f2);
    width: 100%;
    max-width: 1600px;
    margin: 0 auto;
    padding: clamp(18px, 2.2vw, 32px);
    display: grid;
    gap: 18px;
    color: var(--foreground, #172033);
}
.analytics-hero { display:flex; align-items:flex-end; justify-content:space-between; flex-wrap:wrap; gap:20px; }
.analytics-breadcrumb { display:flex; align-items:center; gap:8px; margin-bottom:14px; color:var(--muted-foreground,#788397); font-size:12px; }
.analytics-breadcrumb a { color:inherit; text-decoration:none; }
.analytics-breadcrumb strong { color:var(--foreground,#172033); }
.analytics-title { display:flex; align-items:center; gap:14px; min-width:0; }
.analytics-title-icon { width:50px; height:50px; flex:0 0 50px; display:grid; place-items:center; border:1px solid color-mix(in srgb,var(--analytics-accent) 18%,white); border-radius:16px; background:var(--analytics-accent-soft); color:var(--analytics-accent); }
.analytics-eyebrow { color:var(--analytics-accent); font-size:9px; font-weight:800; letter-spacing:.15em; }
.analytics-title h1 { margin:3px 0 0; color:var(--foreground,#172033); font-size:clamp(24px,2.2vw,32px); font-weight:750; letter-spacing:-.04em; }
.analytics-title p { margin:5px 0 0; color:var(--muted-foreground,#788397); font-size:13px; line-height:1.5; }
.analytics-date-actions { display:flex; align-items:flex-end; gap:9px; flex-wrap:wrap; }
.analytics-date-field { display:grid; gap:5px; color:var(--muted-foreground,#788397); font-size:11px; font-weight:600; }
.analytics-date-field input { height:42px; min-width:145px; padding:0 10px; border:1px solid var(--border,#dfe5ef); border-radius:10px; background:var(--card,#fff); color:var(--foreground,#172033); font:inherit; font-size:12px; }
.analytics-primary { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:42px; padding:0 15px; border:1px solid transparent; border-radius:11px; background:var(--analytics-accent); color:white; font-size:12px; font-weight:700; cursor:pointer; box-shadow:0 5px 14px color-mix(in srgb,var(--analytics-accent) 18%,transparent); }
.analytics-primary:disabled { opacity:.55; cursor:not-allowed; }
.analytics-tabs { display:flex; align-items:center; gap:5px; width:max-content; max-width:100%; overflow-x:auto; padding:4px; border:1px solid var(--border,#e2e8f0); border-radius:12px; background:var(--card,#fff); }
.analytics-tabs a { display:inline-flex; align-items:center; min-height:34px; padding:0 14px; border-radius:8px; color:var(--muted-foreground,#788397); font-size:12px; font-weight:650; text-decoration:none; white-space:nowrap; }
.analytics-tabs a:hover { color:var(--analytics-accent); background:var(--analytics-accent-soft); }
.analytics-tabs a.is-active { background:var(--analytics-accent); color:white; box-shadow:0 2px 6px color-mix(in srgb,var(--analytics-accent) 20%,transparent); }
.analytics-alert { display:flex; align-items:center; gap:10px; padding:12px 14px; border:1px solid #fecdca; border-radius:12px; background:#fff1f0; color:#b42318; font-size:13px; }
.analytics-alert span { flex:1; }
.analytics-alert button { border:0; background:transparent; color:inherit; font-size:20px; cursor:pointer; }
.analytics-loading { display:flex; align-items:center; gap:9px; color:var(--muted-foreground); font-size:12px; }
.analytics-spinner { width:15px; height:15px; border:2px solid var(--analytics-accent-soft); border-top-color:var(--analytics-accent); border-radius:50%; animation:analytics-spin .7s linear infinite; }
@keyframes analytics-spin { to { transform:rotate(360deg); } }
.analytics-context-row { display:flex; align-items:center; flex-wrap:wrap; gap:16px; color:var(--muted-foreground,#788397); font-size:11px; }
.analytics-context-row > span, .analytics-context-row button { display:inline-flex; align-items:center; gap:6px; }
.analytics-context-row button { margin-left:auto; padding:6px 9px; border:1px solid var(--border,#dfe5ef); border-radius:8px; background:var(--card,#fff); color:var(--foreground,#475467); font-size:11px; cursor:pointer; }
.analytics-context-row button:disabled { opacity:.5; }
.analytics-metrics { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:14px; }
.analytics-metrics-three { grid-template-columns:repeat(3,minmax(0,1fr)); padding:18px 20px 20px; }
.analytics-metric { display:grid; gap:8px; min-width:0; padding:17px 18px; border:1px solid var(--border,#e2e8f0); border-radius:16px; background:var(--card,#fff); box-shadow:0 2px 8px #10204005; }
.analytics-metric-top { display:flex; align-items:center; justify-content:space-between; gap:8px; color:var(--muted-foreground,#788397); font-size:12px; }
.analytics-metric > strong { color:var(--foreground,#172033); font-size:clamp(20px,2vw,27px); font-weight:750; letter-spacing:-.04em; line-height:1.15; font-variant-numeric:tabular-nums; overflow-wrap:anywhere; }
.analytics-metric > small { color:var(--muted-foreground,#788397); font-size:10px; line-height:1.45; }
.analytics-metric-icon { width:38px; height:38px; flex:0 0 38px; display:grid; place-items:center; border:1px solid color-mix(in srgb,var(--analytics-accent) 14%,white); border-radius:12px; background:var(--analytics-accent-soft); color:var(--analytics-accent); }
.metric-impressions .analytics-metric-icon { background:#eff6ff; border-color:#dbeafe; color:#2563eb; }
.metric-clicks .analytics-metric-icon { background:#f5f3ff; border-color:#ede9fe; color:#7c3aed; }
.metric-aov .analytics-metric-icon { background:#fffbeb; border-color:#fef3c7; color:#b7791f; }
.metric-customers .analytics-metric-icon { background:#ecfdf3; border-color:#d1fadf; color:#039669; }
.analytics-panel { min-width:0; overflow:hidden; border:1px solid var(--border,#e2e8f0); border-radius:18px; background:var(--card,#fff); box-shadow:0 8px 24px #10204006; }
.analytics-main-grid { display:grid; grid-template-columns:minmax(0,1.2fr) minmax(0,.8fr); gap:14px; }
.analytics-panel-head { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:19px 21px; border-bottom:1px solid var(--border,#e8edf4); }
.analytics-panel-head h2 { margin:0; color:var(--foreground,#172033); font-size:15px; font-weight:700; }
.analytics-panel-head p { margin:5px 0 0; color:var(--muted-foreground,#788397); font-size:11px; line-height:1.5; }
.analytics-panel-period, .analytics-count { flex:0 0 auto; padding:6px 9px; border-radius:999px; background:var(--muted,#f3f5f9); color:var(--muted-foreground,#68758b); font-size:10px; }
.daily-sales-list { display:grid; gap:15px; padding:19px 21px 21px; }
.daily-sales-row { display:grid; grid-template-columns:88px minmax(60px,1fr) minmax(95px,auto); align-items:center; gap:9px 12px; }
.daily-sales-date { color:var(--muted-foreground,#788397); font-size:11px; font-variant-numeric:tabular-nums; }
.daily-sales-track { height:9px; overflow:hidden; border-radius:999px; background:var(--muted,#f1f4f8); }
.daily-sales-fill { height:100%; min-width:2px; border-radius:999px; background:var(--analytics-accent); transition:width .25s ease; }
.daily-sales-row > strong { color:var(--foreground,#344054); font-size:11px; text-align:right; font-variant-numeric:tabular-nums; }
.daily-sales-row > small { grid-column:2/4; margin-top:-6px; color:var(--muted-foreground,#98a2b3); font-size:9px; text-align:right; }
.status-distribution { display:grid; gap:14px; padding:20px 21px 22px; }
.status-stacked-bar { display:flex; width:100%; height:11px; overflow:hidden; border-radius:999px; background:var(--muted,#f1f4f8); }
.status-stacked-bar span { min-width:2px; }
.status-stacked-bar .is-success, .status-name i.is-success { background:#12a66a; }
.status-stacked-bar .is-danger, .status-name i.is-danger { background:#e35b55; }
.status-stacked-bar .is-pending, .status-name i.is-pending { background:#e7a52b; }
.status-stacked-bar .is-neutral, .status-name i.is-neutral { background:#8b98aa; }
.status-distribution-row { display:grid; grid-template-columns:minmax(0,1fr) 45px 48px; align-items:center; gap:8px; padding-bottom:10px; border-bottom:1px solid var(--border,#edf0f5); }
.status-name { display:flex; align-items:center; gap:8px; color:var(--foreground,#475467); font-size:11px; text-transform:capitalize; }
.status-name i { width:8px; height:8px; border-radius:50%; }
.status-distribution-row > strong { color:var(--foreground,#344054); font-size:11px; text-align:right; }
.status-distribution-row > small { color:var(--muted-foreground,#98a2b3); font-size:10px; text-align:right; }
.analytics-empty { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:7px; min-height:190px; padding:22px; color:var(--muted-foreground,#788397); text-align:center; }
.analytics-empty strong { color:var(--foreground,#344054); font-size:12px; }
.analytics-empty span { font-size:11px; }
.analytics-marketing-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:10px; padding:17px 20px; }
.analytics-marketing-grid article { display:grid; gap:7px; min-width:0; padding:13px 14px; border:1px solid var(--border,#e2e8f0); border-radius:11px; background:var(--card,#fff); }
.analytics-marketing-grid span, .analytics-conversion-summary span { color:var(--muted-foreground,#788397); font-size:10px; }
.analytics-marketing-grid strong { color:var(--foreground,#172033); font-size:19px; font-weight:750; overflow-wrap:anywhere; }
.analytics-info-note { margin:0 20px 18px; padding:11px 13px; border:1px solid #dbeafe; border-radius:10px; background:#eff6ff; color:#315b91; font-size:10px; line-height:1.6; }
.analytics-text-link { display:inline-flex; align-items:center; gap:3px; color:var(--analytics-accent); font-size:11px; font-weight:700; text-decoration:none; white-space:nowrap; }
.analytics-footnote { color:var(--muted-foreground,#788397); font-size:10px; line-height:1.6; }
.analytics-conversion-summary { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; padding:20px; }
.analytics-conversion-summary > div { display:grid; gap:7px; padding:16px; border:1px solid var(--border,#e2e8f0); border-radius:12px; background:var(--card,#fff); }
.analytics-conversion-summary strong { color:var(--foreground,#172033); font-size:22px; font-weight:750; overflow-wrap:anywhere; }
.analytics-panel-actions { display:flex; gap:8px; padding:0 20px 20px; }
.analytics-secondary-link { display:inline-flex; align-items:center; justify-content:center; min-height:35px; padding:0 12px; border:1px solid var(--border,#dfe5ef); border-radius:9px; color:var(--foreground,#475467); font-size:11px; font-weight:650; text-decoration:none; }
.website-availability-panel { display:flex; align-items:flex-start; gap:15px; padding:22px; }
.website-status-icon { width:46px; height:46px; flex:0 0 46px; display:grid; place-items:center; border:1px solid #fef0c7; border-radius:14px; background:#fffaeb; color:#b7791f; }
.website-status-copy { flex:1; min-width:0; }
.website-status-copy h2 { margin:5px 0 0; color:var(--foreground,#172033); font-size:17px; font-weight:750; }
.website-status-copy p { max-width:850px; margin:7px 0 0; color:var(--muted-foreground,#788397); font-size:12px; line-height:1.65; }
.website-status-badge { display:inline-flex; align-items:center; gap:6px; flex:0 0 auto; padding:6px 9px; border-radius:999px; background:#fffaeb; color:#9a6700; font-size:10px; font-weight:700; }
.website-status-badge i { width:6px; height:6px; border-radius:50%; background:currentColor; }
.website-measurement-list { display:grid; padding:4px 20px 10px; }
.website-measurement-list > div { display:flex; align-items:center; gap:11px; padding:14px 0; border-bottom:1px solid var(--border,#edf0f5); }
.website-measurement-list > div:last-child { border-bottom:0; }
.website-measurement-list > div > div { display:grid; flex:1; min-width:0; gap:4px; }
.website-measurement-list strong { color:var(--foreground,#344054); font-size:11px; }
.website-measurement-list small { color:var(--muted-foreground,#788397); font-size:10px; line-height:1.5; }
.coverage-indicator { width:8px; height:8px; flex:0 0 8px; border-radius:50%; }
.coverage-indicator.is-available { background:#12a66a; }
.coverage-indicator.is-unavailable { background:#d69b2d; }
.coverage-label { flex:0 0 auto; font-size:10px; font-weight:700; }
.coverage-label.is-good { color:#039669; }
.coverage-label.is-muted { color:#a16c0b; }
.analytics-empty-state { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:9px; min-height:250px; padding:30px; color:var(--muted-foreground,#788397); text-align:center; }
.analytics-empty-state strong { color:var(--foreground,#344054); font-size:14px; }
.analytics-empty-state span { font-size:11px; margin-bottom:5px; }
:global(html[data-theme='dark']) .analytics-page { color:var(--ms-text-body); }
:global(html[data-theme='dark']) .analytics-title h1,
:global(html[data-theme='dark']) .analytics-panel-head h2,
:global(html[data-theme='dark']) .analytics-metric > strong,
:global(html[data-theme='dark']) .analytics-marketing-grid strong,
:global(html[data-theme='dark']) .analytics-conversion-summary strong,
:global(html[data-theme='dark']) .website-status-copy h2 { color:var(--ms-text-heading); }
:global(html[data-theme='dark']) .analytics-panel,
:global(html[data-theme='dark']) .analytics-metric,
:global(html[data-theme='dark']) .analytics-tabs,
:global(html[data-theme='dark']) .analytics-date-field input,
:global(html[data-theme='dark']) .analytics-context-row button,
:global(html[data-theme='dark']) .analytics-marketing-grid article,
:global(html[data-theme='dark']) .analytics-conversion-summary > div { background:var(--ms-surface); border-color:var(--ms-border); }
:global(html[data-theme='dark']) .analytics-panel-head,
:global(html[data-theme='dark']) .status-distribution-row,
:global(html[data-theme='dark']) .website-measurement-list > div { border-color:var(--ms-border); }
:global(html[data-theme='dark']) .analytics-metric-top,
:global(html[data-theme='dark']) .analytics-metric > small,
:global(html[data-theme='dark']) .daily-sales-date,
:global(html[data-theme='dark']) .daily-sales-row > strong,
:global(html[data-theme='dark']) .status-name,
:global(html[data-theme='dark']) .status-distribution-row > strong,
:global(html[data-theme='dark']) .website-measurement-list strong { color:var(--ms-text-body); }
:global(html[data-theme='dark']) .analytics-panel-period,
:global(html[data-theme='dark']) .analytics-count { background:var(--ms-surface-muted); color:var(--ms-text-body); }
:global(html[data-theme='dark']) .analytics-date-field input { color:var(--ms-text-body); }
@media (max-width:1100px) {
    .analytics-metrics { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .analytics-main-grid { grid-template-columns:minmax(0,1fr); }
    .analytics-marketing-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
}
@media (max-width:680px) {
    .analytics-page { padding:16px 12px 24px; gap:14px; }
    .analytics-hero { align-items:flex-start; flex-direction:column; gap:14px; }
    .analytics-title { align-items:flex-start; gap:11px; }
    .analytics-title-icon { width:44px; height:44px; flex-basis:44px; border-radius:13px; }
    .analytics-title h1 { font-size:21px; }
    .analytics-title p { font-size:11px; }
    .analytics-date-actions { width:100%; display:grid; grid-template-columns:1fr 1fr; }
    .analytics-date-field input { width:100%; min-width:0; }
    .analytics-date-actions .analytics-primary { grid-column:1/-1; }
    .analytics-tabs { width:100%; }
    .analytics-tabs a { flex:1; justify-content:center; padding:0 10px; }
    .analytics-context-row { gap:9px 13px; }
    .analytics-context-row button { margin-left:0; }
    .analytics-metrics { grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; }
    .analytics-metric { padding:13px; }
    .analytics-metric > strong { font-size:20px; }
    .analytics-metric-top { font-size:10px; }
    .analytics-metric-icon { width:32px; height:32px; flex-basis:32px; }
    .analytics-panel-head { align-items:flex-start; flex-direction:column; padding:15px; }
    .daily-sales-list, .status-distribution { padding:15px; }
    .daily-sales-row { grid-template-columns:70px minmax(35px,1fr) minmax(82px,auto); gap:8px; }
    .daily-sales-date, .daily-sales-row > strong { font-size:10px; }
    .analytics-marketing-grid { grid-template-columns:repeat(2,minmax(0,1fr)); padding:14px; gap:8px; }
    .analytics-marketing-grid article { padding:11px; }
    .analytics-marketing-grid strong { font-size:17px; }
    .analytics-info-note { margin:0 14px 14px; }
    .analytics-conversion-summary { grid-template-columns:1fr; padding:14px; gap:8px; }
    .analytics-conversion-summary > div { padding:12px; }
    .analytics-conversion-summary strong { font-size:19px; }
    .website-availability-panel { flex-wrap:wrap; padding:16px; }
    .website-status-copy { flex-basis:calc(100% - 62px); }
    .website-status-badge { margin-left:61px; }
    .analytics-metrics-three { grid-template-columns:1fr; padding:14px; }
    .website-measurement-list { padding:0 14px 6px; }
    .website-measurement-list > div { align-items:flex-start; }
    .coverage-label { padding-top:2px; }
    .analytics-panel-actions { flex-wrap:wrap; padding:0 14px 14px; }
}
</style>
