<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

type Group = { id: number; name: string; description: string | null; color: string; is_active: boolean; customers_count: number };
type Customer = { id: number; name: string; customer_code: string; phone: string | null; email?: string | null };

const rows = ref<Group[]>([]);
const customers = ref<Customer[]>([]);
const selected = ref<number[]>([]);
const editing = ref<Group | null>(null);
const memberGroup = ref<Group | null>(null);
const name = ref('');
const description = ref('');
const isActive = ref(true);
const loading = ref(false);
const customerPage = ref(1);
const customerLastPage = ref(1);
const saving = ref(false);
const notice = ref('');
const error = ref('');
const headers = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

async function csrfToken(): Promise<string> {
    const response = await fetch('/api/v1/storefront/csrf-token', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error('Your session may have expired. Refresh the page and try again.');
    return (await response.json()).token as string;
}
async function request(url: string, method = 'GET', body?: unknown) {
    const token = method === 'GET' ? '' : await csrfToken();
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: { ...headers, ...(token ? { 'X-CSRF-TOKEN': token } : {}) },
        ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const validation = Object.values(payload.errors ?? {}).flat().join(' ');
        throw new Error(validation || payload.message || `Request failed (${response.status}).`);
    }
    return payload;
}
async function load() {
    loading.value = true; error.value = '';
    try { const payload = await request('/api/v1/backend/customer-groups'); rows.value = payload.data?.data ?? []; }
    catch (e: any) { error.value = e.message || 'Could not load customer groups.'; }
    finally { loading.value = false; }
}
function edit(group?: Group) {
    editing.value = group ?? null;
    name.value = group?.name ?? '';
    description.value = group?.description ?? '';
    isActive.value = group?.is_active ?? true;
}
async function save() {
    if (!name.value.trim()) { error.value = 'Enter a group name.'; return; }
    saving.value = true; error.value = ''; notice.value = '';
    try {
        const url = editing.value ? `/api/v1/backend/customer-groups/${editing.value.id}` : '/api/v1/backend/customer-groups';
        await request(url, editing.value ? 'PUT' : 'POST', { name: name.value.trim(), description: description.value.trim() || null, color: editing.value?.color ?? 'blue', is_active: isActive.value });
        notice.value = 'Customer group saved.'; edit(); await load();
    } catch (e: any) { error.value = e.message || 'Could not save the group.'; }
    finally { saving.value = false; }
}
async function remove(group: Group) {
    if (!confirm(`Delete group “${group.name}”? Customer records and orders will remain unchanged.`)) return;
    error.value = '';
    try { await request(`/api/v1/backend/customer-groups/${group.id}`, 'DELETE'); notice.value = 'Group deleted.'; await load(); }
    catch (e: any) { error.value = e.message || 'Could not delete the group.'; }
}
async function manage(group: Group) {
    memberGroup.value = group; error.value = ''; selected.value = [];
    try {
        const [memberPayload] = await Promise.all([
            request(`/api/v1/backend/customer-groups/${group.id}/members`),
            loadCustomerPage(1),
        ]);
        selected.value = (memberPayload.data ?? []).map((customer: Customer) => customer.id);
    } catch (e: any) { error.value = e.message || 'Could not load group members.'; }
}
async function loadCustomerPage(page: number) {
    const payload = await request(`/api/v1/backend/customers?per_page=50&page=${page}`);
    customers.value = payload.data?.data ?? [];
    customerPage.value = payload.current_page ?? page;
    customerLastPage.value = payload.last_page ?? 1;
}
async function saveMembers() {
    if (!memberGroup.value) return;
    saving.value = true; error.value = '';
    try {
        const payload = await request(`/api/v1/backend/customer-groups/${memberGroup.value.id}/members`, 'PUT', { customer_ids: selected.value });
        notice.value = `Membership updated · ${payload.members_count ?? selected.value.length} customers`;
        memberGroup.value = null; await load();
    } catch (e: any) { error.value = e.message || 'Could not update group membership.'; }
    finally { saving.value = false; }
}
onMounted(load);
</script>

