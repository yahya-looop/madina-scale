<script setup lang="ts">
import Swal from 'sweetalert2';
import { onMounted, reactive, ref, watch } from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import CmsImageField from '@/components/cms/CmsImageField.vue';

type LinkItem = { label: string; url: string; enabled?: boolean };
type SiteSettings = {
  general: { site_name: string; tagline: string; logo_url: string; favicon_url: string; support_phone: string; support_email: string };
  announcement: { enabled: boolean; text: string; link_label: string; link_url: string };
  header: { navigation: LinkItem[] };
  homepage: {
    hero_image_url: string; hero_title: string; hero_description: string; primary_cta_label: string; primary_cta_url: string;
    secondary_cta_label: string; secondary_cta_url: string; show_trust_highlights: boolean; show_flash_sales: boolean;
    show_featured_products: boolean; flash_sales_title: string; featured_products_title: string; featured_products_description: string;
    featured_products_limit: number; trust_highlights: { title: string; subtitle: string; icon: string }[];
    commitment_title: string; commitment_description: string; commitment_link_label: string; commitment_link_url: string;
    why_title: string; why_points: string[]; support_title: string; support_description: string; support_cta_label: string; support_cta_url: string;
  };
  footer: { description: string; copyright_text: string; groups: { title: string; links: LinkItem[] }[] };
  design: { typography: { body_font: string; heading_font: string; base_size: number; heading_scale: number; line_height: number; body_weight: number; heading_weight: number; letter_spacing: number }; colors: { primary: string; primary_hover: string; text: string; muted: string; background: string; surface: string; border: string }; layout: { container_width: number; page_gutter: number; section_spacing: number; grid_gap: number }; shape: { card_radius: number; button_radius: number; control_radius: number } };
};
const settings = reactive<SiteSettings>({
  general: { site_name: '', tagline: '', logo_url: '', favicon_url: '', support_phone: '', support_email: '' },
  announcement: { enabled: false, text: '', link_label: '', link_url: '' },
  header: { navigation: [] },
  homepage: {
    hero_image_url: '', hero_title: 'Smart Weighing Solutions for a Better Tomorrow', hero_description: 'Discover our wide range of digital and industrial weighing scales with advanced features.',
    primary_cta_label: 'Shop Now', primary_cta_url: '/products', secondary_cta_label: 'Watch Video', secondary_cta_url: '',
    show_trust_highlights: true, show_flash_sales: true, show_featured_products: true, flash_sales_title: 'Flash Sale',
    featured_products_title: 'Our Featured Products', featured_products_description: 'Top selling products from Madina Scale', featured_products_limit: 5,
    trust_highlights: [
      { title: 'Free Delivery', subtitle: 'On Advance Payment', icon: 'truck' },
      { title: 'Secure Payment', subtitle: 'SSL Encrypted', icon: 'credit-card' },
      { title: '7 Days Return', subtitle: 'Easy Return Policy', icon: 'refresh-ccw' },
      { title: '24/7 Support', subtitle: 'Always Here', icon: 'headset' },
    ],
    commitment_title: 'Our Commitment', commitment_description: 'Quality products, reliable service and customer satisfaction.', commitment_link_label: 'Learn More', commitment_link_url: '/pages/about',
    why_title: 'Why Choose Madina Scale?', why_points: ['Premium Quality Products', 'Competitive Pricing', 'Professional Support'],
    support_title: 'Need Help?', support_description: 'Our support team is ready to assist you 24/7.', support_cta_label: 'Contact Us', support_cta_url: '/pages/contact',
  },
  footer: { description: '', copyright_text: '', groups: [] },
  design: { typography: { body_font: 'Inter', heading_font: 'Inter', base_size: 16, heading_scale: 1, line_height: 1.6, body_weight: 400, heading_weight: 800, letter_spacing: 0 }, colors: { primary: '#087a32', primary_hover: '#056329', text: '#101828', muted: '#667085', background: '#ffffff', surface: '#f8faf9', border: '#e4e7ec' }, layout: { container_width: 1440, page_gutter: 32, section_spacing: 44, grid_gap: 18 }, shape: { card_radius: 16, button_radius: 999, control_radius: 10 } },
});
const tab = ref<'general'|'homepage'|'header'|'footer'>('general');
const loading = ref(true), saving = ref(false), error = ref(''), success = ref('');
const csrf = () => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
async function load() {
  loading.value = true; error.value = '';
  try {
    const r = await fetch('/api/v1/backend/cms/site-settings', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!r.ok) throw new Error('Website settings could not be loaded.');
    const d = await r.json(); Object.assign(settings, d.data);
  } catch (e) { error.value = (e as Error).message; }
  finally { loading.value = false; }
}
async function save() {
  saving.value = true; error.value = ''; success.value = '';
  try {
    const r = await fetch('/api/v1/backend/cms/site-settings', { method: 'PUT', credentials: 'same-origin',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify({ settings: { general: settings.general, announcement: settings.announcement, homepage: settings.homepage, header: settings.header, footer: settings.footer } }) });
    const d = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(d.message || 'Could not save website settings.');
    success.value = 'Website settings saved. The storefront will refresh the new settings shortly.';
  } catch (e) { error.value = (e as Error).message; }
  finally { saving.value = false; }
}
function addNav() { settings.header.navigation.push({ label: 'New link', url: '/', enabled: true }); }
function removeNav(index: number) { settings.header.navigation.splice(index, 1); }
function moveNav(index: number, direction: number) {
  const target = index + direction;
  if (target < 0 || target >= settings.header.navigation.length) return;
  const item = settings.header.navigation.splice(index, 1)[0];
  settings.header.navigation.splice(target, 0, item);
}
function addFooterGroup() { settings.footer.groups.push({ title: 'New group', links: [] }); }
function addFooterLink(group: number) { settings.footer.groups[group].links.push({ label: 'New link', url: '/' }); }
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
    <div class="settings-page order-master-page">
      <header class="page-head">
        <div><div class="eyebrow">WEBSITE MANAGEMENT / CONFIGURATION</div><h1>Website Settings</h1><p>Control the storefront identity, announcement, navigation and footer.</p></div>
        <button class="save" :disabled="saving || loading" @click="save"><Icon name="save" :size="16"/>{{ saving ? 'Saving…' : 'Save settings' }}</button>
      </header>
      <div v-if="false" class="alert error" role="alert">{{ error }}</div><div v-if="false" class="alert success" role="status"><Icon name="check-circle" :size="16"/>{{ success }}</div>
      <div v-if="loading" class="loading">Loading website settings…</div>
      <template v-else>
        <nav class="tabs">
          <button :class="{active:tab==='general'}" @click="tab='general'"><Icon name="settings" :size="16"/> General</button>
          <button :class="{active:tab==='homepage'}" @click="tab='homepage'"><Icon name="home-2" :size="16"/> Homepage</button>
          <button :class="{active:tab==='header'}" @click="tab='header'"><Icon name="layout-sidebar" :size="16"/> Header & navigation</button>
          <button :class="{active:tab==='footer'}" @click="tab='footer'"><Icon name="layout-sidebar" :size="16"/> Footer</button>
        </nav>

        <section v-if="tab==='general'" class="panel">
          <div class="panel-head"><div><h2>Brand identity</h2><p>These details are used across your public storefront.</p></div><span class="panel-icon"><Icon name="badge-check" :size="20"/></span></div>
          <div class="form-grid">
            <label>Website name<input v-model="settings.general.site_name" maxlength="120"></label>
            <label>Tagline<input v-model="settings.general.tagline" maxlength="240"></label>
            <CmsImageField v-model="settings.general.logo_url" label="Website logo" hint="Upload your logo or paste an existing image URL." />
            <CmsImageField v-model="settings.general.favicon_url" label="Favicon" hint="Upload a square icon or paste an existing image URL." accept="image/*" />
            <label>Support phone<input v-model="settings.general.support_phone" placeholder="+880…"></label>
            <label>Support email<input v-model="settings.general.support_email" type="email" placeholder="support@example.com"></label>
          </div>
          <div class="subpanel">
            <div class="subhead"><div><h3>Announcement bar</h3><p>A short notice displayed above the storefront header.</p></div><label class="switch"><input v-model="settings.announcement.enabled" type="checkbox"><span>{{ settings.announcement.enabled ? 'Enabled' : 'Disabled' }}</span></label></div>
            <label>Announcement text<input v-model="settings.announcement.text" maxlength="240" placeholder="Example: Free delivery on selected orders"></label>
            <div class="form-grid"><label>Link label<input v-model="settings.announcement.link_label" maxlength="80" placeholder="Learn more"></label><label>Link URL<input v-model="settings.announcement.link_url" maxlength="2048" placeholder="/pages/shipping-policy"></label></div>
          </div>
        </section>

        <section v-else-if="tab==='homepage'" class="panel">
          <div class="panel-head"><div><h2>Homepage content</h2><p>Manage the homepage sections displayed between your existing header and footer.</p></div><span class="panel-icon"><Icon name="layout-dashboard" :size="20"/></span></div>
          <div class="subpanel">
            <div class="subhead"><div><h3>Hero banner content</h3><p>The hero image can be managed here or through Website Management → Banners (Homepage placement).</p></div></div>
            <CmsImageField v-model="settings.homepage.hero_image_url" label="Fallback hero image" hint="Used when no active Homepage banner is available." />
            <label>Hero headline<input v-model="settings.homepage.hero_title" maxlength="180"></label>
            <label>Hero description<textarea v-model="settings.homepage.hero_description" rows="2" maxlength="500"></textarea></label>
            <div class="form-grid">
              <label>Primary button label<input v-model="settings.homepage.primary_cta_label" maxlength="60"></label>
              <label>Primary button URL<input v-model="settings.homepage.primary_cta_url" maxlength="2048" placeholder="/products"></label>
              <label>Secondary button label<input v-model="settings.homepage.secondary_cta_label" maxlength="60"></label>
              <label>Secondary button URL<input v-model="settings.homepage.secondary_cta_url" maxlength="2048" placeholder="/pages/about or video URL"></label>
            </div>
          </div>
          <div class="subpanel">
            <div class="subhead"><div><h3>Homepage section visibility</h3><p>Turn homepage sections on or off without changing the storefront code.</p></div></div>
            <div class="homepage-toggles">
              <label class="switch"><input v-model="settings.homepage.show_trust_highlights" type="checkbox"><span>Shopping benefits</span></label>
              <label class="switch"><input v-model="settings.homepage.show_flash_sales" type="checkbox"><span>Flash Sales</span></label>
              <label class="switch"><input v-model="settings.homepage.show_featured_products" type="checkbox"><span>Featured Products</span></label>
            </div>
            <label>Flash Sales section title<input v-model="settings.homepage.flash_sales_title" maxlength="100"></label>
            <div class="form-grid">
              <label>Featured products title<input v-model="settings.homepage.featured_products_title" maxlength="120"></label>
              <label>Featured products subtitle<input v-model="settings.homepage.featured_products_description" maxlength="240"></label>
              <label>Number of featured products<select v-model.number="settings.homepage.featured_products_limit"><option :value="3">3 products</option><option :value="4">4 products</option><option :value="5">5 products</option><option :value="6">6 products</option><option :value="8">8 products</option><option :value="10">10 products</option><option :value="12">12 products</option></select></label>
            </div>
          </div>
          <div class="subpanel">
            <div class="subhead"><div><h3>Shopping benefits</h3><p>Edit the four trust highlights shown below the hero.</p></div></div>
            <div v-for="(item,index) in settings.homepage.trust_highlights" :key="index" class="homepage-benefit-row">
              <label>Title<input v-model="item.title" maxlength="80"></label>
              <label>Subtitle<input v-model="item.subtitle" maxlength="120"></label>
              <label>Icon<select v-model="item.icon"><option value="truck">Delivery truck</option><option value="credit-card">Secure payment</option><option value="refresh-ccw">Return policy</option><option value="headset">Customer support</option><option value="shield-check">Trust shield</option><option value="check">Check mark</option><option value="history">History</option><option value="handshake">Commitment</option></select></label>
            </div>
          </div>
          <div class="subpanel">
            <div class="subhead"><div><h3>Bottom information panels</h3><p>Manage commitment, why choose us, and customer support content.</p></div></div>
            <div class="form-grid">
              <label>Commitment title<input v-model="settings.homepage.commitment_title" maxlength="100"></label>
              <label>Commitment description<input v-model="settings.homepage.commitment_description" maxlength="240"></label>
              <label>Commitment link label<input v-model="settings.homepage.commitment_link_label" maxlength="60"></label>
              <label>Commitment link URL<input v-model="settings.homepage.commitment_link_url" maxlength="2048"></label>
              <label>Why choose us title<input v-model="settings.homepage.why_title" maxlength="100"></label>
              <label>Support title<input v-model="settings.homepage.support_title" maxlength="100"></label>
              <label>Support description<input v-model="settings.homepage.support_description" maxlength="240"></label>
              <label>Support button label<input v-model="settings.homepage.support_cta_label" maxlength="60"></label>
              <label>Support button URL<input v-model="settings.homepage.support_cta_url" maxlength="2048"></label>
            </div>
            <div class="homepage-points">
              <label v-for="(point,index) in settings.homepage.why_points" :key="index">Why choose point {{ index + 1 }}<input v-model="settings.homepage.why_points[index]" maxlength="120"></label>
            </div>
          </div>
        </section>

        <section v-else-if="tab==='header'" class="panel">
          <div class="panel-head"><div><h2>Header navigation</h2><p>Manage the links shown in desktop and mobile navigation.</p></div><button class="outline" @click="addNav"><Icon name="plus" :size="15"/> Add link</button></div>
          <div class="nav-list">
            <div v-for="(item,index) in settings.header.navigation" :key="index" class="nav-row">
              <span class="drag-handle"><Icon name="dots-vertical" :size="17"/></span>
              <label>Label<input v-model="item.label" maxlength="80"></label>
              <label>Destination<input v-model="item.url" maxlength="2048" placeholder="/products"></label>
              <label class="enabled"><input v-model="item.enabled" type="checkbox"> Visible</label>
              <div class="row-actions"><button :disabled="index===0" title="Move up" @click="moveNav(index,-1)">↑</button><button :disabled="index===settings.header.navigation.length-1" title="Move down" @click="moveNav(index,1)">↓</button><button class="remove" title="Remove link" @click="removeNav(index)">×</button></div>
            </div>
            <div v-if="!settings.header.navigation.length" class="empty">No navigation links configured. Add a link to get started.</div>
          </div>
          <p class="hint"><Icon name="info" :size="14"/> Links are used in desktop and mobile menus. Keep internal destinations as relative paths, for example <code>/products</code>.</p>
        </section>

        <section v-else-if="tab==='footer'" class="panel">
          <div class="panel-head"><div><h2>Footer content</h2><p>Manage footer introduction, link groups and copyright message.</p></div><button class="outline" @click="addFooterGroup"><Icon name="plus" :size="15"/> Add group</button></div>
          <label>Footer description<textarea v-model="settings.footer.description" rows="2" maxlength="500"></textarea></label>
          <label>Copyright supporting text<input v-model="settings.footer.copyright_text" maxlength="240"></label>
          <div v-for="(group,index) in settings.footer.groups" :key="index" class="footer-group">
            <div class="group-head"><label>Column title<input v-model="group.title" maxlength="80"></label><button class="remove" @click="settings.footer.groups.splice(index,1)">Remove group</button></div>
            <div v-for="(link,linkIndex) in group.links" :key="linkIndex" class="footer-link-row">
              <input v-model="link.label" aria-label="Link label" placeholder="Link label"><input v-model="link.url" aria-label="Link destination" placeholder="/pages/contact"><button class="remove" @click="group.links.splice(linkIndex,1)">×</button>
            </div>
            <button class="add-link" @click="addFooterLink(index)">＋ Add footer link</button>
          </div>
          <div v-if="!settings.footer.groups.length" class="empty">No footer groups configured.</div>
        </section>


      </template>
    </div>
  </ErpLayout>
