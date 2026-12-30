<script setup lang="ts">
import Swal from 'sweetalert2';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

type Design = {
  typography: { body_font: string; heading_font: string; base_size: number; heading_scale: number; line_height: number; body_weight: number; heading_weight: number; letter_spacing: number };
  colors: { primary: string; primary_hover: string; text: string; muted: string; background: string; surface: string; border: string };
  layout: { container_width: number; page_gutter: number; section_spacing: number; grid_gap: number };
  shape: { card_radius: number; button_radius: number; control_radius: number };
};
const defaults = (): Design => ({
  typography: { body_font: 'Inter', heading_font: 'Inter', base_size: 16, heading_scale: 1, line_height: 1.6, body_weight: 400, heading_weight: 800, letter_spacing: 0 },
  colors: { primary: '#087a32', primary_hover: '#056329', text: '#101828', muted: '#667085', background: '#ffffff', surface: '#f8faf9', border: '#e4e7ec' },
  layout: { container_width: 1440, page_gutter: 32, section_spacing: 44, grid_gap: 18 },
  shape: { card_radius: 16, button_radius: 999, control_radius: 10 },
});
const design = reactive<Design>(defaults());
const loading = ref(true), saving = ref(false), error = ref(''), success = ref('');
const previewMode = ref<'desktop' | 'device-tablet' | 'mobile'>('desktop');
const previewWidth = computed(() => ({ desktop: '100%', tablet: '520px', mobile: '360px' })[previewMode.value]);
const fonts = ['Inter', 'Roboto', 'Arial', 'system-ui', 'Georgia', 'Poppins', 'Open Sans', 'Hind Siliguri'];
const colorFields: { key: keyof Design['colors']; label: string; help: string }[] = [
  { key: 'primary', label: 'Primary brand', help: 'Primary buttons, links and active states' },
  { key: 'primary_hover', label: 'Primary hover', help: 'Hover and pressed states' },
  { key: 'text', label: 'Main text', help: 'Headings and body copy' },
  { key: 'muted', label: 'Muted text', help: 'Descriptions and secondary labels' },
  { key: 'background', label: 'Page background', help: 'Main storefront canvas' },
  { key: 'surface', label: 'Surface', help: 'Cards and subtle sections' },
  { key: 'border', label: 'Borders', help: 'Dividers and component outlines' },
];
const previewStyle = computed(() => ({
  fontFamily: `"${design.typography.body_font}", sans-serif`,
  fontSize: `${design.typography.base_size}px`,
  lineHeight: design.typography.line_height,
  color: design.colors.text,
  background: design.colors.background,
  borderColor: design.colors.border,
  borderRadius: `${design.shape.card_radius}px`,
}));
const headingStyle = computed(() => ({
  fontFamily: `"${design.typography.heading_font}", sans-serif`,
  fontWeight: design.typography.heading_weight,
  letterSpacing: `${design.typography.letter_spacing}px`,
  transform: `scale(${design.typography.heading_scale})`,
  transformOrigin: 'left center',
}));
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
async function load() {
  loading.value = true; error.value = '';
  try {
    const response = await fetch('/api/v1/backend/cms/site-settings', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(payload.message || 'Design settings could not be loaded.');
    Object.assign(design, defaults(), payload?.data?.design || {});
    for (const key of ['typography', 'colors', 'layout', 'shape'] as const) {
      Object.assign(design[key], defaults()[key], payload?.data?.design?.[key] || {});
    }
  } catch (cause) { error.value = (cause as Error).message; }
  finally { loading.value = false; }
}
async function save() {
  saving.value = true; error.value = ''; success.value = '';
  try {
    const response = await fetch('/api/v1/backend/cms/site-settings', {
      method: 'PUT', credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify({ settings: { design: JSON.parse(JSON.stringify(design)) } }),
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(payload.message || 'Could not save design settings. Check the values and try again.');
    success.value = 'Design system saved. Reload the storefront to see the published design tokens.';
  } catch (cause) { error.value = (cause as Error).message; }
  finally { saving.value = false; }
}
function reset() { Object.assign(design, defaults()); }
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

watch(success, (message) => {
  if (message) {
    void websiteToast.fire({ icon: 'success', title: message });
  }
});
</script>

<template>
  <ErpLayout>
    <main class="ds-page order-master-page">
      <header class="ds-heading">
        <div>
          <div class="eyebrow">WEBSITE MANAGEMENT / BRAND EXPERIENCE</div>
          <h1>Design System</h1>
          <p>Manage the visual foundation of your MADINA storefront from one central workspace.</p>
        </div>
        <div class="heading-actions">
          <button class="btn-secondary" type="button" :disabled="loading || saving" @click="reset"><Icon name="arrow-loop-left" :size="16"/> Reset defaults</button>
          <button class="btn-primary" type="button" :disabled="loading || saving" @click="save"><Icon name="save" :size="16"/> {{ saving ? 'Saving…' : 'Save design system' }}</button>
        </div>
      </header>

      <div v-if="false" class="notice error" role="alert"><Icon name="alert-circle" :size="17"/><span>{{ error }}</span><button @click="load">Retry</button></div>
      <div v-if="false" class="notice success" role="status"><Icon name="check-circle" :size="17"/>{{ success }}</div>
      <div v-if="loading" class="loading" role="status">Loading design tokens…</div>

      <template v-else>
        <section class="ds-intro">
          <div class="intro-icon"><Icon name="palette" :size="25"/></div>
          <div><strong>One source of truth for storefront styling</strong><p>Changes are saved to the existing CMS design settings and consumed by the Nuxt storefront. Preview values update as you edit.</p></div>
          <span class="status"><i/> Global tokens</span>
        </section>

        <div class="ds-grid">
          <div class="settings-column">
            <section class="ds-card">
              <div class="section-title"><span class="section-icon"><Icon name="file-text" :size="19"/></span><div><h2>Typography</h2><p>Set typefaces, scale and readable text rhythm.</p></div></div>
              <div class="field-grid">
                <label>Body font family<select v-model="design.typography.body_font"><option v-for="font in fonts" :key="font">{{ font }}</option></select></label>
                <label>Heading font family<select v-model="design.typography.heading_font"><option v-for="font in fonts" :key="font">{{ font }}</option></select></label>
                <label>Base font size <output>{{ design.typography.base_size }} px</output><input v-model.number="design.typography.base_size" type="range" min="13" max="20" step="1"/></label>
                <label>Heading scale <output>{{ Number(design.typography.heading_scale).toFixed(2) }}×</output><input v-model.number="design.typography.heading_scale" type="range" min=".85" max="1.25" step=".05"/></label>
                <label>Body line height <output>{{ design.typography.line_height.toFixed(2) }}</output><input v-model.number="design.typography.line_height" type="range" min="1.3" max="2" step=".05"/></label>
                <label>Letter spacing <output>{{ design.typography.letter_spacing }} px</output><input v-model.number="design.typography.letter_spacing" type="range" min="-.5" max="1" step=".1"/></label>
                <label>Body font weight<select v-model.number="design.typography.body_weight"><option :value="300">Light · 300</option><option :value="400">Regular · 400</option><option :value="500">Medium · 500</option><option :value="600">Semi-bold · 600</option></select></label>
                <label>Heading font weight<select v-model.number="design.typography.heading_weight"><option :value="600">Semi-bold · 600</option><option :value="700">Bold · 700</option><option :value="800">Extra-bold · 800</option><option :value="900">Black · 900</option></select></label>
              </div>
            </section>

            <section class="ds-card">
              <div class="section-title"><span class="section-icon green"><Icon name="palette" :size="19"/></span><div><h2>Brand & interface colors</h2><p>Keep the public storefront consistent with the MADINA brand.</p></div></div>
              <div class="color-list">
                <label v-for="item in colorFields" :key="item.key" class="color-row">
                  <span><strong>{{ item.label }}</strong><small>{{ item.help }}</small></span>
                  <span class="color-input"><input v-model="design.colors[item.key]" type="color"/><code>{{ design.colors[item.key] }}</code></span>
                </label>
              </div>
            </section>

            <section class="ds-card">
              <div class="section-title"><span class="section-icon blue"><Icon name="layout-dashboard" :size="19"/></span><div><h2>Layout & spacing</h2><p>Control content width and the storefront's whitespace rhythm.</p></div></div>
              <div class="field-grid">
                <label>Maximum content width <output>{{ design.layout.container_width }} px</output><input v-model.number="design.layout.container_width" type="range" min="1080" max="1920" step="20"/></label>
                <label>Page side gutter <output>{{ design.layout.page_gutter }} px</output><input v-model.number="design.layout.page_gutter" type="range" min="12" max="64" step="2"/></label>
                <label>Section vertical spacing <output>{{ design.layout.section_spacing }} px</output><input v-model.number="design.layout.section_spacing" type="range" min="20" max="100" step="2"/></label>
                <label>Grid gap <output>{{ design.layout.grid_gap }} px</output><input v-model.number="design.layout.grid_gap" type="range" min="8" max="40" step="2"/></label>
              </div>
            </section>

            <section class="ds-card">
              <div class="section-title"><span class="section-icon violet"><Icon name="components" :size="19"/></span><div><h2>Component shape</h2><p>Define consistent corners for cards, buttons and controls.</p></div></div>
              <div class="field-grid">
                <label>Card radius <output>{{ design.shape.card_radius }} px</output><input v-model.number="design.shape.card_radius" type="range" min="0" max="32" step="1"/></label>
                <label>Button radius <output>{{ design.shape.button_radius === 999 ? 'Pill' : `${design.shape.button_radius} px` }}</output><input v-model.number="design.shape.button_radius" type="range" min="0" max="999" step="1"/></label>
                <label>Form control radius <output>{{ design.shape.control_radius }} px</output><input v-model.number="design.shape.control_radius" type="range" min="0" max="24" step="1"/></label>
              </div>
            </section>
          </div>

          <aside class="preview-column">
            <section class="ds-card preview-card">
              <div class="preview-heading">
                <div><h2>Live preview</h2><p>Illustrative storefront component preview</p></div>
                <span class="live-dot"><i/> LIVE</span>
              </div>
              <div class="preview-toolbar" role="group" aria-label="Preview viewport">
                <button type="button" :class="{ active: previewMode === 'desktop' }" @click="previewMode = 'desktop'"><Icon name="device-desktop" :size="14"/> Desktop</button>
                <button type="button" :class="{ active: previewMode === 'device-tablet' }" @click="previewMode = 'device-tablet'"><Icon name="device-tablet" :size="14"/> Tablet</button>
                <button type="button" :class="{ active: previewMode === 'mobile' }" @click="previewMode = 'mobile'"><Icon name="device-mobile" :size="14"/> Mobile</button>
              </div>
              <div class="preview-viewport">
                <div class="store-preview" :class="`viewport-${previewMode}`" :style="{ ...previewStyle, maxWidth: previewWidth }">
                <div class="preview-top"><span class="preview-brand"><i/> MADINA Scale</span><span>Products&nbsp;&nbsp; Offers&nbsp;&nbsp; Contact</span></div>
                <div class="preview-content">
                  <small :style="{ color: design.colors.primary }">PROFESSIONAL WEIGHING SOLUTIONS</small>
                  <h3 :style="headingStyle">Digital Weighing Scales for Every Business</h3>
                  <p :style="{ color: design.colors.muted }">Reliable weighing solutions for shops, businesses and professional use.</p>
                  <button type="button" :style="{ background: design.colors.primary, borderRadius: `${design.shape.button_radius}px` }">Explore products <span>→</span></button>
                </div>
                <div class="preview-product" :style="{ background: design.colors.surface, borderColor: design.colors.border, borderRadius: `${design.shape.card_radius}px`, gap: `${design.layout.grid_gap}px`, padding: `${design.layout.page_gutter / 2}px` }">
                  <div class="product-art"><Icon name="scale" :size="42"/></div><div><strong>Digital Platform Scale</strong><small>Precision for everyday business</small><b :style="{ color: design.colors.primary }">MADINA quality</b></div>
                </div>
              </div>
              </div>
              <p class="preview-note"><Icon name="info" :size="14"/> Preview is representative. Actual storefront pages may have component-specific styling.</p>
            </section>
            <section class="ds-card token-summary">
              <div class="token-heading"><div><h2>Current design tokens</h2><p>Live values from this workspace</p></div><span class="token-count">12 TOKENS</span></div>
              <div><span>Body typography</span><strong>{{ design.typography.base_size }} px · {{ design.typography.body_font }}</strong></div>
              <div><span>Heading typography</span><strong>{{ design.typography.heading_font }} · {{ design.typography.heading_weight }}</strong></div>
              <div><span>Line height</span><strong>{{ design.typography.line_height.toFixed(2) }}</strong></div>
              <div><span>Content width</span><strong>{{ design.layout.container_width }} px</strong></div>
              <div><span>Page gutter</span><strong>{{ design.layout.page_gutter }} px</strong></div>
              <div><span>Section spacing</span><strong>{{ design.layout.section_spacing }} px</strong></div>
              <div><span>Grid gap</span><strong>{{ design.layout.grid_gap }} px</strong></div>
              <div><span>Card radius</span><strong>{{ design.shape.card_radius }} px</strong></div>
              <div><span>Button radius</span><strong>{{ design.shape.button_radius === 999 ? 'Pill' : `${design.shape.button_radius} px` }}</strong></div>
              <div><span>Brand primary</span><strong><i :style="{ background: design.colors.primary }"/>{{ design.colors.primary }}</strong></div>
              <div><span>Surface</span><strong><i :style="{ background: design.colors.surface }"/>{{ design.colors.surface }}</strong></div>
              <div><span>Border</span><strong><i :style="{ background: design.colors.border }"/>{{ design.colors.border }}</strong></div>
            </section>
          </aside>
        </div>
      </template>
    </main>
  </ErpLayout>
</template>

<style scoped>
.ds-page{padding:5px 0 34px;color:#172033}.ds-heading{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:20px}.eyebrow{font-size:10px;font-weight:800;letter-spacing:.13em;color:#07834b}.ds-heading h1{font-size:27px;font-weight:850;letter-spacing:-.04em;margin:5px 0}.ds-heading p{font-size:13px;color:#718096;margin:0}.heading-actions{display:flex;gap:9px;flex-wrap:wrap}.btn-primary,.btn-secondary{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:11px 15px;border-radius:10px;font-size:12px;font-weight:750;cursor:pointer}.btn-primary{border:1px solid #078344;background:#078344;color:white}.btn-secondary{border:1px solid #dce5ec;background:white;color:#344256}.btn-primary:disabled,.btn-secondary:disabled{opacity:.5;cursor:not-allowed}.notice{display:flex;align-items:center;gap:9px;padding:12px 14px;border-radius:10px;margin-bottom:12px;font-size:12px}.notice button{margin-left:auto;border:0;background:transparent;font-weight:750;cursor:pointer}.notice.error{background:#fff1f1;color:#b42318}.notice.success{background:#edfaf1;color:#087443}.loading{padding:28px;background:white;border:1px solid #e5ebf0;border-radius:14px;color:#64748b}.ds-intro{display:flex;align-items:center;gap:13px;padding:16px 18px;margin-bottom:16px;border:1px solid #dceee3;border-radius:14px;background:linear-gradient(100deg,#f0faf4,#fbfefc)}.intro-icon{width:42px;height:42px;display:grid;place-items:center;border-radius:12px;background:#dff4e7;color:#078344}.ds-intro strong{font-size:13px}.ds-intro p{font-size:11px;color:#718096;margin:4px 0 0}.status{margin-left:auto;white-space:nowrap;color:#087443;font-size:10px;font-weight:800}.status i,.token-summary i{display:inline-block;width:8px;height:8px;border-radius:50%;background:#16a05d;margin-right:6px}.ds-grid{display:grid;grid-template-columns:minmax(0,1.55fr) minmax(290px,.85fr);gap:16px;align-items:start}.settings-column,.preview-column{display:grid;gap:15px;min-width:0}.preview-column{position:sticky;top:14px;align-self:start;max-height:calc(100vh - 28px);overflow-y:auto;overscroll-behavior:contain;padding:0 4px 8px 0;scrollbar-width:thin;scrollbar-color:#cbd5df transparent}.ds-card{background:#fff;border:1px solid #e3eaf0;border-radius:15px;padding:19px;box-shadow:0 3px 12px #162b3d05}.section-title{display:flex;align-items:center;gap:11px;margin-bottom:18px}.section-title>div:last-child{min-width:0}.section-title h2,.preview-heading h2,.token-summary h2{font-size:14px;font-weight:800;margin:0}.section-title p,.preview-heading p{font-size:10px;color:#8290a1;margin:4px 0 0}.section-icon{width:37px;height:37px;display:grid;place-items:center;border-radius:11px;background:#f0f2ff;color:#5558b8}.section-icon.green{background:#eaf8ef;color:#078344}.section-icon.blue{background:#edf5ff;color:#286ac6}.section-icon.violet{background:#f4efff;color:#7650bf}.field-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px 18px}.field-grid label{display:block;min-width:0;font-size:11px;font-weight:750;color:#344256}.field-grid select{display:block;width:100%;margin-top:7px;padding:10px 11px;border:1px solid #dce5ec;border-radius:9px;background:#fbfdff;color:#172033;font:inherit;font-size:12px}.field-grid input[type=range]{display:block;width:100%;margin:13px 0 3px;accent-color:#078344}.field-grid output{float:right;color:#078344;font-size:10px;font-weight:800}.color-list{display:grid}.color-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:11px 0;border-top:1px solid #f0f2f5}.color-row:first-child{border-top:0}.color-row strong{display:block;font-size:11px}.color-row small{display:block;margin-top:3px;font-size:10px;color:#8290a1}.color-input{display:flex;align-items:center;gap:8px;padding:5px 8px;border:1px solid #e2eaf0;border-radius:9px}.color-input input{width:29px;height:26px;padding:0;border:0;background:transparent;cursor:pointer}.color-input code{font-size:10px;color:#64748b}.preview-card{position:static}.preview-heading{display:flex;align-items:center;justify-content:space-between;margin-bottom:15px}.live-dot{display:inline-flex;align-items:center;gap:5px;padding:5px 8px;border-radius:7px;background:#e9f8ef;color:#087443;font-size:9px;font-weight:850;letter-spacing:.08em}.live-dot i{width:6px;height:6px;border-radius:50%;background:#16a05d;box-shadow:0 0 0 3px #16a05d20}.preview-toolbar{display:flex;gap:5px;padding:4px;background:#f4f7f9;border:1px solid #e8edf1;border-radius:10px;margin-bottom:12px}.preview-toolbar button{display:inline-flex;align-items:center;justify-content:center;gap:6px;flex:1;padding:7px 5px;border:0;border-radius:7px;background:transparent;color:#64748b;font-size:10px;font-weight:700;cursor:pointer}.preview-toolbar button.active{background:#fff;color:#087443;box-shadow:0 1px 4px #102a430f}.preview-viewport{display:flex;justify-content:center;align-items:flex-start;min-height:160px;padding:10px;background:repeating-linear-gradient(135deg,#f8fafc,#f8fafc 8px,#f2f5f8 8px,#f2f5f8 16px);border:1px solid #edf1f4;border-radius:12px}.store-preview{width:100%;overflow:hidden;border:1px solid;border-radius:12px;transition:all .15s;box-shadow:0 5px 18px #152b3d0a}.store-preview.viewport-tablet{width:100%;}.store-preview.viewport-mobile{width:100%;}.preview-top{display:flex;justify-content:space-between;gap:10px;padding:12px 13px;border-bottom:1px solid #e8edf0;font-size:9px;color:#667085}.preview-brand{font-weight:850;color:#101828}.preview-brand i{display:inline-block;width:8px;height:8px;border-radius:2px;background:#078344;margin-right:4px}.preview-content{padding:22px 16px 18px}.preview-content small{font-size:8px;font-weight:850;letter-spacing:.12em}.preview-content h3{font-size:22px;line-height:1.13;margin:10px 0}.preview-content p{font-size:11px;margin:0 0 15px}.preview-content button{border:0;padding:9px 13px;color:white;font-size:10px;font-weight:800}.preview-content button span{margin-left:8px}.preview-product{display:flex;align-items:center;border:1px solid;margin:0 12px 12px}.product-art{width:65px;height:58px;display:grid;place-items:center;border-radius:9px;background:#eaf4ee;color:#078344;flex-shrink:0}.preview-product strong,.preview-product small,.preview-product b{display:block;font-size:10px}.preview-product small{margin:4px 0;color:#8290a1}.preview-product b{font-size:9px}.preview-note{display:flex;gap:6px;align-items:flex-start;margin:12px 0 0;color:#8290a1;font-size:9px;line-height:1.5}.token-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:10px}.token-heading h2{margin:0}.token-heading p{margin:4px 0 0;color:#8290a1;font-size:10px}.token-count{padding:4px 6px;border-radius:6px;background:#f1f5f8;color:#718096;font-size:8px;font-weight:800;letter-spacing:.06em}.token-summary h2{margin-bottom:0}.token-summary>div{display:flex;justify-content:space-between;gap:10px;padding:9px 0;border-top:1px solid #f0f2f5;font-size:10px}.token-summary>div span{color:#8290a1}.token-summary strong{font-weight:750}.token-summary i{width:10px;height:10px;vertical-align:middle}@media(max-width:1050px){.ds-grid{grid-template-columns:1fr}.preview-column{position:static;max-height:none;overflow:visible;padding:0}.preview-card{position:static}}@media(max-width:650px){.preview-toolbar button{font-size:9px}.preview-viewport{padding:6px}.ds-heading{align-items:flex-start;flex-direction:column}.heading-actions{width:100%}.heading-actions button{flex:1}.field-grid{grid-template-columns:1fr}.ds-intro{align-items:flex-start}.status{display:none}.ds-card{padding:15px}.preview-top>span:last-child{display:none}}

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
