<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

interface Provider {
    id: number;
    name: string;
    slug: string;
    category: string;
    base_url: string;
    auth_type: string;
    environment: string;
    is_active: boolean;
    notes: string | null;
    has_credentials: boolean;
    credential_keys: string[];
    config: Record<string, string>;
    updated_at: string;
}
interface Props {
    userName?: string;
    userEmail?: string;
}
const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
});
const providers = ref<Provider[]>([]);
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const success = ref('');
const showForm = ref(false);
const editingId = ref<number | null>(null);
const search = ref('');
const form = ref({
    name: '',
    slug: '',
    category: 'payment',
    base_url: '',
    auth_type: 'api_key',
    environment: 'sandbox',
    is_active: false,
    notes: '',
    credentials: {
        api_key: '',
        client_id: '',
        client_secret: '',
        token: '',
        container_id: '',
        measurement_id: '',
        api_secret: '',
        conversion_id: '',
        purchase_label: '',
        pixel_id: '',
        access_token: '',
        test_event_code: '',
        graph_api_version: '',
    } as Record<string, string>,
});
const filtered = computed(() =>
    providers.value.filter((p) =>
        `${p.name} ${p.category} ${p.base_url}`
            .toLowerCase()
            .includes(search.value.toLowerCase()),
    ),
);

type CredentialField = { key: string; label: string; placeholder?: string; secret?: boolean; required?: boolean; hint?: string; pattern?: RegExp; error?: string };
type ProviderPreset = { id: string; label: string; description: string; name: string; slug: string; category: string; auth_type: string; base_url: string; fields: CredentialField[] };
const presets: ProviderPreset[] = [
    { id: 'google-tag-manager', label: 'Google Tag Manager', description: 'Container ID for consent-aware web tag deployment.', name: 'Google Tag Manager', slug: 'google-tag-manager', category: 'analytics', auth_type: 'none', base_url: 'https://www.googletagmanager.com', fields: [{ key: 'container_id', label: 'Container ID', placeholder: 'GTM-XXXXXXX', required: true, pattern: /^GTM-[A-Z0-9]+$/, error: 'Use the format GTM-XXXXXXX.', hint: 'Found in Google Tag Manager → Admin → Container Settings.' }] },
    { id: 'google-analytics-4', label: 'Google Analytics 4', description: 'Measurement Protocol credentials for server-side events.', name: 'Google Analytics 4', slug: 'google-analytics-4', category: 'analytics', auth_type: 'custom', base_url: 'https://www.google-analytics.com', fields: [{ key: 'measurement_id', label: 'Measurement ID', placeholder: 'G-XXXXXXXXXX', required: true, pattern: /^G-[A-Z0-9]+$/, error: 'Use the format G-XXXXXXXXXX.' }, { key: 'api_secret', label: 'API Secret', secret: true, required: true }] },
    { id: 'google-ads', label: 'Google Ads', description: 'Purchase conversion identifiers for Google Ads.', name: 'Google Ads', slug: 'google-ads', category: 'analytics', auth_type: 'custom', base_url: 'https://googleads.googleapis.com', fields: [{ key: 'conversion_id', label: 'Conversion ID', placeholder: 'AW-XXXXXXXXX', required: true }, { key: 'purchase_label', label: 'Purchase Conversion Label', required: true }] },
    { id: 'meta-conversions-api', label: 'Meta Conversions API', description: 'Server-side event delivery and Pixel matching.', name: 'Meta Conversions API', slug: 'meta-conversions-api', category: 'analytics', auth_type: 'bearer', base_url: 'https://graph.facebook.com', fields: [{ key: 'pixel_id', label: 'Pixel ID', required: true }, { key: 'access_token', label: 'Access Token', secret: true, required: true }, { key: 'test_event_code', label: 'Test Event Code', placeholder: 'Optional for Events Manager testing' }, { key: 'graph_api_version', label: 'Graph API Version', placeholder: 'vXX.X' }] },
    { id: 'custom', label: 'Custom provider', description: 'Configure another company or platform API manually.', name: '', slug: '', category: 'other', auth_type: 'api_key', base_url: '', fields: [
        { key: 'api_key', label: 'API Key', secret: true }, { key: 'client_id', label: 'Client ID' }, { key: 'client_secret', label: 'Client Secret', secret: true }, { key: 'token', label: 'Access Token', secret: true },
    ] },
];
const selectedPreset = ref('custom');
const revealSecrets = ref(false);
const removeLegacyClientId = ref(false);
const activePreset = computed(() => presets.find((preset) => preset.id === selectedPreset.value) || presets[presets.length - 1]);
const credentialFields = computed(() => activePreset.value.fields);
const fieldErrors = computed(() => {
    const errors: Record<string, string> = {};
    for (const field of credentialFields.value) {
        const value = (form.value.credentials[field.key] || '').trim();
        if (field.required && !value && !editingId.value) errors[field.key] = 'This field is required.';
        else if (value && field.pattern && !field.pattern.test(value)) errors[field.key] = field.error || 'Invalid format.';
    }
    return errors;
});
function choosePreset(id: string) {
    selectedPreset.value = id;
    const preset = presets.find((item) => item.id === id);
    if (!preset) return;
    if (id !== 'custom') {
        form.value.name = preset.name;
        form.value.slug = preset.slug;
        form.value.category = preset.category;
        form.value.auth_type = preset.auth_type;
        form.value.base_url = preset.base_url;
    }
}
function detectPreset(provider?: Provider) {
    const match = presets.find((item) => item.id !== 'custom' && item.slug === provider?.slug);
    selectedPreset.value = match?.id || 'custom';
}
function credentialIsStored(key: string) {
    return Boolean(editingId.value && providers.value.find((p) => p.id === editingId.value)?.credential_keys?.includes(key));
}
function isSecret(field: CredentialField) { return Boolean(field.secret); }

