<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import InventoryToastStack from '@/components/inventory/InventoryToastStack.vue';
import { notifyInventory } from '@/composables/inventoryToast';

type Rule = { field: string; operator: string; value?: string | number | boolean };
type Segment = { id: number; name: string; description: string | null; rules: Rule[]; is_active: boolean; matched_count?: number };
type Preview = { matched_count: number; data: { data: { id: number; name: string; phone: string | null; customer_code: string }[] } };
const rows = ref<Segment[]>([]);
const name = ref(''); const description = ref('');
const field = ref('status'); const operator = ref('='); const value = ref('active');
const rules = ref<Rule[]>([]);
const editing = ref<Segment | null>(null);
const preview = ref<Preview | null>(null);
const notice = ref(''); const error = ref('');
const noticeTitle = ref('Customer segment updated'); const errorTitle = ref('Customer segment action failed');
const loading = ref(false); const previewLoading = ref(false); const saving = ref(false);
const isActive = ref(true); const showForm = ref(false); const confirmTarget = ref<Segment | null>(null);
const search = ref(''); const statusFilter = ref('all');

watch(notice, (message) => { if (message) { notifyInventory('success', message, noticeTitle.value); notice.value = ''; } });
watch(error, (message) => { if (message) { notifyInventory('error', message, errorTitle.value); error.value = ''; } });

const fields = [
    { value: 'status', label: 'Customer status' }, { value: 'district', label: 'District' }, { value: 'division', label: 'Division' },
    { value: 'has_phone', label: 'Has phone' }, { value: 'has_email', label: 'Has email' }, { value: 'min_orders', label: 'Minimum orders' },
    { value: 'min_spend', label: 'Minimum spend' }, { value: 'last_order_days', label: 'Ordered within days' }, { value: 'repeat_customer', label: 'Repeat customer' },
];
const booleanFields = ['has_phone', 'has_email', 'repeat_customer'];
const filteredRows = computed(() => rows.value.filter((segment) => {
    const q = search.value.trim().toLowerCase();
    const matchesSearch = !q || [segment.name, segment.description ?? ''].some((value) => value.toLowerCase().includes(q));
    const matchesStatus = statusFilter.value === 'all' || (statusFilter.value === 'active' ? segment.is_active : !segment.is_active);
    return matchesSearch && matchesStatus;
}));
const activeCount = computed(() => rows.value.filter((segment) => segment.is_active).length);
const inactiveCount = computed(() => rows.value.length - activeCount.value);
const ruleCount = computed(() => rows.value.reduce((sum, segment) => sum + (segment.rules?.length ?? 0), 0));
const headers = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