</template>

<style scoped>
.settings-page{padding:4px 0 30px;color:#172033}.page-head{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:20px}.eyebrow{font-size:10px;font-weight:800;letter-spacing:.13em;color:#07834b}.page-head h1{font-size:26px;font-weight:850;letter-spacing:-.04em;margin:5px 0}.page-head p{font-size:13px;color:#718096;margin:0}.save,.outline{display:inline-flex;align-items:center;justify-content:center;gap:7px;border-radius:10px;padding:10px 14px;font-size:12px;font-weight:750;cursor:pointer}.save{background:#078344;color:white;border:0}.save:disabled{opacity:.5}.outline{background:#fff;border:1px solid #dce5ec;color:#344256}.tabs{display:flex;gap:6px;padding:5px;border:1px solid #e2eaf0;background:#f8fafc;border-radius:12px;width:max-content;max-width:100%;margin-bottom:15px}.tabs button{display:flex;align-items:center;gap:7px;padding:10px 13px;border:0;border-radius:8px;background:transparent;color:#687789;font-size:11px;font-weight:700;cursor:pointer;white-space:nowrap}.tabs button.active{background:#fff;color:#087b45;box-shadow:0 2px 7px #142b4012}.panel{background:#fff;border:1px solid #e2eaf0;border-radius:15px;padding:21px}.panel-head{display:flex;justify-content:space-between;align-items:center;gap:15px;margin-bottom:20px}.panel-head h2{font-size:16px;font-weight:800;margin:0}.panel-head p{font-size:11px;color:#7b8999;margin:4px 0 0}.panel-icon{width:38px;height:38px;display:grid;place-items:center;border-radius:11px;background:#edf8f1;color:#078344}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.panel label{display:block;font-size:11px;font-weight:750;color:#344256;margin-bottom:13px}.panel input:not([type=checkbox]),.panel textarea,.panel select{display:block;width:100%;padding:10px 11px;margin-top:6px;border:1px solid #dce5ec;border-radius:9px;background:#fbfdff;font:inherit;font-size:12px;color:#172033;outline:none}.panel input:focus,.panel textarea:focus,.panel select:focus{border-color:#15945b;box-shadow:0 0 0 3px #15945b18}.subpanel{margin-top:22px;padding:17px;background:#f8fbf9;border:1px solid #e2eee6;border-radius:12px}.subhead,.group-head{display:flex;align-items:center;justify-content:space-between;gap:12px}.subhead h3{font-size:13px;margin:0}.subhead p{font-size:10px;color:#8290a1;margin:3px 0 14px}.switch{display:flex!important;align-items:center;gap:7px;white-space:nowrap}.switch input,.enabled input{accent-color:#078344}.switch span{font-size:10px}.nav-list{display:grid;gap:9px}.nav-row{display:grid;grid-template-columns:22px minmax(100px,.8fr) minmax(140px,1.4fr) 76px 90px;gap:9px;align-items:center;padding:11px;border:1px solid #e7edf2;border-radius:11px}.nav-row label{margin:0}.nav-row input:not([type=checkbox]){padding:8px;margin-top:5px}.drag-handle{color:#a0aab5}.enabled{display:flex!important;align-items:center;gap:5px;white-space:nowrap}.row-actions{display:flex;gap:4px}.row-actions button,.remove{border:1px solid #e1e7ed;background:#fff;border-radius:7px;padding:6px 9px;cursor:pointer;color:#64748b}.row-actions button:disabled{opacity:.3;cursor:not-allowed}.row-actions .remove,.remove{color:#c24141}.hint{display:flex;align-items:center;gap:6px;font-size:10px;color:#8290a1;margin-top:14px}.footer-group{padding:15px;margin-top:13px;border:1px solid #e5ebf0;border-radius:11px}.group-head label{flex:1}.footer-link-row{display:grid;grid-template-columns:1fr 1.4fr 34px;gap:8px;align-items:center}.footer-link-row input{margin:0 0 8px!important}.add-link{border:0;background:#edf8f1;color:#078344;padding:8px 10px;border-radius:8px;font-size:10px;font-weight:750;cursor:pointer}.empty{padding:22px;text-align:center;color:#8290a1;font-size:12px}.alert{display:flex;align-items:center;gap:8px;padding:11px 13px;border-radius:9px;margin-bottom:12px;font-size:12px}.error{background:#fff1f1;color:#b42318}.success{background:#edfaf1;color:#087443}.loading{padding:24px;color:#64748b}.design-section{padding:18px 0;border-top:1px solid #edf1f4}.design-section:first-of-type{border-top:0}.design-section__title h3{font-size:13px;margin:0;font-weight:800}.design-section__title p{font-size:10px;color:#8290a1;margin:4px 0 15px}.panel input[type=range]{padding:0;accent-color:#078344}.panel output{float:right;color:#078344;font-weight:800}.type-preview{display:flex;flex-direction:column;gap:8px;margin-top:16px;padding:22px;border:1px solid #e2eaf0;border-radius:12px;background:#f8fbf9;color:#344256}.type-preview strong{font-size:25px;color:#172033}.type-preview span{font-size:13px}.color-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.color-control{display:flex;align-items:center;gap:8px;margin-top:7px;padding:7px;border:1px solid #e2eaf0;border-radius:9px}.color-control input{width:32px!important;height:28px;padding:0!important;margin:0!important;border:0!important;background:transparent!important}.color-control code{font-size:10px;color:#64748b}.design-actions{display:flex;align-items:center;gap:14px;padding-top:16px;border-top:1px solid #edf1f4}.design-actions span{font-size:10px;color:#8290a1}@media(max-width:800px){.color-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.nav-row{grid-template-columns:20px 1fr 1fr 75px}.row-actions{grid-column:2/-1;justify-content:flex-end}}@media(max-width:600px){.page-head{align-items:flex-start;flex-direction:column}.form-grid{grid-template-columns:1fr}.tabs{width:100%;overflow:auto}.tabs button{padding:9px}.panel{padding:14px}.nav-row{grid-template-columns:20px 1fr}.nav-row label,.enabled,.row-actions{grid-column:2}.row-actions{justify-content:flex-end}}

.homepage-toggles{display:flex;flex-wrap:wrap;gap:14px;margin:12px 0 18px}
.homepage-benefit-row{display:grid;grid-template-columns:1fr 1fr 150px;gap:12px;padding:12px 0;border-bottom:1px solid #edf1f4}
.homepage-points{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
@media(max-width:760px){.homepage-benefit-row,.homepage-points{grid-template-columns:1fr}.homepage-toggles{flex-direction:column}}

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