const categories = [
    { value: 'payment', label: 'Payment Gateway' },
    { value: 'courier', label: 'Courier / Shipping' },
    { value: 'sms', label: 'SMS Gateway' },
    { value: 'email', label: 'Email Provider' },
    { value: 'head_office', label: 'Head Office ERP' },
    { value: 'analytics', label: 'Analytics' },
    { value: 'other', label: 'Other API' },
];
async function request(url: string, options: RequestInit = {}) {
    const response = await fetch(url, {
        ...options,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...options.headers,
        },
        credentials: 'same-origin',
    });
    const body = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(body.message || 'Request failed.');
    return body;
}
async function load() {
    loading.value = true;
    error.value = '';
    try {
        providers.value =
            (await request('/api/v1/backend/api-providers')).data || [];
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to load providers.';
    } finally {
        loading.value = false;
    }
}
function reset() {
    form.value = {
        name: '',
        slug: '',
        category: 'payment',
        base_url: '',
        auth_type: 'api_key',
        environment: 'sandbox',
        is_active: false,
        notes: '',
        credentials: {
            api_key: '',
            client_id: '',
            client_secret: '',
            token: '',
            container_id: '',
            measurement_id: '',
            api_secret: '',
            conversion_id: '',
            purchase_label: '',
            pixel_id: '',
            access_token: '',
            test_event_code: '',
            graph_api_version: '',
        },
    };
    editingId.value = null;
}
function create() {
    reset();
    selectedPreset.value = 'custom';
    revealSecrets.value = false;
    removeLegacyClientId.value = false;
    showForm.value = true;
    error.value = '';
    success.value = '';
}
function edit(provider: Provider) {
    reset();
    editingId.value = provider.id;
    detectPreset(provider);
    revealSecrets.value = false;
    removeLegacyClientId.value = false;
    form.value = {
        name: provider.name,
        slug: provider.slug,
        category: provider.category,
        base_url: provider.base_url,
        auth_type: provider.auth_type,
        environment: provider.environment,
        is_active: provider.is_active,
        notes: provider.notes || '',
        credentials: {
            api_key: '',
            client_id: '',
            client_secret: '',
            token: '',
            container_id: '',
            measurement_id: '',
            api_secret: '',
            conversion_id: '',
            purchase_label: '',
            pixel_id: '',
            access_token: '',
            test_event_code: '',
            graph_api_version: '',
        },
    };
    showForm.value = true;
    error.value = '';
}
async function save() {
    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        if (Object.keys(fieldErrors.value).length) throw new Error(Object.values(fieldErrors.value)[0]);
        const payload = {
            ...form.value,
            remove_credentials: removeLegacyClientId.value ? ['client_id'] : [],
            credentials: Object.fromEntries(
                Object.entries(form.value.credentials).filter(
                    ([, v]) => v.trim() !== '',
                ),
            ),
        };
        const body = await request(
            editingId.value
                ? `/api/v1/backend/api-providers/${editingId.value}`
                : '/api/v1/backend/api-providers',
            {
                method: editingId.value ? 'PUT' : 'POST',
                body: JSON.stringify(payload),
            },
        );
        success.value = editingId.value
            ? 'Provider updated.'
            : 'Provider created.';
        showForm.value = false;
        await load();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to save provider.';
    } finally {
        saving.value = false;
    }
}
async function remove(provider: Provider) {
    if (!window.confirm(`Delete ${provider.name}? This cannot be undone.`))
        return;
    error.value = '';
    try {
        await request(`/api/v1/backend/api-providers/${provider.id}`, {
            method: 'DELETE',
        });
        success.value = 'Provider deleted.';
        await load();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to delete provider.';
    }
}
onMounted(load);
</script>

