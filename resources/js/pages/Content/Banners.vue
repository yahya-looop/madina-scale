<script setup lang="ts">
import Swal from 'sweetalert2';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import CmsImageField from '@/components/cms/CmsImageField.vue';

async function confirmDestructiveAction(title: string, text: string): Promise<boolean> {
    const result = await Swal.fire({
        title, text, icon: "warning",
        showCancelButton: true, confirmButtonText: "Continue", cancelButtonText: "Cancel",
        reverseButtons: true, focusCancel: true,
        confirmButtonColor: "#079866", cancelButtonColor: "#64748b",
        buttonsStyling: false,
        customClass: {
            popup: "madina-website-confirm",
            confirmButton: "madina-website-confirm-primary",
            cancelButton: "madina-website-confirm-cancel",
        },
    });
    return result.isConfirmed;
}

type Banner = {
    id: number;
    title: string;
    image_url: string;
    alt_text: string | null;
    link_url: string | null;
    placement: string;
    status: string;
    starts_at: string | null;
    ends_at: string | null;
    sort_order: number;
};
const rows = ref<Banner[]>([]),
    error = ref(''),
    success = ref(''),
    open = ref(false),
    saving = ref(false),
    id = ref<number | null>(null);
const search = ref('');
const statusFilter = ref('all');
const filteredRows = computed(() => rows.value.filter((b) => {
    const term = search.value.trim().toLowerCase();
    const matchesTerm = !term || [b.title, b.placement, b.alt_text ?? ''].some((v) => v.toLowerCase().includes(term));
    return matchesTerm && (statusFilter.value === 'all' || b.status === statusFilter.value);
}));
const activeCount = computed(() => rows.value.filter((b) => b.status === 'active').length);
const f = reactive({
    title: '',
    image_url: '',
    alt_text: '',
    link_url: '',
    placement: 'homepage',
    status: 'draft',
    starts_at: '',
    ends_at: '',
    sort_order: 0,
});
const csrf = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';
async function api(url: string, method = 'GET', body?: unknown) {
    const r = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrf(),
        },
        ...(body ? { body: JSON.stringify(body) } : {}),
    });
    const d = await r.json().catch(() => ({}));
    if (!r.ok) throw Error(d.message || 'Request failed');
    return d;
}
async function load() {
    try {
        rows.value = (await api('/api/v1/backend/cms/banners')).data ?? [];
    } catch (e) {
        error.value = (e as Error).message;
    }
}
function reset() {
    Object.assign(f, {
        title: '',
        image_url: '',
        alt_text: '',
        link_url: '',
        placement: 'homepage',
        status: 'draft',
        starts_at: '',
        ends_at: '',
        sort_order: 0,
    });
    id.value = null;
    open.value = true;
}
function edit(b: Banner) {
    Object.assign(f, {
        ...b,
        alt_text: b.alt_text ?? '',
        link_url: b.link_url ?? '',
        starts_at: b.starts_at?.slice(0, 16) ?? '',
        ends_at: b.ends_at?.slice(0, 16) ?? '',
    });
    id.value = b.id;
    open.value = true;
}
async function save() {
    saving.value = true;
    error.value = '';
    try {
        const body = {
            ...f,
            starts_at: f.starts_at || null,
            ends_at: f.ends_at || null,
        };
        await api(
            id.value
                ? `/api/v1/backend/cms/banners/${id.value}`
                : '/api/v1/backend/cms/banners',
            id.value ? 'PUT' : 'POST',
            body,
        );
        open.value = false;
        success.value = id.value ? 'Banner updated successfully.' : 'Banner created successfully.';
        await load();
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        saving.value = false;
    }
}
async function remove(b: Banner) {
    if (!(await confirmDestructiveAction("Delete banner?", `"${b.title}" will be permanently deleted.`))) return;
    try {
        await api(`/api/v1/backend/cms/banners/${b.id}`, 'DELETE');
        success.value = 'Banner deleted successfully.';
        await load();
    } catch (e) {
        error.value = (e as Error).message;
    }
}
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

