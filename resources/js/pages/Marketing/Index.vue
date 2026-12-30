<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import Swal from 'sweetalert2';
import { Head } from '@inertiajs/vue3';

import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
const props = defineProps<{ view: string }>();

const marketingToast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 4500,
    timerProgressBar: true,
    customClass: { popup: 'madina-marketing-toast' },
});
const notifySuccess = (title: string) => marketingToast.fire({ icon: 'success', title });
const notifyError = (title: string) => marketingToast.fire({ icon: 'error', title });
async function confirmMarketingAction(title: string, text: string): Promise<boolean> {
    const result = await Swal.fire({
        title,
        text,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Continue',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusCancel: true,
        buttonsStyling: false,
        customClass: {
            popup: 'madina-marketing-confirm',
            confirmButton: 'madina-marketing-confirm-primary',
            cancelButton: 'madina-marketing-confirm-cancel',
        },
    });
    return result.isConfirmed;
}
const campaigns = ref<any[]>([]),
    coupons = ref<any[]>([]),
    metrics = ref<any[]>([]),
    measurementHealth = ref<any>(null),
    loading = ref(false),
    error = ref('');
watch(error, (message) => {
    if (message) void notifyError(message);
});
async function api(method: string, url: string, data?: any) {
    const token = document.querySelector<HTMLMetaElement>(
        'meta[name=csrf-token]',
    )?.content;
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(token ? { 'X-CSRF-TOKEN': token } : {}),
        },
        ...(data ? { body: JSON.stringify(data) } : {}),
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok)
        throw Object.assign(new Error(payload.message || 'Request failed'), {
            response: { data: payload },
        });
    return payload;
}
const showCampaign = ref(false),
    showCoupon = ref(false),
    editing = ref<number | null>(null);
const anyMarketingDialogOpen = computed(() => showCampaign.value || showCoupon.value);
watch(anyMarketingDialogOpen, (open) => {
    document.body.style.overflow = open ? 'hidden' : '';
});
onBeforeUnmount(() => {
    document.body.style.overflow = '';
});
const campaign = reactive<any>({
    name: '',
    channel: 'onsite',
    objective: '',
    description: '',
    status: 'draft',
    budget: 0,
    starts_at: '',
    ends_at: '',
});
const coupon = reactive<any>({
    code: '',
    name: '',
    discount_type: 'percentage',
    discount_value: 10,
    minimum_order: 0,
    is_active: true,
    usage_limit: null,
    per_customer_limit: null,
    starts_at: '',
    ends_at: '',
});
const title = computed(() =>
    props.view === 'coupons'
        ? 'Coupons & Offers'
        : props.view === 'campaigns'
          ? 'Campaign Management'
          : 'Marketing Overview',
);
const couponSearch = ref('');
const couponStatus = ref('all');
const filteredCoupons = computed(() => {
    const term = couponSearch.value.trim().toLowerCase();
    return coupons.value.filter((item) => {
        const matchesTerm =
            !term ||
            String(item.code || '').toLowerCase().includes(term) ||
            String(item.name || '').toLowerCase().includes(term);
        const matchesStatus =
            couponStatus.value === 'all' ||
            (couponStatus.value === 'active' && Boolean(item.is_active)) ||
            (couponStatus.value === 'inactive' && !item.is_active);
        return matchesTerm && matchesStatus;
    });
});
const couponStats = computed(() => ({
    total: coupons.value.length,
    active: coupons.value.filter((item) => Boolean(item.is_active)).length,
    inactive: coupons.value.filter((item) => !item.is_active).length,
    redemptions: coupons.value.reduce(
        (sum, item) => sum + Number(item.used_count || 0),
        0,
    ),
}));
const campaignStats = computed(() => ({
    total: metrics.value.length,
    active: metrics.value.filter((item) => item.status === 'active').length,
    pending: metrics.value.filter((item) =>
        ['draft', 'scheduled'].includes(String(item.status || '').toLowerCase()),
    ).length,
    impressions: metrics.value.reduce(
        (sum, item) => sum + Number(item.impressions_count || 0),
        0,
    ),
    clicks: metrics.value.reduce(
        (sum, item) => sum + Number(item.clicks_count || 0),
        0,
    ),
    conversions: metrics.value.reduce(
        (sum, item) => sum + Number(item.conversions_count || 0),
        0,
    ),
}));
const formatNumber = (value: unknown) =>
    Number(value || 0).toLocaleString('en-BD');
const formatMoney = (value: unknown) =>
    `৳${Number(value || 0).toLocaleString('en-BD', { maximumFractionDigits: 2 })}`;