async function csrfToken(): Promise<string> {
    const response = await fetch('/api/v1/storefront/csrf-token', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error('Your session may have expired. Refresh the page and try again.');
    return (await response.json()).token as string;
}
async function request(url: string, method = 'GET', body?: unknown) {
    const token = method === 'GET' ? '' : await csrfToken();
    const response = await fetch(url, { method, credentials: 'same-origin', headers: { ...headers, ...(token ? { 'X-CSRF-TOKEN': token } : {}) }, ...(body === undefined ? {} : { body: JSON.stringify(body) }) });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const validation = Object.values(payload.errors ?? {}).flat().filter(Boolean).join(' ');
        throw new Error(validation || payload.message || `Request failed (${response.status}).`);
    }
    return payload;
}
function defaultOperator() {
    operator.value = booleanFields.includes(field.value) ? 'is_true' : field.value === 'district' ? 'contains' : field.value === 'status' || field.value === 'division' ? '=' : '>=';
    value.value = field.value === 'status' ? 'active' : '';
}
function addRule() {
    if (!booleanFields.includes(field.value) && String(value.value).trim() === '') {
        errorTitle.value = 'Condition value required'; error.value = 'Enter a value for this condition.'; return;
    }
    rules.value.push({ field: field.value, operator: operator.value, ...(booleanFields.includes(field.value) ? {} : { value: value.value }) });
    value.value = '';
    error.value = '';
    noticeTitle.value = 'Condition added';
    notifyInventory('success', 'Condition added to the segment rule set.', noticeTitle.value);
}
function removeRule(index: number) { rules.value.splice(index, 1); }
function ruleLabel(rule: Rule) {
    const label = fields.find((item) => item.value === rule.field)?.label ?? rule.field;
    return `${label} ${rule.operator.replace('_', ' ')}${rule.value !== undefined ? ` ${rule.value}` : ''}`;
}
async function load() {
    loading.value = true; error.value = '';
    try {
        const payload = await request('/api/v1/backend/customer-segments');
        // Laravel paginators return their records in the top-level `data` array.
        // Also accept the wrapped `{ data: { data: [...] } }` shape for compatibility.
        const records = Array.isArray(payload.data) ? payload.data : payload.data?.data;
        rows.value = Array.isArray(records) ? records : [];
    } catch (e: any) {
        errorTitle.value = 'Could not load segments'; error.value = e.message || 'Could not load customer segments.';
    } finally { loading.value = false; }
}
function edit(segment?: Segment) {
    editing.value = segment ?? null;
    name.value = segment?.name ?? ''; description.value = segment?.description ?? '';
    rules.value = segment ? JSON.parse(JSON.stringify(segment.rules ?? [])) : [];
    isActive.value = segment?.is_active ?? true; preview.value = null; showForm.value = true;
    field.value = 'status'; operator.value = '='; value.value = 'active';
}
async function save() {
    if (!name.value.trim()) { errorTitle.value = 'Segment name required'; error.value = 'Enter a segment name.'; return; }
    if (!rules.value.length) { errorTitle.value = 'Segment conditions required'; error.value = 'Add at least one condition before saving.'; return; }
    saving.value = true; error.value = '';
    const isEditing = !!editing.value;
    try {
        const url = editing.value ? `/api/v1/backend/customer-segments/${editing.value.id}` : '/api/v1/backend/customer-segments';
        const payload = await request(url, isEditing ? 'PUT' : 'POST', { name: name.value.trim(), description: description.value.trim() || null, rules: rules.value, is_active: isActive.value });
        noticeTitle.value = isEditing ? 'Customer segment updated' : 'Customer segment created';
        notice.value = `Segment ${isEditing ? 'updated' : 'created'} successfully · ${payload.matched_count ?? 0} matching customers`;
        showForm.value = false; editing.value = null; await load();
    } catch (e: any) {
        errorTitle.value = isEditing ? 'Could not update segment' : 'Could not create segment';
        error.value = e.message || 'Could not save the segment.';
    } finally { saving.value = false; }
}
async function runPreview(segment: Segment) {
    error.value = ''; preview.value = null; previewLoading.value = true;
    try {
        preview.value = await request(`/api/v1/backend/customer-segments/${segment.id}/preview`);
        notifyInventory('success', `${preview.value.matched_count} customers currently match “${segment.name}”.`, 'Segment preview ready');
    } catch (e: any) {
        errorTitle.value = 'Could not preview segment'; error.value = e.message || 'Could not preview this segment.';
    } finally { previewLoading.value = false; }
}
function remove(segment: Segment) { confirmTarget.value = segment; }
async function confirmRemove() {
    const segment = confirmTarget.value;
    if (!segment) return;
    saving.value = true;
    try {
        await request(`/api/v1/backend/customer-segments/${segment.id}`, 'DELETE');
        confirmTarget.value = null; preview.value = null;
        noticeTitle.value = 'Customer segment deleted'; notice.value = `“${segment.name}” was deleted successfully. Customer records were not affected.`;
        await load();
    } catch (e: any) {
        errorTitle.value = 'Could not delete segment'; error.value = e.message || 'Could not delete the segment.';
    } finally { saving.value = false; }
}
onMounted(load);
</script>