watch(success, (message) => { if (message) void websiteToast.fire({ icon: 'success', title: message }); });
</script>
<template>
    <ErpLayout
        ><div class="wrap order-master-page">
            <header class="wm-page-heading">
                <div class="wm-heading-left">
                    <nav class="wm-breadcrumb" aria-label="Breadcrumb">
                        <span>Workspace</span><span aria-hidden="true">›</span>
                        <span>Website Management</span><span aria-hidden="true">›</span>
                        <strong>Banner Management</strong>
                    </nav>
                    <div class="wm-heading-row">
                        <span class="wm-heading-icon"><Icon name="image" :size="20" /></span>
                        <div class="wm-heading-copy">
                            <h1>Banner Management</h1>
                            <p>Manage promotional banners, placement and scheduling.</p>
                        </div>
                    </div>
                </div>
                <button class="primary wm-heading-action" @click="reset">
                    <Icon name="plus" :size="16" /> Add banner
                </button>
            </header>
            <p v-if="false" class="error" role="alert">{{ error }}</p>
            <section class="banner-toolbar cms-banner-toolbar">
                <div class="banner-stats">
                    <article><span>Total banners</span><strong>{{ rows.length }}</strong></article>
                    <article><span>Active</span><strong>{{ activeCount }}</strong></article>
                    <article><span>Filtered results</span><strong>{{ filteredRows.length }}</strong></article>
                </div>
                <div class="banner-filters">
                    <input v-model="search" type="search" placeholder="Search banners by title or placement…" aria-label="Search banners">
                    <select v-model="statusFilter" aria-label="Filter banner status">
                        <option value="all">All statuses</option>
                        <option value="active">Active</option>
                        <option value="draft">Draft</option>
                        <option value="scheduled">Scheduled</option>
                        <option value="archived">Archived</option>
                    </select>
                </div>
            </section>
            <section class="banner-grid cms-banner-grid">
                <article v-for="b in filteredRows" :key="b.id" class="banner-card">
                    <div class="banner-visual">
                        <img :src="b.image_url" :alt="b.alt_text || b.title" loading="lazy">
                        <div class="banner-visual-shade"></div>
                        <span class="status-pill" :class="'status-' + b.status">
                            <span class="status-dot"></span>{{ b.status }}
                        </span>
                        <span class="banner-placement">{{ b.placement }}</span>
                    </div>
                    <div class="banner-info">
                        <div class="banner-title-row"><strong :title="b.title">{{ b.title }}</strong><span>#{{ b.sort_order }}</span></div>
                        <div class="banner-meta">
                            <span><Icon name="calendar" :size="13" /> {{ b.starts_at ? new Date(b.starts_at).toLocaleDateString() : 'No start date' }}</span>
                            <span v-if="b.ends_at">Until {{ new Date(b.ends_at).toLocaleDateString() }}</span>
                            <span v-else>No end date</span>
                        </div>
                        <div class="banner-actions">
                            <button @click="edit(b)">Edit banner</button>
                            <button class="danger" @click="remove(b)">Delete</button>
                        </div>
                    </div>
                </article>
                <div v-if="!filteredRows.length" class="banner-empty">
                    <Icon name="image" :size="28"/>
                    <strong>{{ search || statusFilter !== 'all' ? 'No banners match your filters' : 'No banners created yet' }}</strong>
                    <p>{{ search || statusFilter !== 'all' ? 'Try another search or status.' : 'Create your first promotional banner to feature it on your storefront.' }}</p>
                    <button v-if="!search && statusFilter === 'all'" class="primary" @click="reset">＋ Create first banner</button>
                </div>
            </section>
            <Teleport to="body">
<div v-if="open" class="shade" @click.self="open = false">
                <form class="modal" role="dialog" aria-modal="true" aria-labelledby="banner-modal-title" @submit.prevent="save">
                    <header class="modal-header">
                        <div><span class="modal-eyebrow">WEBSITE CONTENT</span><h2 id="banner-modal-title">{{ id ? 'Edit' : 'Create' }} banner</h2><p>Manage banner content, placement and publishing schedule.</p></div>
                        <button type="button" class="modal-close" aria-label="Close dialog" @click="open = false">×</button>
                    </header>
                    <div class="modal-body">
                    <label
                        >Title *<input
                            v-model="f.title"
                            required
                            maxlength="180" /></label
                    ><CmsImageField v-model="f.image_url" label="Banner image *" hint="Upload a banner or choose an existing image URL. A preview appears here." />
                    <label>Alternative text<input v-model="f.alt_text" maxlength="255" placeholder="Describe the banner for screen readers" /></label
                    ><label
                        >Click-through URL<input
                            v-model="f.link_url"
                            type="url" /></label
                    ><label>Placement<select v-model="f.placement" required>
                        <option value="homepage">Homepage</option>
                        <option value="category">Category pages</option>
                        <option value="campaign">Campaign</option>
                        <option value="global">Global</option>
                    </select></label>
                    <div class="two">
                        <label
                            >Status<select v-model="f.status">
                                <option>draft</option>
                                <option>active</option>
                                <option>scheduled</option>
                                <option>archived</option>
                            </select></label
                        ><label
                            >Sort order<input
                                v-model.number="f.sort_order"
                                type="number"
                                min="0"
                        /></label>
                    </div>
                    <div class="two">
                        <label
                            >Starts at<input
                                v-model="f.starts_at"
                                type="datetime-local" /></label
                        ><label
                            >Ends at<input
                                v-model="f.ends_at"
                                type="datetime-local"
                        /></label>
                    </div>
                    </div>
                    <footer class="modal-footer">
                        <button type="button" @click="open = false">
                            Cancel</button
                        ><button class="primary" :disabled="saving">
                            {{ saving ? 'Saving…' : 'Save banner' }}
                        </button>
                    </footer>
                </form>
            </div>
