<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import InventoryToastStack from '@/components/inventory/InventoryToastStack.vue';
import { notifyInventory } from '@/composables/inventoryToast';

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
const customerLoading = ref(false);
const customerPage = ref(1);
const customerLastPage = ref(1);
const saving = ref(false);
const notice = ref('');
const error = ref('');
const noticeTitle = ref('Customer group updated');
const errorTitle = ref('Customer group action failed');
const showForm = ref(false);
const confirmTarget = ref<Group | null>(null);
const search = ref('');
const statusFilter = ref('all');
const memberSearch = ref('');

watch(notice, (message) => { if (message) { notifyInventory('success', message, noticeTitle.value); notice.value = ''; } });
watch(error, (message) => { if (message) { notifyInventory('error', message, errorTitle.value); error.value = ''; } });

const filteredRows = computed(() => rows.value.filter((group) => {
    const q = search.value.trim().toLowerCase();
    const matchesSearch = !q || [group.name, group.description ?? ''].some((value) => value.toLowerCase().includes(q));
    const matchesStatus = statusFilter.value === 'all' || (statusFilter.value === 'active' ? group.is_active : !group.is_active);
    return matchesSearch && matchesStatus;
}));
const activeCount = computed(() => rows.value.filter((group) => group.is_active).length);
const inactiveCount = computed(() => rows.value.length - activeCount.value);
const memberCount = computed(() => rows.value.reduce((sum, group) => sum + Number(group.customers_count || 0), 0));
const filteredCustomers = computed(() => {
    const q = memberSearch.value.trim().toLowerCase();
    return !q ? customers.value : customers.value.filter((customer) =>
        [customer.name, customer.customer_code, customer.phone ?? '', customer.email ?? ''].some((value) => value.toLowerCase().includes(q))
    );
});
const headers = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