<template>
    <Head title="Customer Segments" />
    <ErpLayout>
        <main class="customer-collection-page">
            <header class="collection-page-head">
                <div class="collection-heading">
                    <nav class="collection-crumb" aria-label="Breadcrumb"><span>Sales</span><Icon name="chevron-right" :size="13" /><span>Customers</span><Icon name="chevron-right" :size="13" /><strong>Customer Segments</strong></nav>
                    <div class="collection-title-line"><span class="collection-hero-icon violet"><Icon name="filter" :size="22" /></span><div><h1>Customer Segments</h1><p>Build dynamic audiences from live customer and order data.</p></div></div>
                </div>
                <button class="collection-btn primary" type="button" @click="edit()"><Icon name="plus" :size="15" /> New segment</button>
            </header>

            <InventoryToastStack />

            <section class="collection-stats" aria-label="Customer segment summary">
                <article><div class="collection-metric-top"><span>Total segments</span><i class="blue"><Icon name="filter" :size="18" /></i></div><strong>{{ rows.length }}</strong><small>Saved dynamic audiences</small></article>
                <article><div class="collection-metric-top"><span>Active segments</span><i class="green"><Icon name="check-circle-2" :size="18" /></i></div><strong>{{ activeCount }}</strong><small>Available for audience matching</small></article>
                <article><div class="collection-metric-top"><span>Audience rules</span><i class="teal"><Icon name="list-filter" :size="18" /></i></div><strong>{{ ruleCount }}</strong><small>{{ inactiveCount }} inactive segments</small></article>
            </section>

            <section class="collection-panel">
                <div class="collection-panel-head"><div><h2>Segment register</h2><p>Review saved audience rules and matching customers.</p></div><span class="collection-record-count">{{ filteredRows.length }} matching segments</span></div>
                <div class="collection-toolbar">
                    <label class="collection-search"><Icon name="search" :size="16" /><input v-model="search" type="search" placeholder="Search segment name or description..." /><button v-if="search" type="button" aria-label="Clear search" @click="search = ''"><Icon name="x" :size="14" /></button></label>
                    <div class="collection-filters"><label><span>Status</span><select v-model="statusFilter"><option value="all">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></label><button class="collection-btn secondary" type="button" :disabled="loading" @click="load"><Icon name="refresh-cw" :size="14" /> Refresh</button></div>
                </div>
                <div v-if="loading" class="collection-state"><span class="collection-spinner"></span><strong>Loading customer segments</strong><small>Retrieving saved audience rules.</small></div>
                <div v-else-if="!filteredRows.length" class="collection-empty"><span><Icon name="filter" :size="23" /></span><strong>{{ search || statusFilter !== 'all' ? 'No matching segments' : 'No segments created yet' }}</strong><p>{{ search || statusFilter !== 'all' ? 'Try changing your search or status filter.' : 'Create a segment to define a dynamic customer audience.' }}</p><button v-if="!search && statusFilter === 'all'" class="collection-btn primary" @click="edit()"><Icon name="plus" :size="14" /> Create first segment</button></div>
                <div v-else class="collection-table-wrap">
                    <table class="collection-table segments-table"><thead><tr><th>Segment</th><th>Conditions</th><th>Audience</th><th>Status</th><th class="actions-col">Actions</th></tr></thead>
                        <tbody><tr v-for="segment in filteredRows" :key="segment.id">
                            <td><div class="collection-primary-cell"><span class="collection-avatar violet"><Icon name="filter" :size="16" /></span><span><b>{{ segment.name }}</b><small>{{ segment.description || `Segment #${segment.id}` }}</small></span></div></td>
                            <td><span class="collection-count">{{ segment.rules?.length ?? 0 }} rules</span><div class="rule-preview">{{ (segment.rules ?? []).slice(0, 2).map(ruleLabel).join(' · ') }}<span v-if="(segment.rules?.length ?? 0) > 2"> +{{ segment.rules.length - 2 }} more</span></div></td>
                            <td><span class="audience-value">{{ segment.matched_count ?? '—' }}</span><small class="audience-caption">Run preview for live count</small></td>
                            <td><span class="collection-status" :class="segment.is_active ? 'active' : 'inactive'">{{ segment.is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td><div class="collection-row-actions"><button type="button" title="Preview audience" aria-label="Preview audience" :disabled="previewLoading" @click="runPreview(segment)"><Icon name="eye" :size="15" /></button><button type="button" title="Edit segment" aria-label="Edit segment" @click="edit(segment)"><Icon name="pencil" :size="15" /></button><button type="button" class="danger" title="Delete segment" aria-label="Delete segment" @click="remove(segment)"><Icon name="trash-2" :size="15" /></button></div></td>
                        </tr></tbody>
                    </table>
                </div>
                <footer v-if="!loading && filteredRows.length" class="collection-table-foot"><span>Showing {{ filteredRows.length }} of {{ rows.length }} segments</span><span>Audience membership is recalculated when you preview a segment.</span></footer>
            </section>

            <Teleport to="body">
                <div v-if="showForm" class="collection-backdrop" @click.self="showForm = false">
                    <section class="collection-modal segment-editor-modal" role="dialog" aria-modal="true" aria-labelledby="segment-form-title">
                        <header class="collection-modal-head"><div class="collection-modal-title"><span class="violet"><Icon :name="editing ? 'pencil' : 'filter'" :size="19" /></span><div><small>{{ editing ? 'CUSTOMER SEGMENT' : 'NEW CUSTOMER SEGMENT' }}</small><h2 id="segment-form-title">{{ editing ? 'Edit customer segment' : 'Create customer segment' }}</h2><p>Define dynamic audience rules using customer and order data.</p></div></div><button type="button" aria-label="Close modal" @click="showForm = false"><Icon name="x" :size="17" /></button></header>
                        <form class="collection-form" @submit.prevent="save">
                            <div class="collection-modal-body segment-form-body">
                                <div class="segment-basic-grid"><label class="collection-field"><span>Segment name <i>*</i></span><input v-model="name" maxlength="120" required placeholder="e.g. Repeat customers" /></label><label class="collection-field"><span>Description</span><input v-model="description" maxlength="500" placeholder="Describe this audience (optional)" /></label></div>
                                <section class="rule-builder"><div class="rule-builder-heading"><span><Icon name="list-filter" :size="16" /></span><div><b>Audience conditions</b><small>All conditions are combined with AND.</small></div></div>
                                    <div class="rule-builder-controls"><label class="collection-field"><span>Customer attribute</span><select v-model="field" @change="defaultOperator"><option v-for="item in fields" :key="item.value" :value="item.value">{{ item.label }}</option></select></label><label class="collection-field"><span>Operator</span><select v-model="operator"><option v-for="op in (booleanFields.includes(field) ? ['is_true','is_false'] : field === 'district' ? ['contains','='] : ['=','>=','<='])" :key="op" :value="op">{{ op.replace('_', ' ') }}</option></select></label><label v-if="!booleanFields.includes(field)" class="collection-field rule-value-field"><span>Value</span><input v-model="value" :placeholder="field === 'min_spend' ? 'Amount' : field === 'min_orders' || field === 'last_order_days' ? 'Number' : 'Rule value'" /></label><button type="button" class="collection-btn secondary add-rule-btn" @click="addRule"><Icon name="plus" :size="14" /> Add condition</button></div>
                                    <div class="rule-chip-list"><span v-for="(rule,index) in rules" :key="index" class="rule-chip"><span>{{ ruleLabel(rule) }}</span><button type="button" :aria-label="`Remove ${ruleLabel(rule)}`" @click="removeRule(index)"><Icon name="x" :size="13" /></button></span><div v-if="!rules.length" class="rule-empty"><Icon name="info" :size="15" /> Add at least one condition to define this audience.</div></div>
                                </section>
                                <label class="collection-toggle"><input v-model="isActive" type="checkbox" /><span><b>Active segment</b><small>Keep this audience available for matching and preview.</small></span></label>
                            </div>
                            <footer class="collection-modal-foot"><button type="button" class="collection-btn secondary" @click="showForm = false">Cancel</button><button type="submit" class="collection-btn primary" :disabled="saving || !name.trim() || !rules.length"><Icon v-if="!saving" name="check" :size="15" />{{ saving ? 'Saving…' : editing ? 'Save changes' : 'Create segment' }}</button></footer>
                        </form>
                    </section>
                </div>
            </Teleport>

            <Teleport to="body">
                <div v-if="preview" class="collection-backdrop" @click.self="preview = null">
                    <section class="collection-modal preview-modal" role="dialog" aria-modal="true" aria-labelledby="segment-preview-title">
                        <header class="collection-modal-head"><div class="collection-modal-title"><span class="violet"><Icon name="users-round" :size="19" /></span><div><small>LIVE AUDIENCE PREVIEW</small><h2 id="segment-preview-title">{{ preview.matched_count.toLocaleString() }} matching customers</h2><p>Customers currently matching the saved segment conditions.</p></div></div><button type="button" aria-label="Close preview" @click="preview = null"><Icon name="x" :size="17" /></button></header>
                        <div class="collection-modal-body"><div v-if="!preview.data.data.length" class="collection-empty compact"><span><Icon name="users" :size="20" /></span><strong>No matching customers</strong><p>No customers currently match these rules.</p></div><div v-else class="preview-customer-grid"><article v-for="customer in preview.data.data" :key="customer.id"><span class="preview-avatar">{{ customer.name.slice(0,1).toUpperCase() }}</span><span><b>{{ customer.name }}</b><small>{{ customer.phone || customer.customer_code }}</small></span></article></div></div>
                        <footer class="collection-modal-foot"><span class="preview-foot-note">Preview reflects the current customer and order data.</span><button type="button" class="collection-btn secondary" @click="preview = null">Close preview</button></footer>
                    </section>
                </div>
            </Teleport>

            <Teleport to="body">
                <div v-if="confirmTarget" class="collection-backdrop confirm-layer" @click.self="confirmTarget = null">
                    <section class="collection-modal confirm-modal" role="alertdialog" aria-modal="true" aria-labelledby="segment-delete-title"><div class="confirm-icon"><Icon name="trash-2" :size="22" /></div><h2 id="segment-delete-title">Delete customer segment?</h2><p>Delete <b>{{ confirmTarget.name }}</b>? This will not delete customer records.</p><footer class="collection-modal-foot"><button type="button" class="collection-btn secondary" :disabled="saving" @click="confirmTarget = null">Keep segment</button><button type="button" class="collection-btn danger-solid" :disabled="saving" @click="confirmRemove">{{ saving ? 'Deleting…' : 'Delete segment' }}</button></footer></section>
                </div>
            </Teleport>
        </main>
    </ErpLayout>
</template>

<style scoped>
.customer-collection-page{max-width:1480px;margin:0 auto;padding:0 12px 18px;display:grid;gap:16px;color:var(--foreground,#172033);font-size:12px}
.collection-page-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap}.collection-crumb{display:flex;align-items:center;gap:7px;margin-bottom:9px;color:var(--muted-foreground,#788397);font-size:10px}.collection-crumb strong{color:var(--foreground,#172033);font-weight:650}
.collection-title-line{display:flex;align-items:center;gap:12px}.collection-hero-icon{width:44px;height:44px;flex:0 0 44px;display:grid;place-items:center;border:1px solid #d8e4ff;border-radius:12px;background:linear-gradient(145deg,#f0f5ff,#e7eeff);color:#3159c9}.collection-hero-icon.violet{border-color:#e7dcff;background:linear-gradient(145deg,#f6f1ff,#eee7ff);color:#7c3aed}
.collection-title-line h1{margin:0;font-size:21px;font-weight:750;letter-spacing:-.04em}.collection-title-line p{margin:5px 0 0;color:var(--muted-foreground,#788397);font-size:11px}
.collection-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:37px;padding:0 13px;border:1px solid transparent;border-radius:9px;font-size:11px;font-weight:650;cursor:pointer;transition:.15s ease}.collection-btn:disabled{opacity:.5;cursor:not-allowed}.collection-btn.primary{background:var(--primary,#059669);border-color:var(--primary,#059669);color:#fff;box-shadow:0 4px 10px #05966920}.collection-btn.primary:hover:not(:disabled){filter:brightness(.94);transform:translateY(-1px)}.collection-btn.secondary{background:var(--card,#fff);border-color:var(--border,#dfe5ef);color:var(--foreground,#344054)}.collection-btn.secondary:hover:not(:disabled){border-color:#aebfe8;background:#f8faff}.collection-btn.danger-solid{background:#b42318;border-color:#b42318;color:#fff}
.collection-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.collection-stats article{display:grid;gap:8px;padding:15px 16px;border:1px solid var(--border,#e2e8f0);border-radius:14px;background:var(--card,#fff);box-shadow:0 2px 8px #10204005}.collection-metric-top{display:flex;align-items:center;justify-content:space-between;gap:12px;color:var(--muted-foreground,#788397);font-size:11px}.collection-metric-top i{width:36px;height:36px;display:grid;place-items:center;border-radius:11px;font-style:normal}.collection-metric-top i.blue{color:#3159c9;background:#eff6ff;border:1px solid #dbeafe}.collection-metric-top i.green{color:#15803d;background:#f0fdf4;border:1px solid #dcfce7}.collection-metric-top i.teal{color:#0f9488;background:#f0fdfa;border:1px solid #ccfbf1}.collection-stats strong{font-size:22px;line-height:1.2;font-weight:750;letter-spacing:-.04em;font-variant-numeric:tabular-nums}.collection-stats small{color:var(--muted-foreground,#788397);font-size:10px}
.collection-panel{overflow:hidden;border:1px solid var(--border,#e2e8f0);border-radius:14px;background:var(--card,#fff);box-shadow:0 2px 10px #10182808}.collection-panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 18px;border-bottom:1px solid var(--border,#e8edf4)}.collection-panel-head h2{margin:0;font-size:14px;font-weight:700}.collection-panel-head p{margin:5px 0 0;color:var(--muted-foreground,#788397);font-size:11px}.collection-record-count{flex:0 0 auto;padding:7px 10px;border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--muted,#f8fafc);color:var(--muted-foreground,#68758b);font-size:10px}
.collection-toolbar{display:flex;align-items:center;gap:12px;padding:12px 16px;border-bottom:1px solid var(--border,#e8edf4)}.collection-search{display:flex;align-items:center;gap:9px;flex:1;min-width:180px;height:38px;padding:0 11px;border:1px solid var(--border,#dfe5ef);border-radius:9px;color:#788397}.collection-search:focus-within{border-color:#9bb2ed;box-shadow:0 0 0 3px #3159c90d}.collection-search input{width:100%;border:0;outline:0;background:transparent;color:var(--foreground,#172033);font:inherit;font-size:11px}.collection-search button{border:0;background:transparent;color:inherit;cursor:pointer}.collection-filters{display:flex;align-items:center;gap:10px}.collection-filters label{display:flex;align-items:center;gap:8px;color:var(--muted-foreground,#788397);font-size:11px}.collection-filters select{height:38px;min-width:125px;padding:0 10px;border:1px solid var(--border,#dfe5ef);border-radius:9px;background:var(--card,#fff);color:var(--foreground,#172033);font:inherit}
.collection-table-wrap{overflow:auto}.collection-table{width:100%;min-width:900px;border-collapse:separate;border-spacing:0;text-align:left}.collection-table th{padding:12px 15px;background:var(--muted,#f8fafc);color:var(--muted-foreground,#788397);font-size:10px;font-weight:700;letter-spacing:.07em;text-transform:uppercase}.collection-table td{padding:13px 15px;border-top:1px solid var(--border,#edf0f5);font-size:11px;vertical-align:middle}.collection-table tbody tr:hover{background:#f8fafc80}.collection-table .actions-col{text-align:right}.collection-primary-cell{display:flex;align-items:center;gap:10px}.collection-primary-cell>span:last-child{display:grid;gap:4px;min-width:0}.collection-primary-cell b{font-size:11px;font-weight:650}.collection-primary-cell small{display:block;max-width:270px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--muted-foreground,#788397);font-size:10px}.collection-avatar{width:35px;height:35px;display:grid;place-items:center;flex:0 0 35px;border:1px solid #dbeafe;border-radius:11px;background:#eff6ff;color:#3159c9}.collection-avatar.violet{border-color:#e7dcff;background:#f6f1ff;color:#7c3aed}.collection-count{display:inline-grid;min-width:30px;place-items:center;padding:5px 8px;border-radius:8px;background:var(--muted,#f3f5f9);font-weight:700}.collection-status{display:inline-flex;padding:5px 9px;border-radius:999px;font-size:10px;font-weight:700}.collection-status.active{background:#ecfdf3;color:#067647}.collection-status.inactive{background:#f2f4f7;color:#667085}.collection-row-actions{display:flex;justify-content:flex-end;gap:6px}.collection-row-actions button{width:32px;height:32px;display:grid;place-items:center;border:1px solid var(--border,#dfe5ef);border-radius:9px;background:#fff;color:#667085;cursor:pointer}.collection-row-actions button:hover:not(:disabled){border-color:#b8c8f1;background:#f7f9ff;color:#3159c9}.collection-row-actions button:disabled{opacity:.45;cursor:not-allowed}.collection-row-actions button.danger{color:#b42318}.collection-row-actions button.danger:hover{border-color:#fecdca;background:#fff5f4}.rule-preview{max-width:370px;margin-top:5px;color:var(--muted-foreground,#788397);font-size:10px;white-space:normal}.audience-value{font-weight:750;font-size:14px;font-variant-numeric:tabular-nums}.audience-caption{display:block;margin-top:3px;color:var(--muted-foreground,#788397);font-size:9px}.collection-table-foot{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px 16px;border-top:1px solid var(--border,#e8edf4);color:var(--muted-foreground,#788397);font-size:10px}
.collection-state,.collection-empty{display:grid;justify-items:center;gap:8px;padding:42px 18px;text-align:center;color:var(--muted-foreground,#788397)}.collection-state strong,.collection-empty strong{color:var(--foreground,#172033);font-size:13px}.collection-state small,.collection-empty p{margin:0;font-size:11px}.collection-empty>span{width:44px;height:44px;display:grid;place-items:center;border:1px solid #e7dcff;border-radius:13px;background:#f6f1ff;color:#7c3aed}.collection-empty .collection-btn{margin-top:6px}.collection-state.compact,.collection-empty.compact{padding:24px}.collection-spinner{width:22px;height:22px;border:2px solid #dbe5ef;border-top-color:#059669;border-radius:50%;animation:collection-spin .7s linear infinite}@keyframes collection-spin{to{transform:rotate(360deg)}}
.collection-backdrop{position:fixed;inset:0;z-index:1000;display:flex;align-items:center;justify-content:center;overflow-y:auto;overscroll-behavior:contain;padding:20px;background:rgb(15 23 42 / 54%);backdrop-filter:blur(7px);-webkit-backdrop-filter:blur(7px)}.collection-backdrop.confirm-layer{z-index:2000}.collection-modal{width:min(680px,100%);max-height:calc(100dvh - 40px);display:flex;flex-direction:column;min-height:0;overflow:hidden;border:1px solid var(--border,#dfe5ef);border-radius:17px;background:var(--card,#fff);box-shadow:0 24px 80px #02061735}.collection-modal.segment-editor-modal{width:min(860px,100%)}.collection-modal.preview-modal{width:min(900px,100%)}.collection-modal.confirm-modal{width:min(440px,100%);padding:24px}
.collection-modal-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:17px 18px;border-bottom:1px solid var(--border,#e8edf4);flex:0 0 auto}.collection-modal-title{display:flex;align-items:center;gap:11px}.collection-modal-title>span{width:39px;height:39px;display:grid;place-items:center;border:1px solid #dbeafe;border-radius:11px;background:#eff6ff;color:#3159c9}.collection-modal-title>span.violet{border-color:#e7dcff;background:#f6f1ff;color:#7c3aed}.collection-modal-title small{display:block;margin-bottom:4px;color:#059669;font-size:9px;font-weight:800;letter-spacing:.1em}.collection-modal-title h2{margin:0;font-size:16px;font-weight:750;letter-spacing:-.025em}.collection-modal-title p{margin:4px 0 0;color:var(--muted-foreground,#788397);font-size:11px}.collection-modal-head>button{width:32px;height:32px;display:grid;place-items:center;border:1px solid var(--border,#dfe5ef);border-radius:9px;background:#fff;color:#667085;cursor:pointer}
.collection-modal-body{flex:1 1 auto;min-height:0;overflow:auto;overscroll-behavior:contain;padding:18px}.collection-form{display:flex;flex-direction:column;min-height:0;overflow:hidden}.collection-form .collection-modal-body{display:grid;gap:17px}.collection-modal-foot{display:flex;justify-content:flex-end;align-items:center;gap:9px;padding:14px 18px;border-top:1px solid var(--border,#e8edf4);background:#fff;flex:0 0 auto}
.collection-field{display:grid;gap:7px;min-width:0}.collection-field>span{font-size:11px;font-weight:700;color:var(--foreground,#344054)}.collection-field i{color:#dc2626;font-style:normal}.collection-field input,.collection-field select{width:100%;height:39px;padding:0 11px;border:1px solid var(--border,#dfe5ef);border-radius:9px;background:var(--card,#fff);color:var(--foreground,#172033);font:inherit;font-size:12px;outline:0}.collection-field input:focus,.collection-field select:focus{border-color:#8eabe9;box-shadow:0 0 0 3px #3159c90d}.segment-basic-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.rule-builder{padding:15px;border:1px solid var(--border,#e2e8f0);border-radius:12px;background:#fbfcfe}.rule-builder-heading{display:flex;align-items:center;gap:9px;margin-bottom:14px}.rule-builder-heading>span{width:32px;height:32px;display:grid;place-items:center;border-radius:9px;background:#f2edff;color:#7c3aed}.rule-builder-heading>div{display:grid;gap:3px}.rule-builder-heading b{font-size:12px}.rule-builder-heading small{color:var(--muted-foreground,#788397);font-size:10px}.rule-builder-controls{display:grid;grid-template-columns:1.2fr 1fr 1fr auto;align-items:end;gap:9px}.add-rule-btn{height:39px;white-space:nowrap}.rule-chip-list{display:flex;flex-wrap:wrap;gap:7px;margin-top:13px}.rule-chip{display:inline-flex;align-items:center;gap:7px;padding:6px 8px 6px 10px;border:1px solid #e7dcff;border-radius:999px;background:#f8f5ff;color:#5b35a5;font-size:10px}.rule-chip button{width:19px;height:19px;display:grid;place-items:center;border:0;border-radius:50%;background:#eee7ff;color:#6d42ba;cursor:pointer}.rule-empty{display:flex;align-items:center;gap:7px;color:var(--muted-foreground,#788397);font-size:10px}
.collection-toggle{display:flex;align-items:center;gap:10px;padding:12px;border:1px solid var(--border,#e2e8f0);border-radius:10px;background:#fbfcfe}.collection-toggle input{accent-color:#059669}.collection-toggle span{display:grid;gap:3px}.collection-toggle b{font-size:11px}.collection-toggle small{color:var(--muted-foreground,#788397);font-size:10px}
.preview-customer-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}.preview-customer-grid article{display:flex;align-items:center;gap:10px;min-width:0;padding:11px;border:1px solid var(--border,#e2e8f0);border-radius:10px}.preview-customer-grid article>span:last-child{display:grid;min-width:0;gap:4px}.preview-customer-grid b{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:11px}.preview-customer-grid small{color:var(--muted-foreground,#788397);font-size:10px}.preview-avatar{width:33px;height:33px;display:grid;place-items:center;flex:0 0 33px;border-radius:10px;background:#f2edff;color:#7c3aed;font-size:12px;font-weight:750}.preview-foot-note{margin-right:auto;color:var(--muted-foreground,#788397);font-size:10px}
.confirm-icon{width:44px;height:44px;display:grid;place-items:center;margin-bottom:14px;border:1px solid #fecdca;border-radius:13px;background:#fff1f0;color:#b42318}.confirm-modal h2{margin:0;font-size:17px;font-weight:750}.confirm-modal>p{margin:8px 0 4px;color:var(--muted-foreground,#667085);font-size:12px;line-height:1.6}.confirm-modal .collection-modal-foot{margin:18px -24px -24px}
@media(max-width:760px){.collection-stats{grid-template-columns:1fr}.collection-toolbar{align-items:stretch;flex-direction:column}.collection-filters{justify-content:space-between}.collection-page-head{align-items:flex-start}.collection-page-head>.collection-btn{margin-left:56px}.rule-builder-controls{grid-template-columns:1fr 1fr}.rule-value-field{grid-column:span 1}.add-rule-btn{align-self:end}}
@media(max-width:560px){.collection-backdrop{padding:10px}.collection-modal{max-height:calc(100dvh - 20px)}.collection-modal-head,.collection-modal-body{padding:14px}.collection-modal-foot{padding:12px 14px}.segment-basic-grid,.preview-customer-grid{grid-template-columns:1fr}.rule-builder{padding:11px}.rule-builder-controls{grid-template-columns:1fr}.collection-modal.confirm-modal{padding:18px}.confirm-modal .collection-modal-foot{margin:16px -18px -18px}.preview-foot-note{display:none}}
</style>
