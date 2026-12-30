<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import Swal from 'sweetalert2';

function notifyDeveloper(
    icon: 'success' | 'error' | 'warning' | 'info',
    title: string,
    text = '',
): void {
    void Swal.fire({
        toast: true,
        position: 'top-end',
        icon,
        title,
        text: text || undefined,
        showConfirmButton: false,
        timer: icon === 'error' ? 4800 : 3200,
        timerProgressBar: true,
        customClass: { popup: 'madina-developer-toast' },
    });
}

interface Menu {
    id: number;
    key: string;
    parent_id: number | null;
    module_id: number | null;
    label: string;
    route: string | null;
    icon: string;
    permission: string | null;
    sort_order: number;
    is_visible: boolean;
    developer_only: boolean;
    is_system: boolean;
}
interface Module {
    id: number;
    name: string;
}
const items = ref<Menu[]>([]);
const modules = ref<Module[]>([]);
const loading = ref(false);
const saving = ref(false);
const savingItemIds = ref<number[]>([]);
const savedItemIds = ref<number[]>([]);
const error = ref('');
const message = ref('');
const search = ref('');
const visibilityFilter = ref<'all' | 'visible' | 'hidden'>('all');
const filteredItems = computed(() => items.value.filter((item) => {
    const query = search.value.trim().toLowerCase();
    const matchesQuery = !query || `${item.label} ${item.key} ${item.route ?? ''} ${item.permission ?? ''}`.toLowerCase().includes(query);
    const matchesVisibility = visibilityFilter.value === 'all' || (visibilityFilter.value === 'visible' ? item.is_visible : !item.is_visible);
    return matchesQuery && matchesVisibility;
}));
const form = ref({
    key: '',
    label: '',
    route: '',
    icon: 'circle',
    permission: '',
    module_id: '',
    parent_id: '',
    sort_order: 0,
    is_visible: true,
    developer_only: false,
});
function csrf(): string {
    const row = document.cookie
        .split('; ')
        .find((v) => v.startsWith('XSRF-TOKEN='));
    return row ? decodeURIComponent(row.slice(11)) : '';
}
function headers(): Record<string, string> {
    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': csrf(),
    };
}
async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const [m, n] = await Promise.all([
            fetch('/api/v1/backend/menu-registry', {
                credentials: 'same-origin',
                headers: headers(),
            }),
            fetch('/api/v1/backend/modules', {
                credentials: 'same-origin',
                headers: headers(),
            }),
        ]);
        if (!m.ok || !n.ok) throw new Error('Unable to load menu registry.');
        items.value = (await m.json()).data ?? [];
        modules.value = (await n.json()).data ?? [];
    } catch (e) {
        notifyDeveloper('error', 'Unable to load menu registry', e instanceof Error ? e.message : 'Unable to load menus.');
    } finally {
        loading.value = false;
    }
}
async function create(): Promise<void> {
    saving.value = true;
    error.value = '';
    message.value = '';
    try {
        const response = await fetch('/api/v1/backend/menu-registry', {
            method: 'POST',
            credentials: 'same-origin',
            headers: headers(),
            body: JSON.stringify({
                ...form.value,
                route: form.value.route || null,
                permission: form.value.permission || null,
                module_id: form.value.module_id
                    ? Number(form.value.module_id)
                    : null,
                parent_id: form.value.parent_id
                    ? Number(form.value.parent_id)
                    : null,
            }),
        });
        const data = await response.json();
        if (!response.ok)
            throw new Error(data.message ?? 'Unable to create menu item.');
        form.value = {
            key: '',
            label: '',
            route: '',
            icon: 'circle',
            permission: '',
            module_id: '',
            parent_id: '',
            sort_order: 0,
            is_visible: true,
            developer_only: false,
        };
        notifyDeveloper('success', 'Menu item created.');
        await load();
    } catch (e) {
        notifyDeveloper('error', 'Unable to create menu item', e instanceof Error ? e.message : 'Unable to create menu item.');
    } finally {
        saving.value = false;
    }
}
async function remove(item: Menu): Promise<void> {
    if (item.is_system) return;
    const confirmation = await Swal.fire({
        icon: 'warning',
        title: 'Delete menu item?',
        text: `"${item.label}" will be removed from the menu registry.`,
        showCancelButton: true,
        confirmButtonText: 'Delete menu item',
        cancelButtonText: 'Keep item',
        reverseButtons: true,
        focusCancel: true,
        customClass: { popup: 'madina-developer-swal', title: 'madina-developer-swal-title', confirmButton: 'madina-developer-swal-danger', cancelButton: 'madina-developer-swal-cancel' },
        buttonsStyling: false,
    });
    if (!confirmation.isConfirmed) return;
    try {
        const response = await fetch(
            `/api/v1/backend/menu-registry/${item.id}`,
            {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: headers(),
            },
        );
        const data = await response.json();
        if (!response.ok)
            throw new Error(data.message ?? 'Unable to delete menu item.');
        notifyDeveloper('success', 'Menu item deleted', item.label);
        await load();
    } catch (e) {
        notifyDeveloper('error', 'Unable to delete menu item', e instanceof Error ? e.message : 'Unable to delete menu item.');
    }
}
function isItemSaving(id: number): boolean {
    return savingItemIds.value.includes(id);
}
function isItemSaved(id: number): boolean {
    return savedItemIds.value.includes(id);
}
async function save(item: Menu): Promise<void> {
    if (isItemSaving(item.id)) return;
    savingItemIds.value = [...savingItemIds.value, item.id];
    savedItemIds.value = savedItemIds.value.filter((id) => id !== item.id);
    error.value = '';
    message.value = '';
    try {
        const payload: Record<string, unknown> = {
            key: item.key,
            label: item.label,
            icon: item.icon,
            permission: item.permission,
            is_visible: item.is_visible,
            sort_order: item.sort_order,
        };
        if (!item.is_system) {
            payload.route = item.route;
            payload.parent_id = item.parent_id;
            payload.module_id = item.module_id;
            payload.developer_only = item.developer_only;
        }
        const response = await fetch(
            `/api/v1/backend/menu-registry/${item.id}`,
            {
                method: 'PUT',
                credentials: 'same-origin',
                headers: headers(),
                body: JSON.stringify(payload),
            },
        );
        const data = await response.json();
        if (!response.ok)
            throw new Error(data.message ?? 'Unable to save menu item.');
        notifyDeveloper('success', 'Menu item saved', item.label);
        savedItemIds.value = [...savedItemIds.value, item.id];
        window.setTimeout(() => {
            savedItemIds.value = savedItemIds.value.filter((id) => id !== item.id);
        }, 2400);
    } catch (e) {
        notifyDeveloper('error', 'Unable to save menu item', e instanceof Error ? e.message : 'Unable to save menu item.');
        await load();
    } finally {
        savingItemIds.value = savingItemIds.value.filter((id) => id !== item.id);
    }
}
onMounted(() => {
    void load();
});
</script>
<template>
    <Head title="Menu Registry" /><ErpLayout
        ><div class="developer-admin-page menu-registry-page space-y-5 p-4 md:p-6 order-master-page">
            <header class="dev-page-header flex flex-wrap items-center justify-between gap-3">
                <div class="dev-page-heading">
                    <nav class="dev-breadcrumb"><span>Workspace</span><span>›</span><span>Developer</span><span>›</span><strong>Menu Registry</strong></nav>
                    <div class="dev-title-row"><span class="dev-title-icon"><Icon name="developer" :size="20" /></span><div>
                    <p class="dev-eyebrow">DEVELOPER / NAVIGATION CONTROL</p>
                    <h1 class="text-2xl font-semibold">Menu Registry</h1>
                    <p class="text-muted-foreground mt-1 text-sm">
                        Database-managed sidebar navigation. Visibility never
                        replaces backend authorization.
                    </p></div></div>
                </div>
                <button
                    class="dev-btn dev-btn-secondary rounded-lg border px-3 py-2 text-sm"
                    :disabled="loading"
                    @click="load"
                >
                    Refresh
                </button>
            </header>
            <section class="dev-stat-grid">
                <article class="dev-stat-card"><span class="dev-stat-icon"><Icon name="developer" :size="17" /></span><div><small>Total navigation items</small><strong>{{ items.length }}</strong><em>Registered sidebar entries</em></div></article>
                <article class="dev-stat-card"><span class="dev-stat-icon is-success"><Icon name="shield-check" :size="17" /></span><div><small>Visible</small><strong>{{ items.filter((item) => item.is_visible).length }}</strong><em>Shown in navigation</em></div></article>
                <article class="dev-stat-card"><span class="dev-stat-icon is-warning"><Icon name="settings" :size="17" /></span><div><small>Hidden</small><strong>{{ items.filter((item) => !item.is_visible).length }}</strong><em>Not shown in navigation</em></div></article>
                <article class="dev-stat-card"><span class="dev-stat-icon is-info"><Icon name="activity" :size="17" /></span><div><small>System items</small><strong>{{ items.filter((item) => item.is_system).length }}</strong><em>Protected platform entries</em></div></article>
            </section>
            <section class="dev-panel bg-card rounded-xl border p-4">
                <div class="dev-section-heading"><div><span class="dev-section-kicker">NAVIGATION BUILDER</span><h2 class="font-semibold">Add custom menu item</h2><p>Register a new navigation entry and connect it to a module and permission.</p></div><span class="dev-section-index">01</span></div>
                <form
                    class="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-3"
                    @submit.prevent="create"
                >
                    <label class="text-sm"
                        >Stable key<input
                            v-model="form.key"
                            required
                            pattern="[a-z0-9]+([._-][a-z0-9]+)*"
                            maxlength="150"
                            placeholder="custom.menu-item"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2" /></label
                    ><label class="text-sm"
                        >Label<input
                            v-model="form.label"
                            required
                            maxlength="120"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2" /></label
                    ><label class="text-sm"
                        >Route<input
                            v-model="form.route"
                            placeholder="/custom/page"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2" /></label
                    ><label class="text-sm"
                        >Icon<input
                            v-model="form.icon"
                            maxlength="80"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2" /></label
                    ><label class="text-sm"
                        >Permission slug<input
                            v-model="form.permission"
                            placeholder="system.module.view"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2" /></label
                    ><label class="text-sm"
                        >Parent menu<select
                            v-model="form.parent_id"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2"
                        >
                            <option value="">Top-level</option>
                            <option
                                v-for="item in items.filter(
                                    (i) => !i.parent_id,
                                )"
                                :key="item.id"
                                :value="String(item.id)"
                            >
                                {{ item.label }}
                            </option>
                        </select></label
                    ><label class="text-sm"
                        >Module<select
                            v-model="form.module_id"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2"
                        >
                            <option value="">No module</option>
                            <option
                                v-for="module in modules"
                                :key="module.id"
                                :value="String(module.id)"
                            >
                                {{ module.name }}
                            </option>
                        </select></label
                    ><label class="text-sm"
                        >Sort order<input
                            v-model.number="form.sort_order"
                            type="number"
                            min="0"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2" /></label
                    ><label class="flex items-center gap-2 pt-6 text-sm"
                        ><input v-model="form.is_visible" type="checkbox" />
                        Visible</label
                    ><label class="flex items-center gap-2 pt-6 text-sm"
                        ><input v-model="form.developer_only" type="checkbox" />
                        Developer only</label
                    >
                    <div>
                        <button
                            :disabled="saving"
                            class="bg-primary text-primary-foreground rounded-lg px-4 py-2 text-sm font-medium"
                        >
                            {{ saving ? 'Saving…' : 'Create menu item' }}
                        </button>
                    </div>
                </form>
            </section>
            <section class="dev-panel dev-table-panel menu-inventory-panel bg-card overflow-hidden rounded-xl border">
                <div class="dev-table-heading menu-inventory-heading border-b p-4">
                    <div><span class="dev-section-kicker">SIDEBAR INVENTORY</span><h2 class="font-semibold">Registered navigation items</h2>
                    <p class="text-muted-foreground text-xs">
                        System entries keep their route and parent structure;
                        label, icon, permission, order and visibility can be
                        managed.
                    </p></div><div class="dev-table-tools"><input v-model="search" type="search" placeholder="Search label, route or permission…" aria-label="Search navigation items"><select v-model="visibilityFilter" aria-label="Filter visibility"><option value="all">All visibility</option><option value="visible">Visible</option><option value="hidden">Hidden</option></select><span class="dev-count-pill">{{ filteredItems.length }} shown</span></div>
                </div>
                <div v-if="loading" class="text-muted-foreground p-6 text-sm">
                    Loading…
                </div>
                <div v-else class="dev-table-scroll overflow-x-auto">
                    <table class="menu-registry-table w-full text-left text-sm">
                        <thead
                            class="bg-muted/50 text-muted-foreground text-xs uppercase"
                        >
                            <tr>
                                <th class="p-3">Menu</th>
                                <th class="p-3">Route</th>
                                <th class="p-3">Permission</th>
                                <th class="p-3">Visible</th>
                                <th class="p-3">Order</th>
                                <th class="p-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="item in filteredItems"
                                :key="item.id"
                                class="menu-registry-row border-t"
                            >
                                <td class="menu-identity-cell p-3">
                                    <div class="menu-edit-fields"><input v-model="item.label" aria-label="Menu label" /><input v-model="item.icon" aria-label="Menu icon" /></div>
                                    <div
                                        class="text-muted-foreground mt-1 text-xs"
                                    >
                                        {{ item.key }} ·
                                        {{
                                            item.is_system ? 'System' : 'Custom'
                                        }}
                                        ·
                                        {{ item.parent_id ? 'Child' : 'Root' }}
                                        · {{ item.icon }}
                                    </div>
                                </td>
                                <td class="p-3 text-xs"><code class="menu-route-chip">{{ item.route ?? 'No route' }}</code></td>
                                <td class="p-3">
                                    <input v-model="item.permission" class="menu-permission-input" placeholder="No permission" aria-label="Permission slug" />
                                </td>
                                <td class="p-3"><label class="menu-visibility-toggle"><input v-model="item.is_visible" type="checkbox" aria-label="Visible" /><span>{{ item.is_visible ? 'Visible' : 'Hidden' }}</span></label></td>
                                <td class="p-3">
                                    <input v-model.number="item.sort_order" type="number" min="0" class="menu-order-input" aria-label="Sort order" />
                                </td>
                                <td class="p-3">
                                    <div class="flex gap-2">
                                        <button
                                            type="button"
                                            class="row-action-btn row-action-save"
                                            :class="{ 'is-saving': isItemSaving(item.id), 'is-saved': isItemSaved(item.id) }"
                                            :disabled="isItemSaving(item.id)"
                                            :aria-label="isItemSaving(item.id) ? `Saving ${item.label}` : isItemSaved(item.id) ? `${item.label} saved` : `Save ${item.label}`"
                                            @click="save(item)"
                                        >
                                            <span v-if="isItemSaving(item.id)" class="action-spinner" aria-hidden="true"></span>
                                            <Icon v-else :name="isItemSaved(item.id) ? 'check' : 'save'" :size="14" />
                                            <span>{{ isItemSaving(item.id) ? 'Saving…' : isItemSaved(item.id) ? 'Saved' : 'Save' }}</span>
                                        </button>
                                        <button
                                            v-if="!item.is_system"
                                            type="button"
                                            class="row-action-btn row-action-delete"
                                            @click="remove(item)"
                                        >
                                            <Icon name="trash-2" :size="13" />
                                            <span>Delete</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div></ErpLayout
    >
