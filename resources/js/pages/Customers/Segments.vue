<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

type Rule = { field: string; operator: string; value?: string | number | boolean };
type Segment = { id: number; name: string; description: string | null; rules: Rule[]; is_active: boolean };
type Preview = { matched_count: number; data: { data: { id: number; name: string; phone: string | null; customer_code: string }[] } };
const rows = ref<Segment[]>([]), name = ref(''), description = ref(''), field = ref('status'), operator = ref('='), value = ref('active');
const rules = ref<Rule[]>([]), editing = ref<Segment | null>(null), preview = ref<Preview | null>(null);
const notice = ref(''), error = ref(''), loading = ref(false), saving = ref(false), isActive = ref(true);
const headers = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
const fields = [
    { value: 'status', label: 'Customer status' }, { value: 'district', label: 'District' }, { value: 'division', label: 'Division' },
    { value: 'has_phone', label: 'Has phone' }, { value: 'has_email', label: 'Has email' }, { value: 'min_orders', label: 'Minimum orders' },
    { value: 'min_spend', label: 'Minimum spend' }, { value: 'last_order_days', label: 'Ordered within days' }, { value: 'repeat_customer', label: 'Repeat customer' },
];
async function csrfToken(): Promise<string> {
    const response = await fetch('/api/v1/storefront/csrf-token', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error('Your session may have expired. Refresh the page and try again.');
    return (await response.json()).token as string;
}
async function request(url: string, method = 'GET', body?: unknown) {
    const token = method === 'GET' ? '' : await csrfToken();
    const response = await fetch(url, { method, credentials: 'same-origin', headers: { ...headers, ...(token ? { 'X-CSRF-TOKEN': token } : {}) }, ...(body === undefined ? {} : { body: JSON.stringify(body) }) });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(Object.values(payload.errors ?? {}).flat().join(' ') || payload.message || `Request failed (${response.status}).`);
    return payload;
}
function defaultOperator() {
    operator.value = ['has_phone', 'has_email', 'repeat_customer'].includes(field.value) ? 'is_true' : field.value === 'district' ? 'contains' : field.value === 'status' || field.value === 'division' ? '=' : '>=';
    value.value = field.value === 'status' ? 'active' : '';
}
function addRule() {
    if (!['has_phone', 'has_email', 'repeat_customer'].includes(field.value) && String(value.value).trim() === '') { error.value = 'Enter a value for this condition.'; return; }
    rules.value.push({ field: field.value, operator: operator.value, ...(['has_phone', 'has_email', 'repeat_customer'].includes(field.value) ? {} : { value: value.value }) });
    error.value = '';
}
async function load() {
    loading.value = true; error.value = '';
    try { const payload = await request('/api/v1/backend/customer-segments'); rows.value = payload.data?.data ?? []; }
    catch (e: any) { error.value = e.message || 'Could not load customer segments.'; }
    finally { loading.value = false; }
}
function edit(segment?: Segment) {
    editing.value = segment ?? null; name.value = segment?.name ?? ''; description.value = segment?.description ?? '';
    rules.value = segment ? JSON.parse(JSON.stringify(segment.rules ?? [])) : []; isActive.value = segment?.is_active ?? true; preview.value = null;
}
async function save() {
    if (!name.value.trim() || !rules.value.length) return;
    saving.value = true; error.value = ''; notice.value = '';
    try {
        const url = editing.value ? `/api/v1/backend/customer-segments/${editing.value.id}` : '/api/v1/backend/customer-segments';
        const payload = await request(url, editing.value ? 'PUT' : 'POST', { name: name.value.trim(), description: description.value.trim() || null, rules: rules.value, is_active: isActive.value });
        notice.value = `Segment saved · ${payload.matched_count ?? 0} matching customers`; edit(); await load();
    } catch (e: any) { error.value = e.message || 'Could not save the segment.'; }
    finally { saving.value = false; }
}
async function runPreview(segment: Segment) {
    error.value = ''; preview.value = null;
    try { preview.value = await request(`/api/v1/backend/customer-segments/${segment.id}/preview`); }
    catch (e: any) { error.value = e.message || 'Could not preview this segment.'; }
}
async function remove(segment: Segment) {
    if (!confirm(`Delete segment “${segment.name}”?`)) return;
    try { await request(`/api/v1/backend/customer-segments/${segment.id}`, 'DELETE'); notice.value = 'Segment deleted.'; if (preview.value) preview.value = null; await load(); }
    catch (e: any) { error.value = e.message || 'Could not delete the segment.'; }
}
onMounted(load);
</script>

<template>
    <Head title="Customer Segments" />
    <ErpLayout>
        <main class="customer-segments-page order-master-page">
            <header class="page-header">
                <div class="page-heading">
                    <div class="breadcrumb"><span>Sales</span><Icon name="chevron-right" :size="13" /><strong>Customer Segments</strong></div>
                    <div class="title-row">
                        <span class="page-title-icon"><Icon name="users-round" :size="22" /></span>
                        <div class="title-copy"><h1>Customer Segments</h1><p>Build dynamic audiences from live customer and order data. Matching customers are recalculated on every preview.</p></div>
                    </div>
                </div>
                <div class="header-actions"><button class="button button-primary" @click="edit()"><Icon name="plus" :size="15" /> New segment</button></div>
            </header>
            <p v-if="notice" class="page-notice success">{{ notice }}</p><p v-if="error" class="page-notice error">{{ error }}</p>
            <section class="segments-form-panel">
                <h2 class="mb-3 font-semibold">{{ editing ? 'Edit segment' : 'Create segment' }}</h2>
                <div class="grid gap-3 md:grid-cols-2"><input v-model="name" maxlength="120" class="rounded-lg border p-2" placeholder="Segment name"/><input v-model="description" maxlength="500" class="rounded-lg border p-2" placeholder="Description (optional)"/></div>
                <div class="mt-4 flex flex-wrap items-center gap-2"><select v-model="field" @change="defaultOperator" class="rounded-lg border p-2"><option v-for="item in fields" :key="item.value" :value="item.value">{{ item.label }}</option></select><select v-model="operator" class="rounded-lg border p-2"><option v-for="op in (['has_phone','has_email','repeat_customer'].includes(field) ? ['is_true','is_false'] : field === 'district' ? ['contains','='] : ['=','>=','<='])" :key="op" :value="op">{{ op }}</option></select><input v-if="!['has_phone','has_email','repeat_customer'].includes(field)" v-model="value" class="min-w-40 rounded-lg border p-2" :placeholder="field === 'min_spend' ? 'Amount' : 'Rule value'"/><button @click="addRule" class="rounded-lg border px-4 py-2">Add condition</button></div>
                <div class="mt-3 flex flex-wrap gap-2"><span v-for="(rule,index) in rules" :key="index" class="rounded-full bg-slate-100 px-3 py-1 text-sm">{{ fields.find(item => item.value === rule.field)?.label }} {{ rule.operator }} {{ rule.value ?? '' }} <button @click="rules.splice(index,1)" class="ml-2 text-red-600" aria-label="Remove condition">×</button></span><span v-if="!rules.length" class="text-sm text-slate-400">Add at least one condition. Conditions are combined with AND.</span></div>
                <div class="mt-4 flex flex-wrap items-center gap-3"><label class="flex items-center gap-2 text-sm"><input v-model="isActive" type="checkbox"/> Active</label><button @click="save" :disabled="saving || !name.trim() || !rules.length" class="rounded-lg bg-emerald-600 px-4 py-2 text-white disabled:opacity-50">{{ saving ? 'Saving…' : 'Save segment' }}</button><button v-if="editing" @click="edit()" class="rounded-lg border px-4 py-2">Cancel</button></div>
            </section>
            <section class="segments-table-panel"><div class="panel-heading"><div><h2>Segment register</h2><p>Review saved audience rules and matching customers.</p></div><button class="button button-secondary" @click="load"><Icon name="refresh-cw" :size="14" /> Refresh</button></div><div v-if="loading" class="p-8 text-center text-slate-500">Loading segments…</div><div v-else class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50 text-slate-600"><tr><th class="p-3">Segment</th><th class="p-3">Conditions</th><th class="p-3">Status</th><th class="p-3">Actions</th></tr></thead><tbody><tr v-for="segment in rows" :key="segment.id" class="border-t"><td class="p-3"><span class="font-medium">{{ segment.name }}</span><small class="block text-slate-500">{{ segment.description || '—' }}</small></td><td class="p-3">{{ segment.rules?.length ?? 0 }} conditions</td><td class="p-3">{{ segment.is_active ? 'Active' : 'Inactive' }}</td><td class="space-x-3 whitespace-nowrap p-3"><button @click="runPreview(segment)" class="text-emerald-700">Preview</button><button @click="edit(segment)" class="text-blue-700">Edit</button><button @click="remove(segment)" class="text-red-600">Delete</button></td></tr><tr v-if="!rows.length"><td colspan="4" class="p-8 text-center text-slate-500">No segments created yet.</td></tr></tbody></table></div></section>
            <section v-if="preview" class="segments-preview-panel"><h2 class="font-semibold">Preview · {{ preview.matched_count }} matching customers</h2><div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3"><div v-for="customer in preview.data.data" :key="customer.id" class="rounded-lg border p-3"><span class="block font-medium">{{ customer.name }}</span><small class="text-slate-500">{{ customer.phone || customer.customer_code }}</small></div></div><p v-if="!preview.data.data.length" class="mt-3 text-sm text-slate-500">No customers currently match these rules.</p></section>
        </main>
    </ErpLayout>
</template>
