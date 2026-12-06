<script setup lang="ts">
import { onMounted, ref } from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

type Overview = {
  pages: { total: number; published: number; draft: number; scheduled: number };
  banners: { total: number; active: number };
  media: number;
  sections: number;
  updated_at: string | null;
};
const data = ref<Overview | null>(null);
const loading = ref(true);
const error = ref('');
async function load() {
  loading.value = true;
  error.value = '';
  try {
    const response = await fetch('/api/v1/backend/cms/site-settings/overview', {
      credentials: 'same-origin', headers: { Accept: 'application/json' },
    });
    if (!response.ok) {
      const message = response.status === 403
        ? 'You do not have permission to view website analytics.'
        : response.status === 404
          ? 'The website overview endpoint is unavailable. Please refresh after the backend update.'
          : 'We could not retrieve website metrics right now. Please try again.';
      throw new Error(message);
    }
    const payload = await response.json();
    if (!payload?.data || typeof payload.data !== 'object') {
      throw new Error('The website overview returned an unexpected response. Please retry.');
    }
    data.value = payload.data as Overview;
  } catch (e) { error.value = (e as Error).message; }
  finally { loading.value = false; }
}
onMounted(load);
const cards = [
  { key: 'pages', label: 'Content pages', icon: 'file-text', href: '/backend/content/pages' },
  { key: 'banners', label: 'Banners', icon: 'images', href: '/backend/content/banners' },
  { key: 'media', label: 'Media assets', icon: 'image', href: '/backend/content/media' },
  { key: 'sections', label: 'Reusable sections', icon: 'layers', href: '/backend/content/sections' },
] as const;
</script>

<template>
  <ErpLayout>
    <div class="wm-page">
      <header class="wm-heading">
        <div>
          <div class="eyebrow">DIGITAL EXPERIENCE · CONTROL CENTER</div>
          <h1>Website Management</h1>
          <p>Manage your storefront content, homepage, navigation and brand settings from one workspace.</p>
        </div>
        <a class="primary" href="/backend/website/homepage"><Icon name="panels-top-left" :size="17"/> Edit homepage</a>
      </header>

      <div class="wm-hero">
        <div class="wm-hero-copy">
          <span class="wm-kicker"><Icon name="globe" :size="15"/> STOREFRONT CONTROL CENTER</span>
          <h2>Your website, managed in one place.</h2>
          <p>Update what customers see, review your content health and publish changes with confidence.</p>
          <div class="wm-actions">
            <a href="/backend/website/homepage" class="primary">Homepage builder <Icon name="arrow-right" :size="16"/></a>
            <a href="/backend/website/settings" class="secondary">Website settings</a>
          </div>
        </div>
        <div class="wm-hero-art"><Icon name="panels-top-left" :size="76"/></div>
      </div>

      <div v-if="error" class="notice error" role="alert">
        <span>{{ error }}</span><button type="button" @click="load">Try again</button>
      </div>
      <div v-else-if="loading" class="loading" role="status">Loading website workspace…</div>

      <section class="wm-stats" aria-label="Website content overview">
        <a v-for="card in cards" :key="card.key" :href="card.href" class="stat-card">
          <span class="stat-icon"><Icon :name="card.icon" :size="20"/></span>
          <span class="stat-label">{{ card.label }}</span>
          <strong>{{ data ? (card.key === 'media' || card.key === 'sections' ? data[card.key] : data[card.key].total) : '—' }}</strong>
          <small v-if="data && card.key === 'pages'">{{ data.pages.published }} published · {{ data.pages.draft }} drafts</small>
          <small v-else-if="data && card.key === 'banners'">{{ data.banners.active }} active</small>
          <small v-else>Manage {{ card.label.toLowerCase() }}</small>
        </a>
      </section>

      <section class="wm-section">
        <div class="section-heading"><div><h2>Manage your storefront</h2><p>Choose a workspace to make a change.</p></div></div>
        <div class="wm-tools">
          <a href="/backend/website/homepage"><span class="tool-icon green"><Icon name="panels-top-left" :size="21"/></span><div><strong>Homepage Builder</strong><small>Update hero content, calls to action and homepage highlights.</small></div><Icon name="chevron-right" :size="18"/></a>
          <a href="/backend/website/settings"><span class="tool-icon blue"><Icon name="sliders-horizontal" :size="21"/></span><div><strong>Website Settings</strong><small>Brand identity, announcement bar, navigation and footer.</small></div><Icon name="chevron-right" :size="18"/></a>
          <a href="/backend/content/pages"><span class="tool-icon violet"><Icon name="file-text" :size="21"/></span><div><strong>Content Pages</strong><small>Create and manage About, Contact, policy and other pages.</small></div><Icon name="chevron-right" :size="18"/></a>
          <a href="/backend/content/banners"><span class="tool-icon amber"><Icon name="images" :size="21"/></span><div><strong>Banner Manager</strong><small>Manage campaign banners, placements and schedules.</small></div><Icon name="chevron-right" :size="18"/></a>
          <a href="/backend/content/media"><span class="tool-icon cyan"><Icon name="image" :size="21"/></span><div><strong>Media Library</strong><small>Upload, organize and maintain website images.</small></div><Icon name="chevron-right" :size="18"/></a>
          <a href="/backend/seo"><span class="tool-icon rose"><Icon name="search" :size="21"/></span><div><strong>SEO Management</strong><small>Review sitemap, robots and page metadata.</small></div><Icon name="chevron-right" :size="18"/></a>
        </div>
      </section>
    </div>
  </ErpLayout>