<template>
    <Head title="API & Providers" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <div class="api-providers-page developer-api-page space-y-5 order-master-page">
            <div
                class="erp-page-header api-page-header flex flex-wrap items-center justify-between gap-4"
            >
                <div class="erp-page-heading">
                    <nav class="erp-page-breadcrumb" aria-label="Breadcrumb">
                        <span>Workspace</span><span aria-hidden="true">›</span
                        ><span>Developer</span><span aria-hidden="true">›</span
                        ><strong>API & Providers</strong>
                    </nav>
                    <div class="erp-page-title-line">
                        <span class="erp-page-title-icon"
                            ><Icon name="tool" :size="20"
                        /></span>
                        <div>
                            <p class="api-eyebrow">DEVELOPER / INTEGRATIONS</p>
                            <h1>API & Providers</h1>
                            <p class="text-sm text-slate-500">
                                Manage payment, courier, SMS, email, Head Office
                                and other external API configurations from one
                                place.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="api-header-actions">
                    <button class="api-refresh-button" type="button" :disabled="loading" @click="load"><Icon name="refresh" :size="14" />{{ loading ? 'Refreshing…' : 'Refresh' }}</button>
                    <button
                        class="api-primary-button rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-700"
                        type="button"
                        @click="create"
                    >
                        + Add Provider
                    </button>
                </div>
            </div>
            <div
                v-if="success"
                class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800"
            >
                {{ success }}
            </div>
            <div
                v-if="error"
                class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700"
            >
                {{ error }}
            </div>
            <div class="api-stat-grid grid gap-3 sm:grid-cols-3">
                <div class="api-stat-card rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs text-slate-500">Total providers</p>
                    <p class="mt-1 text-2xl font-bold">
                        {{ providers.length }}
                    </p>
                </div>
                <div class="api-stat-card rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs text-slate-500">Enabled</p>
                    <p class="mt-1 text-2xl font-bold text-emerald-600">
                        {{ providers.filter((p) => p.is_active).length }}
                    </p>
                </div>
                <div class="api-stat-card rounded-xl border border-slate-200 bg-white p-4">
                    <p class="text-xs text-slate-500">Sandbox configurations</p>
                    <p class="mt-1 text-2xl font-bold">
                        {{
                            providers.filter((p) => p.environment === 'sandbox')
                                .length
                        }}
                    </p>
                </div>
            </div>
            <div class="api-provider-panel rounded-xl border border-slate-200 bg-white">
                <div
                    class="api-provider-toolbar flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4"
                >
                    <h2 class="font-semibold text-slate-900">
                        Configured providers
                    </h2>
                    <input
                        v-model="search"
                        type="search"
                        placeholder="Search providers..."
                        class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm sm:max-w-xs"
                    />
                </div>
                <div
                    v-if="loading"
                    class="p-8 text-center text-sm text-slate-500"
                >
                    Loading providers...
                </div>
                <div v-else-if="filtered.length === 0" class="p-10 text-center">
                    <p class="font-medium text-slate-700">
                        No API providers configured
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        Add your first provider to centralize its endpoint and
                        credentials.
                    </p>
                </div>
                <div v-else class="divide-y divide-slate-100">
                    <div
                        v-for="provider in filtered"
                        :key="provider.id"
                        class="flex flex-wrap items-center justify-between gap-4 p-4"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="font-semibold text-slate-900">
                                    {{ provider.name }}
                                </h3>
                                <span
                                    class="rounded-full px-2 py-0.5 text-xs"
                                    :class="
                                        provider.is_active
                                            ? 'bg-emerald-100 text-emerald-700'
                                            : 'bg-slate-100 text-slate-600'
                                    "
                                    >{{
                                        provider.is_active
                                            ? 'Enabled'
                                            : 'Disabled'
                                    }}</span
                                ><span
                                    class="rounded-full bg-indigo-50 px-2 py-0.5 text-xs text-indigo-700"
                                    >{{ provider.environment }}</span
                                >
                            </div>
                            <p class="mt-1 truncate text-sm text-slate-500">
                                {{ provider.base_url }}
                            </p>
                            <p class="mt-1 text-xs text-slate-400">
                                {{
                                    categories.find(
                                        (c) => c.value === provider.category,
                                    )?.label || provider.category
                                }}
                                · {{ provider.auth_type }} ·
                                {{
                                    provider.has_credentials
                                        ? 'Credentials stored securely'
                                        : 'No credentials stored'
                                }}
                            </p>
                        </div>
                        <div class="flex gap-2">
                            <button
                                class="rounded-lg border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50"
                                @click="edit(provider)"
                            >
                                Edit</button
                            ><button
                                class="rounded-lg border border-rose-200 px-3 py-2 text-sm text-rose-700 hover:bg-rose-50"
                                @click="remove(provider)"
                            >
                                Delete
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div
                class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"
            >
                <strong>Security:</strong> Credentials are encrypted at rest and
                never returned by the API. Leave credential fields blank when
                editing to keep the existing values. This menu stores
                configuration only; it does not claim that a provider connection
                is live or tested.
            </div>
        </div>
        <Teleport to="body">
            <Transition name="provider-modal">
                <div v-if="showForm" class="provider-modal-backdrop" @click.self="showForm = false" @keydown.esc="showForm = false">
                    <section class="provider-modal" role="dialog" aria-modal="true" aria-labelledby="provider-modal-title">
                        <header class="provider-modal-header">
                            <div class="flex items-center gap-3">
                                <div class="provider-modal-icon"><Icon name="tool" :size="21" /></div>
                                <div><p class="provider-eyebrow">INTEGRATION WORKSPACE</p><h2 id="provider-modal-title">{{ editingId ? 'Configure provider' : 'Add API provider' }}</h2><p class="text-sm text-slate-500">Securely connect a platform or company service to Madina Scale.</p></div>
                            </div>
                            <button type="button" class="provider-icon-button" aria-label="Close dialog" @click="showForm = false">✕</button>
                        </header>
                        <form class="provider-modal-body" @submit.prevent="save">
                            <section class="provider-section">
                                <div class="provider-section-heading"><span>01</span><div><h3>Choose integration</h3><p>Select a platform to load its recommended settings and credential fields.</p></div></div>
                                <div class="provider-preset-grid">
                                    <button v-for="preset in presets" :key="preset.id" type="button" class="provider-preset" :class="{ 'is-selected': selectedPreset === preset.id }" @click="choosePreset(preset.id)">
                                        <span class="provider-preset-check">{{ selectedPreset === preset.id ? '✓' : '＋' }}</span><strong>{{ preset.label }}</strong><small>{{ preset.description }}</small>
                                    </button>
                                </div>
                            </section>
                            <section class="provider-section">
                                <div class="provider-section-heading"><span>02</span><div><h3>Provider details</h3><p>Identify the service and choose the environment where it will operate.</p></div></div>
                                <div class="grid gap-4 md:grid-cols-2">
                                    <label class="provider-field">Provider name<input v-model.trim="form.name" required maxlength="120" placeholder="e.g. Google Analytics 4"></label>
                                    <label class="provider-field">Unique slug<input v-model.trim="form.slug" maxlength="140" placeholder="auto-generated if blank"></label>
                                    <label class="provider-field">Category<select v-model="form.category"><option v-for="c in categories" :key="c.value" :value="c.value">{{ c.label }}</option></select></label>
                                    <label class="provider-field">Authentication<select v-model="form.auth_type"><option value="none">No authentication</option><option value="api_key">API Key</option><option value="bearer">Bearer token</option><option value="basic">Basic authentication</option><option value="oauth2">OAuth 2.0</option><option value="custom">Custom</option></select></label>
                                    <label class="provider-field md:col-span-2">Base endpoint URL<input v-model.trim="form.base_url" type="url" required placeholder="https://api.company.com"><small>Use the official HTTPS endpoint supplied by the platform.</small></label>
                                    <label class="provider-field">Environment<select v-model="form.environment"><option value="sandbox">Sandbox / Staging</option><option value="production">Production</option></select></label>
                                    <label class="provider-toggle-card"><input v-model="form.is_active" type="checkbox"><span><strong>Enable this configuration</strong><small>{{ form.environment === 'production' ? 'Live environment selected. Verify credentials before enabling.' : 'Sandbox configuration. Safe for integration testing.' }}</small></span></label>
                                </div>
                            </section>
                            <section class="provider-section">
                                <div class="provider-section-heading"><span>03</span><div><h3>Credentials & secrets</h3><p>Only fields relevant to the selected integration are shown.</p></div></div>
                                <div class="provider-security-note"><span>🔒</span><p><strong>Encrypted credential storage</strong><br>Secrets are encrypted at rest and never returned to the browser. On edit, leave a field blank to keep its saved value.</p></div>
                                <div class="grid gap-4 md:grid-cols-2">
                                    <label v-for="field in credentialFields" :key="field.key" class="provider-field">
                                        <span class="flex items-center justify-between gap-2"><span>{{ field.label }} <i v-if="field.required" class="text-rose-500 not-italic">*</i></span><em v-if="credentialIsStored(field.key)" class="provider-stored">Saved</em></span>
                                        <div class="provider-input-wrap"><input v-model="form.credentials[field.key]" :type="isSecret(field) && !revealSecrets ? 'password' : 'text'" :placeholder="credentialIsStored(field.key) ? 'Saved securely · leave blank to retain' : (field.placeholder || 'Enter ' + field.label)" autocomplete="new-password" :aria-invalid="Boolean(fieldErrors[field.key])"><button v-if="isSecret(field)" type="button" class="provider-reveal" @click="revealSecrets = !revealSecrets">{{ revealSecrets ? 'Hide' : 'Show' }}</button></div>
                                        <small v-if="field.hint">{{ field.hint }}</small><small v-if="fieldErrors[field.key]" class="provider-error">{{ fieldErrors[field.key] }}</small>
                                    </label>
                                </div>
                                <label v-if="editingId && providers.find(p => p.id === editingId)?.credential_keys?.includes('client_id') && selectedPreset === 'google-tag-manager'" class="provider-remove-legacy"><input v-model="removeLegacyClientId" type="checkbox"><span><strong>Remove incorrectly saved legacy Client ID</strong><small>Use only if the old Client ID field contains the GTM container ID. Enter the correct Container ID above first.</small></span></label>
                                <p v-if="editingId" class="provider-retain-note">Existing saved credentials remain unchanged unless you enter a replacement or select an explicit removal option.</p>
                            </section>
                            <section class="provider-section"><div class="provider-section-heading"><span>04</span><div><h3>Internal notes</h3><p>Optional ownership, purpose, or renewal information for your team.</p></div></div><label class="provider-field"><textarea v-model="form.notes" rows="3" maxlength="5000" placeholder="Add internal notes, owner, renewal date, or setup instructions..."></textarea></label></section>
                            <div v-if="error" class="provider-form-error">{{ error }}</div>
                        </form>
                        <footer class="provider-modal-footer"><div class="provider-footer-status"><span :class="form.is_active ? 'bg-emerald-500' : 'bg-slate-300'"></span>{{ form.is_active ? 'Enabled configuration' : 'Disabled until enabled' }} · {{ form.environment }}</div><div class="flex gap-2"><button type="button" class="provider-cancel" @click="showForm = false">Cancel</button><button type="button" class="provider-save" :disabled="saving || Object.keys(fieldErrors).length > 0" @click="save">{{ saving ? 'Saving securely…' : (editingId ? 'Save changes' : 'Create provider') }}</button></div></footer>
                    </section>
                </div>
            </Transition>
        </Teleport>
    </ErpLayout>