const campaignRows = computed(() => metrics.value);

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const [c, o, a, health] = await Promise.all([
            api('GET', '/api/v1/backend/marketing/campaigns'),
            api('GET', '/api/v1/backend/marketing/coupons'),
            api('GET', '/api/v1/backend/marketing/analytics'),
            api('GET', '/api/v1/backend/marketing/measurement-health'),
        ]);
        campaigns.value = c.data?.data ?? [];
        coupons.value = o.data ?? [];
        metrics.value = a.data ?? [];
        measurementHealth.value = health;
    } catch (e: any) {
        error.value =
            e.response?.data?.message || 'Unable to load marketing data.';
    } finally {
        loading.value = false;
    }
}
function newCampaign() {
    editing.value = null;
    Object.assign(campaign, {
        name: '',
        channel: 'onsite',
        objective: '',
        description: '',
        status: 'draft',
        budget: 0,
        starts_at: '',
        ends_at: '',
    });
    showCampaign.value = true;
}
function editCampaign(x: any) {
    editing.value = x.id;
    Object.assign(campaign, {
        ...x,
        starts_at: x.starts_at?.slice(0, 16) || '',
        ends_at: x.ends_at?.slice(0, 16) || '',
    });
    showCampaign.value = true;
}
async function saveCampaign() {
    try {
        const url = editing.value
            ? `/api/v1/backend/marketing/campaigns/${editing.value}`
            : '/api/v1/backend/marketing/campaigns';
        await api(editing.value ? 'PUT' : 'POST', url, campaign);
        showCampaign.value = false;
        await load();
        void notifySuccess(editing.value ? 'Campaign updated successfully.' : 'Campaign created successfully.');
    } catch (e: any) {
        error.value =
            e.response?.data?.message || 'Campaign could not be saved.';
    }
}
async function deleteCampaign(x: any) {
    if (!(await confirmMarketingAction('Delete campaign?', `“${x.name}” will be permanently deleted.`))) return;
    try {
        await api('DELETE', `/api/v1/backend/marketing/campaigns/${x.id}`);
        await load();
        void notifySuccess('Campaign deleted successfully.');
    } catch (e: any) {
        error.value = e.response?.data?.message || 'Campaign could not be deleted.';
    }
}
function newCoupon() {
    Object.assign(coupon, {
        code: '',
        name: '',
        discount_type: 'percentage',
        discount_value: 10,
        minimum_order: 0,
        is_active: true,
        usage_limit: null,
        per_customer_limit: null,
        starts_at: '',
        ends_at: '',
    });
    editing.value = null;
    showCoupon.value = true;
}
function editCoupon(x: any) {
    editing.value = x.id;
    Object.assign(coupon, {
        ...x,
        starts_at: x.starts_at?.slice(0, 16) || '',
        ends_at: x.ends_at?.slice(0, 16) || '',
    });
    showCoupon.value = true;
}
async function saveCoupon() {
    try {
        const url = editing.value
            ? `/api/v1/backend/marketing/coupons/${editing.value}`
            : '/api/v1/backend/marketing/coupons';
        await api(editing.value ? 'PUT' : 'POST', url, coupon);
        showCoupon.value = false;
        await load();
        void notifySuccess(editing.value ? 'Coupon updated successfully.' : 'Coupon created successfully.');
    } catch (e: any) {
        error.value = e.response?.data?.message || 'Coupon could not be saved.';
    }
}
async function deleteCoupon(x: any) {
    if (!(await confirmMarketingAction('Delete coupon?', `Coupon ${x.code} will be permanently deleted.`))) return;
    try {
        await api('DELETE', `/api/v1/backend/marketing/coupons/${x.id}`);
        await load();
        void notifySuccess('Coupon deleted successfully.');
    } catch (e: any) {
        error.value = e.response?.data?.message || 'Coupon could not be deleted.';
    }
}
onMounted(load);
</script>
<template>
    <ErpLayout>
        <Head :title="title" />
        <main class="marketing-page">
            <header class="marketing-hero">
                <div class="marketing-heading-block">
                    <nav class="marketing-breadcrumb" aria-label="Breadcrumb">
                        <a href="/backend/dashboard">Workspace</a>
                        <Icon name="chevron-right" :size="13" />
                        <a href="/backend/marketing">Marketing</a>
                        <template v-if="view !== 'overview'">
                            <Icon name="chevron-right" :size="13" />
                            <strong>{{ view === 'coupons' ? 'Coupons & Offers' : 'Campaigns' }}</strong>
                        </template>
                    </nav>
                    <div class="marketing-title">
                        <span class="marketing-title-icon">
                            <Icon name="marketing" :size="23" />
                        </span>
                        <div>
                            <h1>{{ title }}</h1>
                            <p>
                                {{ view === 'coupons'
                                    ? 'Create discount offers, manage coupon availability and monitor redemptions.'
                                    : view === 'campaigns'
                                      ? 'Manage campaign channels, budgets and performance from one workspace.'
                                      : 'Manage campaigns, offers and measurable marketing activity.' }}
                            </p>
                        </div>
                    </div>
                </div>
                <div class="marketing-hero-actions">
                    <button v-if="view === 'overview'" class="marketing-secondary" type="button" :disabled="loading" @click="load">
                        <Icon name="refresh" :size="16" /> Refresh
                    </button>
                    <button v-if="view !== 'coupons'" class="marketing-primary" type="button" @click="newCampaign">
                        <Icon name="plus" :size="17" /> New campaign
                    </button>
                    <button v-else class="marketing-primary" type="button" @click="newCoupon">
                        <Icon name="plus" :size="17" /> New coupon
                    </button>
                </div>
            </header>

            <div v-if="loading" class="marketing-loading" role="status">
                <span class="marketing-spinner"></span> Loading marketing data…
            </div>

            <section v-if="view === 'overview'" class="marketing-metrics" aria-label="Marketing performance overview">
                <article class="marketing-metric metric-campaigns">
                    <div class="marketing-metric-top">
                        <span class="marketing-metric-label">Campaigns</span>
                        <span class="marketing-metric-icon"><Icon name="campaign" :size="19" /></span>
                    </div>
                    <strong>{{ formatNumber(campaignStats.total) }}</strong>
                    <span class="marketing-metric-foot">{{ formatNumber(campaignStats.active) }} active campaigns</span>
                </article>
                <article class="marketing-metric metric-impressions">
                    <div class="marketing-metric-top">
                        <span class="marketing-metric-label">Impressions</span>
                        <span class="marketing-metric-icon"><Icon name="eye" :size="19" /></span>
                    </div>
                    <strong>{{ formatNumber(campaignStats.impressions) }}</strong>
                    <span class="marketing-metric-foot">Campaign views recorded</span>
                </article>
                <article class="marketing-metric metric-clicks">
                    <div class="marketing-metric-top">
                        <span class="marketing-metric-label">Clicks</span>
                        <span class="marketing-metric-icon"><Icon name="chart-line" :size="19" /></span>
                    </div>
                    <strong>{{ formatNumber(campaignStats.clicks) }}</strong>
                    <span class="marketing-metric-foot">Customer engagement actions</span>
                </article>
                <article class="marketing-metric metric-conversions">
                    <div class="marketing-metric-top">
                        <span class="marketing-metric-label">Conversions</span>
                        <span class="marketing-metric-icon"><Icon name="check-circle" :size="19" /></span>
                    </div>
                    <strong>{{ formatNumber(campaignStats.conversions) }}</strong>
                    <span class="marketing-metric-foot">Tracked conversion events</span>
                </article>
            </section>

            <section v-if="view === 'campaigns'" class="marketing-metrics" aria-label="Campaign summary">
                <article class="marketing-metric metric-campaigns">
                    <div class="marketing-metric-top"><span class="marketing-metric-label">Total campaigns</span><span class="marketing-metric-icon"><Icon name="campaign" :size="19" /></span></div>
                    <strong>{{ formatNumber(campaignStats.total) }}</strong>
                    <span class="marketing-metric-foot">All campaign records</span>
                </article>
                <article class="marketing-metric metric-conversions">
                    <div class="marketing-metric-top"><span class="marketing-metric-label">Active campaigns</span><span class="marketing-metric-icon"><Icon name="check-circle" :size="19" /></span></div>
                    <strong>{{ formatNumber(campaignStats.active) }}</strong>
                    <span class="marketing-metric-foot">Currently running</span>
                </article>
                <article class="marketing-metric metric-pending">
                    <div class="marketing-metric-top"><span class="marketing-metric-label">Draft / scheduled</span><span class="marketing-metric-icon"><Icon name="clock" :size="19" /></span></div>
                    <strong>{{ formatNumber(campaignStats.pending) }}</strong>
                    <span class="marketing-metric-foot">Awaiting activation</span>
                </article>
                <article class="marketing-metric metric-clicks">
                    <div class="marketing-metric-top"><span class="marketing-metric-label">Conversions</span><span class="marketing-metric-icon"><Icon name="chart-line" :size="19" /></span></div>
                    <strong>{{ formatNumber(campaignStats.conversions) }}</strong>
                    <span class="marketing-metric-foot">Tracked conversion events</span>
                </article>
            </section>

            <section v-if="view === 'coupons'" class="marketing-metrics" aria-label="Coupon summary">
                <article class="marketing-metric metric-campaigns">
                    <div class="marketing-metric-top"><span class="marketing-metric-label">Total coupons</span><span class="marketing-metric-icon"><Icon name="discount" :size="19" /></span></div>
                    <strong>{{ formatNumber(couponStats.total) }}</strong>
                    <span class="marketing-metric-foot">All created offers</span>
                </article>
                <article class="marketing-metric metric-conversions">
                    <div class="marketing-metric-top"><span class="marketing-metric-label">Active offers</span><span class="marketing-metric-icon"><Icon name="check-circle" :size="19" /></span></div>
                    <strong>{{ formatNumber(couponStats.active) }}</strong>
                    <span class="marketing-metric-foot">Currently enabled</span>
                </article>
                <article class="marketing-metric metric-pending">
                    <div class="marketing-metric-top"><span class="marketing-metric-label">Inactive offers</span><span class="marketing-metric-icon"><Icon name="clock" :size="19" /></span></div>
                    <strong>{{ formatNumber(couponStats.inactive) }}</strong>
                    <span class="marketing-metric-foot">Disabled coupons</span>
                </article>
                <article class="marketing-metric metric-clicks">
                    <div class="marketing-metric-top"><span class="marketing-metric-label">Redemptions</span><span class="marketing-metric-icon"><Icon name="receipt" :size="19" /></span></div>
                    <strong>{{ formatNumber(couponStats.redemptions) }}</strong>
                    <span class="marketing-metric-foot">Recorded coupon usage</span>
                </article>
            </section>

            <section v-if="view === 'overview' && measurementHealth" class="marketing-panel">
                <div class="marketing-panel-head">
                    <div>
                        <h2>Google & Meta measurement health</h2>
                        <p>Provider configuration and durable conversion delivery status.</p>
                    </div>
                    <button class="marketing-secondary marketing-small-action" type="button" :disabled="loading" @click="load">
                        <Icon name="refresh" :size="15" /> Refresh status
                    </button>
                </div>
                <div class="measurement-content">
                    <div class="measurement-providers">
                        <article v-for="provider in [
                            { key: 'gtm', label: 'Google Tag Manager' },
                            { key: 'ga4', label: 'Google Analytics 4' },
                            { key: 'google_ads', label: 'Google Ads' },
                            { key: 'meta', label: 'Meta Pixel / CAPI' },
                        ]" :key="provider.key" class="measurement-provider">
                            <span class="measurement-provider-name">{{ provider.label }}</span>
                            <strong :class="measurementHealth.providers?.[provider.key]?.configured ? 'is-configured' : 'needs-config'">
                                <span class="measurement-dot"></span>
                                {{ measurementHealth.providers?.[provider.key]?.configured ? 'Configured' : 'Needs configuration' }}
                            </strong>
                        </article>
                    </div>
                    <div class="measurement-outbox">
                        <article v-for="status in [
                            { key: 'pending', label: 'Pending' },
                            { key: 'processing', label: 'Processing' },
                            { key: 'delivered', label: 'Delivered' },
                            { key: 'failed', label: 'Failed' },
                            { key: 'skipped', label: 'Skipped' },
                            { key: 'revoked', label: 'Revoked' },
                        ]" :key="status.key" class="measurement-status">
                            <span>{{ status.label }}</span>
                            <strong>{{ formatNumber(measurementHealth.outbox?.[status.key]) }}</strong>
                        </article>
                    </div>
                    <p class="measurement-foot">Last successful delivery: {{ measurementHealth.last_delivery_at || 'No delivery yet' }}. Events marked skipped can be retried after provider credentials are configured.</p>
                </div>
            </section>

            <section v-if="view === 'coupons'" class="marketing-panel">
                <div class="marketing-panel-head">
                    <div>
                        <h2>Coupon register</h2>
                        <p>Search by coupon code or offer name, then manage discount availability.</p>
                    </div>
                    <span class="marketing-count">{{ formatNumber(filteredCoupons.length) }} matching records</span>
                </div>
                <div class="marketing-toolbar">
                    <label class="marketing-search">
                        <Icon name="search" :size="18" />
                        <input v-model="couponSearch" type="search" placeholder="Search coupons, offer name…" />
                    </label>
                    <label class="marketing-filter">
                        <span>Status</span>
                        <select v-model="couponStatus">
                            <option value="all">All statuses</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </label>
                </div>
                <div class="marketing-table-wrap">
                    <table class="marketing-table">
                        <thead>
                            <tr>
                                <th>Coupon</th>
                                <th>Discount</th>
                                <th>Usage</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in filteredCoupons" :key="item.id">
                                <td>
                                    <strong class="marketing-primary-text">{{ item.code }}</strong>
                                    <small>{{ item.name }}</small>
                                </td>
                                <td><strong>{{ item.discount_value }}{{ item.discount_type === 'percentage' ? '%' : ' ৳' }}</strong></td>
                                <td>{{ formatNumber(item.used_count) }} / {{ item.usage_limit ?? '∞' }}</td>
                                <td>
                                    <span :class="item.is_active ? 'marketing-status-active' : 'marketing-status-inactive'" class="marketing-status">
                                        <span></span>{{ item.is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="marketing-row-actions">
                                        <button type="button" @click="editCoupon(item)">Edit</button>
                                        <button type="button" class="is-danger" @click="deleteCoupon(item)">Delete</button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!filteredCoupons.length">
                                <td colspan="5" class="marketing-empty">
                                    <Icon name="discount" :size="24" />
                                    <strong>{{ coupons.length ? 'No matching coupons' : 'No coupons yet' }}</strong>
                                    <span>{{ coupons.length ? 'Try another search term or status.' : 'Create your first coupon to start offering discounts.' }}</span>
                                    <button v-if="!coupons.length" class="marketing-inline-create" type="button" @click="newCoupon">Create first coupon</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <footer class="marketing-panel-foot">
                    Showing {{ formatNumber(filteredCoupons.length) }} of {{ formatNumber(coupons.length) }} coupons
                </footer>
            </section>

            <section v-if="view !== 'coupons'" class="marketing-panel">
                <div class="marketing-panel-head">
                    <div>
                        <h2>{{ view === 'overview' ? 'Campaign register' : 'Campaign directory' }}</h2>
                        <p>{{ view === 'overview' ? 'Review campaign performance and manage active marketing activities.' : 'Search, review and manage your marketing campaigns.' }}</p>
                    </div>
                    <span class="marketing-count">{{ formatNumber(campaignRows.length) }} matching records</span>
                </div>
                <div class="marketing-table-wrap">
                    <table class="marketing-table">
                        <thead>
                            <tr>
                                <th>Campaign</th>
                                <th>Channel</th>
                                <th>Status</th>
                                <th>Budget</th>
                                <th>Impressions</th>
                                <th>Clicks</th>
                                <th>Conversions</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in campaignRows" :key="item.id">
                                <td>
                                    <strong class="marketing-primary-text">{{ item.name }}</strong>
                                    <small>{{ item.objective || 'Marketing campaign' }}</small>
                                </td>
                                <td><span class="marketing-channel">{{ String(item.channel || 'other').replaceAll('_', ' ') }}</span></td>
                                <td><span :class="`marketing-status-${String(item.status || 'draft').toLowerCase()}`" class="marketing-status"><span></span>{{ item.status || 'Draft' }}</span></td>
                                <td>{{ formatMoney(item.budget) }}</td>
                                <td>{{ formatNumber(item.impressions_count) }}</td>
                                <td>{{ formatNumber(item.clicks_count) }}</td>
                                <td>{{ formatNumber(item.conversions_count) }}</td>
                                <td>
                                    <div class="marketing-row-actions">
                                        <button type="button" @click="editCampaign(item)">Edit</button>
                                        <button type="button" class="is-danger" @click="deleteCampaign(item)">Delete</button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!campaignRows.length">
                                <td colspan="8" class="marketing-empty">
                                    <Icon name="campaign" :size="24" />
                                    <strong>No campaigns yet</strong>
                                    <span>Create your first campaign to start measuring marketing performance.</span>
                                    <button class="marketing-inline-create" type="button" @click="newCampaign">Create first campaign</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <Teleport to="body">
            <div v-if="showCampaign" class="marketing-overlay" @click.self="showCampaign = false">
                <form class="marketing-dialog" @submit.prevent="saveCampaign">
                    <header class="marketing-dialog-head">
                        <div>
                            <span class="marketing-eyebrow">MARKETING WORKSPACE</span>
                            <h2>{{ editing ? 'Edit campaign' : 'Create campaign' }}</h2>
                            <p>Set the campaign details, channel and schedule.</p>
                        </div>
                        <button type="button" class="marketing-close" aria-label="Close dialog" @click="showCampaign = false">×</button>
                    </header>
                    <div class="marketing-dialog-body">
                        <div class="marketing-form-grid">
                            <label class="marketing-form-wide">Campaign name<input v-model="campaign.name" required maxlength="180" placeholder="e.g. Winter scale promotion" /></label>
                            <label>Channel<select v-model="campaign.channel">
                                <option v-for="channelOption in ['onsite', 'email', 'sms', 'social', 'paid_ads', 'other']" :key="channelOption" :value="channelOption">{{ channelOption.replaceAll('_', ' ') }}</option>
                            </select></label>
                            <label>Status<select v-model="campaign.status">
                                <option v-for="statusOption in ['draft', 'scheduled', 'active', 'paused', 'completed', 'archived']" :key="statusOption" :value="statusOption">{{ statusOption }}</option>
                            </select></label>
                            <label>Objective<input v-model="campaign.objective" maxlength="80" placeholder="e.g. Increase product enquiries" /></label>
                            <label>Budget (৳)<input v-model.number="campaign.budget" type="number" min="0" step="0.01" /></label>
                            <label class="marketing-form-wide">Description<textarea v-model="campaign.description" rows="3" placeholder="Describe the campaign…"></textarea></label>
                            <label>Starts<input v-model="campaign.starts_at" type="datetime-local" /></label>
                            <label>Ends<input v-model="campaign.ends_at" type="datetime-local" /></label>
                        </div>
                    </div>
                    <footer class="marketing-dialog-footer">
                        <button type="button" class="marketing-secondary" @click="showCampaign = false">Cancel</button>
                        <button type="submit" class="marketing-primary">Save campaign</button>
                    </footer>
                </form>
            </div>
            </Teleport>
            <Teleport to="body">
            <div v-if="showCoupon" class="marketing-overlay" @click.self="showCoupon = false">
                <form class="marketing-dialog marketing-dialog-compact" @submit.prevent="saveCoupon">
                    <header class="marketing-dialog-head">
                        <div>
                            <span class="marketing-eyebrow">MARKETING WORKSPACE</span>
                            <h2>{{ editing ? 'Edit coupon' : 'Create coupon' }}</h2>
                            <p>Configure the discount and redemption rules.</p>
                        </div>
                        <button type="button" class="marketing-close" aria-label="Close dialog" @click="showCoupon = false">×</button>
                    </header>
                    <div class="marketing-dialog-body">
                        <div class="marketing-form-grid">
                            <label>Coupon code<input v-model="coupon.code" required maxlength="64" placeholder="e.g. WELCOME10" /></label>
                            <label>Offer name<input v-model="coupon.name" required maxlength="180" placeholder="e.g. Welcome discount" /></label>
                            <label>Discount type<select v-model="coupon.discount_type">
                                <option value="percentage">Percentage</option>
                                <option value="fixed">Fixed amount</option>
                            </select></label>
                            <label>Discount value<input v-model.number="coupon.discount_value" type="number" min="0.01" step="0.01" /></label>
                            <label>Minimum order (৳)<input v-model.number="coupon.minimum_order" type="number" min="0" step="0.01" /></label>
                            <label>Usage limit<input v-model.number="coupon.usage_limit" type="number" min="1" placeholder="Unlimited" /></label>
                            <label>Per customer limit<input v-model.number="coupon.per_customer_limit" type="number" min="1" placeholder="Unlimited" /></label>
                            <label class="marketing-check"><input v-model="coupon.is_active" type="checkbox" /> Active coupon</label>
                            <label>Starts<input v-model="coupon.starts_at" type="datetime-local" /></label>
                            <label>Ends<input v-model="coupon.ends_at" type="datetime-local" /></label>
                        </div>
                    </div>
                    <footer class="marketing-dialog-footer">
                        <button type="button" class="marketing-secondary" @click="showCoupon = false">Cancel</button>
                        <button type="submit" class="marketing-primary">Save coupon</button>
                    </footer>
                </form>
            </div>
            </Teleport>
        </main>
    </ErpLayout>
</template>

<style scoped>
.marketing-page {
    --marketing-green: var(--ms-primary, #079b70);
    --marketing-green-soft: var(--ms-primary-soft, #e9f8f2);
    width: 100%;
    max-width: 1600px;
    margin: 0 auto;
    padding: clamp(18px, 2.2vw, 32px);
    display: grid;
    gap: 20px;
    color: var(--foreground, #172033);
}
.marketing-hero {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
}
.marketing-breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 14px;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
}
.marketing-breadcrumb a {
    color: inherit;
    text-decoration: none;
}
.marketing-breadcrumb a:hover { color: var(--marketing-green); }
.marketing-breadcrumb strong { color: var(--foreground, #172033); }
.marketing-title {
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
}
.marketing-title-icon {
    width: 50px;
    height: 50px;
    flex: 0 0 50px;
    display: grid;
    place-items: center;
    border: 1px solid color-mix(in srgb, var(--marketing-green) 18%, white);
    border-radius: 16px;
    background: var(--marketing-green-soft);
    color: var(--marketing-green);
}
.marketing-title h1 {
    margin: 0;
    color: var(--foreground, #172033);
    font-size: clamp(24px, 2.2vw, 32px);
    font-weight: 750;
    letter-spacing: -0.04em;
}
.marketing-title p {
    margin: 5px 0 0;
    color: var(--muted-foreground, #788397);
    font-size: 13px;
    line-height: 1.5;
}
.marketing-hero-actions { display: flex; flex-wrap: wrap; gap: 9px; }
.marketing-primary, .marketing-secondary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 0 15px;
    border: 1px solid transparent;
    border-radius: 11px;
    font-size: 13px;
    font-weight: 650;
    cursor: pointer;
    transition: .15s ease;
}
.marketing-primary {
    background: var(--marketing-green);
    color: white;
    box-shadow: 0 5px 14px color-mix(in srgb, var(--marketing-green) 18%, transparent);
}
.marketing-primary:hover:not(:disabled) { filter: brightness(1.04); transform: translateY(-1px); }
.marketing-secondary {
    border-color: var(--border, #dfe5ef);
    background: var(--card, #fff);
    color: var(--foreground, #172033);
}
.marketing-secondary:hover:not(:disabled) { border-color: var(--marketing-green); color: var(--marketing-green); }
.marketing-primary:disabled, .marketing-secondary:disabled { opacity: .55; cursor: not-allowed; }
.marketing-alert {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    border: 1px solid #fecdca;
    border-radius: 12px;
    background: #fff1f0;
    color: #b42318;
    font-size: 13px;
}
.marketing-alert span { flex: 1; }
.marketing-alert button { border: 0; background: transparent; color: inherit; font-size: 20px; }
.marketing-loading { display: flex; align-items: center; gap: 9px; color: var(--muted-foreground); font-size: 12px; }
.marketing-spinner { width: 15px; height: 15px; border: 2px solid var(--marketing-green-soft); border-top-color: var(--marketing-green); border-radius: 50%; animation: marketing-spin .7s linear infinite; }
@keyframes marketing-spin { to { transform: rotate(360deg); } }
.marketing-metrics {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
}
.marketing-metric {
    display: grid;
    gap: 8px;
    min-width: 0;
    padding: 17px 18px;
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 16px;
    background: var(--card, #fff);
    box-shadow: 0 2px 8px #10204005;
    transition: box-shadow .16s ease, transform .16s ease;
}
.marketing-metric:hover { transform: translateY(-1px); box-shadow: 0 8px 20px #1020400c; }
.marketing-metric-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.marketing-metric-label, .marketing-metric-foot { color: var(--muted-foreground, #788397); font-size: 12px; }
.marketing-metric > strong { color: var(--foreground, #172033); font-size: 27px; font-weight: 750; letter-spacing: -.04em; line-height: 1.1; font-variant-numeric: tabular-nums; }
.marketing-metric-foot { font-size: 11px; }
.marketing-metric-icon {
    width: 38px; height: 38px; display: grid; place-items: center;
    border: 1px solid color-mix(in srgb, var(--marketing-green) 13%, white);
    border-radius: 13px; background: var(--marketing-green-soft); color: var(--marketing-green);
}
.metric-impressions .marketing-metric-icon { background: #eff6ff; color: #2563eb; border-color: #dbeafe; }
.metric-clicks .marketing-metric-icon { background: #f5f3ff; color: #7c3aed; border-color: #ede9fe; }
.metric-pending .marketing-metric-icon { background: #fffbeb; color: #b7791f; border-color: #fef3c7; }
.marketing-panel {
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 18px;
    background: var(--card, #fff);
    box-shadow: 0 8px 24px #10204006;
}
.marketing-panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 20px 22px;
    border-bottom: 1px solid var(--border, #e8edf4);
}
.marketing-panel-head h2 { margin: 0; color: var(--foreground, #172033); font-size: 17px; font-weight: 700; }
.marketing-panel-head p { margin: 5px 0 0; color: var(--muted-foreground, #788397); font-size: 13px; }
.marketing-count { flex: 0 0 auto; padding: 6px 9px; border-radius: 999px; background: var(--muted, #f3f5f9); color: var(--muted-foreground, #68758b); font-size: 11px; }
.marketing-toolbar { display: flex; align-items: center; gap: 12px; padding: 15px 22px; border-bottom: 1px solid var(--border, #e8edf4); }
.marketing-search {
    display: flex; align-items: center; gap: 10px; flex: 1; min-width: 180px;
    height: 42px; padding: 0 12px; border: 1px solid var(--border, #dfe5ef);
    border-radius: 11px; color: var(--muted-foreground, #788397);
}
.marketing-search input { width: 100%; min-width: 0; border: 0; outline: 0; background: transparent; color: var(--foreground, #172033); font-size: 13px; }
.marketing-filter { display: flex; align-items: center; gap: 9px; color: var(--muted-foreground, #788397); font-size: 12px; }
.marketing-filter select, .marketing-form-grid input, .marketing-form-grid select, .marketing-form-grid textarea {
    width: 100%; min-width: 0; border: 1px solid var(--border, #dfe5ef);
    border-radius: 10px; background: var(--background, #fff); color: var(--foreground, #172033);
    padding: 10px 11px; font: inherit; font-size: 13px; outline: 0;
}
.marketing-filter select { min-width: 145px; }
.marketing-table-wrap { max-width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
.marketing-table { width: 100%; min-width: 820px; border-collapse: collapse; white-space: nowrap; }
.marketing-table th {
    padding: 12px 16px; background: var(--muted, #f8fafc); color: var(--muted-foreground, #788397);
    font-size: 10px; font-weight: 700; letter-spacing: .08em; text-align: left; text-transform: uppercase;
}
.marketing-table td { padding: 14px 16px; border-top: 1px solid var(--border, #edf0f5); color: var(--foreground, #344054); font-size: 12px; }
.marketing-table tbody tr:hover { background: color-mix(in srgb, var(--muted, #f8fafc) 65%, transparent); }
.marketing-table td small { display: block; margin-top: 4px; color: var(--muted-foreground, #788397); font-size: 10px; }
.marketing-primary-text { color: var(--foreground, #172033); font-weight: 750; }
.marketing-channel { display: inline-flex; padding: 5px 8px; border-radius: 7px; background: #eef2ff; color: #4f46a5; font-size: 10px; font-weight: 700; text-transform: capitalize; }
.marketing-status { display: inline-flex; align-items: center; gap: 6px; padding: 5px 8px; border-radius: 999px; background: var(--muted, #f3f5f9); color: var(--muted-foreground, #68758b); font-size: 10px; font-weight: 750; text-transform: capitalize; }
.marketing-status > span { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
.marketing-status-active, .marketing-status-configured, .marketing-status-delivered { background: #dcfce7; color: #166534; }
.marketing-status-draft, .marketing-status-scheduled, .marketing-status-pending { background: #fff4d6; color: #935c00; }
.marketing-status-paused, .marketing-status-processing { background: #e8f2ff; color: #2458b8; }
.marketing-status-completed { background: #e0f2fe; color: #075985; }
.marketing-status-archived, .marketing-status-inactive { background: #f1f5f9; color: #64748b; }
.marketing-status-failed, .marketing-status-skipped, .marketing-status-revoked { background: #feeceb; color: #b42318; }
.marketing-row-actions { display: flex; gap: 6px; }
.marketing-row-actions button { padding: 6px 9px; border: 1px solid var(--border, #e1e6ef); border-radius: 8px; background: var(--card, #fff); color: var(--foreground, #475467); font-size: 11px; font-weight: 650; cursor: pointer; }
.marketing-row-actions button:hover { border-color: var(--marketing-green); color: var(--marketing-green); }
.marketing-row-actions button.is-danger { border-color: #fee2e2; color: #b42318; }
.marketing-row-actions button.is-danger:hover { background: #fff1f0; border-color: #fecaca; }
.marketing-empty { height: 150px; text-align: center; color: var(--muted-foreground, #788397) !important; }
.marketing-empty > * { display: block; margin: 5px auto; }
.marketing-empty strong { color: var(--foreground, #344054); font-size: 13px; }
.marketing-empty span { font-size: 11px; }
.marketing-inline-create { margin-top: 9px !important; padding: 7px 11px; border-radius: 8px; background: var(--marketing-green); color: white; font-size: 11px; font-weight: 700; }
.marketing-panel-foot { padding: 12px 20px; border-top: 1px solid var(--border, #e8edf4); color: var(--muted-foreground, #788397); font-size: 11px; }
.measurement-content { display: grid; gap: 14px; padding: 18px 20px 20px; }
.measurement-providers { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
.measurement-provider { display: grid; gap: 8px; min-width: 0; padding: 13px 14px; border: 1px solid var(--border, #e2e8f0); border-radius: 11px; background: var(--card, #fff); }
.measurement-provider-name { color: var(--muted-foreground, #788397); font-size: 11px; }
.measurement-provider strong { display: inline-flex; align-items: center; gap: 6px; font-size: 11px; }
.measurement-provider strong.is-configured { color: #067647; }
.measurement-provider strong.needs-config { color: #b7791f; }
.measurement-dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.measurement-outbox { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 9px; }
.measurement-status { display: grid; gap: 5px; padding: 11px 12px; border-radius: 10px; background: var(--muted, #f8fafc); }
.measurement-status span { color: var(--muted-foreground, #788397); font-size: 11px; }
.measurement-status strong { color: var(--foreground, #172033); font-size: 20px; font-weight: 750; }
.measurement-foot { margin: 0; color: var(--muted-foreground, #788397); font-size: 11px; line-height: 1.6; }
.marketing-overlay { --marketing-green: var(--ms-primary, #079b70); --marketing-green-soft: var(--ms-primary-soft, #e9f8f2); position: fixed; inset: 0; z-index: 12000; display: flex; align-items: center; justify-content: center; padding: clamp(12px, 3vw, 36px); background: rgba(15, 23, 42, .58); backdrop-filter: blur(8px); }
.marketing-dialog { width: min(760px, 100%); max-height: min(90dvh, 920px); min-height: 0; display: flex; flex-direction: column; overflow: hidden; border: 1px solid var(--border, #e5eaf0); border-radius: 20px; background: var(--card, #fff); box-shadow: 0 30px 100px rgba(2, 8, 23, .30); }
.marketing-dialog-compact { width: min(700px, 100%); }
.marketing-dialog-head { flex: 0 0 auto; display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; padding: 22px 26px; border-bottom: 1px solid var(--border, #e8edf4); background: linear-gradient(135deg, #fff, #f7fbf9); }
.marketing-eyebrow { color: var(--marketing-green); font-size: 9px; font-weight: 800; letter-spacing: .14em; }
.marketing-dialog-head h2 { margin: 5px 0 0; color: var(--foreground, #172033); font-size: 21px; font-weight: 750; }
.marketing-dialog-head p { margin: 5px 0 0; color: var(--muted-foreground, #788397); font-size: 12px; }
.marketing-close { width: 34px; height: 34px; border: 1px solid var(--border, #dfe5ef); border-radius: 10px; background: var(--card, #fff); color: var(--foreground, #172033); font-size: 22px; }
.marketing-dialog-body { flex: 1 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain; scrollbar-gutter: stable; padding: 22px 26px; }
.marketing-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
.marketing-form-grid label { display: grid; gap: 7px; color: var(--foreground, #344054); font-size: 12px; font-weight: 650; }
.marketing-form-grid .marketing-form-wide { grid-column: 1 / -1; }
.marketing-form-grid textarea { resize: vertical; }
.marketing-form-grid .marketing-check { display: flex; align-items: center; gap: 9px; }
.marketing-form-grid .marketing-check input { width: 16px; height: 16px; accent-color: var(--marketing-green); }
.marketing-dialog-footer { flex: 0 0 auto; display: flex; justify-content: flex-end; gap: 9px; padding: 15px 26px; border-top: 1px solid var(--border, #e8edf4); background: var(--card, #fff); box-shadow: 0 -8px 22px rgba(15,23,42,.035); }
@media (max-width: 1100px) {
    .marketing-metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .measurement-providers { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .measurement-outbox { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (max-width: 680px) {
    .marketing-page { padding: 16px 12px 24px; gap: 15px; }
    .marketing-hero { align-items: flex-start; flex-direction: column; gap: 15px; }
    .marketing-title { align-items: flex-start; gap: 11px; }
    .marketing-title-icon { width: 44px; height: 44px; flex-basis: 44px; border-radius: 13px; }
    .marketing-title h1 { font-size: 21px; }
    .marketing-title p { font-size: 12px; }
    .marketing-hero-actions { width: 100%; }
    .marketing-hero-actions > button { flex: 1; }
    .marketing-metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
    .marketing-metric { padding: 13px; }
    .marketing-metric > strong { font-size: 22px; }
    .marketing-metric-label { font-size: 11px; }
    .marketing-metric-foot { font-size: 10px; }
    .marketing-panel-head { align-items: flex-start; flex-direction: column; padding: 16px 15px; }
    .marketing-toolbar { align-items: stretch; flex-direction: column; padding: 14px 15px; }
    .marketing-search { width: 100%; }
    .marketing-filter { justify-content: space-between; }
    .marketing-filter select { flex: 1; }
    .marketing-table { min-width: 760px; }
    .measurement-content { padding: 14px; }
    .measurement-providers { grid-template-columns: minmax(0, 1fr); }
    .measurement-outbox { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .marketing-dialog-head, .marketing-dialog-body { padding: 16px; }
    .marketing-form-grid { grid-template-columns: minmax(0, 1fr); }
    .marketing-form-grid .marketing-form-wide { grid-column: auto; }
    .marketing-dialog-footer { padding: 13px 16px; }
}
:global(html[data-theme='dark']) .marketing-page { color: var(--ms-text-body); }
:global(html[data-theme='dark']) .marketing-title h1,
:global(html[data-theme='dark']) .marketing-panel-head h2,
:global(html[data-theme='dark']) .marketing-metric > strong,
:global(html[data-theme='dark']) .marketing-primary-text,
:global(html[data-theme='dark']) .marketing-dialog-head h2 { color: var(--ms-text-heading); }
:global(html[data-theme='dark']) .marketing-panel,
:global(html[data-theme='dark']) .marketing-metric,
:global(html[data-theme='dark']) .marketing-dialog,
:global(html[data-theme='dark']) .measurement-provider { background: var(--ms-surface); border-color: var(--ms-border); }
:global(html[data-theme='dark']) .marketing-table th,
:global(html[data-theme='dark']) .measurement-status { background: var(--ms-surface-muted); color: var(--ms-text-body); }
:global(html[data-theme='dark']) .marketing-table td,
:global(html[data-theme='dark']) .measurement-status strong { color: var(--ms-text-body); }
:global(html[data-theme='dark']) .marketing-search,
:global(html[data-theme='dark']) .marketing-filter select,
:global(html[data-theme='dark']) .marketing-form-grid input,
:global(html[data-theme='dark']) .marketing-form-grid select,
:global(html[data-theme='dark']) .marketing-form-grid textarea { background: var(--ms-surface); border-color: var(--ms-border); color: var(--ms-text-body); }

/* Marketing SweetAlert2 notifications and confirmation dialogs */
:global(.swal2-container) { z-index: 32000 !important; }
:global(.swal2-container.swal2-top-end) { padding: max(14px, env(safe-area-inset-top)) max(14px, env(safe-area-inset-right)) 14px 14px !important; }
:global(.madina-marketing-toast) { width: min(420px, calc(100vw - 28px)) !important; border: 1px solid #e4eaf0 !important; border-radius: 14px !important; box-shadow: 0 16px 42px rgba(15,23,42,.20) !important; padding: 13px 16px !important; }
:global(.madina-marketing-toast .swal2-title) { margin: 0 !important; color: #172033 !important; font-size: 13px !important; font-weight: 650 !important; line-height: 1.5 !important; text-align: left !important; }
:global(.madina-marketing-confirm) { width: min(440px, calc(100vw - 28px)) !important; padding: 26px 24px 22px !important; border: 1px solid #e4eaf0 !important; border-radius: 20px !important; box-shadow: 0 24px 70px rgba(15,23,42,.24) !important; }
:global(.madina-marketing-confirm .swal2-title) { color: #172033 !important; font-size: 19px !important; font-weight: 800 !important; }
:global(.madina-marketing-confirm .swal2-html-container) { color: #64748b !important; font-size: 13px !important; line-height: 1.6 !important; }
:global(.madina-marketing-confirm-primary), :global(.madina-marketing-confirm-cancel) { min-height: 40px !important; padding: 0 18px !important; border: 0 !important; border-radius: 10px !important; font-size: 13px !important; font-weight: 750 !important; }
:global(.madina-marketing-confirm-primary) { background: #079866 !important; color: #fff !important; }
:global(.madina-marketing-confirm-cancel) { background: #eef2f6 !important; color: #344054 !important; }
@media (max-width: 680px) {
    .marketing-overlay { padding: 10px; }
    .marketing-dialog, .marketing-dialog-compact { width: 100%; max-height: calc(100dvh - 20px); border-radius: 16px; }
    .marketing-dialog-head { padding: 17px 18px; }
    .marketing-dialog-body { padding: 18px; }
    .marketing-dialog-footer { padding: 13px 18px; }
}
</style>