<template>
    <Head title="Customer Groups" />
    <ErpLayout>
        <main class="customer-groups-page order-master-page">
            <header class="page-header">
                <div class="page-heading">
                    <div class="breadcrumb"><span>Sales</span><Icon name="chevron-right" :size="13" /><strong>Customer Groups</strong></div>
                    <div class="title-row">
                        <span class="page-title-icon"><Icon name="users" :size="22" /></span>
                        <div class="title-copy"><h1>Customer Groups</h1><p>Create manual customer collections and manage their memberships.</p></div>
                    </div>
                </div>
                <div class="header-actions">
                    <button class="button button-primary" @click="edit()"><Icon name="plus" :size="15" /> New group</button>
                </div>
            </header>
            <p v-if="notice" class="page-notice success">{{ notice }}</p>
            <p v-if="error" class="page-notice error">{{ error }}</p>
            <section class="groups-form-panel">
                <h2 class="mb-3 font-semibold">{{ editing ? 'Edit group' : 'Create group' }}</h2>
                <div class="grid gap-3 md:grid-cols-[1fr_2fr_auto_auto]">
                    <input v-model="name" maxlength="120" class="rounded-lg border p-2" placeholder="Group name" />
                    <input v-model="description" maxlength="500" class="rounded-lg border p-2" placeholder="Description (optional)" />
                    <label class="flex items-center gap-2 text-sm"><input v-model="isActive" type="checkbox" /> Active</label>
                    <div class="flex gap-2"><button @click="save" :disabled="saving" class="rounded-lg bg-emerald-600 px-4 py-2 text-white disabled:opacity-50">{{ saving ? 'Saving…' : 'Save' }}</button><button v-if="editing" @click="edit()" class="rounded-lg border px-4">Cancel</button></div>
                </div>
            </section>
            <section class="groups-table-panel">
                <div class="panel-heading"><div><h2>Group register</h2><p>Manage customer groups and their memberships.</p></div><button class="button button-secondary" @click="load"><Icon name="refresh-cw" :size="14" /> Refresh</button></div>
                <div v-if="loading" class="p-8 text-center text-slate-500">Loading customer groups…</div>
                <div v-else class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50 text-slate-600"><tr><th class="p-3">Group</th><th class="p-3">Description</th><th class="p-3">Customers</th><th class="p-3">Status</th><th class="p-3">Actions</th></tr></thead><tbody>
                    <tr v-for="group in rows" :key="group.id" class="border-t"><td class="p-3 font-medium">{{ group.name }}</td><td class="p-3">{{ group.description || '—' }}</td><td class="p-3">{{ group.customers_count }}</td><td class="p-3"><span :class="group.is_active ? 'text-emerald-700' : 'text-slate-500'">{{ group.is_active ? 'Active' : 'Inactive' }}</span></td><td class="space-x-3 p-3 whitespace-nowrap"><button @click="manage(group)" class="text-emerald-700">Members</button><button @click="edit(group)" class="text-blue-700">Edit</button><button @click="remove(group)" class="text-red-600">Delete</button></td></tr>
                    <tr v-if="!rows.length"><td colspan="5" class="p-8 text-center text-slate-500">No customer groups yet. Create your first group above.</td></tr>
                </tbody></table></div>
            </section>
            <section v-if="memberGroup" class="groups-members-panel">
                <div class="mb-4 flex items-center justify-between"><div><h2>Group members · {{ memberGroup.name }}</h2><p>Select customers to include in this group.</p></div><button class="button button-secondary" @click="memberGroup = null">Close</button></div>
                <div class="mb-3 flex items-center justify-between text-sm"><span>{{ selected.length }} selected</span><button @click="selected = customers.map(c => c.id)" class="text-emerald-700">Select all loaded customers</button></div>
                <div class="grid max-h-80 gap-2 overflow-auto sm:grid-cols-2 lg:grid-cols-3"><label v-for="customer in customers" :key="customer.id" class="flex items-center gap-2 rounded-lg border p-2"><input v-model="selected" type="checkbox" :value="customer.id" /><span class="min-w-0"><span class="block truncate">{{ customer.name }}</span><small class="text-slate-500">{{ customer.phone || customer.email || customer.customer_code }}</small></span></label></div>
                <div class="mt-3 flex items-center justify-between text-sm"><button @click="loadCustomerPage(customerPage - 1)" :disabled="customerPage <= 1" class="text-emerald-700 disabled:opacity-40">Previous</button><span>Customer page {{ customerPage }} of {{ customerLastPage }}</span><button @click="loadCustomerPage(customerPage + 1)" :disabled="customerPage >= customerLastPage" class="text-emerald-700 disabled:opacity-40">Next</button></div>
                <button @click="saveMembers" :disabled="saving" class="mt-4 rounded-lg bg-emerald-600 px-4 py-2 text-white disabled:opacity-50">{{ saving ? 'Saving…' : 'Save membership' }}</button>
            </section>
        </main>
    </ErpLayout>
</template>
