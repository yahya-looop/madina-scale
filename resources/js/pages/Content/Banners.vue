<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import CmsImageField from '@/components/cms/CmsImageField.vue';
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
        await load();
    } catch (e) {
        error.value = (e as Error).message;
    } finally {
        saving.value = false;
    }
}
async function remove(b: Banner) {
    if (!confirm(`Delete banner "${b.title}"?`)) return;
    try {
        await api(`/api/v1/backend/cms/banners/${b.id}`, 'DELETE');
        await load();
    } catch (e) {
        error.value = (e as Error).message;
    }
}
onMounted(load);
</script>
<template>
    <ErpLayout
        ><div class="wrap order-master-page">
            <header class="erp-page-header">
                <div class="erp-page-heading">
                    <nav class="erp-page-breadcrumb" aria-label="Breadcrumb">
                        <span>Workspace</span><span aria-hidden="true">›</span
                        ><span>Website Management</span
                        ><span aria-hidden="true">›</span
                        ><strong>Banner Management</strong>
                    </nav>
                    <div class="erp-page-title-line">
                        <span class="erp-page-title-icon"
                            ><Icon name="image" :size="20"
                        /></span>
                        <div>
                            <small>WEBSITE MANAGEMENT</small>
                            <h1>Banner Management</h1>
                            <p>
                                Manage promotional banners, placement and
                                scheduling.
                            </p>
                        </div>
                    </div>
                </div>
                <button class="primary" @click="reset">＋ Add banner</button>
            </header>
            <p v-if="error" class="error">{{ error }}</p>
            <section class="banner-toolbar">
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
            <section class="banner-grid">
                <article v-for="b in filteredRows" :key="b.id" class="banner-card">
                    <div class="banner-visual">
                        <img :src="b.image_url" :alt="b.alt_text || b.title" loading="lazy">
                        <span class="status-pill" :class="'status-' + b.status">{{ b.status }}</span>
                    </div>
                    <div class="banner-info">
                        <div class="banner-title-row"><strong :title="b.title">{{ b.title }}</strong><span>#{{ b.sort_order }}</span></div>
                        <div class="banner-meta"><span>{{ b.placement }}</span><span>{{ b.starts_at ? new Date(b.starts_at).toLocaleDateString() : 'No start date' }}</span></div>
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
            <div v-if="open" class="shade" @click.self="open = false">
                <form class="modal" @submit.prevent="save">
                    <h2>{{ id ? 'Edit' : 'Create' }} banner</h2>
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
                    <footer>
                        <button type="button" @click="open = false">
                            Cancel</button
                        ><button class="primary" :disabled="saving">
                            {{ saving ? 'Saving…' : 'Save banner' }}
                        </button>
                    </footer>
                </form>
            </div>
        </div></ErpLayout
    >
</template>
<style scoped>
.wrap{padding:0}.erp-page-header{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-bottom:24px}.erp-page-heading small{color:#0b9666;font-weight:750;letter-spacing:.12em}.erp-page-title-line{display:flex;align-items:center;gap:14px}.erp-page-title-line h1{font-size:27px;font-weight:750;letter-spacing:-.035em;margin:4px 0;color:#152235}.erp-page-title-line p{color:#718096;margin:3px 0}.primary,.banner-actions button,.banner-empty button{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:10px 15px;border:1px solid #079866;border-radius:10px;background:#079866;color:white;font-weight:700;cursor:pointer}.error{color:#b42318;background:#fff1f0;border:1px solid #ffd4d0;padding:12px 14px;border-radius:10px}.banner-toolbar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin:22px 0 16px}.banner-stats{display:flex;gap:10px;flex-wrap:wrap}.banner-stats article{min-width:116px;padding:11px 14px;border:1px solid #e2eaf0;border-radius:12px;background:#fff;display:grid;gap:3px}.banner-stats span{font-size:11px;color:#718096}.banner-stats strong{font-size:20px;color:#18283b}.banner-filters{display:flex;gap:9px;min-width:min(440px,100%)}.banner-filters input,.banner-filters select{min-width:0;padding:11px 13px;border:1px solid #dce5ec;border-radius:10px;background:#fff;color:#334155}.banner-filters input{flex:1}.banner-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.banner-card{overflow:hidden;border:1px solid #e1e9ef;border-radius:15px;background:#fff;box-shadow:0 2px 8px #1e293b08;transition:transform .18s,box-shadow .18s}.banner-card:hover{transform:translateY(-2px);box-shadow:0 12px 28px #1e293b12}.banner-visual{height:190px;position:relative;background:#f1f5f8;display:grid;place-items:center}.banner-visual img{width:100%;height:100%;object-fit:contain}.status-pill{position:absolute;top:12px;right:12px;padding:5px 9px;border-radius:999px;background:#e8f7ef;color:#08794d;font-size:11px;font-weight:800;text-transform:capitalize}.status-draft{background:#fff5df;color:#9a6700}.status-inactive,.status-archived{background:#f1f3f5;color:#64748b}.status-scheduled{background:#eaf2ff;color:#2457a7}.banner-info{padding:14px 15px}.banner-title-row{display:flex;justify-content:space-between;gap:12px;align-items:center}.banner-title-row strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#17283a}.banner-title-row>span{font-size:11px;color:#8793a2}.banner-meta{display:flex;justify-content:space-between;gap:10px;margin:8px 0 13px;color:#718096;font-size:12px;text-transform:capitalize}.banner-actions{display:flex;gap:8px}.banner-actions button{padding:8px 12px;font-size:12px}.banner-actions .danger{background:#fff;color:#c73535;border-color:#f0d6d6}.banner-empty{grid-column:1/-1;display:grid;justify-items:center;gap:9px;padding:48px 20px;border:1px dashed #cbd9e3;border-radius:14px;background:#fbfdfd;color:#728196;text-align:center}.banner-empty strong{color:#26374a}.banner-empty p{margin:0;font-size:13px}.shade{position:fixed;inset:0;background:#0f172a88;display:grid;place-items:center;z-index:1000;padding:15px}.modal{background:#fff;border-radius:16px;padding:22px;width:min(640px,100%);max-height:90vh;overflow:auto;display:grid;gap:13px;box-shadow:0 24px 80px #0f172a33}.modal h2{margin:0;color:#17283a}.modal label{display:grid;gap:6px;font-size:13px;font-weight:650;color:#334155}.modal input,.modal select{padding:10px 12px;border:1px solid #dce5ec;border-radius:9px;min-width:0}.two{display:grid;grid-template-columns:1fr 1fr;gap:12px}footer{display:flex;justify-content:flex-end;gap:8px;margin-top:8px}footer button{padding:10px 14px;border:1px solid #dce5ec;border-radius:9px;background:#fff;cursor:pointer}@media(max-width:850px){.banner-grid{grid-template-columns:1fr}.banner-toolbar{align-items:stretch;flex-direction:column}.banner-filters{min-width:0}}@media(max-width:600px){.erp-page-header{align-items:flex-start;flex-direction:column}.two{grid-template-columns:1fr}.banner-filters{flex-direction:column}}
</style>