</template>

<style scoped>
.wm-page{padding:4px 0 28px;color:#172033}.wm-heading{display:flex;align-items:center;justify-content:space-between;gap:20px;margin-bottom:22px}.eyebrow,.wm-kicker{font-size:10px;font-weight:800;letter-spacing:.14em;color:#07834b}.wm-heading h1{font-size:27px;font-weight:800;letter-spacing:-.04em;margin:5px 0}.wm-heading p,.section-heading p{color:#718096;font-size:13px;margin:0}.primary,.secondary{display:inline-flex;align-items:center;gap:8px;padding:11px 15px;border-radius:10px;font-size:12px;font-weight:750;text-decoration:none}.primary{background:#078344;color:white}.secondary{background:white;border:1px solid #dce5e9;color:#263548}.wm-hero{display:flex;justify-content:space-between;align-items:center;min-height:205px;padding:28px 34px;border:1px solid #dcebe3;border-radius:18px;background:linear-gradient(115deg,#effaf3,#f7fbff);overflow:hidden}.wm-hero-copy{max-width:650px}.wm-kicker{display:flex;align-items:center;gap:7px}.wm-hero h2{font-size:26px;font-weight:850;letter-spacing:-.04em;margin:12px 0 6px}.wm-hero p{color:#627286;font-size:13px;margin:0}.wm-actions{display:flex;gap:9px;margin-top:19px}.wm-hero-art{width:150px;height:150px;border-radius:32px;background:#fff9;display:grid;place-items:center;color:#078344;transform:rotate(7deg);box-shadow:0 18px 45px #0c684015}.wm-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:18px 0 26px}.stat-card{background:#fff;border:1px solid #e3eaf0;border-radius:14px;padding:16px;text-decoration:none;color:inherit;display:grid;gap:7px;transition:.18s}.stat-card:hover,.wm-tools>a:hover{border-color:#a7d8bb;transform:translateY(-2px);box-shadow:0 12px 25px #0f513015}.stat-icon,.tool-icon{width:38px;height:38px;border-radius:11px;background:#eef8f1;color:#078344;display:grid;place-items:center}.stat-label{font-size:12px;color:#64748b}.stat-card strong{font-size:27px;letter-spacing:-.04em}.stat-card small{font-size:10px;color:#8290a1}.wm-section{background:#fff;border:1px solid #e3eaf0;border-radius:16px;padding:20px}.section-heading h2{font-size:17px;font-weight:800;margin:0 0 4px}.wm-tools{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-top:17px}.wm-tools>a{display:flex;align-items:center;gap:12px;padding:14px;border:1px solid #e7edf2;border-radius:12px;text-decoration:none;color:inherit;transition:.18s}.wm-tools>a>div{flex:1;min-width:0}.wm-tools strong,.wm-tools small{display:block}.wm-tools strong{font-size:12px}.wm-tools small{font-size:10px;color:#7b8999;margin-top:4px;line-height:1.5}.tool-icon{flex:0 0 40px}.blue{background:#eef4ff;color:#3975df}.violet{background:#f3efff;color:#8255d6}.amber{background:#fff6e8;color:#d58a1d}.cyan{background:#eafaff;color:#1597ad}.rose{background:#fff0f1;color:#d65b72}.loading,.notice{padding:12px;margin-top:12px;color:#64748b;font-size:12px}.error{background:#fff1f1;color:#b42318;border:1px solid #ffd7d7;border-radius:10px;display:flex;align-items:center;justify-content:space-between;gap:12px}.error button{border:1px solid #efb4b4;background:#fff;color:#a32323;border-radius:8px;padding:7px 11px;font-size:11px;font-weight:750;cursor:pointer}.error button:hover{background:#fff8f8}@media(max-width:850px){.wm-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:600px){.wm-heading{align-items:flex-start;flex-direction:column}.wm-hero{padding:22px}.wm-hero-art{display:none}.wm-tools{grid-template-columns:1fr}}
</style>
