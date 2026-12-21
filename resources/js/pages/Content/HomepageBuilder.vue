<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import CmsImageField from '@/components/cms/CmsImageField.vue';

type Settings = { homepage: { hero_image_url: string; hero_title: string; hero_description: string; primary_cta_label: string; primary_cta_url: string; secondary_cta_label: string; secondary_cta_url: string; show_trust_highlights: boolean } };
const form = reactive<Settings['homepage']>({
  hero_image_url: '', hero_title: '', hero_description: '', primary_cta_label: '', primary_cta_url: '',
  secondary_cta_label: '', secondary_cta_url: '', show_trust_highlights: true,
});
const loading = ref(true), saving = ref(false), error = ref(''), success = ref('');
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
async function load() {
  loading.value = true; error.value = '';
  try {
    const r = await fetch('/api/v1/backend/cms/site-settings', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!r.ok) throw new Error('Homepage settings could not be loaded.');
    const d = await r.json(); Object.assign(form, d.data.homepage);
  } catch (e) { error.value = (e as Error).message; }
  finally { loading.value = false; }
}
async function save() {
  saving.value = true; error.value = ''; success.value = '';
  try {
    const r = await fetch('/api/v1/backend/cms/site-settings', {
      method: 'PUT', credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify({ settings: { homepage: { ...form } } }),
    });
    const d = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(d.message || 'Could not save homepage settings.');
    success.value = 'Homepage content saved. Storefront updates within about one minute.';
  } catch (e) { error.value = (e as Error).message; }
  finally { saving.value = false; }
}
onMounted(load);
</script>

<template>
  <ErpLayout>
    <div class="builder order-master-page">
      <header class="page-head">
        <div><div class="eyebrow">WEBSITE MANAGEMENT / HOMEPAGE</div><h1>Homepage Builder</h1><p>Manage the main message and calls to action visitors see first.</p></div>
        <div class="head-actions"><a href="/" target="_blank" rel="noopener" class="preview"><Icon name="external-link" :size="15"/> Preview storefront</a><button class="save" :disabled="saving || loading" @click="save"><Icon name="save" :size="16"/>{{ saving ? 'Saving…' : 'Save changes' }}</button></div>
      </header>
      <div v-if="error" class="alert error">{{ error }}</div><div v-if="success" class="alert success"><Icon name="check-circle" :size="16"/>{{ success }}</div>
      <div v-if="loading" class="loading">Loading homepage configuration…</div>
      <div v-else class="builder-grid">
        <section class="editor-card">
          <div class="card-title"><span class="step">01</span><div><h2>Hero section</h2><p>Your homepage's primary headline and supporting message.</p></div></div>
          <label>Headline<input v-model="form.hero_title" maxlength="180" placeholder="Digital Weighing Scales for Every Business"><small>{{ form.hero_title.length }}/180 characters</small></label>
          <CmsImageField v-model="form.hero_image_url" label="Hero image" hint="Upload the main homepage visual or paste an existing media URL. The preview updates instantly." />
          <label>Description<textarea v-model="form.hero_description" rows="3" maxlength="500" placeholder="Describe what customers can find on your website…"></textarea></label>
          <div class="two">
            <label>Primary button label<input v-model="form.primary_cta_label" maxlength="60"></label>
            <label>Primary button link<input v-model="form.primary_cta_url" maxlength="2048" placeholder="/products"></label>
          </div>
          <div class="two">
            <label>Secondary button label<input v-model="form.secondary_cta_label" maxlength="60"></label>
            <label>Secondary button link<input v-model="form.secondary_cta_url" maxlength="2048" placeholder="/products"></label>
          </div>
          <label class="toggle"><input v-model="form.show_trust_highlights" type="checkbox"><span><strong>Show trust highlights</strong><small>Display the service and trust cards below the hero.</small></span></label>
        </section>
        <aside class="preview-card">
          <div class="preview-label"><Icon name="monitor" :size="15"/> LIVE CONTENT PREVIEW</div>
          <div class="preview-canvas"><img v-if="form.hero_image_url" class="hero-preview-image" :src="form.hero_image_url" alt="Homepage hero preview"><div class="preview-eyebrow">PROFESSIONAL WEIGHING SOLUTIONS</div><h2>{{ form.hero_title || 'Your homepage headline' }}</h2><p>{{ form.hero_description || 'Your supporting description will appear here.' }}</p><div class="preview-buttons"><span>{{ form.primary_cta_label || 'Primary action' }} →</span><span>{{ form.secondary_cta_label || 'Secondary action' }}</span></div></div>
          <div class="preview-foot"><Icon name="info" :size="14"/> Preview shows editable copy. Existing live product and banner sections remain connected to their current modules.</div>
        </aside>
      </div>
      <div class="builder-note"><Icon name="shield-check" :size="18"/><div><strong>Safe publishing</strong><p>Saving updates the public homepage configuration. Product catalogue, active promotions and banners continue to use their existing managed data sources.</p></div></div>
    </div>
  </ErpLayout>