</template>

<style scoped>
 .developer-admin-page{width:100%;min-width:0;color:var(--ms-text-body,#1e293b)}
.dev-page-header{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;margin-bottom:2px}.dev-page-heading{min-width:0}.dev-breadcrumb{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:10px;color:var(--ms-text-muted,#8490a1);font-size:11px;font-weight:600}.dev-breadcrumb strong{color:var(--ms-text-heading,#172033)}.dev-title-row{display:flex;align-items:center;gap:12px}.dev-title-icon{display:grid;place-items:center;width:42px;height:42px;flex:0 0 42px;border:1px solid #ccecdf;border-radius:13px;background:#effaf5;color:#07966d;font-size:21px}.dev-eyebrow,.dev-section-kicker{display:block;color:#0b9870;font-size:9px;font-weight:800;letter-spacing:.14em}.dev-page-heading h1{margin:1px 0 3px;color:var(--ms-text-heading,#172033);font-size:24px;font-weight:750;letter-spacing:-.035em}.dev-page-heading p:last-child{margin:0;color:var(--ms-text-muted,#7c8797);font-size:12px;line-height:1.55}.dev-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:39px;padding:0 15px;border-radius:10px;font-size:12px;font-weight:700;transition:.16s}.dev-btn-secondary{border:1px solid var(--ms-border,#e3e8ef);background:var(--ms-surface,#fff);color:var(--ms-text-body,#334155)}.dev-btn:hover{border-color:#9bd9c4;background:#f4fbf8}.dev-btn:disabled{opacity:.55;cursor:wait}.dev-stat-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px}.dev-stat-card{display:flex;align-items:center;gap:12px;min-width:0;padding:16px;border:1px solid var(--ms-border,#e5eaf0);border-radius:14px;background:var(--ms-surface,#fff);box-shadow:0 2px 8px rgba(15,23,42,.025)}.dev-stat-icon{display:grid;place-items:center;width:38px;height:38px;flex:0 0 38px;border-radius:11px;background:#eff6ff;color:#3274d9;font-size:18px;font-weight:800}.dev-stat-icon.is-success{background:#eaf8f1;color:#07966d}.dev-stat-icon.is-warning{background:#fff7e8;color:#b7791f}.dev-stat-icon.is-info{background:#f3efff;color:#7955c8}.dev-stat-card>div{display:flex;min-width:0;flex-direction:column;gap:2px}.dev-stat-card small{color:var(--ms-text-muted,#7b8797);font-size:11px;font-weight:650}.dev-stat-card strong{color:var(--ms-text-heading,#172033);font-size:23px;line-height:1.15;font-weight:780}.dev-stat-card em{color:var(--ms-text-faint,#9aa3af);font-size:10px;font-style:normal}.dev-panel{border-color:var(--ms-border,#e4e9f0)!important;border-radius:15px!important;background:var(--ms-surface,#fff)!important;box-shadow:0 3px 12px rgba(15,23,42,.025)}.dev-section-heading,.dev-table-heading{display:flex;align-items:center;justify-content:space-between;gap:16px}.dev-section-heading{margin-bottom:15px}.dev-section-heading h2,.dev-table-heading h2{margin:3px 0;color:var(--ms-text-heading,#172033);font-size:15px;font-weight:750}.dev-section-heading p,.dev-table-heading p{margin:3px 0 0;color:var(--ms-text-muted,#8792a1);font-size:11px}.dev-section-index{display:grid;place-items:center;width:31px;height:31px;border-radius:9px;background:#f0f8f5;color:#078e68;font-size:11px;font-weight:800}.dev-table-heading{padding:17px 18px!important}.dev-table-tools{display:flex;flex-wrap:wrap;align-items:center;gap:8px}.dev-table-tools input,.dev-table-tools select{min-height:36px;border:1px solid var(--ms-border,#e2e8f0);border-radius:9px;background:var(--ms-surface,#fff);padding:0 11px;color:var(--ms-text-body,#334155);font-size:11px;outline:none}.dev-table-tools input{width:min(250px,100%)}.dev-table-tools input:focus,.dev-table-tools select:focus{border-color:#0b9870;box-shadow:0 0 0 3px rgba(11,152,112,.1)}.dev-count-pill{padding:6px 9px;border:1px solid #dcefe7;border-radius:20px;background:#f2faf6;color:#078e68;font-size:10px;font-weight:750}.developer-admin-page form label{display:flex;min-width:0;flex-direction:column;gap:6px;color:var(--ms-text-body,#475569);font-size:11px;font-weight:700}.developer-admin-page input:not([type=checkbox]),.developer-admin-page select,.developer-admin-page textarea{min-width:0;border-color:var(--ms-border,#dfe5ed);border-radius:9px;background:var(--ms-control-bg,#fff);color:var(--ms-text-heading,#172033);font-size:12px;outline:none;transition:border-color .15s,box-shadow .15s}.developer-admin-page input:not([type=checkbox]):focus,.developer-admin-page select:focus,.developer-admin-page textarea:focus{border-color:#0b9870;box-shadow:0 0 0 3px rgba(11,152,112,.1)}.developer-admin-page input[type=checkbox]{width:16px;height:16px;accent-color:#07966d}.developer-admin-page form button[type=submit],.developer-admin-page td button:first-child{border:1px solid #07966d;border-radius:9px;background:#07966d;color:white;font-weight:750;transition:.15s}.developer-admin-page form button[type=submit]:hover,.developer-admin-page td button:first-child:hover{background:#087e61}.developer-admin-page form button:disabled{opacity:.55;cursor:wait}.developer-admin-page table{min-width:900px;border-collapse:separate;border-spacing:0}.developer-admin-page thead{background:#f7f9fc}.developer-admin-page th{padding:12px 14px!important;color:#758195!important;font-size:9px!important;font-weight:800!important;letter-spacing:.07em}.developer-admin-page td{padding:13px 14px!important;border-top:1px solid #edf0f4;color:var(--ms-text-body,#475569);font-size:11px}.developer-admin-page tbody tr:hover{background:#fbfdfc}.developer-admin-page td strong{color:var(--ms-text-heading,#172033);font-size:12px}.developer-admin-page td button{min-height:30px}.developer-admin-page td button:last-child{border:1px solid #f3d5d5;border-radius:9px;background:#fff7f7;color:#c24141}.developer-admin-page [class*=border-red-300],.developer-admin-page [class*=border-emerald-300]{border-radius:11px}.developer-admin-page [class*=border-red-300]{border-color:#f3d0d0;background:#fff7f7;color:#b42332}.developer-admin-page [class*=border-emerald-300]{border-color:#ccecdf;background:#f2fbf6;color:#087e61}
@media(max-width:900px){.dev-stat-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.dev-table-heading{align-items:flex-start;flex-direction:column}.dev-table-tools{width:100%}.dev-table-tools input{flex:1;width:auto}}
@media(max-width:560px){.dev-page-header{align-items:stretch;flex-direction:column}.dev-page-header>button{align-self:flex-start}.dev-page-heading h1{font-size:21px}.dev-stat-grid{gap:9px}.dev-stat-card{padding:12px;gap:9px}.dev-stat-icon{width:33px;height:33px;flex-basis:33px}.dev-stat-card strong{font-size:20px}.dev-stat-card em{font-size:9px}.dev-table-tools{align-items:stretch;flex-direction:column}.dev-table-tools input,.dev-table-tools select{width:100%;min-height:40px}.dev-section-heading{align-items:flex-start}}

/* Registered navigation inventory — premium, responsive table */
.menu-inventory-panel{border-radius:17px!important;box-shadow:0 8px 26px rgba(15,23,42,.045)!important}.menu-inventory-heading{padding:19px 20px!important;align-items:center!important;background:linear-gradient(180deg,#fff 0%,#fbfdfc 100%)}.menu-inventory-heading h2{font-size:16px!important;letter-spacing:-.025em}.menu-inventory-heading p{max-width:600px;line-height:1.55}.menu-inventory-heading .dev-table-tools{justify-content:flex-end;gap:9px}.menu-inventory-heading .dev-table-tools input{width:280px;min-height:39px}.menu-inventory-heading .dev-table-tools select{min-width:140px;min-height:39px}.menu-registry-table{min-width:1050px!important}.menu-registry-table thead{background:#f5f8fb!important}.menu-registry-table th{padding:13px 16px!important;border-bottom:1px solid #e8edf2;color:#718096!important;font-size:9px!important;letter-spacing:.09em}.menu-registry-table td{padding:14px 16px!important;vertical-align:middle}.menu-registry-row{transition:background .16s ease}.menu-registry-row:hover{background:#f8fcfa!important}.menu-edit-fields{display:grid;gap:6px;min-width:180px}.menu-edit-fields input,.menu-permission-input,.menu-order-input{min-height:33px;padding:0 9px!important;border:1px solid #e0e7ee!important;border-radius:8px!important;background:#fff!important;color:#263447!important;font-size:11px!important;outline:none;transition:border-color .15s,box-shadow .15s}.menu-edit-fields input:first-child{font-weight:750}.menu-edit-fields input:focus,.menu-permission-input:focus,.menu-order-input:focus{border-color:#0b9870!important;box-shadow:0 0 0 3px rgba(11,152,112,.09)}.menu-identity-cell>div:last-child{display:flex;flex-wrap:wrap;gap:5px;margin-top:7px;color:#8792a1;font-size:9px!important}.menu-route-chip{display:inline-block;max-width:210px;overflow:hidden;padding:6px 8px;border:1px solid #e6ebf1;border-radius:7px;background:#f8fafc;color:#64748b;font-size:10px;text-overflow:ellipsis;white-space:nowrap}.menu-permission-input{width:100%;min-width:170px}.menu-order-input{width:64px;text-align:center;font-weight:700}.menu-visibility-toggle{display:inline-flex;align-items:center;gap:7px;white-space:nowrap;color:#64748b;font-size:10px;font-weight:750}.menu-visibility-toggle input{width:16px;height:16px;accent-color:#07966d}.menu-visibility-toggle:has(input:checked){color:#078e68}.menu-registry-table td button{min-height:32px;padding:0 11px!important;border-radius:8px!important;font-size:10px!important;font-weight:750!important}.menu-registry-table td button:last-child{margin-left:5px}.menu-registry-table td button:first-child{box-shadow:0 2px 5px rgba(7,150,109,.12)}
@media(max-width:760px){.menu-inventory-heading{align-items:stretch!important;gap:14px}.menu-inventory-heading .dev-table-tools{display:grid;grid-template-columns:1fr 1fr;justify-content:stretch}.menu-inventory-heading .dev-table-tools input{grid-column:1/-1;width:100%}.menu-inventory-heading .dev-table-tools select{width:100%}.menu-inventory-heading .dev-count-pill{display:flex;align-items:center;justify-content:center}}
</style>

<style scoped>
/* Premium action controls; save state is tracked independently per row. */
.menu-registry-table .row-action-btn { display:inline-flex; align-items:center; justify-content:center; gap:7px; min-width:78px; min-height:36px; padding:0 12px!important; border:1px solid transparent!important; border-radius:10px!important; font-size:10px!important; font-weight:800!important; letter-spacing:.01em; cursor:pointer; transition:background .18s ease,border-color .18s ease,box-shadow .18s ease,transform .18s ease,opacity .18s ease; }
.menu-registry-table .row-action-save { color:#fff!important; background:linear-gradient(135deg,#0aa477 0%,#07845f 100%)!important; border-color:#07845f!important; box-shadow:0 3px 8px rgba(7,132,95,.16); }
.menu-registry-table .row-action-save:hover:not(:disabled) { color:#fff!important; background:linear-gradient(135deg,#078f69 0%,#066b50 100%)!important; border-color:#066b50!important; box-shadow:0 6px 14px rgba(7,132,95,.23); transform:translateY(-1px); }
.menu-registry-table .row-action-save:focus-visible,.menu-registry-table .row-action-delete:focus-visible { outline:3px solid rgba(10,164,119,.24); outline-offset:2px; }
.menu-registry-table .row-action-save:disabled { opacity:.78; cursor:progress; box-shadow:none; }
.menu-registry-table .row-action-save.is-saved { background:linear-gradient(135deg,#087f5b 0%,#066447 100%)!important; border-color:#066447!important; }
.menu-registry-table .row-action-delete { min-width:82px; color:#b93845!important; background:#fff7f7!important; border-color:#f2d5d8!important; }
.menu-registry-table .row-action-delete:hover { color:#fff!important; background:#c2414b!important; border-color:#c2414b!important; box-shadow:0 5px 12px rgba(194,65,75,.16); transform:translateY(-1px); }
.action-spinner { width:13px; height:13px; border:2px solid rgba(255,255,255,.4); border-top-color:#fff; border-radius:50%; animation:row-action-spin .7s linear infinite; }
@keyframes row-action-spin { to { transform:rotate(360deg); } }
@media(prefers-reduced-motion:reduce) { .menu-registry-table .row-action-btn,.action-spinner { transition:none; animation:none; } }
@media(max-width:560px) { .menu-registry-table .row-action-btn { min-height:35px; padding:0 9px!important; } }

.developer-feedback{display:flex;align-items:center;gap:9px;padding:12px 15px;border:1px solid;border-radius:12px;font-size:12px;font-weight:650}
.developer-feedback.is-success{border-color:#bfe8d5;background:#effaf4;color:#087c58}
.developer-feedback.is-error{border-color:#fecdd3;background:#fff1f2;color:#be123c}
:global(.madina-developer-swal){border:1px solid #e5eaf0!important;border-radius:20px!important;padding:24px!important;box-shadow:0 24px 70px rgba(15,23,42,.2)!important}
:global(.madina-developer-swal-title){color:#172033!important;font-size:19px!important;font-weight:800!important}
:global(.madina-developer-swal-danger),:global(.madina-developer-swal-cancel){min-height:39px!important;padding:0 15px!important;border-radius:10px!important;font-size:11px!important;font-weight:800!important}
:global(.madina-developer-swal-danger){background:#dc3545!important;color:#fff!important}
:global(.madina-developer-swal-cancel){border:1px solid #dce3ea!important;background:#fff!important;color:#526171!important}

:global(.madina-developer-toast){display:flex!important;align-items:center!important;gap:10px!important;min-width:min(360px,calc(100vw - 28px))!important;padding:13px 15px!important;border:1px solid #e5eaf0!important;border-radius:14px!important;background:#fff!important;box-shadow:0 16px 42px rgba(15,23,42,.16)!important}
:global(.madina-developer-toast .swal2-title){margin:0!important;padding:0!important;color:#172033!important;font-size:12px!important;font-weight:800!important;line-height:1.35!important;text-align:left!important}
:global(.madina-developer-toast .swal2-html-container){margin:3px 0 0!important;color:#64748b!important;font-size:10px!important;line-height:1.45!important;text-align:left!important}
:global(.madina-developer-toast .swal2-icon){width:25px!important;height:25px!important;margin:0!important;border-width:2px!important;font-size:8px!important}
:global(.madina-developer-toast .swal2-timer-progress-bar){height:3px!important;background:#07966d!important}
</style>