</template>

<style scoped>
.provider-modal-backdrop{position:fixed;inset:0;z-index:1000;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(8,15,31,.66);backdrop-filter:blur(9px)}
.provider-modal{display:flex;flex-direction:column;width:min(100%,900px);max-height:min(92vh,1000px);overflow:hidden;border:1px solid rgba(255,255,255,.7);border-radius:24px;background:#fff;box-shadow:0 32px 100px rgba(2,8,23,.35)}
.provider-modal-header{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:24px 28px;border-bottom:1px solid #edf0f5;background:linear-gradient(120deg,#fff 0%,#f7fafc 100%)}
.provider-modal-icon{display:grid;place-items:center;width:48px;height:48px;border-radius:15px;background:#e8f7f1;color:#07966c}
.provider-eyebrow{font-size:10px;font-weight:800;letter-spacing:.16em;color:#64748b}
.provider-modal-header h2{font-size:23px;font-weight:800;letter-spacing:-.03em;color:#0f172a}
.provider-icon-button{width:36px;height:36px;border:1px solid #e2e8f0;border-radius:11px;color:#64748b;background:#fff}
.provider-modal-body{overflow:auto;padding:24px 28px;display:grid;gap:24px}
.provider-section{display:grid;gap:16px}
.provider-section-heading{display:flex;align-items:flex-start;gap:12px}
.provider-section-heading>span{display:grid;place-items:center;flex:0 0 30px;height:30px;border-radius:10px;background:#eff6ff;color:#3156bd;font-size:11px;font-weight:800}
.provider-section-heading h3{font-size:15px;font-weight:800;color:#172033}
.provider-section-heading p{font-size:12px;color:#64748b;margin-top:2px}
.provider-preset-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.provider-preset{position:relative;display:flex;flex-direction:column;align-items:flex-start;gap:5px;min-height:90px;padding:14px 42px 14px 14px;border:1px solid #e2e8f0;border-radius:14px;text-align:left;background:#fff;transition:.18s}
.provider-preset:hover{border-color:#9db7f7;background:#f8faff}
.provider-preset.is-selected{border-color:#4f6fe8;background:#f4f6ff;box-shadow:0 0 0 2px rgba(79,111,232,.1)}
.provider-preset strong{font-size:13px;color:#172033}.provider-preset small{font-size:11px;line-height:1.45;color:#64748b}
.provider-preset-check{position:absolute;right:13px;top:13px;display:grid;place-items:center;width:22px;height:22px;border-radius:50%;background:#f1f5f9;color:#64748b;font-size:12px}
.provider-preset.is-selected .provider-preset-check{background:#4f6fe8;color:#fff}
.provider-field{display:flex;flex-direction:column;gap:7px;font-size:12px;font-weight:700;color:#334155}
.provider-field input,.provider-field select,.provider-field textarea,.provider-input-wrap input{width:100%;min-width:0;border:1px solid #dce3ed;border-radius:11px;background:#fff;padding:11px 12px;font-size:13px;font-weight:500;color:#172033;outline:none;transition:.15s}
.provider-field input:focus,.provider-field select:focus,.provider-field textarea:focus,.provider-input-wrap input:focus{border-color:#6884ed;box-shadow:0 0 0 3px rgba(104,132,237,.12)}
.provider-field small{font-size:10px;font-weight:400;color:#64748b}
.provider-input-wrap{position:relative;display:flex}.provider-input-wrap input{padding-right:60px}
.provider-reveal{position:absolute;right:8px;top:50%;transform:translateY(-50%);padding:5px 8px;border-radius:7px;background:#f1f5f9;color:#475569;font-size:10px;font-weight:800}
.provider-stored{border-radius:20px;padding:3px 7px;background:#ecfdf5;color:#047857;font-size:9px;font-style:normal;font-weight:800}
.provider-security-note{display:flex;gap:12px;padding:13px 15px;border:1px solid #ccefe2;border-radius:13px;background:#f1fbf7;color:#16634d;font-size:11px;line-height:1.55}
.provider-security-note>span{font-size:18px}.provider-security-note p{color:#3d6b5d}.provider-security-note strong{color:#145b45}
.provider-toggle-card{display:flex;align-items:center;gap:11px;padding:12px;border:1px solid #e2e8f0;border-radius:12px}
.provider-toggle-card input,.provider-remove-legacy input{width:16px;height:16px;accent-color:#059669}
.provider-toggle-card span,.provider-remove-legacy span{display:flex;flex-direction:column;gap:3px}
.provider-toggle-card strong,.provider-remove-legacy strong{font-size:12px;color:#334155}
.provider-toggle-card small,.provider-remove-legacy small{font-size:10px;color:#64748b;line-height:1.4}
.provider-remove-legacy{display:flex;gap:10px;padding:12px;border:1px solid #fed7aa;border-radius:12px;background:#fff7ed}
.provider-retain-note{font-size:10px;color:#64748b}.provider-error{color:#e11d48!important}
.provider-form-error{padding:11px 13px;border:1px solid #fecdd3;border-radius:10px;background:#fff1f2;color:#be123c;font-size:12px}
.provider-modal-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 28px;border-top:1px solid #edf0f5;background:#fbfcfe}
.provider-footer-status{display:flex;align-items:center;gap:7px;font-size:10px;color:#64748b;text-transform:capitalize}.provider-footer-status span{width:7px;height:7px;border-radius:50%}
.provider-cancel,.provider-save{padding:10px 16px;border-radius:10px;font-size:12px;font-weight:800}
.provider-cancel{border:1px solid #dce3ed;color:#475569;background:#fff}
.provider-save{color:#fff;background:linear-gradient(135deg,#0a9b70,#087e68);box-shadow:0 5px 14px rgba(8,126,104,.2)}
.provider-save:disabled{opacity:.45;cursor:not-allowed;box-shadow:none}
.provider-modal-enter-active,.provider-modal-leave-active{transition:opacity .18s ease}.provider-modal-enter-from,.provider-modal-leave-to{opacity:0}
@media(max-width:640px){.provider-modal-backdrop{padding:0;align-items:flex-end}.provider-modal{width:100%;max-height:96vh;border-radius:20px 20px 0 0}.provider-modal-header,.provider-modal-body{padding:18px}.provider-modal-footer{padding:13px 18px;align-items:flex-start;flex-direction:column}.provider-preset-grid{grid-template-columns:1fr 1fr}.provider-preset{padding:12px 30px 12px 11px;min-height:100px}.provider-modal-header h2{font-size:19px}}

.api-page-header{padding:5px 0 8px;align-items:center!important}.api-page-header .erp-page-heading{flex:1 1 560px;min-width:280px}.api-page-header .erp-page-title-line{align-items:center!important;gap:14px}.api-page-header .erp-page-title-icon{width:46px!important;height:46px!important;border-radius:14px!important}.api-page-header .erp-page-breadcrumb{margin-bottom:10px}.api-page-header .api-header-actions{flex:0 0 auto;align-self:center}.api-page-header{padding-bottom:2px}.api-header-actions{display:flex;align-items:center;gap:9px}.api-refresh-button{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:40px;padding:0 13px;border:1px solid #e2e8f0;border-radius:10px;background:#fff;color:#475569;font-size:11px;font-weight:750;transition:.15s}.api-refresh-button:hover{border-color:#b7dfcf;background:#f4fbf7}.api-refresh-button:disabled{opacity:.55;cursor:wait}.api-eyebrow{margin:0 0 3px;color:#07966d;font-size:9px;font-weight:850;letter-spacing:.15em}.api-page-header .erp-page-title-icon{border-color:#ccecdf!important;background:#effaf5!important;color:#07966d!important}.api-page-header h1{color:#172033!important;font-size:24px!important;font-weight:780!important;letter-spacing:-.035em}.api-page-header p.text-sm{max-width:680px;color:#7b8797!important;font-size:12px!important;line-height:1.55}.api-primary-button{min-height:40px;border-radius:10px!important;background:#07966d!important;color:#fff!important;box-shadow:0 5px 14px rgba(7,150,109,.16);font-size:11px!important;font-weight:800!important}.api-primary-button:hover{background:#087e61!important}.api-stat-grid{grid-template-columns:repeat(3,minmax(0,1fr));gap:13px}.api-stat-card{position:relative;overflow:hidden;min-height:91px;border-color:#e4e9f0!important;border-radius:14px!important;box-shadow:0 3px 12px rgba(15,23,42,.025)}.api-stat-card:after{position:absolute;right:-20px;bottom:-38px;width:95px;height:95px;border:1px solid rgba(7,150,109,.08);border-radius:50%;content:""}.api-stat-card>p:first-child{font-size:10px!important;font-weight:700;color:#7b8797!important}.api-stat-card>p:nth-child(2){margin-top:5px;color:#172033!important;font-size:24px!important;font-weight:800!important;letter-spacing:-.04em}.api-provider-panel{overflow:hidden;border-color:#e4e9f0!important;border-radius:15px!important;box-shadow:0 3px 12px rgba(15,23,42,.025)}.api-provider-toolbar{background:#fff}.api-provider-toolbar h2{font-size:14px!important;font-weight:780!important}.api-provider-toolbar input{min-height:38px;border-color:#e0e6ed!important;border-radius:9px!important;font-size:11px!important}.api-providers-page .divide-y>div{padding:17px 19px!important;transition:background .15s}.api-providers-page .divide-y>div:hover{background:#fbfdfc}.api-providers-page .divide-y h3{font-size:12px;font-weight:780}.api-providers-page .divide-y button{min-height:34px;border-radius:9px;font-size:10px;font-weight:750}.api-providers-page .divide-y button:first-child{border-color:#dce7e2;background:#fff;color:#334155}.api-providers-page .divide-y button:first-child:hover{border-color:#a8d9c7;background:#f3fbf7}.api-providers-page .divide-y button:last-child{border-color:#f3d5d5;background:#fff7f7}.api-providers-page .divide-y button:last-child:hover{background:#fff0f0}.api-providers-page .rounded-xl.border-amber-200{border-color:#f0dfb6!important;border-radius:12px!important;background:#fffaf0!important;font-size:11px!important;line-height:1.55}
@media(max-width:640px){.api-page-header{align-items:flex-start!important}.api-page-header .erp-page-heading{flex-basis:100%;min-width:0}.api-page-header .erp-page-title-line{align-items:flex-start!important}.api-page-header .erp-page-title-icon{width:40px!important;height:40px!important;flex-basis:40px}.api-page-header .api-header-actions{width:100%;align-self:stretch}.api-header-actions{width:100%;flex-wrap:wrap}.api-header-actions button{flex:1}.api-stat-grid{grid-template-columns:1fr}.api-stat-card{min-height:76px}.api-provider-toolbar{align-items:stretch!important;flex-direction:column}.api-provider-toolbar input{width:100%;max-width:none!important}}
</style>