</template>

<style scoped>
.builder{padding:4px 0 30px;color:#172033}.page-head{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:22px}.eyebrow{font-size:10px;font-weight:800;letter-spacing:.13em;color:#07834b}.page-head h1{font-size:26px;font-weight:850;letter-spacing:-.04em;margin:5px 0}.page-head p{font-size:13px;color:#718096;margin:0}.head-actions{display:flex;gap:9px}.preview,.save{display:inline-flex;align-items:center;gap:7px;border-radius:10px;padding:11px 14px;font-size:12px;font-weight:750;text-decoration:none}.preview{background:#fff;border:1px solid #dce5e9;color:#344256}.save{background:#078344;color:#fff;border:0;cursor:pointer}.save:disabled{opacity:.55}.builder-grid{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(300px,.85fr);gap:17px}.editor-card,.preview-card{background:#fff;border:1px solid #e2eaf0;border-radius:16px;padding:21px}.card-title{display:flex;gap:12px;align-items:center;margin-bottom:22px}.step{width:34px;height:34px;border-radius:10px;background:#eaf7ef;color:#078344;display:grid;place-items:center;font-size:12px;font-weight:800}.card-title h2{font-size:16px;font-weight:800;margin:0}.card-title p{font-size:11px;color:#7b8999;margin:3px 0 0}.editor-card label{display:block;font-size:11px;font-weight:750;color:#344256;margin:0 0 15px}.editor-card input:not([type=checkbox]),.editor-card textarea{display:block;width:100%;margin-top:7px;padding:11px 12px;border:1px solid #dce5ec;border-radius:9px;background:#fbfdff;color:#172033;font:inherit;font-size:12px;outline:none}.editor-card input:focus,.editor-card textarea:focus{border-color:#15945b;box-shadow:0 0 0 3px #15945b18}.editor-card small{display:block;color:#8995a4;font-size:10px;font-weight:400;margin-top:4px}.two{display:grid;grid-template-columns:1fr 1fr;gap:12px}.toggle{display:flex!important;gap:10px;align-items:flex-start;padding:13px;background:#f7faf8;border:1px solid #e5eee8;border-radius:10px}.toggle input{margin-top:2px;accent-color:#078344}.toggle strong,.toggle small{display:block}.preview-label{display:flex;align-items:center;gap:7px;color:#07834b;font-size:10px;font-weight:800;letter-spacing:.1em;margin-bottom:14px}.hero-preview-image{width:100%;max-height:180px;object-fit:contain;border-radius:12px;margin-bottom:16px;background:#f1f5f4}.preview-canvas{min-height:310px;padding:30px 24px;border-radius:13px;background:linear-gradient(135deg,#edf8f1,#f6faf8);display:flex;flex-direction:column;justify-content:center}.preview-eyebrow{font-size:9px;font-weight:850;letter-spacing:.18em;color:#078344}.preview-canvas h2{font-size:27px;line-height:1.12;letter-spacing:-.05em;font-weight:900;margin:16px 0 10px;color:#111d2d}.preview-canvas p{font-size:12px;line-height:1.7;color:#5f6f82}.preview-buttons{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.preview-buttons span{padding:9px 12px;border-radius:20px;background:#078344;color:white;font-size:10px;font-weight:750}.preview-buttons span+span{background:white;color:#172033;border:1px solid #d6e1da}.preview-foot{display:flex;gap:8px;color:#788697;font-size:10px;line-height:1.6;margin-top:14px}.builder-note{display:flex;gap:12px;padding:15px;margin-top:17px;border:1px solid #dcebe2;background:#f5fbf7;border-radius:12px;color:#078344}.builder-note strong{font-size:12px}.builder-note p{font-size:11px;color:#6d7c8b;margin:3px 0 0}.alert{display:flex;align-items:center;gap:8px;padding:11px 13px;border-radius:9px;margin-bottom:12px;font-size:12px}.error{background:#fff1f1;color:#b42318}.success{background:#edfaf1;color:#087443}.loading{padding:24px;color:#64748b}@media(max-width:900px){.builder-grid{grid-template-columns:1fr}}@media(max-width:600px){.page-head{align-items:flex-start;flex-direction:column}.head-actions{width:100%}.two{grid-template-columns:1fr}.editor-card,.preview-card{padding:15px}}
</style>