async function csrfToken(): Promise<string> {
    const response = await fetch('/api/v1/storefront/csrf-token', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error('Your session may have expired. Refresh the page and try again.');
    return (await response.json()).token as string;
}
async function request(url: string, method = 'GET', body?: unknown) {
    const token = method === 'GET' ? '' : await csrfToken();
    const response = await fetch(url, {
        method, credentials: 'same-origin',
        headers: { ...headers, ...(token ? { 'X-CSRF-TOKEN': token } : {}) },
        ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const validation = Object.values(payload.errors ?? {}).flat().filter(Boolean).join(' ');
        throw new Error(validation || payload.message || `Request failed (${response.status}).`);
    }
    return payload;
}
async function load(silent = false) {
    loading.value = true;
    if (!silent) error.value = '';
    try {
        const payload = await request('/api/v1/backend/customer-groups');
        // Laravel paginators return their records in the top-level `data` array.
        // Also accept the wrapped `{ data: { data: [...] } }` shape for compatibility.
        const records = Array.isArray(payload.data) ? payload.data : payload.data?.data;
        rows.value = Array.isArray(records) ? records : [];
    } catch (e: any) {
        errorTitle.value = 'Could not load customer groups';
        error.value = e.message || 'Could not load customer groups.';
    } finally { loading.value = false; }
}
function edit(group?: Group) {
    editing.value = group ?? null;
    name.value = group?.name ?? '';
    description.value = group?.description ?? '';
    isActive.value = group?.is_active ?? true;
    showForm.value = true;
}
async function save() {
    if (!name.value.trim()) { errorTitle.value = 'Group name required'; error.value = 'Enter a group name.'; return; }
    saving.value = true; error.value = '';
    const isEditing = !!editing.value;
    try {
        const url = editing.value ? `/api/v1/backend/customer-groups/${editing.value.id}` : '/api/v1/backend/customer-groups';
        await request(url, isEditing ? 'PUT' : 'POST', {
            name: name.value.trim(), description: description.value.trim() || null,
            color: editing.value?.color ?? 'blue', is_active: isActive.value,
        });
        noticeTitle.value = isEditing ? 'Customer group updated' : 'Customer group created';
        notice.value = isEditing ? 'Customer group details were updated successfully.' : 'Customer group was created successfully.';
        showForm.value = false; editing.value = null; await load(true);
    } catch (e: any) {
        errorTitle.value = isEditing ? 'Could not update group' : 'Could not create group';
        error.value = e.message || 'Could not save the group.';
    } finally { saving.value = false; }
}
function remove(group: Group) { confirmTarget.value = group; }
async function confirmRemove() {
    const group = confirmTarget.value;
    if (!group) return;
    saving.value = true;
    try {
        await request(`/api/v1/backend/customer-groups/${group.id}`, 'DELETE');
        confirmTarget.value = null;
        noticeTitle.value = 'Customer group deleted';
        notice.value = `“${group.name}” was deleted. Customer records and orders were not changed.`;
        await load(true);
    } catch (e: any) {
        errorTitle.value = 'Could not delete group';
        error.value = e.message || 'Could not delete the group.';
    } finally { saving.value = false; }
}
async function manage(group: Group) {
    memberGroup.value = group; error.value = ''; selected.value = []; memberSearch.value = '';
    customerLoading.value = true;
    try {
        const [memberPayload] = await Promise.all([
            request(`/api/v1/backend/customer-groups/${group.id}/members`),
            loadCustomerPage(1),
        ]);
        selected.value = (memberPayload.data ?? []).map((customer: Customer) => customer.id);
    } catch (e: any) {
        errorTitle.value = 'Could not load group members';
        error.value = e.message || 'Could not load group members.';
    } finally { customerLoading.value = false; }
}
async function loadCustomerPage(page: number) {
    const payload = await request(`/api/v1/backend/customers?per_page=50&page=${page}`);
    customers.value = payload.data?.data ?? [];
    customerPage.value = payload.current_page ?? page;
    customerLastPage.value = payload.last_page ?? 1;
}
async function changeCustomerPage(page: number) {
    if (page < 1 || page > customerLastPage.value || customerLoading.value) return;
    customerLoading.value = true;
    try { await loadCustomerPage(page); }
    catch (e: any) { errorTitle.value = 'Could not load customers'; error.value = e.message || 'Could not load customers.'; }
    finally { customerLoading.value = false; }
}
async function saveMembers() {
    if (!memberGroup.value) return;
    saving.value = true; error.value = '';
    try {
        const payload = await request(`/api/v1/backend/customer-groups/${memberGroup.value.id}/members`, 'PUT', { customer_ids: selected.value });
        noticeTitle.value = 'Group membership updated';
        notice.value = `Membership saved successfully · ${payload.members_count ?? selected.value.length} customers`;
        memberGroup.value = null; await load(true);
    } catch (e: any) {
        errorTitle.value = 'Could not update membership';
        error.value = e.message || 'Could not update group membership.';
    } finally { saving.value = false; }
}
onMounted(() => load());
</script>

<template>
    <Head title="Customer Groups" />
    <ErpLayout>
        <main class="customer-collection-page">
            <header class="collection-page-head">
                <div class="collection-heading">
                    <nav class="collection-crumb" aria-label="Breadcrumb">
                        <span>Sales</span><Icon name="chevron-right" :size="13" />
                        <span>Customers</span><Icon name="chevron-right" :size="13" /><strong>Customer Groups</strong>
                    </nav>
                    <div class="collection-title-line">
                        <span class="collection-hero-icon"><Icon name="users-round" :size="22" /></span>
                        <div><h1>Customer Groups</h1><p>Create customer collections and manage their memberships.</p></div>
                    </div>
                </div>
                <button class="collection-btn primary" type="button" @click="edit()"><Icon name="plus" :size="15" /> New group</button>
            </header>

            <InventoryToastStack />

            <section class="collection-stats" aria-label="Customer group summary">
                <article><div class="collection-metric-top"><span>Total groups</span><i class="blue"><Icon name="users-round" :size="18" /></i></div><strong>{{ rows.length }}</strong><small>All saved customer groups</small></article>
                <article><div class="collection-metric-top"><span>Active groups</span><i class="green"><Icon name="check-circle-2" :size="18" /></i></div><strong>{{ activeCount }}</strong><small>Available for customer organization</small></article>
                <article><div class="collection-metric-top"><span>Group memberships</span><i class="teal"><Icon name="user-round-check" :size="18" /></i></div><strong>{{ memberCount.toLocaleString() }}</strong><small>{{ inactiveCount }} inactive groups</small></article>
            </section>

            <section class="collection-panel">
                <div class="collection-panel-head">
                    <div><h2>Customer group register</h2><p>Organize customers into manually managed collections.</p></div>
                    <span class="collection-record-count">{{ filteredRows.length }} matching groups</span>
                </div>
                <div class="collection-toolbar">
                    <label class="collection-search"><Icon name="search" :size="16" /><input v-model="search" type="search" placeholder="Search group name or description..." /><button v-if="search" type="button" aria-label="Clear search" @click="search = ''"><Icon name="x" :size="14" /></button></label>
                    <div class="collection-filters"><label><span>Status</span><select v-model="statusFilter"><option value="all">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></label><button class="collection-btn secondary" type="button" :disabled="loading" @click="load()"><Icon name="refresh-cw" :size="14" /> Refresh</button></div>
                </div>
                <div v-if="loading" class="collection-state"><span class="collection-spinner"></span><strong>Loading customer groups</strong><small>Please wait while the latest records are retrieved.</small></div>
                <div v-else-if="!filteredRows.length" class="collection-empty"><span><Icon name="users-round" :size="23" /></span><strong>{{ search || statusFilter !== 'all' ? 'No matching groups' : 'No customer groups yet' }}</strong><p>{{ search || statusFilter !== 'all' ? 'Try changing your search or status filter.' : 'Create your first group to start organizing customers.' }}</p><button v-if="!search && statusFilter === 'all'" class="collection-btn primary" @click="edit()"><Icon name="plus" :size="14" /> Create first group</button></div>
                <div v-else class="collection-table-wrap">
                    <table class="collection-table">
                        <thead><tr><th>Group</th><th>Description</th><th>Customers</th><th>Status</th><th class="actions-col">Actions</th></tr></thead>
                        <tbody>
                            <tr v-for="group in filteredRows" :key="group.id">
                                <td><div class="collection-primary-cell"><span class="collection-avatar"><Icon name="users" :size="16" /></span><span><b>{{ group.name }}</b><small>Group #{{ group.id }}</small></span></div></td>
                                <td class="description-cell">{{ group.description || '—' }}</td>
                                <td><span class="collection-count">{{ Number(group.customers_count || 0).toLocaleString() }}</span></td>
                                <td><span class="collection-status" :class="group.is_active ? 'active' : 'inactive'">{{ group.is_active ? 'Active' : 'Inactive' }}</span></td>
                                <td><div class="collection-row-actions">
                                    <button type="button" title="Manage members" aria-label="Manage members" @click="manage(group)"><Icon name="users" :size="15" /></button>
                                    <button type="button" title="Edit group" aria-label="Edit group" @click="edit(group)"><Icon name="pencil" :size="15" /></button>
                                    <button type="button" class="danger" title="Delete group" aria-label="Delete group" @click="remove(group)"><Icon name="trash-2" :size="15" /></button>
                                </div></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <footer v-if="!loading && filteredRows.length" class="collection-table-foot"><span>Showing {{ filteredRows.length }} of {{ rows.length }} groups</span><span>Membership counts reflect the latest saved group data.</span></footer>
            </section>

            <Teleport to="body">
                <div v-if="showForm" class="collection-backdrop" @click.self="showForm = false">
                    <section class="collection-modal" role="dialog" aria-modal="true" aria-labelledby="group-form-title">
                        <header class="collection-modal-head"><div class="collection-modal-title"><span><Icon :name="editing ? 'pencil' : 'users-round'" :size="19" /></span><div><small>{{ editing ? 'CUSTOMER GROUP' : 'NEW CUSTOMER GROUP' }}</small><h2 id="group-form-title">{{ editing ? 'Edit customer group' : 'Create customer group' }}</h2><p>Set up a collection and choose whether it is active.</p></div></div><button type="button" aria-label="Close modal" @click="showForm = false"><Icon name="x" :size="17" /></button></header>
                        <form class="collection-form" @submit.prevent="save">
                            <div class="collection-modal-body">
                                <label class="collection-field"><span>Group name <i>*</i></span><input v-model="name" maxlength="120" required placeholder="e.g. Wholesale customers" /></label>
                                <label class="collection-field"><span>Description</span><textarea v-model="description" maxlength="500" rows="3" placeholder="Describe the purpose of this group (optional)"></textarea><small>Up to 500 characters.</small></label>
                                <label class="collection-toggle"><input v-model="isActive" type="checkbox" /><span><b>Active group</b><small>Allow this group to be used for customer organization.</small></span></label>
                            </div>
                            <footer class="collection-modal-foot"><button type="button" class="collection-btn secondary" @click="showForm = false">Cancel</button><button type="submit" class="collection-btn primary" :disabled="saving || !name.trim()"><Icon v-if="!saving" name="check" :size="15" />{{ saving ? 'Saving…' : editing ? 'Save changes' : 'Create group' }}</button></footer>
                        </form>
                    </section>
                </div>
            </Teleport>

            <Teleport to="body">
                <div v-if="memberGroup" class="collection-backdrop" @click.self="memberGroup = null">
                    <section class="collection-modal members-modal" role="dialog" aria-modal="true" aria-labelledby="members-title">
                        <header class="collection-modal-head"><div class="collection-modal-title"><span><Icon name="users-round" :size="19" /></span><div><small>GROUP MEMBERSHIP</small><h2 id="members-title">{{ memberGroup.name }}</h2><p>Select the customers who belong to this group.</p></div></div><button type="button" aria-label="Close modal" @click="memberGroup = null"><Icon name="x" :size="17" /></button></header>
                        <div class="collection-modal-body">
                            <div class="members-toolbar"><label class="collection-search"><Icon name="search" :size="15" /><input v-model="memberSearch" placeholder="Search loaded customers..." /></label><button type="button" class="collection-btn secondary" :disabled="customerLoading || !customers.length" @click="selected = Array.from(new Set([...selected, ...customers.map(customer => customer.id)]))">Select all loaded</button><span>{{ selected.length }} selected</span></div>
                            <div v-if="customerLoading" class="collection-state compact"><span class="collection-spinner"></span><strong>Loading customers</strong></div>
                            <div v-else-if="!filteredCustomers.length" class="collection-empty compact"><strong>No customers found</strong><p>Try another search or load a different page.</p></div>
                            <div v-else class="members-grid">
                                <label v-for="customer in filteredCustomers" :key="customer.id" class="member-option"><input v-model="selected" type="checkbox" :value="customer.id" /><span><b>{{ customer.name }}</b><small>{{ customer.phone || customer.email || customer.customer_code }}</small></span></label>
                            </div>
                            <div class="members-pager"><button type="button" class="collection-btn secondary" :disabled="customerPage <= 1 || customerLoading" @click="changeCustomerPage(customerPage - 1)">Previous</button><span>Page {{ customerPage }} of {{ customerLastPage }}</span><button type="button" class="collection-btn secondary" :disabled="customerPage >= customerLastPage || customerLoading" @click="changeCustomerPage(customerPage + 1)">Next</button></div>
                        </div>
                        <footer class="collection-modal-foot"><button type="button" class="collection-btn secondary" @click="memberGroup = null">Cancel</button><button type="button" class="collection-btn primary" :disabled="saving || customerLoading" @click="saveMembers"><Icon name="check" :size="15" />{{ saving ? 'Saving…' : 'Save membership' }}</button></footer>
                    </section>
                </div>
            </Teleport>

            <Teleport to="body">
                <div v-if="confirmTarget" class="collection-backdrop confirm-layer" @click.self="confirmTarget = null">
                    <section class="collection-modal confirm-modal" role="alertdialog" aria-modal="true" aria-labelledby="group-delete-title">
                        <div class="confirm-icon"><Icon name="trash-2" :size="22" /></div><h2 id="group-delete-title">Delete customer group?</h2><p>Delete <b>{{ confirmTarget.name }}</b>? Customer records and orders will remain unchanged.</p>
                        <footer class="collection-modal-foot"><button type="button" class="collection-btn secondary" :disabled="saving" @click="confirmTarget = null">Keep group</button><button type="button" class="collection-btn danger-solid" :disabled="saving" @click="confirmRemove">{{ saving ? 'Deleting…' : 'Delete group' }}</button></footer>
                    </section>
                </div>
            </Teleport>
        </main>
    </ErpLayout>
</template>

<style scoped>
.customer-collection-page{max-width:1480px;margin:0 auto;padding:0 12px 18px;display:grid;gap:16px;color:var(--foreground,#172033);font-size:12px}
.collection-page-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap}
.collection-crumb{display:flex;align-items:center;gap:7px;margin-bottom:9px;color:var(--muted-foreground,#788397);font-size:10px}
.collection-crumb strong{color:var(--foreground,#172033);font-weight:650}
.collection-title-line{display:flex;align-items:center;gap:12px}
.collection-hero-icon{width:44px;height:44px;flex:0 0 44px;display:grid;place-items:center;border:1px solid #d8e4ff;border-radius:12px;background:linear-gradient(145deg,#f0f5ff,#e7eeff);color:#3159c9}
.collection-title-line h1{margin:0;font-size:21px;font-weight:750;letter-spacing:-.04em}
.collection-title-line p{margin:5px 0 0;color:var(--muted-foreground,#788397);font-size:11px}
.collection-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:37px;padding:0 13px;border:1px solid transparent;border-radius:9px;font-size:11px;font-weight:650;cursor:pointer;transition:.15s ease}
.collection-btn:disabled{opacity:.5;cursor:not-allowed}
.collection-btn.primary{background:var(--primary,#059669);border-color:var(--primary,#059669);color:#fff;box-shadow:0 4px 10px #05966920}
.collection-btn.primary:hover:not(:disabled){filter:brightness(.94);transform:translateY(-1px)}
.collection-btn.secondary{background:var(--card,#fff);border-color:var(--border,#dfe5ef);color:var(--foreground,#344054)}
.collection-btn.secondary:hover:not(:disabled){border-color:#aebfe8;background:#f8faff}
.collection-btn.danger-solid{background:#b42318;border-color:#b42318;color:#fff}
.collection-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.collection-stats article{display:grid;gap:8px;padding:15px 16px;border:1px solid var(--border,#e2e8f0);border-radius:14px;background:var(--card,#fff);box-shadow:0 2px 8px #10204005}
.collection-metric-top{display:flex;align-items:center;justify-content:space-between;gap:12px;color:var(--muted-foreground,#788397);font-size:11px}
.collection-metric-top i{width:36px;height:36px;display:grid;place-items:center;border-radius:11px;font-style:normal}
.collection-metric-top i.blue{color:#3159c9;background:#eff6ff;border:1px solid #dbeafe}
.collection-metric-top i.green{color:#15803d;background:#f0fdf4;border:1px solid #dcfce7}
.collection-metric-top i.teal{color:#0f9488;background:#f0fdfa;border:1px solid #ccfbf1}
.collection-stats strong{font-size:22px;line-height:1.2;font-weight:750;letter-spacing:-.04em;font-variant-numeric:tabular-nums}
.collection-stats small{color:var(--muted-foreground,#788397);font-size:10px}
.collection-panel{overflow:hidden;border:1px solid var(--border,#e2e8f0);border-radius:14px;background:var(--card,#fff);box-shadow:0 2px 10px #10182808}
.collection-panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 18px;border-bottom:1px solid var(--border,#e8edf4)}
.collection-panel-head h2{margin:0;font-size:14px;font-weight:700}.collection-panel-head p{margin:5px 0 0;color:var(--muted-foreground,#788397);font-size:11px}
.collection-record-count{flex:0 0 auto;padding:7px 10px;border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--muted,#f8fafc);color:var(--muted-foreground,#68758b);font-size:10px}
.collection-toolbar{display:flex;align-items:center;gap:12px;padding:12px 16px;border-bottom:1px solid var(--border,#e8edf4)}
.collection-search{display:flex;align-items:center;gap:9px;flex:1;min-width:180px;height:38px;padding:0 11px;border:1px solid var(--border,#dfe5ef);border-radius:9px;color:#788397}
.collection-search:focus-within{border-color:#9bb2ed;box-shadow:0 0 0 3px #3159c90d}.collection-search input{width:100%;border:0;outline:0;background:transparent;color:var(--foreground,#172033);font:inherit;font-size:11px}.collection-search button{border:0;background:transparent;color:inherit;cursor:pointer}
.collection-filters{display:flex;align-items:center;gap:10px}.collection-filters label{display:flex;align-items:center;gap:8px;color:var(--muted-foreground,#788397);font-size:11px}.collection-filters select{height:38px;min-width:125px;padding:0 10px;border:1px solid var(--border,#dfe5ef);border-radius:9px;background:var(--card,#fff);color:var(--foreground,#172033);font:inherit}
.collection-table-wrap{overflow:auto}.collection-table{width:100%;min-width:760px;border-collapse:separate;border-spacing:0;text-align:left}
.collection-table th{padding:12px 15px;background:var(--muted,#f8fafc);color:var(--muted-foreground,#788397);font-size:10px;font-weight:700;letter-spacing:.07em;text-transform:uppercase}
.collection-table td{padding:13px 15px;border-top:1px solid var(--border,#edf0f5);font-size:11px;vertical-align:middle}.collection-table tbody tr:hover{background:#f8fafc80}
.collection-table .actions-col{text-align:right}.collection-primary-cell{display:flex;align-items:center;gap:10px}.collection-primary-cell>span:last-child{display:grid;gap:4px}.collection-primary-cell b{font-size:11px;font-weight:650}.collection-primary-cell small{color:var(--muted-foreground,#788397);font-size:10px}
.collection-avatar{width:35px;height:35px;display:grid;place-items:center;flex:0 0 35px;border:1px solid #dbeafe;border-radius:11px;background:#eff6ff;color:#3159c9}
.description-cell{max-width:340px;color:var(--muted-foreground,#667085)}
.collection-count{display:inline-grid;min-width:30px;place-items:center;padding:5px 8px;border-radius:8px;background:var(--muted,#f3f5f9);font-weight:700}
.collection-status{display:inline-flex;padding:5px 9px;border-radius:999px;font-size:10px;font-weight:700}.collection-status.active{background:#ecfdf3;color:#067647}.collection-status.inactive{background:#f2f4f7;color:#667085}
.collection-row-actions{display:flex;justify-content:flex-end;gap:6px}.collection-row-actions button{width:32px;height:32px;display:grid;place-items:center;border:1px solid var(--border,#dfe5ef);border-radius:9px;background:#fff;color:#667085;cursor:pointer}.collection-row-actions button:hover{border-color:#b8c8f1;background:#f7f9ff;color:#3159c9}.collection-row-actions button.danger{color:#b42318}.collection-row-actions button.danger:hover{border-color:#fecdca;background:#fff5f4}
.collection-table-foot{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px 16px;border-top:1px solid var(--border,#e8edf4);color:var(--muted-foreground,#788397);font-size:10px}
.collection-state,.collection-empty{display:grid;justify-items:center;gap:8px;padding:42px 18px;text-align:center;color:var(--muted-foreground,#788397)}.collection-state strong,.collection-empty strong{color:var(--foreground,#172033);font-size:13px}.collection-state small,.collection-empty p{margin:0;font-size:11px}.collection-empty>span{width:44px;height:44px;display:grid;place-items:center;border:1px solid #dbeafe;border-radius:13px;background:#eff6ff;color:#3159c9}.collection-empty .collection-btn{margin-top:6px}.collection-state.compact,.collection-empty.compact{padding:24px}
.collection-spinner{width:22px;height:22px;border:2px solid #dbe5ef;border-top-color:#059669;border-radius:50%;animation:collection-spin .7s linear infinite}@keyframes collection-spin{to{transform:rotate(360deg)}}
.collection-backdrop{position:fixed;inset:0;z-index:1000;display:flex;align-items:center;justify-content:center;overflow-y:auto;overscroll-behavior:contain;padding:20px;background:rgb(15 23 42 / 54%);backdrop-filter:blur(7px);-webkit-backdrop-filter:blur(7px)}
.collection-backdrop.confirm-layer{z-index:2000}.collection-modal{width:min(640px,100%);max-height:calc(100dvh - 40px);display:flex;flex-direction:column;min-height:0;overflow:hidden;border:1px solid var(--border,#dfe5ef);border-radius:17px;background:var(--card,#fff);box-shadow:0 24px 80px #02061735}
.collection-modal.members-modal{width:min(900px,100%)}.collection-modal.confirm-modal{width:min(440px,100%);padding:24px}
.collection-modal-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:17px 18px;border-bottom:1px solid var(--border,#e8edf4);flex:0 0 auto}
.collection-modal-title{display:flex;align-items:center;gap:11px}.collection-modal-title>span{width:39px;height:39px;display:grid;place-items:center;border:1px solid #dbeafe;border-radius:11px;background:#eff6ff;color:#3159c9}.collection-modal-title small{display:block;margin-bottom:4px;color:#059669;font-size:9px;font-weight:800;letter-spacing:.1em}.collection-modal-title h2{margin:0;font-size:16px;font-weight:750;letter-spacing:-.025em}.collection-modal-title p{margin:4px 0 0;color:var(--muted-foreground,#788397);font-size:11px}
.collection-modal-head>button{width:32px;height:32px;display:grid;place-items:center;border:1px solid var(--border,#dfe5ef);border-radius:9px;background:#fff;color:#667085;cursor:pointer}
.collection-modal-body{flex:1 1 auto;min-height:0;overflow:auto;overscroll-behavior:contain;padding:18px}.collection-form{display:flex;flex-direction:column;min-height:0;overflow:hidden}.collection-form .collection-modal-body{display:grid;gap:16px}
.collection-field{display:grid;gap:7px}.collection-field>span{font-size:11px;font-weight:700;color:var(--foreground,#344054)}.collection-field i{color:#dc2626;font-style:normal}.collection-field input,.collection-field textarea{width:100%;padding:10px 11px;border:1px solid var(--border,#dfe5ef);border-radius:9px;background:var(--card,#fff);color:var(--foreground,#172033);font:inherit;font-size:12px;outline:0}.collection-field input:focus,.collection-field textarea:focus{border-color:#8eabe9;box-shadow:0 0 0 3px #3159c90d}.collection-field small{color:var(--muted-foreground,#788397);font-size:10px}
.collection-toggle{display:flex;align-items:center;gap:10px;padding:12px;border:1px solid var(--border,#e2e8f0);border-radius:10px;background:#fbfcfe}.collection-toggle input,.member-option input{accent-color:#059669}.collection-toggle span{display:grid;gap:3px}.collection-toggle b{font-size:11px}.collection-toggle small{color:var(--muted-foreground,#788397);font-size:10px}
.collection-modal-foot{display:flex;justify-content:flex-end;gap:9px;padding:14px 18px;border-top:1px solid var(--border,#e8edf4);background:#fff;flex:0 0 auto}
.members-toolbar{display:flex;align-items:center;gap:10px;margin-bottom:14px}.members-toolbar>.collection-btn{white-space:nowrap}.members-toolbar>span{white-space:nowrap;color:var(--muted-foreground,#667085);font-size:11px;font-weight:650}
.members-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.member-option{display:flex;align-items:center;gap:9px;min-width:0;padding:10px;border:1px solid var(--border,#e2e8f0);border-radius:10px;background:#fff;cursor:pointer}.member-option:has(input:checked){border-color:#86d6b5;background:#f2fbf6}.member-option>span{display:grid;min-width:0;gap:4px}.member-option b{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:11px}.member-option small{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:var(--muted-foreground,#788397);font-size:10px}
.members-pager{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:15px}.members-pager>span{color:var(--muted-foreground,#788397);font-size:10px}
.confirm-icon{width:44px;height:44px;display:grid;place-items:center;margin-bottom:14px;border:1px solid #fecdca;border-radius:13px;background:#fff1f0;color:#b42318}.confirm-modal h2{margin:0;font-size:17px;font-weight:750}.confirm-modal>p{margin:8px 0 4px;color:var(--muted-foreground,#667085);font-size:12px;line-height:1.6}.confirm-modal .collection-modal-foot{margin:18px -24px -24px}
@media(max-width:760px){.collection-stats{grid-template-columns:1fr}.collection-toolbar{align-items:stretch;flex-direction:column}.collection-filters{justify-content:space-between}.collection-page-head{align-items:flex-start}.collection-page-head>.collection-btn{margin-left:56px}}
@media(max-width:560px){.collection-backdrop{padding:10px}.collection-modal{max-height:calc(100dvh - 20px)}.collection-modal-head,.collection-modal-body{padding:14px}.collection-modal-foot{padding:12px 14px}.members-grid{grid-template-columns:1fr}.members-toolbar{align-items:stretch;flex-direction:column}.collection-modal.confirm-modal{padding:18px}.confirm-modal .collection-modal-foot{margin:16px -18px -18px}}
</style>
