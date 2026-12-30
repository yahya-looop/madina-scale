<script setup lang="ts">
import Swal from 'sweetalert2';
import { computed, onMounted, ref, watch } from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

type PageItem = {
  key: string; id?: number; title: string; path: string; group: string; type: string;
  source: string; status?: string; published_at?: string | null; updated_at?: string | null;
  seo_ready?: boolean; manager: string; manage_url: string | null; preview_url?: string | null; description: string;
};
type Inventory = { static_pages: PageItem[]; cms_pages: PageItem[]; summary: Record<string, number> };
const inventory = ref<Inventory | null>(null);
const loading = ref(true), error = ref('');
const query = ref('');
const category = ref('all');
const source = ref('all');
const activeTab = ref<'all'|'cms'|'storefront'>('all');

async function load() {
  loading.value = true; error.value = '';
  try {
    const response = await fetch('/api/v1/backend/cms/website-inventory', {
      credentials: 'same-origin', headers: { Accept: 'application/json' },
    });
    if (!response.ok) throw new Error('Website page inventory could not be loaded.');
    inventory.value = (await response.json()).data;
  } catch (e) { error.value = (e as Error).message; }
  finally { loading.value = false; }
}
onMounted(load);

const allPages = computed(() => [
  ...(inventory.value?.static_pages ?? []),
  ...(inventory.value?.cms_pages ?? []),
]);
const filtered = computed(() => allPages.value.filter(page => {
  const term = query.value.trim().toLowerCase();
  const matchesTerm = !term || [page.title, page.path, page.description, page.manager].some(value => value?.toLowerCase().includes(term));
  const matchesCategory = category.value === 'all' || page.group === category.value;
  const matchesSource = source.value === 'all' || page.source === source.value;
  const matchesTab = activeTab.value === 'all' || (activeTab.value === 'cms' ? page.source === 'cms' : page.source !== 'cms');
  return matchesTerm && matchesCategory && matchesSource && matchesTab;
}));
const groups = [
  { value: 'all', label: 'All pages' }, { value: 'core', label: 'Core website' },
  { value: 'commerce', label: 'Commerce' }, { value: 'marketing', label: 'Marketing' },
  { value: 'company', label: 'Company' }, { value: 'support', label: 'Support' },
  { value: 'legal', label: 'Policies' }, { value: 'business', label: 'Business' },
  { value: 'account', label: 'Customer account' }, { value: 'content', label: 'CMS content' },
];
function sourceLabel(value: string) {
  return ({ cms: 'CMS editable', 'cms-route': 'CMS route', erp: 'ERP managed', workflow: 'Workflow', storefront: 'Storefront', static: 'Code managed', hybrid: 'CMS + live data' } as Record<string,string>)[value] ?? value;
}
function sourceClass(value: string) {
  return value === 'cms' ? 'green' : value === 'static' ? 'amber' : value === 'hybrid' ? 'blue' : 'slate';
}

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
    <main class="inventory-page order-master-page">
      <div class="breadcrumbs"><a href="/backend">Workspace</a><Icon name="chevron-right" :size="13"/><a href="/backend/website">Website Management</a><Icon name="chevron-right" :size="13"/> All Website Pages</div>
      <header class="page-heading">
        <div class="heading-icon"><Icon name="world" :size="23"/></div>
        <div class="heading-copy">
          <div class="eyebrow">WEBSITE STUDIO</div>
          <h1>All Website Pages</h1>
          <p>Explore every live storefront route and the content currently managed by your CMS.</p>
        </div>
        <div class="heading-actions">
          <a class="secondary-button" href="/backend/content/pages"><Icon name="file-plus" :size="16"/> Create CMS page</a>
          <a class="primary-button" href="/backend/website/homepage"><Icon name="layout-dashboard" :size="16"/> Open builder</a>
        </div>
      </header>

      <div v-if="false" class="alert error" role="alert"><Icon name="alert-circle" :size="16"/>{{ error }} <button @click="load">Retry</button></div>
      <section class="stats" v-if="inventory">
        <article class="stat-card"><span>Storefront routes</span><strong>{{ inventory.summary.storefront_routes }}</strong><small>Detected from current Nuxt pages</small></article>
        <article class="stat-card"><span>CMS pages</span><strong>{{ inventory.summary.cms_pages }}</strong><small>Stored in your CMS database</small></article>
        <article class="stat-card"><span>Published CMS pages</span><strong>{{ inventory.summary.cms_published }}</strong><small>Available to public visitors</small></article>
        <article class="stat-card"><span>Code-managed pages</span><strong>{{ inventory.summary.code_managed }}</strong><small>Listed for visibility; not yet editable here</small></article>
      </section>

      <section class="workspace-card">
        <div class="workspace-top">
          <div><h2>Website page explorer</h2><p>Find where each page lives and which backend module controls it.</p></div>
          <span class="result-count">{{ filtered.length }} items</span>
        </div>
        <div class="tabs">
          <button :class="{active:activeTab==='all'}" @click="activeTab='all'">All pages <span>{{ allPages.length }}</span></button>
          <button :class="{active:activeTab==='cms'}" @click="activeTab='cms'">CMS pages <span>{{ inventory?.cms_pages.length ?? 0 }}</span></button>
          <button :class="{active:activeTab==='storefront'}" @click="activeTab='storefront'">Storefront routes <span>{{ inventory?.static_pages.length ?? 0 }}</span></button>
        </div>
        <div class="filters">
          <label class="search"><Icon name="search" :size="17"/><input v-model="query" placeholder="Search page name, URL or managing module..."/><kbd>⌘ K</kbd></label>
          <select v-model="category"><option v-for="item in groups" :key="item.value" :value="item.value">{{ item.label }}</option></select>
          <select v-model="source"><option value="all">All sources</option><option value="cms">CMS editable</option><option value="hybrid">CMS + live data</option><option value="erp">ERP managed</option><option value="workflow">Workflow</option><option value="static">Code managed</option><option value="storefront">Storefront</option></select>
        </div>
        <div v-if="loading" class="loading"><span class="spinner"></span> Discovering website pages...</div>
        <div v-else-if="!filtered.length" class="empty"><Icon name="search-x" :size="28"/><strong>No matching pages</strong><span>Try another search or filter.</span></div>
        <div v-else class="table-wrap">
          <table>
            <thead><tr><th>PAGE</th><th>URL</th><th>CONTENT SOURCE</th><th>STATUS</th><th>MANAGED IN</th><th></th></tr></thead>
            <tbody>
              <tr v-for="page in filtered" :key="page.key">
                <td><div class="page-name"><span class="page-icon"><Icon :name="page.source==='cms'?'file-text':page.group==='commerce'?'shopping-bag':page.group==='support'?'help-circle':'world'" :size="17"/></span><div><strong>{{ page.title }}</strong><small>{{ page.description }}</small></div></div></td>
                <td><code>{{ page.path }}</code></td>
                <td><span class="source-pill" :class="sourceClass(page.source)">{{ sourceLabel(page.source) }}</span></td>
                <td><span v-if="page.status" class="status-pill" :class="page.status">{{ page.status }}</span><span v-else class="status-pill neutral">Live route</span></td>
                <td><span class="manager">{{ page.manager }}</span></td>
                <td><div class="row-actions"><a v-if="page.manage_url" :href="page.manage_url" class="manage-link">Manage <Icon name="arrow-up-right" :size="13"/></a><a v-if="page.preview_url || page.path" :href="page.preview_url || page.path" target="_blank" rel="noopener" class="preview-link" :title="'Preview '+page.title"><Icon name="external-link" :size="15"/></a><span v-if="!page.manage_url" class="locked-label"><Icon name="code" :size="13"/> Source</span></div></td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="inventory-note"><Icon name="info" :size="17"/><div><strong>Know what is editable</strong><p>CMS pages can be edited in Content Pages. ERP-backed pages use their existing modules. Code-managed routes are included so you can see the complete website map; they are not falsely presented as editable CMS content.</p></div></div>
      </section>
    </main>
  </ErpLayout>
