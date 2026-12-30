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

interface Flag {
    id: number;
    key: string;
    name: string;
    description: string | null;
    module_id: number | null;
    is_enabled: boolean;
    rollout_percentage: number;
    environment: string;
    is_system: boolean;
}
interface ModuleOption {
    id: number;
    name: string;
}
const flags = ref<Flag[]>([]);
const modules = ref<ModuleOption[]>([]);
const loading = ref(false);
const saving = ref(false);
const savingFlagIds = ref<number[]>([]);
const savedFlagIds = ref<number[]>([]);
const message = ref('');
const error = ref('');
const search = ref('');
const statusFilter = ref<'all' | 'enabled' | 'disabled'>('all');
const filteredFlags = computed(() => flags.value.filter((flag) => {
    const query = search.value.trim().toLowerCase();
    const matchesQuery = !query || `${flag.name} ${flag.key} ${flag.description ?? ''} ${flag.environment}`.toLowerCase().includes(query);
    const matchesStatus = statusFilter.value === 'all' || (statusFilter.value === 'enabled' ? flag.is_enabled : !flag.is_enabled);
    return matchesQuery && matchesStatus;
}));
const form = ref({
    name: '',
    key: '',
    description: '',
    module_id: '',
    is_enabled: false,
    rollout_percentage: 100,
    environment: 'all',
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
        const [f, m] = await Promise.all([
            fetch('/api/v1/backend/feature-flags', {
                credentials: 'same-origin',
                headers: headers(),
            }),
            fetch('/api/v1/backend/modules', {
                credentials: 'same-origin',
                headers: headers(),
            }),
        ]);
        if (!f.ok || !m.ok) throw new Error('Unable to load feature flags.');
        flags.value = (await f.json()).data ?? [];
        modules.value = (await m.json()).data ?? [];
    } catch (e) {
        notifyDeveloper('error', 'Unable to load feature flags', e instanceof Error ? e.message : 'Unable to load flags.');
    } finally {
        loading.value = false;
    }
}
async function create(): Promise<void> {
    saving.value = true;
    message.value = '';
    error.value = '';
    try {
        const response = await fetch('/api/v1/backend/feature-flags', {
            method: 'POST',
            credentials: 'same-origin',
            headers: headers(),
            body: JSON.stringify({
                ...form.value,
                module_id: form.value.module_id
                    ? Number(form.value.module_id)
                    : null,
            }),
        });
        const data = await response.json();
        if (!response.ok)
            throw new Error(data.message ?? 'Unable to create feature flag.');
        form.value = {
            name: '',
            key: '',
            description: '',
            module_id: '',
            is_enabled: false,
            rollout_percentage: 100,
            environment: 'all',
        };
        notifyDeveloper('success', 'Feature flag created.');
        await load();
    } catch (e) {
        notifyDeveloper('error', 'Unable to save feature flag', e instanceof Error ? e.message : 'Unable to save.');
    } finally {
        saving.value = false;
    }
}
function isFlagSaving(id: number): boolean {
    return savingFlagIds.value.includes(id);
}
function isFlagSaved(id: number): boolean {
    return savedFlagIds.value.includes(id);
}
async function update(flag: Flag): Promise<void> {
    if (isFlagSaving(flag.id)) return;
    savingFlagIds.value = [...savingFlagIds.value, flag.id];
    savedFlagIds.value = savedFlagIds.value.filter((id) => id !== flag.id);
    error.value = '';
    message.value = '';
    try {
        const response = await fetch(
            `/api/v1/backend/feature-flags/${flag.id}`,
            {
                method: 'PUT',
                credentials: 'same-origin',
                headers: headers(),
                body: JSON.stringify({
                    is_enabled: flag.is_enabled,
                    rollout_percentage: flag.rollout_percentage,
                    environment: flag.environment,
                }),
            },
        );
        const data = await response.json();
        if (!response.ok)
            throw new Error(data.message ?? 'Unable to update flag.');
        notifyDeveloper('success', 'Feature flag updated', flag.key);
        savedFlagIds.value = [...savedFlagIds.value, flag.id];
        window.setTimeout(() => {
            savedFlagIds.value = savedFlagIds.value.filter((id) => id !== flag.id);
        }, 2400);
    } catch (e) {
        notifyDeveloper('error', 'Unable to update feature flag', e instanceof Error ? e.message : 'Unable to update flag.');
        await load();
    } finally {
        savingFlagIds.value = savingFlagIds.value.filter((id) => id !== flag.id);
    }
}
async function remove(flag: Flag): Promise<void> {
    if (flag.is_system) return;
    const confirmation = await Swal.fire({
        icon: 'warning',
        title: 'Delete feature flag?',
        text: `The "${flag.key}" flag will be permanently removed from the registry.`,
        showCancelButton: true,
        confirmButtonText: 'Delete flag',
        cancelButtonText: 'Keep flag',
        reverseButtons: true,
        focusCancel: true,
        customClass: { popup: 'madina-developer-swal', title: 'madina-developer-swal-title', confirmButton: 'madina-developer-swal-danger', cancelButton: 'madina-developer-swal-cancel' },
        buttonsStyling: false,
    });
    if (!confirmation.isConfirmed) return;
    error.value = '';
    try {
        const response = await fetch(
            `/api/v1/backend/feature-flags/${flag.id}`,
            {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: headers(),
            },
        );
        const data = await response.json();
        if (!response.ok)
            throw new Error(data.message ?? 'Unable to delete flag.');
        notifyDeveloper('success', 'Feature flag deleted', flag.key);
        await load();
    } catch (e) {
        notifyDeveloper('error', 'Unable to delete feature flag', e instanceof Error ? e.message : 'Unable to delete flag.');
    }
}
onMounted(() => {
    void load();
});
</script>
<template>
    <Head title="Feature Flags" /><ErpLayout
        ><div class="developer-admin-page feature-flags-page space-y-5 p-4 md:p-6 order-master-page">
            <header class="dev-page-header flex flex-wrap items-center justify-between gap-3">
                <div class="dev-page-heading">
                    <nav class="dev-breadcrumb"><span>Workspace</span><span>›</span><span>Developer</span><span>›</span><strong>Feature Flags</strong></nav>
                    <div class="dev-title-row"><span class="dev-title-icon"><Icon name="activity" :size="20" /></span><div>
                    <p class="dev-eyebrow">DEVELOPER / RELEASE CONTROL</p>
                    <h1 class="text-2xl font-semibold">Feature Flags</h1>
                    <p class="text-muted-foreground mt-1 text-sm">
                        Control feature rollout by environment and percentage.
                        Flags never replace authorization.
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
                <article class="dev-stat-card"><span class="dev-stat-icon"><Icon name="activity" :size="17" /></span><div><small>Total flags</small><strong>{{ flags.length }}</strong><em>Registered feature controls</em></div></article>
                <article class="dev-stat-card"><span class="dev-stat-icon is-success"><Icon name="shield-check" :size="17" /></span><div><small>Enabled</small><strong>{{ flags.filter((flag) => flag.is_enabled).length }}</strong><em>Currently enabled flags</em></div></article>
                <article class="dev-stat-card"><span class="dev-stat-icon is-warning"><Icon name="settings" :size="17" /></span><div><small>Disabled</small><strong>{{ flags.filter((flag) => !flag.is_enabled).length }}</strong><em>Currently disabled flags</em></div></article>
                <article class="dev-stat-card"><span class="dev-stat-icon is-info"><Icon name="developer" :size="17" /></span><div><small>System flags</small><strong>{{ flags.filter((flag) => flag.is_system).length }}</strong><em>Protected platform controls</em></div></article>
            </section>
            <section class="dev-panel bg-card rounded-xl border p-4">
                <div class="dev-section-heading"><div><span class="dev-section-kicker">CONFIGURATION</span><h2 class="font-semibold">Register feature flag</h2><p>Create a controlled rollout with environment and percentage targeting.</p></div><span class="dev-section-index">01</span></div>
                <form
                    class="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-3"
                    @submit.prevent="create"
                >
                    <label class="text-sm"
                        >Name<input
                            v-model="form.name"
                            required
                            maxlength="150"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2" /></label
                    ><label class="text-sm"
                        >Key<input
                            v-model="form.key"
                            required
                            pattern="[a-z0-9]+([._-][a-z0-9]+)*"
                            maxlength="150"
                            placeholder="module.feature.enabled"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2" /></label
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
                        >Environment<select
                            v-model="form.environment"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2"
                        >
                            <option value="all">All environments</option>
                            <option value="local">Local</option>
                            <option value="testing">Testing</option>
                            <option value="staging">Staging</option>
                            <option value="production">Production</option>
                        </select></label
                    ><label class="text-sm"
                        >Rollout percentage<input
                            v-model.number="form.rollout_percentage"
                            type="number"
                            min="0"
                            max="100"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2" /></label
                    ><label class="flex items-center gap-2 pt-6 text-sm"
                        ><input v-model="form.is_enabled" type="checkbox" />
                        Enabled</label
                    ><label class="text-sm md:col-span-2 xl:col-span-3"
                        >Description<textarea
                            v-model="form.description"
                            rows="2"
                            class="bg-background mt-1 w-full rounded-lg border px-3 py-2"
                        />
                    </label>
                    <div>
                        <button
                            :disabled="saving"
                            class="bg-primary text-primary-foreground rounded-lg px-4 py-2 text-sm font-medium"
                        >
                            {{ saving ? 'Saving…' : 'Create flag' }}
                        </button>
                    </div>
                </form>
            </section>
            <section class="dev-panel dev-table-panel feature-inventory-panel bg-card overflow-hidden rounded-xl border">
                <div class="dev-table-heading feature-inventory-heading border-b p-4">
                    <div><span class="dev-section-kicker">ROLLOUT INVENTORY</span><h2 class="font-semibold">Registered flags</h2>
                    <p class="text-muted-foreground text-xs">
                        {{ flags.length }} flags · system flags can be
                        configured but not deleted
                    </p></div><div class="dev-table-tools"><input v-model="search" type="search" placeholder="Search flags, keys or environment…" aria-label="Search feature flags"><select v-model="statusFilter" aria-label="Filter flag status"><option value="all">All statuses</option><option value="enabled">Enabled</option><option value="disabled">Disabled</option></select><span class="dev-count-pill">{{ filteredFlags.length }} shown</span></div>
                </div>
                <div v-if="loading" class="text-muted-foreground p-6 text-sm">
                    Loading…
                </div>
                <div
                    v-else-if="!filteredFlags.length"
                    class="text-muted-foreground p-6 text-sm"
                >
                    No feature flags match this view.
                </div>
                <div v-else class="dev-table-scroll overflow-x-auto">
                    <table class="feature-flags-table w-full text-left text-sm">
                        <thead
                            class="bg-muted/50 text-muted-foreground text-xs uppercase"
                        >
                            <tr>
                                <th class="p-3">Flag</th>
                                <th class="p-3">Module</th>
                                <th class="p-3">Environment</th>
                                <th class="p-3">Rollout</th>
                                <th class="p-3">Enabled</th>
                                <th class="p-3">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="flag in filteredFlags"
                                :key="flag.id"
                                class="feature-flag-row border-t"
                            >
                                <td class="flag-identity-cell p-3">
                                    <div class="flag-name-line"><strong>{{ flag.name }}</strong><span v-if="flag.is_system" class="flag-system-tag">System</span></div>
                                    <code class="flag-key-chip">{{ flag.key }}</code>
                                    <div
                                        v-if="flag.description"
                                        class="text-muted-foreground mt-1 max-w-md text-xs"
                                    >
                                        {{ flag.description }}
                                    </div>
                                </td>
                                <td class="p-3"><span class="flag-module-pill">{{ modules.find((m) => m.id === flag.module_id)?.name ?? 'Unassigned' }}</span></td>
                                <td class="p-3">
                                    <select
                                        v-model="flag.environment"
                                        class="bg-background rounded border px-2 py-1"
                                    >
                                        <option value="all">All</option>
                                        <option value="local">Local</option>
                                        <option value="testing">Testing</option>
                                        <option value="staging">Staging</option>
                                        <option value="production">
                                            Production
                                        </option>
                                    </select>
                                </td>
                                <td class="p-3"><div class="flag-rollout-control"><div class="flag-rollout-input"><input v-model.number="flag.rollout_percentage" type="number" min="0" max="100" :aria-label="`${flag.name} rollout percentage`" /><span>%</span></div><div class="flag-rollout-track"><span :style="{ width: `${Math.min(100, Math.max(0, Number(flag.rollout_percentage) || 0))}%` }"></span></div></div></td>
                                <td class="p-3"><label class="flag-toggle" :aria-label="flag.is_enabled ? 'Disable feature flag' : 'Enable feature flag'"><input v-model="flag.is_enabled" type="checkbox" /><span></span></label></td>
                                <td class="p-3">
                                    <div class="flex gap-2">
                                        <button
                                            type="button"
                                            class="row-action-btn row-action-save"
                                            :class="{ 'is-saving': isFlagSaving(flag.id), 'is-saved': isFlagSaved(flag.id) }"
                                            :disabled="isFlagSaving(flag.id)"
                                            :aria-label="isFlagSaving(flag.id) ? `Saving ${flag.name}` : isFlagSaved(flag.id) ? `${flag.name} saved` : `Save ${flag.name}`"
                                            @click="update(flag)"
                                        >
                                            <span v-if="isFlagSaving(flag.id)" class="action-spinner" aria-hidden="true"></span>
                                            <Icon v-else :name="isFlagSaved(flag.id) ? 'check' : 'save'" :size="14" />
                                            <span>{{ isFlagSaving(flag.id) ? 'Saving…' : isFlagSaved(flag.id) ? 'Saved' : 'Save' }}</span>
                                        </button>
                                        <button
                                            v-if="!flag.is_system"
                                            type="button"
                                            class="row-action-btn row-action-delete"
                                            @click="remove(flag)"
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
.dev-page-header{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;margin-bottom:2px}.dev-page-heading{min-width:0}.dev-breadcrumb{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:10px;color:var(--ms-text-muted,#8490a1);font-size:11px;font-weight:600}.dev-breadcrumb strong{color:var(--ms-text-heading,#172033)}.dev-title-row{display:flex;align-items:center;gap:12px}.dev-title-icon{display:grid;place-items:center;width:42px;height:42px;flex:0 0 42px;border:1px solid #ccecdf;border-radius:13px;background:#effaf5;color:#07966d;font-size:21px}.dev-eyebrow,.dev-section-kicker{display:block;color:#0b9870;font-size:9px;font-weight:800;letter-spacing:.14em}.dev-page-heading h1{margin:1px 0 3px;color:var(--ms-text-heading,#172033);font-size:24px;font-weight:750;letter-spacing:-.035em}.dev-page-heading p:last-child{margin:0;color:var(--ms-text-muted,#7c8797);font-size:12px;line-height:1.55}.dev-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:39px;padding:0 15px;border-radius:10px;font-size:12px;font-weight:700;transition:.16s}.dev-btn-secondary{border:1px solid var(--ms-border,#e3e8ef);background:var(--ms-surface,#fff);color:var(--ms-text-body,#334155)}.dev-btn:hover{border-color:#9bd9c4;background:#f4fbf8}.dev-btn:disabled{opacity:.55;cursor:wait}.dev-stat-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px}.dev-stat-card{display:flex;align-items:center;gap:12px;min-width:0;padding:16px;border:1px solid var(--ms-border,#e5eaf0);border-radius:14px;background:var(--ms-surface,#fff);box-shadow:0 2px 8px rgba(15,23,42,.025)}.dev-stat-icon{display:grid;place-items:center;width:38px;height:38px;flex:0 0 38px;border-radius:11px;background:#eff6ff;color:#3274d9;font-size:18px;font-weight:800}.dev-stat-icon.is-success{background:#eaf8f1;color:#07966d}.dev-stat-icon.is-warning{background:#fff7e8;color:#b7791f}.dev-stat-icon.is-info{background:#f3efff;color:#7955c8}.dev-stat-card>div{display:flex;min-width:0;flex-direction:column;gap:2px}.dev-stat-card small{color:var(--ms-text-muted,#7b8797);font-size:11px;font-weight:650}.dev-stat-card strong{color:var(--ms-text-heading,#172033);font-size:23px;line-height:1.15;font-weight:780}.dev-stat-card em{color:var(--ms-text-faint,#9aa3af);font-size:10px;font-style:normal}.dev-panel{border-color:var(--ms-border,#e4e9f0)!important;border-radius:15px!important;background:var(--ms-surface,#fff)!important;box-shadow:0 3px 12px rgba(15,23,42,.025)}.dev-section-heading,.dev-table-heading{display:flex;align-items:center;justify-content:space-between;gap:16px}.dev-section-heading{margin-bottom:15px}.dev-section-heading h2,.dev-table-heading h2{margin:3px 0;color:var(--ms-text-heading,#172033);font-size:15px;font-weight:750}.dev-section-heading p,.dev-table-heading p{margin:3px 0 0;color:var(--ms-text-muted,#8792a1);font-size:11px}.dev-section-index{display:grid;place-items:center;width:31px;height:31px;border-radius:9px;background:#f0f8f5;color:#078e68;font-size:11px;font-weight:800}.dev-table-heading{padding:17px 18px!important}.dev-table-tools{display:flex;flex-wrap:wrap;align-items:center;gap:8px}.dev-table-tools input,.dev-table-tools select{min-height:36px;border:1px solid var(--ms-border,#e2e8f0);border-radius:9px;background:var(--ms-surface,#fff);padding:0 11px;color:var(--ms-text-body,#334155);font-size:11px;outline:none}.dev-table-tools input{width:min(250px,100%)}.dev-table-tools input:focus,.dev-table-tools select:focus{border-color:#0b9870;box-shadow:0 0 0 3px rgba(11,152,112,.1)}.dev-count-pill{padding:6px 9px;border:1px solid #dcefe7;border-radius:20px;background:#f2faf6;color:#078e68;font-size:10px;font-weight:750}.developer-admin-page form label{display:flex;min-width:0;flex-direction:column;gap:6px;color:var(--ms-text-body,#475569);font-size:11px;font-weight:700}.developer-admin-page input:not([type=checkbox]),.developer-admin-page select,.developer-admin-page textarea{min-width:0;border-color:var(--ms-border,#dfe5ed);border-radius:9px;background:var(--ms-control-bg,#fff);color:var(--ms-text-heading,#172033);font-size:12px;outline:none;transition:border-color .15s,box-shadow .15s}.developer-admin-page input:not([type=checkbox]):focus,.developer-admin-page select:focus,.developer-admin-page textarea:focus{border-color:#0b9870;box-shadow:0 0 0 3px rgba(11,152,112,.1)}.developer-admin-page input[type=checkbox]{width:16px;height:16px;accent-color:#07966d}.developer-admin-page form button[type=submit],.developer-admin-page td button:first-child{border:1px solid #07966d;border-radius:9px;background:#07966d;color:white;font-weight:750;transition:.15s}.developer-admin-page form button[type=submit]:hover,.developer-admin-page td button:first-child:hover{background:#087e61}.developer-admin-page form button:disabled{opacity:.55;cursor:wait}.developer-admin-page table{min-width:760px;border-collapse:separate;border-spacing:0}.developer-admin-page thead{background:#f7f9fc}.developer-admin-page th{padding:12px 14px!important;color:#758195!important;font-size:9px!important;font-weight:800!important;letter-spacing:.07em}.developer-admin-page td{padding:13px 14px!important;border-top:1px solid #edf0f4;color:var(--ms-text-body,#475569);font-size:11px}.developer-admin-page tbody tr:hover{background:#fbfdfc}.developer-admin-page td strong{color:var(--ms-text-heading,#172033);font-size:12px}.developer-admin-page td button{min-height:30px}.developer-admin-page td button:last-child{border:1px solid #f3d5d5;border-radius:9px;background:#fff7f7;color:#c24141}.developer-admin-page [class*=border-red-300],.developer-admin-page [class*=border-emerald-300]{border-radius:11px}.developer-admin-page [class*=border-red-300]{border-color:#f3d0d0;background:#fff7f7;color:#b42332}.developer-admin-page [class*=border-emerald-300]{border-color:#ccecdf;background:#f2fbf6;color:#087e61}
@media(max-width:900px){.dev-stat-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.dev-table-heading{align-items:flex-start;flex-direction:column}.dev-table-tools{width:100%}.dev-table-tools input{flex:1;width:auto}}
@media(max-width:560px){.dev-page-header{align-items:stretch;flex-direction:column}.dev-page-header>.dev-btn,.dev-page-header>button{align-self:flex-start}.dev-page-heading h1{font-size:21px}.dev-stat-grid{gap:9px}.dev-stat-card{padding:12px;gap:9px}.dev-stat-icon{width:33px;height:33px;flex-basis:33px}.dev-stat-card strong{font-size:20px}.dev-stat-card em{font-size:9px}.dev-table-tools{align-items:stretch;flex-direction:column}.dev-table-tools input,.dev-table-tools select{width:100%;min-height:40px}.dev-section-heading{align-items:flex-start}}

/* Registered feature flags — premium inventory surface */
.feature-inventory-panel{border-radius:17px!important;box-shadow:0 8px 26px rgba(15,23,42,.045)!important}
.feature-inventory-heading{padding:19px 20px!important;align-items:center!important;background:linear-gradient(180deg,#fff 0%,#fbfdfc 100%)}
.feature-inventory-heading h2{font-size:16px!important;letter-spacing:-.025em}.feature-inventory-heading p{max-width:560px;line-height:1.55}.feature-inventory-heading .dev-table-tools{justify-content:flex-end;gap:9px}.feature-inventory-heading .dev-table-tools input{width:270px;min-height:39px}.feature-inventory-heading .dev-table-tools select{min-width:138px;min-height:39px}.feature-flags-table{min-width:880px!important}.feature-flags-table thead{background:#f5f8fb!important}.feature-flags-table th{padding:13px 16px!important;border-bottom:1px solid #e8edf2;color:#718096!important;font-size:9px!important;letter-spacing:.09em}.feature-flags-table td{padding:15px 16px!important;vertical-align:middle}.feature-flag-row{transition:background .16s ease}.feature-flag-row:hover{background:#f8fcfa!important}.flag-name-line{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.feature-flags-table td strong{font-size:12px!important;font-weight:760!important}.flag-system-tag{padding:3px 7px;border:1px solid #dcefe7;border-radius:6px;background:#f1faf6;color:#078e68;font-size:9px;font-weight:800}.flag-key-chip{display:inline-block;margin-top:5px;padding:4px 7px;border:1px solid #e7ebf1;border-radius:6px;background:#f8fafc;color:#718096;font-size:10px}.feature-flags-table td .text-muted-foreground.mt-1{max-width:340px;line-height:1.5}.flag-module-pill{display:inline-flex;align-items:center;max-width:150px;padding:6px 9px;border:1px solid #e4eaf0;border-radius:8px;background:#f8fafc;color:#526174;font-size:10px;font-weight:700}.feature-flags-table td select{min-width:112px;min-height:35px;padding:0 10px!important;border-radius:9px!important;background:#fff!important;font-size:11px!important}.flag-rollout-control{display:grid;gap:7px;min-width:105px}.flag-rollout-input{display:flex;align-items:center;gap:6px}.flag-rollout-input input{width:62px;min-height:32px;padding:0 7px!important;border-radius:8px!important;font-size:11px!important;font-weight:700}.flag-rollout-input span{color:#8a96a5;font-size:10px;font-weight:700}.flag-rollout-track{height:5px;overflow:hidden;border-radius:8px;background:#e9eff0}.flag-rollout-track span{display:block;height:100%;border-radius:8px;background:linear-gradient(90deg,#0a9b70,#45c69a);transition:width .2s ease}.flag-toggle{position:relative;display:inline-flex;width:38px;height:22px;cursor:pointer}.flag-toggle input{position:absolute;width:1px;height:1px;opacity:0}.flag-toggle>span{width:38px;height:22px;border-radius:20px;background:#d7dee6;transition:.18s}.flag-toggle>span:after{position:absolute;top:3px;left:3px;width:16px;height:16px;border-radius:50%;background:#fff;box-shadow:0 1px 3px #0002;content:"";transition:.18s}.flag-toggle input:checked+span{background:#07966d}.flag-toggle input:checked+span:after{transform:translateX(16px)}.flag-toggle input:focus-visible+span{outline:3px solid #07966d33;outline-offset:2px}.feature-flags-table td button{min-height:32px;padding:0 11px!important;border-radius:8px!important;font-size:10px!important;font-weight:750!important}.feature-flags-table td button:first-child{box-shadow:0 2px 5px rgba(7,150,109,.12)}.feature-flags-table td button:last-child{margin-left:5px}
@media(max-width:760px){.feature-inventory-heading{align-items:stretch!important;gap:14px}.feature-inventory-heading .dev-table-tools{justify-content:stretch;display:grid;grid-template-columns:1fr 1fr}.feature-inventory-heading .dev-table-tools input{grid-column:1/-1;width:100%}.feature-inventory-heading .dev-table-tools select{width:100%}.feature-inventory-heading .dev-count-pill{display:flex;align-items:center;justify-content:center}}
</style>

<style scoped>
/* Clear, accessible row actions with per-record save feedback. */
.feature-flags-table .row-action-btn { display:inline-flex; align-items:center; justify-content:center; gap:7px; min-width:78px; min-height:36px; padding:0 12px!important; border:1px solid transparent!important; border-radius:10px!important; font-size:10px!important; font-weight:800!important; letter-spacing:.01em; cursor:pointer; transition:background .18s ease,border-color .18s ease,box-shadow .18s ease,transform .18s ease,opacity .18s ease; }
.feature-flags-table .row-action-save { color:#fff!important; background:linear-gradient(135deg,#0aa477 0%,#07845f 100%)!important; border-color:#07845f!important; box-shadow:0 3px 8px rgba(7,132,95,.16); }
.feature-flags-table .row-action-save:hover:not(:disabled) { color:#fff!important; background:linear-gradient(135deg,#078f69 0%,#066b50 100%)!important; border-color:#066b50!important; box-shadow:0 6px 14px rgba(7,132,95,.23); transform:translateY(-1px); }
.feature-flags-table .row-action-save:focus-visible,.feature-flags-table .row-action-delete:focus-visible { outline:3px solid rgba(10,164,119,.24); outline-offset:2px; }
.feature-flags-table .row-action-save:disabled { opacity:.78; cursor:progress; box-shadow:none; }
.feature-flags-table .row-action-save.is-saved { background:linear-gradient(135deg,#087f5b 0%,#066447 100%)!important; border-color:#066447!important; }
.feature-flags-table .row-action-delete { min-width:82px; color:#b93845!important; background:#fff7f7!important; border-color:#f2d5d8!important; }
.feature-flags-table .row-action-delete:hover { color:#fff!important; background:#c2414b!important; border-color:#c2414b!important; box-shadow:0 5px 12px rgba(194,65,75,.16); transform:translateY(-1px); }
.action-spinner { width:13px; height:13px; border:2px solid rgba(255,255,255,.4); border-top-color:#fff; border-radius:50%; animation:row-action-spin .7s linear infinite; }
@keyframes row-action-spin { to { transform:rotate(360deg); } }
@media(prefers-reduced-motion:reduce) { .feature-flags-table .row-action-btn,.action-spinner { transition:none; animation:none; } }
@media(max-width:560px) { .feature-flags-table .row-action-btn { min-height:35px; padding:0 9px!important; } }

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
