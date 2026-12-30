<script setup lang="ts">
import Swal from 'sweetalert2';
import { computed, onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

type SeoPage = {
    id: number;
    title: string;
    slug: string;
    status: 'draft' | 'published' | 'scheduled' | 'archived';
    published_at: string | null;
    updated_at: string | null;
    meta_title: string | null;
    meta_description: string | null;
    canonical_url: string | null;
    robots_index: boolean;
    robots_follow: boolean;
};

type SeoStats = {
    total_pages: number;
    published_pages: number;
    public_pages: number;
    indexable_pages: number;
    noindex_pages: number;
    missing_titles: number;
    missing_descriptions: number;
    last_updated_at: string | null;
};

const emptyStats: SeoStats = {
    total_pages: 0,
    published_pages: 0,
    public_pages: 0,
    indexable_pages: 0,
    noindex_pages: 0,
    missing_titles: 0,
    missing_descriptions: 0,
    last_updated_at: null,
};

const pages = ref<SeoPage[]>([]);
const stats = ref<SeoStats>({ ...emptyStats });
const loading = ref(false);
const error = ref('');
const search = ref('');
const statusFilter = ref('all');
const lastLoadedAt = ref<Date | null>(null);
const pagination = ref({ current_page: 1, last_page: 1, from: 0 as number | null, to: 0 as number | null, total: 0 });
let activeRequest = 0;
let searchTimer: ReturnType<typeof setTimeout> | undefined;

const csrf = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

async function load(): Promise<void> {
    const requestId = ++activeRequest;
    loading.value = true;
    error.value = '';

    try {
        const params = new URLSearchParams({ per_page: '100', page: String(pagination.value.current_page) });
        if (search.value.trim()) params.set('search', search.value.trim());
        if (statusFilter.value !== 'all') params.set('status', statusFilter.value);

        const response = await fetch(`/api/v1/backend/seo/overview?${params.toString()}`, {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf(),
            },
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(result.message || 'SEO data could not be loaded.');
        }

        if (requestId !== activeRequest) return;
        stats.value = { ...emptyStats, ...(result.stats ?? {}) };
        pages.value = result.pages?.data ?? [];
        pagination.value = {
            current_page: Number(result.pages?.meta?.current_page ?? 1),
            last_page: Number(result.pages?.meta?.last_page ?? 1),
            from: result.pages?.meta?.from ?? 0,
            to: result.pages?.meta?.to ?? 0,
            total: Number(result.pages?.meta?.total ?? 0),
        };
        lastLoadedAt.value = new Date();
    } catch (exception) {
        if (requestId === activeRequest) {
            error.value = exception instanceof Error ? exception.message : 'SEO data could not be loaded.';
        }
    } finally {
        if (requestId === activeRequest) loading.value = false;
    }
}

const filteredCount = computed(() => pages.value.length);
const metadataHealth = computed(() => {
    const checks = stats.value.public_pages * 2;
    if (!checks) return 100;
    const issues = stats.value.missing_titles + stats.value.missing_descriptions;
    return Math.max(0, Math.round(((checks - issues) / checks) * 100));
});

function pageUrl(page: SeoPage): string {
    const reserved = new Set([
        'backend', 'api', 'up', 'images', 'storage', 'build', 'assets', 'fonts',
        'products', 'cart', 'checkout', 'account', 'shop', 'pages', 'order-success',
        'flash-sales', 'login', 'logout', 'register', 'customer', 'dashboard',
        'content', 'seo', 'marketing', 'analytics', 'reports', 'product-categories',
        'brands', 'units', 'attributes', 'sales-crm', 'b2b', 'pricing', 'customers',
        'orders', 'sales-returns', 'shipping-delivery', 'warranty-service', 'payments',
        'procurement', 'finance', 'inventory', 'locations', 'developer', 'settings', 'users',
    ]);
    return reserved.has(page.slug.toLowerCase()) ? `/pages/${page.slug}` : `/${page.slug}`;
}

function statusLabel(status: SeoPage['status']): string {
    return status.charAt(0).toUpperCase() + status.slice(1);
}

function goToPage(page: number): void {
    if (page < 1 || page > pagination.value.last_page || page === pagination.value.current_page) return;
    pagination.value.current_page = page;
    void load();
}

watch([search, statusFilter], () => {
    pagination.value.current_page = 1;
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => void load(), 250);
});

onMounted(load);