</Teleport>
        </div></ErpLayout
    >
</template>
<style scoped>
.wrap{padding:0}.erp-page-header{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-bottom:24px}.erp-page-heading small{color:#0b9666;font-weight:750;letter-spacing:.12em}.erp-page-title-line{display:flex;align-items:center;gap:14px}.erp-page-title-line h1{font-size:27px;font-weight:750;letter-spacing:-.035em;margin:4px 0;color:#152235}.erp-page-title-line p{color:#718096;margin:3px 0}.primary,.banner-actions button,.banner-empty button{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:10px 15px;border:1px solid #079866;border-radius:10px;background:#079866;color:white;font-weight:700;cursor:pointer}.error{color:#b42318;background:#fff1f0;border:1px solid #ffd4d0;padding:12px 14px;border-radius:10px}.banner-toolbar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin:22px 0 16px}.banner-stats{display:flex;gap:10px;flex-wrap:wrap}.banner-stats article{min-width:116px;padding:11px 14px;border:1px solid #e2eaf0;border-radius:12px;background:#fff;display:grid;gap:3px}.banner-stats span{font-size:11px;color:#718096}.banner-stats strong{font-size:20px;color:#18283b}.banner-filters{display:flex;gap:9px;min-width:min(440px,100%)}.banner-filters input,.banner-filters select{min-width:0;padding:11px 13px;border:1px solid #dce5ec;border-radius:10px;background:#fff;color:#334155}.banner-filters input{flex:1}.banner-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.banner-card{overflow:hidden;border:1px solid #e1e9ef;border-radius:15px;background:#fff;box-shadow:0 2px 8px #1e293b08;transition:transform .18s,box-shadow .18s}.banner-card:hover{transform:translateY(-2px);box-shadow:0 12px 28px #1e293b12}.banner-visual{height:190px;position:relative;background:#f1f5f8;display:grid;place-items:center}.banner-visual img{width:100%;height:100%;object-fit:contain}.status-pill{position:absolute;top:12px;right:12px;padding:5px 9px;border-radius:999px;background:#e8f7ef;color:#08794d;font-size:11px;font-weight:800;text-transform:capitalize}.status-draft{background:#fff5df;color:#9a6700}.status-inactive,.status-archived{background:#f1f3f5;color:#64748b}.status-scheduled{background:#eaf2ff;color:#2457a7}.banner-info{padding:14px 15px}.banner-title-row{display:flex;justify-content:space-between;gap:12px;align-items:center}.banner-title-row strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#17283a}.banner-title-row>span{font-size:11px;color:#8793a2}.banner-meta{display:flex;justify-content:space-between;gap:10px;margin:8px 0 13px;color:#718096;font-size:12px;text-transform:capitalize}.banner-actions{display:flex;gap:8px}.banner-actions button{padding:8px 12px;font-size:12px}.banner-actions .danger{background:#fff;color:#c73535;border-color:#f0d6d6}.banner-empty{grid-column:1/-1;display:grid;justify-items:center;gap:9px;padding:48px 20px;border:1px dashed #cbd9e3;border-radius:14px;background:#fbfdfd;color:#728196;text-align:center}.banner-empty strong{color:#26374a}.banner-empty p{margin:0;font-size:13px}.shade{position:fixed;inset:0;background:#0f172a88;display:grid;place-items:center;z-index:1000;padding:15px}.modal{background:#fff;border-radius:16px;padding:22px;width:min(640px,100%);max-height:90vh;overflow:auto;display:grid;gap:13px;box-shadow:0 24px 80px #0f172a33}.modal h2{margin:0;color:#17283a}.modal label{display:grid;gap:6px;font-size:13px;font-weight:650;color:#334155}.modal input,.modal select{padding:10px 12px;border:1px solid #dce5ec;border-radius:9px;min-width:0}.two{display:grid;grid-template-columns:1fr 1fr;gap:12px}footer{display:flex;justify-content:flex-end;gap:8px;margin-top:8px}footer button{padding:10px 14px;border:1px solid #dce5ec;border-radius:9px;background:#fff;cursor:pointer}@media(max-width:850px){.banner-grid{grid-template-columns:1fr}.banner-toolbar{align-items:stretch;flex-direction:column}.banner-filters{min-width:0}}@media(max-width:600px){.erp-page-header{align-items:flex-start;flex-direction:column}.two{grid-template-columns:1fr}.banner-filters{flex-direction:column}}

/* Premium banner management workspace */
.wrap { min-width:0; }
.cms-hero-header {
  display:flex; align-items:center; justify-content:space-between; gap:22px;
  padding:22px 24px; margin-bottom:22px; border:1px solid #e3ece8;
  border-radius:20px; background:linear-gradient(135deg,#fff 0%,#f3fbf7 100%);
  box-shadow:0 8px 26px rgba(15,55,42,.045);
}
.cms-heading-content { min-width:0; display:grid; gap:14px; }
.cms-breadcrumb { display:flex; align-items:center; flex-wrap:wrap; gap:9px; color:#84918f; font-size:12px; font-weight:600; }
.cms-breadcrumb strong { color:#334155; }
.cms-title-line .erp-page-title-icon {
  width:54px; height:54px; display:grid; place-items:center; flex:none;
  border-radius:16px; color:#078b62; background:#e8f7f1; border:1px solid #ccebdd;
}
.cms-title-line h1 { font-size:clamp(24px,2.1vw,31px); line-height:1.15; }
.cms-header-action { min-height:46px; padding:0 18px; border-radius:12px; box-shadow:0 7px 16px rgba(7,139,98,.16); transition:transform .18s,box-shadow .18s,background .18s; }
.cms-header-action:hover { transform:translateY(-2px); background:#06734f; box-shadow:0 11px 22px rgba(7,139,98,.22); }
.cms-header-action:focus-visible { outline:3px solid rgba(16,185,129,.25); outline-offset:3px; }
.cms-banner-toolbar { align-items:flex-end; padding:16px; border:1px solid #e5eceb; border-radius:17px; background:linear-gradient(180deg,#fff,#fbfdfc); box-shadow:0 5px 18px rgba(15,23,42,.035); }
.banner-stats article { min-width:130px; padding:13px 16px; border-radius:13px; background:#fff; box-shadow:0 2px 7px rgba(15,23,42,.025); }
.banner-stats article strong { font-size:23px; letter-spacing:-.04em; }
.banner-filters input:focus,.banner-filters select:focus { outline:3px solid rgba(16,185,129,.13); border-color:#65b99b; }
.cms-banner-grid { gap:18px; }
.banner-card { border-radius:18px; border-color:#e2eae7; box-shadow:0 5px 18px rgba(15,23,42,.045); }
.banner-card:hover { transform:translateY(-4px); border-color:#b8dfcf; box-shadow:0 16px 34px rgba(15,65,48,.11); }
.banner-visual { height:auto; aspect-ratio:16/8.5; overflow:hidden; background:linear-gradient(135deg,#f1f6f4,#e8efec); }
.banner-visual img { object-fit:contain; padding:10px; transition:transform .35s ease; }
.banner-card:hover .banner-visual img { transform:scale(1.025); }
.banner-visual-shade { position:absolute; inset:0; pointer-events:none; background:linear-gradient(180deg,rgba(15,23,42,.13),transparent 38%,rgba(15,23,42,.08)); }
.status-pill { top:13px; right:13px; display:inline-flex; align-items:center; gap:7px; padding:7px 11px; border:1px solid rgba(255,255,255,.75); box-shadow:0 3px 12px rgba(15,23,42,.10); backdrop-filter:blur(10px); }
.status-dot { width:7px; height:7px; border-radius:50%; background:currentColor; }
.banner-placement { position:absolute; left:13px; bottom:13px; padding:6px 10px; border:1px solid rgba(255,255,255,.6); border-radius:8px; color:#263a35; background:rgba(255,255,255,.88); font-size:10px; font-weight:750; text-transform:uppercase; letter-spacing:.06em; backdrop-filter:blur(8px); }
.banner-info { padding:16px 17px 17px; }
.banner-title-row strong { font-size:14px; }
.banner-title-row>span { padding:4px 7px; border-radius:7px; background:#f3f7f5; color:#647a70; font-weight:700; }
.banner-meta { align-items:center; flex-wrap:wrap; color:#7b8985; font-size:11px; }
.banner-meta span:first-child { display:inline-flex; align-items:center; gap:5px; }
.banner-actions { padding-top:12px; border-top:1px solid #eef2f0; }
.banner-actions button { min-height:36px; border-radius:9px; transition:transform .16s,box-shadow .16s,background .16s; }
.banner-actions button:hover { transform:translateY(-1px); box-shadow:0 5px 12px rgba(15,23,42,.08); }
.banner-actions .danger:hover { background:#fff3f2; border-color:#efc3bf; }
@media(max-width:850px) {
  .cms-banner-toolbar { align-items:stretch; }
  .banner-stats { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); }
  .banner-stats article { min-width:0; }
}
@media(max-width:640px) {
  .cms-hero-header { align-items:flex-start; flex-direction:column; padding:18px; border-radius:16px; }
  .cms-title-line { align-items:flex-start; gap:12px; }
  .cms-title-line .erp-page-title-icon { width:46px; height:46px; border-radius:14px; }
  .cms-header-action { width:100%; justify-content:center; }
  .banner-stats { grid-template-columns:1fr; }
  .banner-filters { flex-direction:column; }
  .banner-filters input,.banner-filters select { width:100%; }
}


/* Shared Website Management page-heading standard, aligned with Orders Management */
.wm-page-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 24px;
  width: 100%;
  min-width: 0;
  margin: 0 0 22px;
  padding: 4px 0 0;
  border: 0;
  border-radius: 0;
  background: transparent;
  box-shadow: none;
}
.wm-heading-left {
  display: grid;
  gap: 14px;
  min-width: 0;
}
.wm-breadcrumb {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 9px;
  color: #89939f;
  font-size: 12px;
  line-height: 1.4;
  font-weight: 600;
}
.wm-breadcrumb strong { color: #596575; font-weight: 700; }
.wm-heading-row {
  display: flex;
  align-items: center;
  gap: 14px;
  min-width: 0;
}
.wm-heading-icon {
  display: grid;
  place-items: center;
  flex: 0 0 50px;
  width: 50px;
  height: 50px;
  border: 1px solid #d8eee5;
  border-radius: 14px;
  color: #079866;
  background: #eaf8f2;
}
.wm-heading-copy { min-width: 0; }
.wm-heading-copy h1 {
  margin: 0 0 5px;
  color: #172536;
  font-size: clamp(23px, 2vw, 29px);
  line-height: 1.16;
  font-weight: 760;
  letter-spacing: -.045em;
}
.wm-heading-copy p {
  margin: 0;
  color: #788493;
  font-size: 14px;
  line-height: 1.5;
}
.wm-heading-action {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: none;
  gap: 8px;
  min-height: 46px;
  padding: 0 18px;
  border: 1px solid #079866;
  border-radius: 11px;
  background: #079866;
  color: #fff;
  font-size: 13px;
  font-weight: 700;
  box-shadow: 0 5px 13px rgba(7, 152, 102, .14);
  cursor: pointer;
  transition: transform .18s ease, background .18s ease, box-shadow .18s ease;
}
.wm-heading-action:hover {
  transform: translateY(-1px);
  background: #087e57;
  box-shadow: 0 8px 18px rgba(7, 126, 87, .2);
}
.wm-heading-action:focus-visible {
  outline: 3px solid rgba(16, 185, 129, .25);
  outline-offset: 3px;
}
@media (max-width: 760px) {
  .wm-page-heading {
    align-items: flex-start;
    flex-direction: column;
    gap: 16px;
    margin-bottom: 18px;
  }
  .wm-heading-left { gap: 11px; }
  .wm-heading-row { align-items: flex-start; gap: 11px; }
  .wm-heading-icon { flex-basis: 44px; width: 44px; height: 44px; border-radius: 12px; }
  .wm-heading-copy h1 { font-size: 23px; }
  .wm-heading-copy p { font-size: 13px; }
  .wm-heading-action { width: 100%; min-height: 44px; }
}
@media (prefers-reduced-motion: reduce) {
  .wm-heading-action { transition: none; }
}

/* Canonical Website Management modal shell */
.shade { padding:18px; overflow:hidden; isolation:isolate; background:rgba(15,23,42,.58); backdrop-filter:blur(8px); }
.modal { width:min(720px,100%); max-height:min(90dvh,900px); height:auto; padding:0; display:flex; flex-direction:column; gap:0; overflow:hidden; border:1px solid #e3e9ee; border-radius:20px; background:#fff; }
.modal-header { flex:0 0 auto; display:flex; align-items:flex-start; justify-content:space-between; gap:16px; padding:20px 24px; border-bottom:1px solid #e8edf2; background:#fff; }
.modal-header h2 { margin:4px 0 3px; font-size:19px; font-weight:800; letter-spacing:-.025em; }
.modal-header p { margin:0; color:#718096; font-size:12px; font-weight:400; }
.modal-eyebrow { color:#078b62; font-size:9px; font-weight:850; letter-spacing:.13em; }
.modal-close { flex:none; width:34px; height:34px; padding:0; border:1px solid #e1e8ed; border-radius:9px; background:#f8fafb; color:#526174; font-size:22px; line-height:1; }
.modal-body { flex:1 1 auto; min-height:0; overflow-y:auto; overscroll-behavior:contain; scrollbar-gutter:stable; display:grid; gap:14px; padding:20px 24px; }
.modal-body label { min-width:0; }
.modal-footer { flex:0 0 auto; display:flex; justify-content:flex-end; gap:9px; margin:0; padding:14px 24px; border-top:1px solid #e8edf2; background:#fff; }
.modal-footer button { min-height:40px; padding:9px 15px; border-radius:9px; }
.modal-footer .primary { min-width:120px; }
@media(max-width:600px) {
 .shade { padding:10px; }
 .modal { max-height:94dvh; border-radius:16px; }
 .modal-header { padding:16px 18px; }
 .modal-body { padding:16px 18px; }
 .modal-footer { padding:12px 18px; }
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

:global(.madina-website-confirm) {
  width: min(440px, calc(100vw - 28px)) !important;
  padding: 26px 24px 22px !important;
  border: 1px solid #e4eaf0 !important;
  border-radius: 20px !important;
  box-shadow: 0 24px 70px rgba(15, 23, 42, .24) !important;
}
:global(.madina-website-confirm .swal2-title) { color: #172033 !important; font-size: 19px !important; font-weight: 800 !important; }
:global(.madina-website-confirm .swal2-html-container) { color: #64748b !important; font-size: 13px !important; line-height: 1.6 !important; }
:global(.madina-website-confirm-primary), :global(.madina-website-confirm-cancel) {
  min-height: 40px !important; padding: 0 18px !important; border: 0 !important;
  border-radius: 10px !important; font-size: 13px !important; font-weight: 750 !important;
}
:global(.madina-website-confirm-primary) { background: #079866 !important; color: #fff !important; }
:global(.madina-website-confirm-cancel) { background: #eef2f6 !important; color: #344054 !important; }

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

/* Browser-viewport modal; Teleport removes the ERP content stacking context. */
.shade {
  position: fixed !important; inset: 0 !important; z-index: 24000 !important;
  width: 100vw !important; height: 100dvh !important; min-height: 100dvh !important;
  display: grid !important; place-items: center !important;
  padding: clamp(12px, 3vw, 28px) !important; overflow: hidden !important;
  background: rgba(15, 23, 42, .58) !important; backdrop-filter: blur(8px);
}
.modal {
  width: min(760px, 100%) !important; max-height: min(92dvh, 900px) !important;
  min-height: 0 !important; padding: 0 !important; margin: 0 !important;
  display: flex !important; flex-direction: column !important; gap: 0 !important;
  overflow: hidden !important; border: 1px solid #e3e9ee !important;
  border-radius: 20px !important; background: #fff !important;
  box-shadow: 0 28px 90px rgba(15, 23, 42, .28) !important;
}
.modal-header, .modal-footer { flex: 0 0 auto !important; }
.modal-body {
  flex: 1 1 auto !important; min-height: 0 !important; overflow-y: auto !important;
  overscroll-behavior: contain; scrollbar-gutter: stable; -webkit-overflow-scrolling: touch;
}
@media (max-width: 640px) {
  .shade { padding: 8px !important; }
  .modal { width: 100% !important; max-height: 96dvh !important; border-radius: 16px !important; }
}

</style>
