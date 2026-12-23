<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import CmsImageField from '@/components/cms/CmsImageField.vue';
type Section = {
    id: number;
    name: string;
    key: string;
    type: string;
    content: Record<string, unknown>;
    is_active: boolean;
};
const rows = ref<Section[]>([]),
    error = ref(''),
    open = ref(false),
    id = ref<number | null>(null),
    saving = ref(false);
const f = reactive({
    name: '',
    key: '',
    type: 'rich_text',
    content: '{}',
    is_active: true,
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
        rows.value = (await api('/api/v1/backend/cms/sections')).data ?? [];
    } catch (e) {
        error.value = (e as Error).message;
    }
}
function getContentImage(): string {
    try { const value = JSON.parse(f.content); return typeof value.image_url === 'string' ? value.image_url : ''; }
    catch { return ''; }
}
function setContentImage(url: string): void {
    try {
        const value = JSON.parse(f.content);
        if (!value || Array.isArray(value) || typeof value !== 'object') return;
        value.image_url = url;
        f.content = JSON.stringify(value, null, 2);
    } catch { error.value = 'Please enter valid Content JSON before selecting an image.'; }
}
function reset() {
    Object.assign(f, {
        name: '',
        key: '',
        type: 'rich_text',
        content: '{}',
        is_active: true,
    });
    id.value = null;
    open.value = true;
}
function edit(s: Section) {
    Object.assign(f, {
        name: s.name,
        key: s.key,
        type: s.type,
        content: JSON.stringify(s.content, null, 2),
        is_active: s.is_active,
    });
    id.value = s.id;
    open.value = true;
}
async function save() {
    saving.value = true;
    error.value = '';
    try {
        const content = JSON.parse(f.content);
        if (!content || Array.isArray(content) || typeof content !== 'object')
            throw Error('Content must be a JSON object.');
        const body = { ...f, content };
        await api(
            id.value
                ? `/api/v1/backend/cms/sections/${id.value}`
                : '/api/v1/backend/cms/sections',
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
async function remove(s: Section) {
    if (!confirm(`Delete reusable section "${s.name}"?`)) return;
    try {
        await api(`/api/v1/backend/cms/sections/${s.id}`, 'DELETE');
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
            <header class="wm-page-heading">
                <div class="wm-heading-left">
                    <nav class="wm-breadcrumb" aria-label="Breadcrumb">
                        <span>Workspace</span><span aria-hidden="true">›</span>
                        <span>Website Management</span><span aria-hidden="true">›</span>
                        <strong>Reusable Sections</strong>
                    </nav>
                    <div class="wm-heading-row">
                        <span class="wm-heading-icon"><Icon name="layout-grid" :size="20" /></span>
                        <div class="wm-heading-copy">
                            <h1>Reusable Content Sections</h1>
                            <p>Create structured content blocks that can be reused across website pages.</p>
                        </div>
                    </div>
                </div>
                <button class="primary wm-heading-action" @click="reset">
                    <Icon name="plus" :size="16" /> Create section
                </button>
            </header>
            <p v-if="error" class="error">{{ error }}</p>
            <section class="list cms-section-list">
                <article v-for="s in rows" :key="s.id">
                    <div>
                        <strong>{{ s.name }}</strong
                        ><code>{{ s.key }}</code
                        ><small
                            >{{ s.type }} ·
                            {{ s.is_active ? 'Active' : 'Inactive' }}</small
                        >
                    </div>
                    <div>
                        <button @click="edit(s)">Edit</button>
                        <button class="danger" @click="remove(s)">
                            Delete
                        </button>
                    </div>
                </article>
                <p v-if="!rows.length" class="empty">
                    No reusable sections yet.
                </p>
            </section>
            <div v-if="open" class="shade" @click.self="open = false">
                <form class="modal" @submit.prevent="save">
                    <h2>{{ id ? 'Edit' : 'Create' }} section</h2>
                    <label
                        >Name<input
                            v-model="f.name"
                            required
                            maxlength="180" /></label
                    ><label
                        >Unique key<input
                            v-model="f.key"
                            required
                            pattern="[A-Za-z0-9_-]+"
                            maxlength="190" /></label
                    ><label
                        >Section type<select v-model="f.type">
                            <option value="rich_text">Rich text</option>
                            <option value="hero">Hero</option>
                            <option value="image_text">Image + text</option>
                            <option value="feature_grid">Feature grid</option>
                            <option value="cta">Call to action</option>
                        </select></label
                    ><CmsImageField v-if="f.type === 'hero' || f.type === 'image_text'" :model-value="getContentImage()" label="Section image" hint="Upload or select the image used by this section." @update:model-value="setContentImage" />
                    <label
                        >Content JSON<textarea
                            v-model="f.content"
                            rows="10"
                            spellcheck="false"
                        ></textarea></label
                    ><label class="check"
                        ><input v-model="f.is_active" type="checkbox" />
                        Active</label
                    >
                    <footer>
                        <button type="button" @click="open = false">
                            Cancel</button
                        ><button class="primary" :disabled="saving">
                            {{ saving ? 'Saving…' : 'Save section' }}
                        </button>
                    </footer>
                </form>
            </div>
        </div></ErpLayout
    >
</template>
<style scoped>
.wrap {
    padding: 0;
}
header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-bottom: 20px;
}
small {
    display: block;
    color: #64748b;
}
h1 {
    font-size: 25px;
    margin: 4px 0;
}
p {
    color: #64748b;
}
button {
    padding: 8px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: white;
    cursor: pointer;
}
.primary {
    background: #174c3c;
    color: white;
    border-color: #174c3c;
}
.danger,
.error {
    color: #b91c1c;
}
.list {
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    background: white;
}
.list article {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 15px;
    border-bottom: 1px solid #edf0f4;
}
.list article:last-child {
    border: 0;
}
.list code {
    display: inline-block;
    margin-left: 12px;
    background: #f1f5f9;
    padding: 3px 6px;
    border-radius: 5px;
}
.empty {
    text-align: center;
    padding: 30px;
}
.shade {
    position: fixed;
    inset: 0;
    background: #0f172a88;
    display: grid;
    place-items: center;
    z-index: 1000;
    padding: 15px;
}
.modal {
    background: white;
    border-radius: 14px;
    padding: 22px;
    width: min(620px, 100%);
    max-height: 90vh;
    overflow: auto;
    display: grid;
    gap: 12px;
}
.modal h2 {
    margin: 0;
}
.modal label {
    display: grid;
    gap: 5px;
    font-size: 13px;
    font-weight: 600;
}
.modal input,
.modal select,
.modal textarea {
    padding: 10px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    min-width: 0;
    font: inherit;
}
.modal textarea {
    font-family: monospace;
}
.modal .check {
    display: flex;
    align-items: center;
}
footer {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 8px;
}
@media (max-width: 600px) {
    header {
        align-items: flex-start;
        flex-direction: column;
    }
}

/* Consistent premium Website Management heading and section inventory */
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
.cms-title-line { display:flex; align-items:center; gap:16px; }
.cms-title-line .erp-page-title-icon {
  width:54px; height:54px; display:grid; place-items:center; flex:none;
  border-radius:16px; color:#078b62; background:#e8f7f1; border:1px solid #ccebdd;
}
.cms-title-line h1 { margin:3px 0 5px; color:#172536; font-size:clamp(24px,2.1vw,31px); line-height:1.15; font-weight:780; letter-spacing:-.045em; }
.cms-title-line p { margin:0; color:#718096; line-height:1.55; }
.cms-header-action { min-height:46px; padding:0 18px; border-radius:12px; background:#079866; color:#fff; border-color:#079866; font-weight:750; box-shadow:0 7px 16px rgba(7,139,98,.16); transition:transform .18s,box-shadow .18s,background .18s; }
.cms-header-action:hover { transform:translateY(-2px); background:#06734f; box-shadow:0 11px 22px rgba(7,139,98,.22); }
.cms-header-action:focus-visible { outline:3px solid rgba(16,185,129,.25); outline-offset:3px; }
.cms-section-list { overflow:hidden; border-color:#e3ebe8; border-radius:17px; box-shadow:0 6px 20px rgba(15,23,42,.04); }
.cms-section-list article { padding:17px 19px; transition:background .18s; }
.cms-section-list article:hover { background:#f8fcfa; }
.cms-section-list article>div:first-child { display:grid; gap:5px; }
.cms-section-list article strong { color:#1d2d3b; font-size:14px; }
.cms-section-list article code { width:max-content; max-width:100%; margin:0; color:#087a58; background:#edf8f3; overflow-wrap:anywhere; }
.cms-section-list article small { color:#7b8a85; font-size:11px; }
.cms-section-list article>div:last-child { display:flex; gap:8px; }
.cms-section-list article button { border-radius:9px; transition:background .16s,border-color .16s,color .16s,transform .16s; }
.cms-section-list article button:hover { transform:translateY(-1px); border-color:#a9d7c4; color:#087a58; background:#f2faf6; }
.cms-section-list article button.danger:hover { color:#b42318; border-color:#efc3bf; background:#fff4f2; }
.cms-section-list .empty { padding:54px 20px; color:#718096; }
@media(max-width:760px) {
  .cms-hero-header { align-items:flex-start; flex-direction:column; padding:18px; border-radius:16px; }
  .cms-title-line { align-items:flex-start; gap:12px; }
  .cms-title-line .erp-page-title-icon { width:46px; height:46px; border-radius:14px; }
  .cms-header-action { width:100%; justify-content:center; }
  .cms-section-list article { align-items:flex-start; flex-direction:column; }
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
</style>