const websiteToast = Swal.mixin({
  toast: true,
  position: 'top-end',
  showConfirmButton: false,
  timer: 4500,
  timerProgressBar: true,
  background: '#ffffff',
  color: '#172033',
  customClass: { popup: 'madina-website-toast' },
});

// Website Management feedback is presented as global SweetAlert2 toasts.
watch(error, (message) => {
  if (message) {
    void websiteToast.fire({ icon: 'error', title: message });
  }
});
</script>

<template>
    <ErpLayout>
        <div class="seo-page order-master-page">
            <header class="wm-page-heading">
                <div class="wm-heading-left">
                    <nav class="wm-breadcrumb" aria-label="Breadcrumb">
                        <span>Workspace</span><span aria-hidden="true">›</span>
                        <span>Website Management</span><span aria-hidden="true">›</span>
                        <strong>SEO Management</strong>
                    </nav>
                    <div class="wm-heading-row">
                        <span class="wm-heading-icon"><Icon name="seo" :size="20" /></span>
                        <div class="wm-heading-copy">
                            <h1>SEO Management</h1>
                            <p>Monitor search visibility, crawl resources and page-level metadata.</p>
                        </div>
                    </div>
                </div>
                <div class="seo-heading-actions">
                    <button class="seo-button seo-button-secondary" type="button" :disabled="loading" @click="load">
                        <Icon name="refresh-cw" :size="15" :class="{ 'seo-spin': loading }" />
                        Refresh audit
                    </button>
                    <Link href="/backend/content/pages" class="seo-button seo-button-primary">
                        <Icon name="file-edit" :size="16" />
                        Manage page SEO
                    </Link>
                </div>
            </header>

            <div v-if="false" class="seo-alert seo-alert-error" role="alert">
                <Icon name="alert-circle" :size="18" />
                <span>{{ error }}</span>
                <button type="button" @click="load">Try again</button>
            </div>

            <section class="seo-overview-grid" aria-label="SEO overview">
                <article class="seo-stat-card">
                    <span class="seo-stat-icon green"><Icon name="world" :size="18" /></span>
                    <div><p>Indexable pages</p><strong>{{ stats.indexable_pages }}</strong><small>Eligible for sitemap inclusion</small></div>
                </article>
                <article class="seo-stat-card">
                    <span class="seo-stat-icon blue"><Icon name="file-text" :size="18" /></span>
                    <div><p>Published pages</p><strong>{{ stats.published_pages }}</strong><small>{{ stats.total_pages }} total CMS pages</small></div>
                </article>
                <article class="seo-stat-card">
                    <span class="seo-stat-icon amber"><Icon name="alert-triangle" :size="18" /></span>
                    <div><p>Missing metadata</p><strong>{{ stats.missing_titles + stats.missing_descriptions }}</strong><small>{{ stats.missing_titles }} titles · {{ stats.missing_descriptions }} descriptions</small></div>
                </article>
                <article class="seo-stat-card">
                    <span class="seo-stat-icon slate"><Icon name="eye-off" :size="18" /></span>
                    <div><p>No-index pages</p><strong>{{ stats.noindex_pages }}</strong><small>Excluded from the XML sitemap</small></div>
                </article>
            </section>

            <section class="seo-health-panel">
                <div class="seo-health-copy">
                    <span class="seo-eyebrow">ON-PAGE SEO HEALTH</span>
                    <h2>Metadata coverage</h2>
                    <p>Coverage is calculated from published pages with a meta title and meta description.</p>
                </div>
                <div class="seo-health-meter" :aria-label="`${metadataHealth}% metadata coverage`">
                    <div class="seo-health-value">{{ metadataHealth }}<small>%</small></div>
                    <div class="seo-progress"><span :style="{ width: `${metadataHealth}%` }"></span></div>
                    <small>{{ stats.missing_titles }} title gaps · {{ stats.missing_descriptions }} description gaps</small>
                </div>
            </section>

            <section class="seo-resource-grid" aria-label="Public crawl resources">
                <article class="seo-resource-card">
                    <div class="seo-resource-head">
                        <span class="seo-resource-icon"><Icon name="file-code" :size="19" /></span>
                        <span class="seo-live-label"><i></i> Public</span>
                    </div>
                    <h2>XML Sitemap</h2>
                    <p>Lists published, indexable CMS pages and eligible active products for search engine discovery.</p>
                    <a href="/sitemap.xml" target="_blank" rel="noopener noreferrer" class="seo-resource-link">
                        Open sitemap <Icon name="external-link" :size="14" />
                    </a>
                </article>
                <article class="seo-resource-card">
                    <div class="seo-resource-head">
                        <span class="seo-resource-icon"><Icon name="shield-check" :size="19" /></span>
                        <span class="seo-live-label"><i></i> Public</span>
                    </div>
                    <h2>Robots.txt</h2>
                    <p>Review crawler access rules and the sitemap discovery URL served by Laravel.</p>
                    <a href="/robots.txt" target="_blank" rel="noopener noreferrer" class="seo-resource-link">
                        Open robots.txt <Icon name="external-link" :size="14" />
                    </a>
                </article>
                <article class="seo-resource-card seo-resource-card-accent">
                    <div class="seo-resource-head">
                        <span class="seo-resource-icon"><Icon name="search-check" :size="19" /></span>
                        <span class="seo-resource-label">Page-level controls</span>
                    </div>
                    <h2>Search metadata</h2>
                    <p>Manage titles, descriptions, canonical URLs and index/follow directives from the CMS page editor.</p>
                    <Link href="/backend/content/pages" class="seo-resource-link">
                        Review content pages <Icon name="arrow-right" :size="14" />
                    </Link>
                </article>
            </section>

            <section class="seo-pages-panel">
                <div class="seo-panel-heading">
                    <div>
                        <span class="seo-eyebrow">CONTENT AUDIT</span>
                        <h2>Page metadata audit</h2>
                        <p>Review metadata coverage and open a page in the CMS editor to make corrections.</p>
                    </div>
                    <span class="seo-record-count">{{ filteredCount }} shown</span>
                </div>

                <div class="seo-filters">
                    <label class="seo-search">
                        <Icon name="search" :size="17" />
                        <input v-model="search" type="search" placeholder="Search page title, slug or meta title..." />
                    </label>
                    <select v-model="statusFilter" aria-label="Filter by page status">
                        <option value="all">All statuses</option>
                        <option value="published">Published</option>
                        <option value="scheduled">Scheduled</option>
                        <option value="draft">Draft</option>
                        <option value="archived">Archived</option>
                    </select>
                    <button class="seo-button seo-button-secondary seo-filter-refresh" type="button" :disabled="loading" @click="load">
                        <Icon name="refresh-cw" :size="14" /> Refresh
                    </button>
                </div>

                <div v-if="loading && !pages.length" class="seo-loading">
                    <span class="seo-loader"></span> Loading page metadata…
                </div>
                <div v-else-if="!pages.length" class="seo-empty">
                    <span><Icon name="list-search" :size="23" /></span>
                    <strong>{{ search || statusFilter !== 'all' ? 'No matching pages' : 'No CMS pages yet' }}</strong>
                    <p>{{ search || statusFilter !== 'all' ? 'Try another search or status filter.' : 'Create a content page to begin reviewing on-page SEO.' }}</p>
                    <Link href="/backend/content/pages" class="seo-button seo-button-primary">Open Content Pages</Link>
                </div>
                <div v-else class="seo-table-wrap">
                    <table class="seo-table">
                        <thead>
                            <tr>
                                <th>Page</th>
                                <th>Meta title</th>
                                <th>Meta description</th>
                                <th>Canonical</th>
                                <th>Indexing</th>
                                <th>Status</th>
                                <th><span class="sr-only">Action</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="page in pages" :key="page.id">
                                <td>
                                    <strong>{{ page.title }}</strong>
                                    <a :href="pageUrl(page)" target="_blank" rel="noopener noreferrer" class="seo-page-url">{{ pageUrl(page) }}</a>
                                </td>
                                <td>
                                    <span v-if="page.meta_title" class="seo-present">{{ page.meta_title }}</span>
                                    <span v-else class="seo-missing"><Icon name="alert-circle" :size="13" /> Missing</span>
                                </td>
                                <td>
                                    <span v-if="page.meta_description" class="seo-present seo-description">{{ page.meta_description }}</span>
                                    <span v-else class="seo-missing"><Icon name="alert-circle" :size="13" /> Missing</span>
                                </td>
                                <td>
                                    <a v-if="page.canonical_url" :href="page.canonical_url" target="_blank" rel="noopener noreferrer" class="seo-canonical-link">Custom URL <Icon name="external-link" :size="11" /></a>
                                    <span v-else class="seo-default-canonical">Default URL</span>
                                </td>
                                <td>
                                    <span class="seo-index-badge" :class="page.robots_index ? 'is-index' : 'is-noindex'">
                                        {{ page.robots_index ? 'Index' : 'No index' }}
                                    </span>
                                    <small class="seo-follow-label">{{ page.robots_follow ? 'Follow' : 'No follow' }}</small>
                                </td>
                                <td><span class="seo-status" :class="`status-${page.status}`">{{ statusLabel(page.status) }}</span></td>
                                <td><Link href="/backend/content/pages" class="seo-edit-button">Manage <Icon name="arrow-up-right" :size="13" /></Link></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <footer class="seo-panel-footer">
                    <span>Showing {{ pagination.from ?? 0 }}–{{ pagination.to ?? 0 }} of {{ pagination.total }} matching pages<span v-if="lastLoadedAt"> · Checked {{ lastLoadedAt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}</span></span>
                    <div v-if="pagination.last_page > 1" class="seo-pagination" aria-label="Page navigation">
                        <button type="button" :disabled="pagination.current_page <= 1 || loading" @click="goToPage(pagination.current_page - 1)">Previous</button>
                        <span>Page {{ pagination.current_page }} of {{ pagination.last_page }}</span>
                        <button type="button" :disabled="pagination.current_page >= pagination.last_page || loading" @click="goToPage(pagination.current_page + 1)">Next</button>
                    </div>
                </footer>
            </section>
        </div>
    </ErpLayout>
</template>

<style scoped>
.seo-page { min-width: 0; display: grid; gap: 20px; color: #172536; }
.wm-page-heading { display:flex; align-items:center; justify-content:space-between; gap:24px; width:100%; min-width:0; margin:0; padding:4px 0 0; }
.wm-heading-left { display:grid; gap:14px; min-width:0; }
.wm-breadcrumb { display:flex; align-items:center; flex-wrap:wrap; gap:9px; color:#89939f; font-size:12px; line-height:1.4; font-weight:600; }
.wm-breadcrumb strong { color:#596575; font-weight:700; }
.wm-heading-row { display:flex; align-items:center; gap:14px; min-width:0; }
.wm-heading-icon { display:grid; place-items:center; flex:0 0 50px; width:50px; height:50px; border:1px solid #d8eee5; border-radius:14px; color:#079866; background:#eaf8f2; }
.wm-heading-copy { min-width:0; }
.wm-heading-copy h1 { margin:0 0 5px; color:#172536; font-size:clamp(23px,2vw,29px); line-height:1.16; font-weight:760; letter-spacing:-.045em; }
.wm-heading-copy p { margin:0; color:#788493; font-size:14px; line-height:1.5; }
.seo-heading-actions { display:flex; align-items:center; gap:9px; flex:none; }
.seo-button { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:42px; padding:0 14px; border:1px solid #e0e8e6; border-radius:11px; font-size:12px; font-weight:700; text-decoration:none; cursor:pointer; transition:transform .18s ease,background .18s ease,border-color .18s ease,box-shadow .18s ease; }
.seo-button:disabled { opacity:.55; cursor:wait; }
.seo-button-secondary { color:#536171; background:#fff; }
.seo-button-secondary:hover:not(:disabled) { border-color:#b8d9cc; background:#f7fcfa; transform:translateY(-1px); }
.seo-button-primary { color:#fff; border-color:#079866; background:#079866; box-shadow:0 5px 13px rgba(7,152,102,.14); }
.seo-button-primary:hover { background:#087e57; transform:translateY(-1px); box-shadow:0 8px 18px rgba(7,126,87,.2); }
.seo-overview-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:14px; }
.seo-stat-card { display:flex; align-items:flex-start; gap:13px; min-width:0; padding:18px; border:1px solid #e5eceb; border-radius:16px; background:#fff; box-shadow:0 5px 18px rgba(15,23,42,.025); }
.seo-stat-icon { display:grid; place-items:center; flex:none; width:39px; height:39px; border-radius:12px; }
.seo-stat-icon.green { color:#078b62; background:#e9f8f1; }
.seo-stat-icon.blue { color:#2563eb; background:#eff6ff; }
.seo-stat-icon.amber { color:#b7791f; background:#fff7e6; }
.seo-stat-icon.slate { color:#64748b; background:#f1f5f9; }
.seo-stat-card p { margin:1px 0 5px; color:#788493; font-size:12px; font-weight:650; }
.seo-stat-card strong { display:block; color:#172536; font-size:27px; line-height:1.1; font-weight:760; letter-spacing:-.04em; }
.seo-stat-card small { display:block; margin-top:7px; color:#98a2ae; font-size:10px; line-height:1.4; }
.seo-health-panel { display:flex; align-items:center; justify-content:space-between; gap:24px; padding:20px 22px; border:1px solid #dcece5; border-radius:17px; background:linear-gradient(115deg,#f4fbf7,#fff 72%); }
.seo-eyebrow { color:#07966a; font-size:10px; font-weight:800; letter-spacing:.11em; }
.seo-health-copy h2,.seo-panel-heading h2 { margin:5px 0 4px; color:#172536; font-size:17px; font-weight:750; letter-spacing:-.025em; }
.seo-health-copy p,.seo-panel-heading p { margin:0; color:#84909d; font-size:12px; line-height:1.55; }
.seo-health-meter { width:min(350px,42%); }
.seo-health-value { margin-bottom:8px; color:#078b62; font-size:24px; font-weight:780; letter-spacing:-.04em; }
.seo-health-value small { margin-left:2px; font-size:13px; }
.seo-progress { height:7px; overflow:hidden; border-radius:99px; background:#e3eee8; }
.seo-progress span { display:block; height:100%; border-radius:inherit; background:linear-gradient(90deg,#079866,#32bd8b); transition:width .25s ease; }
.seo-health-meter > small { display:block; margin-top:7px; color:#89949e; font-size:10px; }
.seo-resource-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; }
.seo-resource-card { min-height:190px; padding:19px; border:1px solid #e5eceb; border-radius:16px; background:#fff; box-shadow:0 5px 18px rgba(15,23,42,.025); transition:transform .2s ease,border-color .2s ease,box-shadow .2s ease; }
.seo-resource-card:hover { transform:translateY(-2px); border-color:#c6e4d8; box-shadow:0 12px 24px rgba(15,65,48,.07); }
.seo-resource-card-accent { background:linear-gradient(145deg,#f5fbf8,#fff 75%); border-color:#dcece5; }
.seo-resource-head { display:flex; align-items:center; justify-content:space-between; gap:10px; }
.seo-resource-icon { display:grid; place-items:center; width:39px; height:39px; border:1px solid #dcefe6; border-radius:12px; color:#078b62; background:#effaf5; }
.seo-live-label { display:inline-flex; align-items:center; gap:6px; color:#15956b; font-size:10px; font-weight:700; }
.seo-live-label i { width:6px; height:6px; border-radius:50%; background:#16a36f; box-shadow:0 0 0 3px #e7f7ef; }
.seo-resource-label { color:#87939f; font-size:10px; font-weight:700; }
.seo-resource-card h2 { margin:13px 0 6px; color:#172536; font-size:16px; font-weight:750; letter-spacing:-.02em; }
.seo-resource-card p { min-height:42px; margin:0 0 12px; color:#7d8996; font-size:12px; line-height:1.6; }
.seo-resource-link { display:inline-flex; align-items:center; gap:6px; color:#078b62; font-size:12px; font-weight:750; text-decoration:none; transition:gap .18s ease,color .18s ease; }
.seo-resource-link:hover { gap:10px; color:#056344; }
.seo-pages-panel { overflow:hidden; border:1px solid #e5eceb; border-radius:17px; background:#fff; box-shadow:0 5px 18px rgba(15,23,42,.025); }
.seo-panel-heading { display:flex; align-items:center; justify-content:space-between; gap:16px; padding:20px 21px 16px; }
.seo-record-count { flex:none; padding:7px 10px; border:1px solid #e1eee8; border-radius:99px; color:#078b62; background:#f4fbf7; font-size:10px; font-weight:750; }
.seo-filters { display:flex; align-items:center; gap:10px; padding:0 21px 16px; border-bottom:1px solid #edf1f0; }
.seo-search { display:flex; align-items:center; gap:9px; flex:1; min-width:180px; height:42px; padding:0 12px; border:1px solid #e2e9e7; border-radius:10px; color:#8b98a5; background:#fff; }
.seo-search:focus-within { border-color:#8acdb2; box-shadow:0 0 0 3px rgba(16,185,129,.09); }
.seo-search input { width:100%; min-width:0; border:0; outline:0; color:#273746; background:transparent; font:inherit; font-size:12px; }
.seo-search input::placeholder { color:#a0aab4; }
.seo-filters select { min-width:145px; height:42px; padding:0 12px; border:1px solid #e2e9e7; border-radius:10px; color:#536171; background:#fff; font-size:12px; font-weight:600; }
.seo-filter-refresh { min-height:42px; }
.seo-table-wrap { overflow-x:auto; }
.seo-table { width:100%; border-collapse:collapse; text-align:left; }
.seo-table th { padding:12px 14px; color:#87939f; background:#f7f9fa; font-size:9px; font-weight:800; letter-spacing:.07em; text-transform:uppercase; white-space:nowrap; }
.seo-table th:first-child,.seo-table td:first-child { padding-left:21px; }
.seo-table td { max-width:250px; padding:14px; border-top:1px solid #edf1f0; color:#536171; font-size:11px; vertical-align:middle; }
.seo-table td strong { display:block; overflow:hidden; color:#263646; font-size:12px; font-weight:700; text-overflow:ellipsis; white-space:nowrap; }
.seo-page-url { display:block; margin-top:4px; overflow:hidden; color:#91a09e; font-size:10px; text-decoration:none; text-overflow:ellipsis; white-space:nowrap; }
.seo-page-url:hover { color:#078b62; }
.seo-present { display:-webkit-box; overflow:hidden; color:#586776; line-height:1.5; -webkit-box-orient:vertical; -webkit-line-clamp:2; }
.seo-description { max-width:260px; }
.seo-canonical-link { display:inline-flex; align-items:center; gap:4px; color:#087f5b; font-size:10px; font-weight:700; text-decoration:none; }
.seo-canonical-link:hover { text-decoration:underline; }
.seo-default-canonical { color:#98a2ad; font-size:10px; }
.seo-missing { display:inline-flex; align-items:center; gap:4px; color:#c27a20; font-size:10px; font-weight:700; }
.seo-index-badge,.seo-status { display:inline-flex; align-items:center; padding:5px 8px; border-radius:7px; font-size:9px; font-weight:750; white-space:nowrap; }
.seo-index-badge.is-index { color:#0b8a61; background:#eaf8f1; }
.seo-index-badge.is-noindex { color:#a16207; background:#fff7e6; }
.seo-follow-label { display:block; margin-top:4px; color:#98a2ad; font-size:9px; }
.seo-status.status-published { color:#0b8a61; background:#eaf8f1; }
.seo-status.status-draft { color:#64748b; background:#f1f5f9; }
.seo-status.status-scheduled { color:#2563eb; background:#eff6ff; }
.seo-status.status-archived { color:#a16207; background:#fff7e6; }
.seo-edit-button { display:inline-flex; align-items:center; gap:4px; padding:7px 9px; border:1px solid #e1e9e6; border-radius:8px; color:#087f5b; background:#fff; font-size:10px; font-weight:750; cursor:pointer; transition:background .18s,border-color .18s; }
.seo-edit-button:hover { border-color:#b9ddce; background:#f0faf5; }
.seo-panel-footer { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:11px 21px; border-top:1px solid #edf1f0; color:#9aa4ae; font-size:10px; }
.seo-pagination { display:flex; align-items:center; gap:9px; }
.seo-pagination button { padding:6px 9px; border:1px solid #e2e9e7; border-radius:7px; color:#087f5b; background:#fff; font-size:10px; font-weight:700; cursor:pointer; }
.seo-pagination button:hover:not(:disabled) { background:#f0faf5; border-color:#b9ddce; }
.seo-pagination button:disabled { opacity:.4; cursor:not-allowed; }
.seo-pagination span { color:#7e8b97; font-weight:650; }
.seo-loading,.seo-empty { display:flex; align-items:center; justify-content:center; flex-direction:column; gap:9px; padding:38px 18px; color:#82909d; font-size:12px; }
.seo-empty > span { display:grid; place-items:center; width:48px; height:48px; border-radius:14px; color:#078b62; background:#edf9f3; }
.seo-empty strong { color:#263646; font-size:14px; }
.seo-empty p { margin:0 0 7px; text-align:center; }
.seo-loader { width:18px; height:18px; border:2px solid #d7e9e0; border-top-color:#079866; border-radius:50%; animation:seo-rotate .7s linear infinite; }
.seo-alert { display:flex; align-items:center; gap:10px; padding:12px 14px; border-radius:11px; font-size:12px; }
.seo-alert-error { border:1px solid #fecaca; color:#991b1b; background:#fef2f2; }
.seo-alert button { margin-left:auto; color:inherit; font-weight:750; text-decoration:underline; }
.seo-spin { animation:seo-rotate .8s linear infinite; }
@keyframes seo-rotate { to { transform:rotate(360deg); } }
@media (max-width:1100px) { .seo-overview-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } .seo-resource-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } .seo-resource-card-accent { grid-column:span 2; } }
@media (max-width:760px) {
 .wm-page-heading { align-items:flex-start; flex-direction:column; gap:15px; }
 .wm-heading-left { gap:11px; }
 .wm-heading-row { align-items:flex-start; gap:11px; }
 .wm-heading-icon { flex-basis:44px; width:44px; height:44px; border-radius:12px; }
 .wm-heading-copy h1 { font-size:23px; }
 .wm-heading-copy p { font-size:13px; }
 .seo-heading-actions { width:100%; }
 .seo-heading-actions .seo-button { flex:1; }
 .seo-health-panel { align-items:stretch; flex-direction:column; gap:15px; }
 .seo-health-meter { width:100%; }
 .seo-filters { flex-wrap:wrap; }
 .seo-search { flex-basis:100%; }
 .seo-filters select { flex:1; min-width:0; }
 .seo-panel-heading { align-items:flex-start; }
}
@media (max-width:560px) {
 .seo-overview-grid,.seo-resource-grid { grid-template-columns:1fr; }
 .seo-resource-card-accent { grid-column:auto; }
 .seo-stat-card { padding:15px; }
 .seo-heading-actions { flex-direction:column; align-items:stretch; }
 .seo-heading-actions .seo-button { width:100%; }
 .seo-panel-footer { align-items:flex-start; flex-direction:column; }
}
@media (prefers-reduced-motion:reduce) { *,*::before,*::after { transition:none!important; animation:none!important; } }

/* Website Management feedback pattern */
.alert, .notice, .seo-alert {
  display:flex; align-items:center; gap:10px;
  min-width:0; padding:12px 14px; margin:0 0 16px;
  border:1px solid #e2e8f0; border-radius:12px;
  font-size:13px; line-height:1.5;
}
.alert.error, .notice.error, .seo-alert-error {
  color:#b42318; background:#fff5f4; border-color:#f4d2ce;
}
.alert.success, .notice.success {
  color:#08794f; background:#effaf4; border-color:#ccebd9;
}
.alert button, .notice button, .seo-alert button {
  flex:none; margin-left:auto; border:1px solid currentColor;
  border-radius:8px; padding:6px 10px; background:transparent;
  color:inherit; font-size:12px; font-weight:700; cursor:pointer;
}
.alert button:focus-visible, .notice button:focus-visible, .seo-alert button:focus-visible {
  outline:3px solid rgba(16,185,129,.2); outline-offset:2px;
}


/* Global top-right SweetAlert2 notification styling */
:global(.swal2-container.swal2-top-end) { z-index: 21000 !important; }
:global(.madina-website-toast) {
  border: 1px solid #e5eaf0 !important;
  border-radius: 14px !important;
  box-shadow: 0 14px 38px rgba(15, 23, 42, .16) !important;
  padding: 13px 16px !important;
  font-size: 13px !important;
}
:global(.madina-website-toast .swal2-title) {
  font-size: 13px !important;
  font-weight: 650 !important;
  line-height: 1.5 !important;
  text-align: left !important;
}


/* Website Management — global SweetAlert2 notification layer */
:global(.swal2-container) {
  z-index: 32000 !important;
}
:global(.swal2-container.swal2-top-end) {
  inset: 0 0 auto auto !important;
  padding: max(14px, env(safe-area-inset-top)) max(14px, env(safe-area-inset-right)) 14px 14px !important;
}
:global(.madina-website-toast) {
  width: min(420px, calc(100vw - 28px)) !important;
  border: 1px solid #e4eaf0 !important;
  border-radius: 14px !important;
  box-shadow: 0 16px 42px rgba(15, 23, 42, .20) !important;
  padding: 13px 16px !important;
}
:global(.madina-website-toast .swal2-title) {
  margin: 0 !important;
  color: #172033 !important;
  font-size: 13px !important;
  font-weight: 650 !important;
  line-height: 1.5 !important;
  text-align: left !important;
}

</style>