</template>

<style scoped>
.inventory-page{padding:3px 0 34px;color:#172033}.breadcrumbs{display:flex;align-items:center;gap:8px;color:#8492a6;font-size:11px;margin-bottom:22px}.breadcrumbs a{color:#718096;text-decoration:none}.breadcrumbs a:hover{color:#07834b}.page-heading{display:flex;align-items:center;gap:14px;margin-bottom:22px}.heading-icon{width:48px;height:48px;border-radius:15px;background:#e6f6ee;color:#07834b;display:grid;place-items:center;border:1px solid #ccebd9}.eyebrow{font-size:10px;letter-spacing:.14em;font-weight:850;color:#07834b}.heading-copy{flex:1}.heading-copy h1{font-size:25px;letter-spacing:-.04em;font-weight:850;margin:3px 0 4px}.heading-copy p{font-size:12px;color:#718096;margin:0}.heading-actions{display:flex;gap:8px}.primary-button,.secondary-button{display:inline-flex;align-items:center;gap:7px;padding:10px 13px;border-radius:10px;font-size:11px;font-weight:800;text-decoration:none}.primary-button{background:#07965a;color:#fff}.secondary-button{background:#fff;color:#344256;border:1px solid #dce5ed}.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:17px}.stat-card{background:#fff;border:1px solid #e3eaf1;border-radius:13px;padding:15px 17px;min-width:0}.stat-card span,.stat-card small{display:block;color:#718096;font-size:11px}.stat-card strong{display:block;font-size:25px;letter-spacing:-.04em;margin:5px 0 2px}.stat-card small{font-size:10px;color:#95a1b1}.workspace-card{background:#fff;border:1px solid #e2eaf0;border-radius:16px;overflow:hidden}.workspace-top{display:flex;align-items:center;justify-content:space-between;padding:19px 20px 14px}.workspace-top h2{font-size:15px;font-weight:850;margin:0}.workspace-top p{font-size:11px;color:#8492a6;margin:4px 0 0}.result-count{font-size:10px;font-weight:750;background:#f0f5f8;color:#607086;border-radius:20px;padding:6px 9px}.tabs{display:flex;gap:5px;padding:0 20px;border-bottom:1px solid #edf1f5}.tabs button{border:0;background:transparent;padding:11px 12px 12px;color:#718096;font-size:11px;font-weight:750;border-bottom:2px solid transparent;cursor:pointer}.tabs button.active{color:#07834b;border-bottom-color:#07834b}.tabs button span{margin-left:4px;color:#9aa6b5}.filters{display:flex;gap:9px;padding:14px 20px}.search{display:flex;align-items:center;gap:9px;flex:1;border:1px solid #dfe7ef;border-radius:9px;padding:0 11px;color:#8a98a9;min-width:150px}.search input{border:0;outline:0;flex:1;padding:10px 0;font:inherit;font-size:11px;min-width:0}.search kbd{font-size:9px;color:#98a3b1;background:#f4f6f8;border:1px solid #e8edf2;border-radius:5px;padding:3px 5px}.filters select{border:1px solid #dfe7ef;border-radius:9px;padding:0 10px;background:#fff;color:#526176;font:inherit;font-size:11px}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:850px}thead{background:#f5f8fb}th{text-align:left;color:#8492a6;font-size:9px;letter-spacing:.07em;font-weight:800;padding:12px 14px}td{padding:13px 14px;border-top:1px solid #edf1f5;font-size:11px;vertical-align:middle}.page-name{display:flex;align-items:center;gap:10px;min-width:240px}.page-icon{width:32px;height:32px;display:grid;place-items:center;border-radius:9px;background:#f0f5f8;color:#64748b;flex:none}.page-name strong,.page-name small{display:block}.page-name strong{font-size:11px;color:#253247}.page-name small{font-size:9px;color:#94a0af;margin-top:3px;max-width:310px}.table-wrap code{font-size:10px;color:#526176;background:#f5f7fa;padding:5px 7px;border-radius:6px}.source-pill,.status-pill{display:inline-flex;padding:5px 8px;border-radius:20px;font-size:9px;font-weight:800;white-space:nowrap}.source-pill.green{background:#e8f8ef;color:#087a48}.source-pill.blue{background:#eaf2ff;color:#315fa8}.source-pill.amber{background:#fff5df;color:#9a6700}.source-pill.slate{background:#f0f3f6;color:#687789}.status-pill.published{background:#e5f8ed;color:#087a48}.status-pill.draft{background:#fff5df;color:#996600}.status-pill.scheduled{background:#eaf2ff;color:#315fa8}.status-pill.neutral{background:#f0f3f6;color:#687789}.manager{font-size:10px;color:#526176}.row-actions{display:flex;align-items:center;gap:9px;white-space:nowrap}.manage-link{display:inline-flex;align-items:center;gap:3px;color:#07834b;text-decoration:none;font-size:10px;font-weight:800}.preview-link{color:#718096;display:inline-flex}.locked-label{display:inline-flex;align-items:center;gap:4px;color:#9aa5b3;font-size:9px}.inventory-note{display:flex;gap:10px;padding:14px 18px;margin:10px 18px 17px;border:1px solid #e3edf5;background:#f7fafc;border-radius:10px;color:#64748b}.inventory-note strong{display:block;font-size:10px;color:#405066}.inventory-note p{font-size:10px;line-height:1.6;margin:3px 0 0}.loading,.empty{padding:45px 20px;display:flex;align-items:center;justify-content:center;gap:10px;color:#7b8999;font-size:11px}.empty{flex-direction:column}.empty strong{color:#344256}.spinner{width:15px;height:15px;border:2px solid #dce9e2;border-top-color:#07834b;border-radius:50%;animation:spin .8s linear infinite}@keyframes spin{to{transform:rotate(360deg)}}.alert{padding:11px 13px;border-radius:9px;font-size:11px;margin-bottom:12px;display:flex;align-items:center;gap:8px}.alert.error{background:#fff1f1;color:#b42318}.alert button{margin-left:auto;border:0;background:transparent;color:inherit;font-weight:800;cursor:pointer}@media(max-width:950px){.stats{grid-template-columns:repeat(2,minmax(0,1fr))}.page-heading{align-items:flex-start;flex-wrap:wrap}.heading-actions{width:100%;margin-left:62px}}@media(max-width:650px){.stats{grid-template-columns:1fr 1fr}.filters{flex-wrap:wrap}.filters select{height:38px;flex:1}.workspace-top{align-items:flex-start}.heading-copy h1{font-size:21px}}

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
