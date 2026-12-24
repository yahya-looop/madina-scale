<script setup lang="ts">
import {computed, onBeforeUnmount, onMounted, reactive, ref, watch} from 'vue';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import ProductGlobalToastStack from '@/components/products/ProductGlobalToastStack.vue';
import { useProductToasts } from '@/composables/useProductToasts';

interface Props {
    userName?: string;
    userEmail?: string;
}

const { toasts, notify, dismissToast } = useProductToasts();

const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
});

type Category = {
    id: number;
    parent_id: number | null;
    name: string;
    slug: string;
    description: string | null;
    image_path: string | null;
    status: 'active' | 'inactive' | 'archived';
    visibility: 'visible' | 'hidden';
    sort_order: number;
    parent?: { id: number; name: string; slug: string } | null;
    children_count?: number;
    created_at: string;
    updated_at: string;
};
type ApiResponse<T> = {
    data?: T;
    message?: string;
    errors?: Record<string, string[]>;
};
type FormState = {
    parent_id: string;
    name: string;
    slug: string;
    description: string;
    image_path: string;
    status: Category['status'];
    visibility: Category['visibility'];
    sort_order: number;
};
const categories = ref<Category[]>([]);
const loading = ref(false);
const saving = ref(false);
const search = ref('');
const statusFilter = ref('all');
const visibilityFilter = ref('all');
const showModal = ref(false);
const deleteTarget = ref<Category | null>(null);
const deleting = ref(false);
const editing = ref<Category | null>(null);
const message = ref('');
const messageType = ref<'success' | 'error'>('success');
const errors = ref<Record<string, string>>({});
const form = reactive<FormState>(emptyForm());

let previousDialogOverflow = '';
let dialogBodyLocked = false;
watch([showModal, deleteTarget], ([modalIsOpen, deleteIsOpen]) => {
    const shouldLock = Boolean(modalIsOpen || deleteIsOpen);
    if (shouldLock && !dialogBodyLocked) {
        previousDialogOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        dialogBodyLocked = true;
    } else if (!shouldLock && dialogBodyLocked) {
        document.body.style.overflow = previousDialogOverflow;
        dialogBodyLocked = false;
    }
}, { flush: 'sync' });
onBeforeUnmount(() => {
    if (dialogBodyLocked) document.body.style.overflow = previousDialogOverflow;
});

function emptyForm(): FormState {
    return {
        parent_id: '',
        name: '',
        slug: '',
        description: '',
        image_path: '',
        status: 'active',
        visibility: 'visible',
        sort_order: 0,
    };
}
const filtered = computed(() =>
    categories.value.filter((item) => {
        const term = search.value.trim().toLowerCase();
        return (
            (!term ||
                item.name.toLowerCase().includes(term) ||
                item.slug.toLowerCase().includes(term) ||
                (item.parent?.name ?? '').toLowerCase().includes(term)) &&
            (statusFilter.value === 'all' ||
                item.status === statusFilter.value) &&
            (visibilityFilter.value === 'all' ||
                item.visibility === visibilityFilter.value)
        );
    }),
);
const activeCount = computed(
    () => categories.value.filter((x) => x.status === 'active').length,
);
const rootCount = computed(
    () => categories.value.filter((x) => !x.parent_id).length,
);
const hiddenCount = computed(
    () => categories.value.filter((x) => x.visibility === 'hidden').length,
);
function csrfHeaders(): Record<string, string> {
    const token =
        document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content') ?? '';
    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
    };
}
async function readError(
    response: Response,
    fallback: string,
): Promise<string> {
    const payload = (await response
        .json()
        .catch(() => ({}))) as ApiResponse<unknown>;
    if (payload.errors)
        errors.value = Object.fromEntries(
            Object.entries(payload.errors).map(([key, values]) => [
                key,
                values[0] ?? 'Invalid value.',
            ]),
        );
    return (
        payload.message ??
        Object.values(payload.errors ?? {}).flat()[0] ??
        fallback
    );
}
async function load(): Promise<void> {
    loading.value = true;
    try {
        const response = await fetch('/api/v1/backend/product-categories', {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });
        if (!response.ok)
            throw new Error(
                await readError(response, 'Could not load categories.'),
            );
        categories.value =
            ((await response.json()) as ApiResponse<Category[]>).data ?? [];
    } catch (error) {
        messageType.value = 'error';
        message.value =
            error instanceof Error
                ? error.message
                : 'Could not load categories.';
    } finally {
        loading.value = false;
    }
}
function openCreate(): void {
    editing.value = null;
    Object.assign(form, emptyForm());
    errors.value = {};
    message.value = '';
    showModal.value = true;
}
function openEdit(item: Category): void {
    editing.value = item;
    Object.assign(form, {
        parent_id: item.parent_id == null ? '' : String(item.parent_id),
        name: item.name,
        slug: item.slug,
        description: item.description ?? '',
        image_path: item.image_path ?? '',
        status: item.status,
        visibility: item.visibility,
        sort_order: item.sort_order,
    });
    errors.value = {};
    message.value = '';
    showModal.value = true;
}
async function save(): Promise<void> {
    saving.value = true;
    errors.value = {};
    const payload = {
        ...form,
        parent_id: form.parent_id ? Number(form.parent_id) : null,
        slug: form.slug.trim() || null,
        description: form.description.trim() || null,
        image_path: form.image_path.trim() || null,
        sort_order: Number(form.sort_order) || 0,
    };
    try {
        const response = await fetch(
            editing.value
                ? `/api/v1/backend/product-categories/${editing.value.id}`
                : '/api/v1/backend/product-categories',
            {
                method: editing.value ? 'PUT' : 'POST',
                headers: csrfHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            },
        );
        if (!response.ok)
            throw new Error(
                await readError(response, 'Could not save category.'),
            );
        const result = (await response.json()) as ApiResponse<Category>;
        messageType.value = 'success';
        message.value = result.message ?? 'Category saved successfully.';
        showModal.value = false;
        await load();
    } catch (error) {
        messageType.value = 'error';
        message.value =
            error instanceof Error ? error.message : 'Could not save category.';
    } finally {
        saving.value = false;
    }
}
function remove(item: Category): void {
    deleteTarget.value = item;
    message.value = '';
}
async function confirmDelete(): Promise<void> {
    const item = deleteTarget.value;
    if (!item || deleting.value) return;
    deleting.value = true;
    try {
        const response = await fetch(
            `/api/v1/backend/product-categories/${item.id}`,
            {
                method: 'DELETE',
                headers: csrfHeaders(),
                credentials: 'same-origin',
            },
        );
        if (!response.ok)
            throw new Error(
                await readError(response, 'Could not delete category.'),
            );
        const result = (await response.json()) as ApiResponse<unknown>;
        deleteTarget.value = null;
        messageType.value = 'success';
        message.value = result.message ?? 'Category deleted.';
        await load();
    } catch (error) {
        messageType.value = 'error';
        message.value =
            error instanceof Error
                ? error.message
                : 'Could not delete category.';
    } finally {
        deleting.value = false;
    }
}
function statusClass(status: string): string {
    return `pill-${status}`;
}
watch(message, (value) => { if (value) { notify(messageType.value, value); message.value = ''; } }, { flush: 'sync' });

onMounted(load);
</script>

<template>
    <Head title="Product Categories" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <main class="master-page order-master-page">
            <header class="page-header">
                <div class="page-heading">
                    <div class="breadcrumb">
                        <span>Products</span
                        ><Icon name="chevron-right" :size="12" /><strong
                            >Categories</strong
                        >
                    </div>
                    <div class="title-row">
                        <div class="page-title-icon">
                            <Icon name="chart-column-stacked" :size="22" />
                        </div>
                        <div>
                            <h1>Product Categories</h1>
                            <p>
                                Organize products with a manageable category
                                hierarchy.
                            </p>
                        </div>
                    </div>
                </div>
                <button
                    class="btn btn-primary"
                    type="button"
                    @click="openCreate"
                >
                    <Icon name="plus" :size="15" /> Add Category
                </button>
            </header>
            
            <section class="stats">
                <article class="stat-card">
                    <div class="stat-label">Total categories</div>
                    <div class="stat-value">{{ categories.length }}</div>
                    <div class="stat-note">All non-deleted categories</div>
                </article>
                <article class="stat-card">
                    <div class="stat-label">Active categories</div>
                    <div class="stat-value">{{ activeCount }}</div>
                    <div class="stat-note">
                        Available for current operations
                    </div>
                </article>
                <article class="stat-card">
                    <div class="stat-label">Root / hidden</div>
                    <div class="stat-value">
                        {{ rootCount }} / {{ hiddenCount }}
                    </div>
                    <div class="stat-note">Top-level and hidden categories</div>
                </article>
            </section>
            <section class="panel">
                <div class="toolbar">
                    <div class="search-wrap">
                        <span class="search-icon"
                            ><Icon name="search" :size="15" /></span
                        ><input
                            v-model="search"
                            type="search"
                            placeholder="Search name, slug or parent..."
                        />
                    </div>
                    <div class="filters">
                        <select
                            v-model="statusFilter"
                            aria-label="Filter by status"
                        >
                            <option value="all">All statuses</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                            <option value="archived">Archived</option>
                        </select>
                        <select
                            v-model="visibilityFilter"
                            aria-label="Filter by visibility"
                        >
                            <option value="all">All visibility</option>
                            <option value="visible">Visible</option>
                            <option value="hidden">Hidden</option>
                        </select>
                        <button class="btn" type="button" @click="load">
                            <Icon name="refresh-cw" :size="14" /> Refresh
                        </button>
                    </div>
                </div>
                <div v-if="loading" class="loading">Loading categories…</div>
                <div v-else-if="!filtered.length" class="empty">
                    No categories found. Try changing your filters or add a
                    category.
                </div>
                <div v-else class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>Parent</th>
                                <th>Status</th>
                                <th>Visibility</th>
                                <th>Sort order</th>
                                <th>Created</th>
                                <th style="text-align: right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in filtered" :key="item.id">
                                <td>
                                    <span class="name-cell">{{
                                        item.name
                                    }}</span
                                    ><span class="subtext">{{
                                        item.slug
                                    }}</span>
                                </td>
                                <td>
                                    {{ item.parent?.name ?? '— Root category' }}
                                </td>
                                <td>
                                    <span
                                        class="pill"
                                        :class="statusClass(item.status)"
                                        >{{ item.status }}</span
                                    >
                                </td>
                                <td>
                                    <span
                                        class="pill"
                                        :class="statusClass(item.visibility)"
                                        >{{ item.visibility }}</span
                                    >
                                </td>
                                <td>{{ item.sort_order }}</td>
                                <td>
                                    {{
                                        item.created_at
                                            ? new Date(
                                                  item.created_at,
                                              ).toLocaleDateString()
                                            : '—'
                                    }}
                                </td>
                                <td>
                                    <div class="actions">
                                        <button
                                            class="icon-btn"
                                            title="Edit category"
                                            aria-label="Edit category"
                                            @click="openEdit(item)"
                                        >
                                            <Icon
                                                name="pencil"
                                                :size="14"
                                            /></button
                                        ><button
                                            class="icon-btn"
                                            title="Delete category"
                                            aria-label="Delete category"
                                            @click="remove(item)"
                                        >
                                            <Icon name="trash-2" :size="14" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <Teleport to="body">
<div
                v-if="showModal"
                class="modal-backdrop"
                @click.self="!saving && (showModal = false)"
                @keydown.esc="!saving && (showModal = false)"
            >
                <section
                    class="modal"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="category-modal-title"
                >
                    <header class="modal-header">
                        <div>
                            <span class="modal-eyebrow">PRODUCT WORKSPACE</span>
                            <h2 id="category-modal-title">
                                {{
                                    editing
                                        ? 'Edit category'
                                        : 'Create category'
                                }}
                            </h2>
                            <p>
                                Slug is generated automatically when left blank.
                            </p>
                        </div>
                        <button
                            class="icon-btn"
                            aria-label="Close dialog"
                            @click="showModal = false"
                        >
                            <Icon name="x" :size="16" />
                        </button>
                    </header>
                    <form @submit.prevent="save">
                        <div class="modal-body">
                            <div class="form-grid">
                                <div class="field">
                                    <label for="category-name">Name *</label
                                    ><input
                                        id="category-name"
                                        v-model="form.name"
                                        maxlength="150"
                                        required
                                    /><span
                                        v-if="errors.name"
                                        class="field-error"
                                        >{{ errors.name }}</span
                                    >
                                </div>
                                <div class="field">
                                    <label for="category-slug">Slug</label
                                    ><input
                                        id="category-slug"
                                        v-model="form.slug"
                                        maxlength="180"
                                        placeholder="auto-generated-from-name"
                                    /><span
                                        v-if="errors.slug"
                                        class="field-error"
                                        >{{ errors.slug }}</span
                                    >
                                </div>
                                <div class="field">
                                    <label for="category-parent"
                                        >Parent category</label
                                    ><select
                                        id="category-parent"
                                        v-model="form.parent_id"
                                    >
                                        <option value="">
                                            No parent (root)
                                        </option>
                                        <option
                                            v-for="item in categories.filter(
                                                (x) => x.id !== editing?.id,
                                            )"
                                            :key="item.id"
                                            :value="String(item.id)"
                                        >
                                            {{ item.name }}
                                        </option></select
                                    ><span
                                        v-if="errors.parent_id"
                                        class="field-error"
                                        >{{ errors.parent_id }}</span
                                    >
                                </div>
                                <div class="field">
                                    <label for="category-image"
                                        >Image path</label
                                    ><input
                                        id="category-image"
                                        v-model="form.image_path"
                                        maxlength="500"
                                        placeholder="products/categories/example.webp"
                                    /><span
                                        v-if="errors.image_path"
                                        class="field-error"
                                        >{{ errors.image_path }}</span
                                    >
                                </div>
                                <div class="field">
                                    <label for="category-status">Status</label
                                    ><select
                                        id="category-status"
                                        v-model="form.status"
                                    >
                                        <option value="active">Active</option>
                                        <option value="inactive">
                                            Inactive
                                        </option>
                                        <option value="archived">
                                            Archived
                                        </option>
                                    </select>
                                </div>
                                <div class="field">
                                    <label for="category-visibility"
                                        >Visibility</label
                                    ><select
                                        id="category-visibility"
                                        v-model="form.visibility"
                                    >
                                        <option value="visible">Visible</option>
                                        <option value="hidden">Hidden</option>
                                    </select>
                                </div>
                                <div class="field">
                                    <label for="category-sort">Sort order</label
                                    ><input
                                        id="category-sort"
                                        v-model.number="form.sort_order"
                                        type="number"
                                        min="0"
                                        step="1"
                                    />
                                </div>
                                <div class="field full">
                                    <label for="category-description"
                                        >Description</label
                                    ><textarea
                                        id="category-description"
                                        v-model="form.description"
                                        rows="3"
                                    />
                                </div>
                            </div>
                        </div>
                        <footer class="modal-footer">
                            <button
                                class="btn"
                                type="button"
                                @click="showModal = false"
                            >
                                Cancel</button
                            ><button
                                class="btn btn-primary"
                                type="submit"
                                :disabled="saving"
                            >
                                {{
                                    saving
                                        ? 'Saving…'
                                        : editing
                                          ? 'Save changes'
                                          : 'Create category'
                                }}
                            </button>
                        </footer>
                    </form>
                </section>
            </div>
</Teleport>
            <Teleport to="body">
<div
                v-if="deleteTarget"
                class="delete-backdrop"
                @click.self="!deleting && (deleteTarget = null)"
                @keydown.esc="!deleting && (deleteTarget = null)"
            >
                <section
                    class="delete-dialog"
                    role="alertdialog"
                    aria-modal="true"
                    aria-labelledby="delete-dialog-title"
                    aria-describedby="delete-dialog-description"
                >
                    <div class="delete-icon">
                        <Icon name="trash-2" :size="22" />
                    </div>
                    <div class="delete-copy">
                        <p class="delete-eyebrow">Confirm deletion</p>
                        <h2 id="delete-dialog-title">Delete this category?</h2>
                        <p id="delete-dialog-description">
                            You are about to delete the following category. This
                            action cannot be undone.
                        </p>
                    </div>
                    <div class="delete-record">
                        <span class="record-label">Category</span
                        ><strong>{{ deleteTarget.name }}</strong
                        ><span class="record-meta">{{ deleteTarget.slug }}</span
                        ><span v-if="deleteTarget.parent" class="record-meta"
                            >Parent: {{ deleteTarget.parent.name }}</span
                        >
                    </div>
                    <div class="delete-warning">
                        <Icon name="info" :size="15" /><span
                            >Categories with child categories cannot be deleted.
                            Remove or reassign child categories first.</span
                        >
                    </div>
                    <footer class="delete-actions">
                        <button
                            class="btn"
                            type="button"
                            :disabled="deleting"
                            @click="deleteTarget = null"
                        >
                            Cancel</button
                        ><button
                            class="btn btn-danger-solid"
                            type="button"
                            :disabled="deleting"
                            @click="confirmDelete"
                        >
                            <Icon
                                v-if="!deleting"
                                name="trash-2"
                                :size="14"
                            />{{ deleting ? 'Deleting…' : 'Delete category' }}
                        </button>
                    </footer>
                </section>
            </div>
</Teleport>
        </main>
    
        <ProductGlobalToastStack :items="toasts" @dismiss="dismissToast" />
</ErpLayout>
</template>

<style scoped>
/* Compact Madina Scale product-page design system */
.master-page {
    min-height: 100%;
    padding: 0;
    color: var(--text-primary);
}
.page-header,
.title-row,
.toolbar,
.filters,
.actions {
    display: flex;
    align-items: center;
}
.page-header {
    justify-content: space-between;
    gap: 24px;
    margin-bottom: 18px;
}
.page-heading {
    min-width: 0;
}
.breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
    color: var(--text-muted);
    font-size: 11px;
    font-weight: 600;
    line-height: 1.2;
}
.breadcrumb strong {
    color: var(--text-secondary);
    font-weight: 600;
}
.title-row {
    gap: 12px;
}
.page-title-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 42px;
    width: 42px;
    height: 42px;
    border: 1px solid color-mix(in srgb, var(--primary) 22%, var(--border));
    border-radius: 12px;
    background: color-mix(in srgb, var(--primary) 10%, var(--surface));
    color: var(--primary);
    box-shadow: 0 5px 14px color-mix(in srgb, var(--primary) 7%, transparent);
}
h1 {
    margin: 0;
    color: var(--text-primary);
    font-size: 24px;
    line-height: 1.15;
    letter-spacing: -0.025em;
    font-weight: 750;
}
.page-heading p {
    margin: 5px 0 0;
    color: var(--text-secondary);
    font-size: 12px;
    line-height: 1.5;
}
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 38px;
    padding: 0 13px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface);
    color: var(--text-secondary);
    font-size: 12px;
    font-weight: 650;
    white-space: nowrap;
    cursor: pointer;
    transition:
        border-color 0.16s ease,
        background 0.16s ease,
        color 0.16s ease,
        transform 0.16s ease;
}
.btn:hover:not(:disabled) {
    border-color: var(--border-strong);
    transform: translateY(-1px);
}
.btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
.btn-primary {
    border-color: color-mix(in srgb, var(--primary) 88%, transparent);
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--primary) 96%, white),
        color-mix(in srgb, var(--primary) 86%, black)
    );
    color: #fff;
    box-shadow: 0 5px 14px color-mix(in srgb, var(--primary) 15%, transparent);
}
.btn-primary:hover:not(:disabled) {
    box-shadow: 0 7px 18px color-mix(in srgb, var(--primary) 20%, transparent);
}
.btn-danger {
    color: #c24141;
}
.stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 14px;
}
.stat-card {
    padding: 13px 15px;
    border: 1px solid var(--border);
    border-radius: var(--product-radius, 14px);
    background: var(--surface);
}
.stat-label {
    margin-bottom: 5px;
    color: var(--text-muted);
    font-size: 11px;
    font-weight: 600;
}
.stat-value {
    color: var(--text-primary);
    font-size: 22px;
    font-weight: 750;
    line-height: 1.15;
    letter-spacing: -0.025em;
}
.stat-note {
    margin-top: 4px;
    color: var(--text-secondary);
    font-size: 10px;
    line-height: 1.4;
}
.panel {
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: var(--product-radius, 14px);
    background: var(--surface);
}
.toolbar {
    justify-content: space-between;
    gap: 12px;
    padding: 12px;
    border-bottom: 1px solid var(--border);
}
.search-wrap {
    position: relative;
    flex: 1;
    max-width: 390px;
    min-width: 180px;
}
.search-wrap input {
    box-sizing: border-box;
    width: 100%;
    min-height: 36px;
    padding: 0 11px 0 34px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface);
    color: var(--text-primary);
    font: inherit;
    font-size: 12px;
    outline: none;
}
.search-wrap input:focus,
.field input:focus,
.field select:focus,
.field textarea:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary) 12%, transparent);
}
.search-icon {
    position: absolute;
    left: 11px;
    top: 50%;
    display: inline-flex;
    transform: translateY(-50%);
    color: var(--text-muted);
}
.filters {
    gap: 7px;
}
.filters select {
    min-height: 36px;
    padding: 0 10px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface);
    color: var(--text-primary);
    font: inherit;
    font-size: 12px;
}
.table-wrap {
    overflow: auto;
}
table {
    width: 100%;
    border-collapse: collapse;
    min-width: 760px;
}
th {
    padding: 11px 14px;
    background: var(--surface-muted);
    color: var(--text-muted);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
}
td {
    padding: 11px 14px;
    border-top: 1px solid var(--border);
    color: var(--text-secondary);
    font-size: 12px;
    vertical-align: middle;
}
tbody tr {
    transition: background 0.15s ease;
}
tbody tr:hover {
    background: color-mix(in srgb, var(--surface-muted) 72%, transparent);
}
.name-cell {
    display: block;
    color: var(--text-primary);
    font-size: 12px;
    font-weight: 650;
}
.subtext {
    display: block;
    margin-top: 3px;
    color: var(--text-muted);
    font-size: 10px;
    overflow-wrap: anywhere;
}
td a {
    color: var(--primary);
    text-decoration: none;
}
td a:hover {
    text-decoration: underline;
}
.pill {
    display: inline-flex;
    align-items: center;
    border-radius: 999px;
    padding: 4px 8px;
    font-size: 10px;
    font-weight: 700;
    text-transform: capitalize;
}
.pill-active,
.pill-visible {
    background: #e8f8ef;
    color: #177447;
}
.pill-inactive {
    background: #fff4df;
    color: #946200;
}
.pill-archived {
    background: #f0edf8;
    color: #6c5597;
}
.pill-hidden {
    background: #fce9e9;
    color: #a83b3b;
}
.actions {
    justify-content: flex-end;
    gap: 5px;
}
.icon-btn {
    display: inline-grid;
    place-items: center;
    width: 29px;
    height: 29px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface);
    color: var(--text-muted);
    cursor: pointer;
    transition: 0.16s ease;
}
.icon-btn:hover {
    color: var(--primary);
    border-color: var(--primary);
}
.empty,
.loading {
    padding: 30px 18px;
    color: var(--text-secondary);
    font-size: 12px;
    text-align: center;
}
.feedback {
    display: flex;
    align-items: center;
    margin: 0 0 12px;
    padding: 9px 11px;
    border-radius: 9px;
    font-size: 11px;
}
.feedback.success {
    background: #e8f8ef;
    color: #177447;
}
.feedback.error {
    background: #fff0f0;
    color: #a83232;
}
.modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
    background: rgba(15, 23, 42, 0.48);
    backdrop-filter: blur(3px);
}
.modal {
    width: min(650px, 100%);
    max-height: min(90vh, 850px);
    overflow: auto;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--surface);
    color: var(--text-primary);
    box-shadow: 0 24px 80px #0f172a30;
}
.modal-header {
    display: flex;
    justify-content: space-between;
    gap: 14px;
    align-items: flex-start;
    padding: 17px 20px;
    border-bottom: 1px solid var(--border);
}
.modal-eyebrow { display: block; margin: 0 0 5px; color: #078765; font-size: 9px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; }
.modal-header h2 {
    margin: 0;
    font-size: 17px;
    font-weight: 700;
}
.modal-header p {
    margin: 5px 0 0;
    color: var(--text-secondary);
    font-size: 11px;
    line-height: 1.45;
}
.modal-body {
    padding: 18px 20px;
}
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 13px;
}
.field {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 0;
}
.field.full {
    grid-column: 1 / -1;
}
.field label {
    color: var(--text-secondary);
    font-size: 11px;
    font-weight: 650;
}
.field input,
.field select,
.field textarea {
    box-sizing: border-box;
    width: 100%;
    min-height: 36px;
    padding: 8px 10px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface);
    color: var(--text-primary);
    font: inherit;
    font-size: 12px;
    outline: none;
}
.field textarea {
    min-height: 76px;
    resize: vertical;
}
.field-error {
    color: #c24141;
    font-size: 10px;
}
.modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    padding: 12px 20px;
    border-top: 1px solid var(--border);
}
@media (max-width: 760px) {
    .page-header {
        align-items: flex-start;
        flex-direction: column;
        gap: 12px;
    }
    .page-header > .btn {
        align-self: flex-start;
    }
    .stats {
        grid-template-columns: 1fr;
        gap: 8px;
    }
    .stat-card {
        padding: 12px 14px;
    }
    .toolbar {
        align-items: stretch;
        flex-direction: column;
        gap: 9px;
    }
    .search-wrap {
        max-width: none;
    }
    .filters {
        flex-wrap: wrap;
    }
    .filters select {
        flex: 1 1 130px;
    }
    .form-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }
    .field.full {
        grid-column: auto;
    }
    .modal-header,
    .modal-body {
        padding: 15px 16px;
    }
    .modal-footer {
        padding: 11px 16px;
    }
}

/* Premium animated create/edit modal */
.modal-backdrop {
    background: rgba(8, 15, 28, 0.62);
    backdrop-filter: blur(8px) saturate(115%);
    animation: modal-backdrop-in 0.2s ease-out both;
}
.modal {
    position: relative;
    isolation: isolate;
    border-color: color-mix(in srgb, var(--primary) 20%, var(--border));
    border-radius: 18px;
    box-shadow:
        0 32px 100px rgba(0, 0, 0, 0.3),
        0 0 0 1px rgba(255, 255, 255, 0.24) inset;
    animation: modal-panel-in 0.28s cubic-bezier(0.2, 0.8, 0.2, 1) both;
    scrollbar-width: thin;
}
.modal::before {
    content: '';
    position: absolute;
    z-index: 2;
    top: 0;
    left: 18px;
    right: 18px;
    height: 3px;
    border-radius: 0 0 999px 999px;
    background: linear-gradient(
        90deg,
        transparent,
        var(--primary),
        color-mix(in srgb, var(--primary) 30%, #67e8f9),
        transparent
    );
    pointer-events: none;
}
.modal-header {
    position: relative;
    padding: 22px 24px 18px;
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--primary) 7%, var(--surface)),
        var(--surface) 68%
    );
}
.modal-header h2 {
    font-size: 19px;
    letter-spacing: -0.025em;
    line-height: 1.25;
}
.modal-header p {
    max-width: 440px;
    margin-top: 7px;
    font-size: 12px;
}
.modal-body {
    padding: 21px 24px 23px;
}
.form-grid {
    gap: 16px 15px;
}
.field {
    min-width: 0;
}
.field label {
    display: block;
    margin-bottom: 7px;
    color: var(--text-secondary);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.015em;
}
.field input,
.field select,
.field textarea {
    width: 100%;
    min-height: 40px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface);
    color: var(--text-primary);
    font: inherit;
    font-size: 12px;
    outline: none;
    transition:
        border-color 0.18s ease,
        box-shadow 0.18s ease,
        background 0.18s ease,
        transform 0.18s ease;
}
.field input,
.field select {
    padding: 0 12px;
}
.field textarea {
    min-height: 88px;
    padding: 10px 12px;
    resize: vertical;
}
.field input::placeholder,
.field textarea::placeholder {
    color: var(--text-muted);
    opacity: 0.8;
}
.field input:hover,
.field select:hover,
.field textarea:hover {
    border-color: var(--border-strong);
}
.field input:focus,
.field select:focus,
.field textarea:focus {
    border-color: var(--primary);
    background: color-mix(in srgb, var(--primary) 2%, var(--surface));
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary) 15%, transparent);
}
.field-error {
    display: block;
    margin-top: 5px;
    font-size: 11px;
    line-height: 1.4;
}
.modal-footer {
    position: sticky;
    bottom: 0;
    padding: 14px 24px 18px;
    background: color-mix(in srgb, var(--surface) 94%, transparent);
    backdrop-filter: blur(12px);
}
.modal-footer .btn {
    min-height: 40px;
    border-radius: 10px;
    padding-inline: 16px;
}
.modal-footer .btn-primary {
    box-shadow: 0 7px 20px color-mix(in srgb, var(--primary) 20%, transparent);
}
.modal-footer .btn-primary:hover:not(:disabled) {
    transform: translateY(-1px);
    box-shadow: 0 10px 24px color-mix(in srgb, var(--primary) 25%, transparent);
}
@keyframes modal-backdrop-in {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}
@keyframes modal-panel-in {
    from {
        opacity: 0;
        transform: translateY(14px) scale(0.975);
        filter: blur(3px);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
        filter: blur(0);
    }
}
@media (max-width: 600px) {
    .modal-backdrop {
        align-items: flex-end;
        padding: 10px;
    }
    .modal {
        width: 100%;
        max-height: 92dvh;
        border-radius: 18px 18px 12px 12px;
    }
    .modal-header {
        padding: 19px 18px 15px;
    }
    .modal-body {
        padding: 18px;
    }
    .modal-footer {
        padding: 12px 18px 16px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .modal-backdrop,
    .modal {
        animation: none;
    }
    .field input,
    .field select,
    .field textarea,
    .modal-footer .btn {
        transition: none;
    }
}

/* Professional destructive-action confirmation dialog */
.delete-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1100;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 18px;
    background: rgba(10, 18, 32, 0.58);
    backdrop-filter: blur(5px);
    animation: delete-fade-in 0.16s ease-out;
}
.delete-dialog {
    width: min(440px, 100%);
    padding: 24px;
    border: 1px solid var(--border);
    border-radius: 16px;
    background: var(--surface);
    color: var(--text-primary);
    box-shadow: 0 28px 90px rgba(0, 0, 0, 0.28);
    animation: delete-dialog-in 0.18s ease-out;
}
.delete-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 46px;
    height: 46px;
    margin-bottom: 16px;
    border: 1px solid color-mix(in srgb, #dc2626 22%, var(--border));
    border-radius: 13px;
    background: color-mix(in srgb, #dc2626 10%, var(--surface));
    color: #dc2626;
}
.delete-eyebrow {
    margin: 0 0 5px;
    color: #dc2626;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: 0.09em;
    text-transform: uppercase;
}
.delete-copy h2 {
    margin: 0;
    color: var(--text-primary);
    font-size: 19px;
    line-height: 1.3;
    font-weight: 750;
    letter-spacing: -0.02em;
}
.delete-copy > p:last-child {
    margin: 7px 0 0;
    color: var(--text-secondary);
    font-size: 12px;
    line-height: 1.55;
}
.delete-record {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin-top: 18px;
    padding: 12px 14px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface-muted, var(--surface));
}
.record-label {
    color: var(--text-muted);
    font-size: 10px;
    font-weight: 650;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}
.delete-record strong {
    overflow-wrap: anywhere;
    color: var(--text-primary);
    font-size: 13px;
    font-weight: 700;
}
.record-meta {
    overflow-wrap: anywhere;
    color: var(--text-secondary);
    font-size: 11px;
}
.delete-warning {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin-top: 12px;
    padding: 10px 11px;
    border: 1px solid color-mix(in srgb, #d97706 22%, var(--border));
    border-radius: 9px;
    background: color-mix(in srgb, #d97706 7%, var(--surface));
    color: var(--text-secondary);
    font-size: 11px;
    line-height: 1.5;
}
.delete-warning :deep(svg) {
    flex: 0 0 auto;
    margin-top: 1px;
    color: #d97706;
}
.delete-actions {
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    margin-top: 20px;
}
.btn-danger-solid {
    border-color: #b91c1c;
    background: #dc2626;
    color: #fff;
    box-shadow: 0 4px 12px rgba(220, 38, 38, 0.18);
}
.btn-danger-solid:hover:not(:disabled) {
    border-color: #991b1b;
    background: #b91c1c;
}
.btn-danger-solid:disabled {
    opacity: 0.65;
    cursor: wait;
}
@keyframes delete-fade-in {
    from {
        opacity: 0;
    }
    to {
        opacity: 1;
    }
}
@keyframes delete-dialog-in {
    from {
        opacity: 0;
        transform: translateY(6px) scale(0.985);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}
@media (max-width: 480px) {
    .delete-dialog {
        padding: 19px;
    }
    .delete-actions {
        flex-direction: column-reverse;
    }
    .delete-actions .btn {
        width: 100%;
    }
}
@media (prefers-reduced-motion: reduce) {
    .delete-backdrop,
    .delete-dialog {
        animation: none;
    }
}


/* Shared Order Management modal layering and surface treatment. */
.modal-backdrop,
.delete-modal-backdrop,
.delete-backdrop {
    position: fixed !important;
    inset: 0 !important;
    z-index: 1000 !important;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: clamp(10px, 2.2vw, 28px);
    background: #07101f9c !important;
    -webkit-backdrop-filter: blur(9px) saturate(120%);
    backdrop-filter: blur(9px) saturate(120%);
}
.delete-backdrop,
.delete-modal-backdrop { z-index: 2000 !important; }
.modal,
.modal-panel,
.delete-dialog,
.delete-modal {
    max-height: min(90dvh, 920px);
    overflow: auto;
    border: 1px solid #e4eaf0;
    border-radius: 20px;
    background: #fff;
    box-shadow: 0 30px 100px rgb(2 8 23 / 32%);
}
@media (max-width: 640px) {
    .modal-backdrop, .delete-backdrop, .delete-modal-backdrop { padding: 10px; align-items: flex-end; }
    .modal, .modal-panel, .delete-dialog, .delete-modal { width: 100%; max-width: 100%; max-height: 92dvh; border-radius: 20px 20px 14px 14px; }
}


/* --------------------------------------------------------------------------
   Product master-data dialogs — Order Management visual/layering standard.
   All modal roots are Teleported to body; keep these as the final overrides.
   -------------------------------------------------------------------------- */
.modal-backdrop {
    position: fixed !important;
    z-index: 1000 !important;
    isolation: isolate !important;
    inset: 0 !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 100vw !important;
    height: 100dvh !important;
    max-width: none !important;
    max-height: none !important;
    margin: 0 !important;
    padding: clamp(12px, 2.4vw, 34px) !important;
    overflow: hidden !important;
    background: rgb(9 18 32 / 62%) !important;
    -webkit-backdrop-filter: blur(10px) saturate(125%) !important;
    backdrop-filter: blur(10px) saturate(125%) !important;
}
.modal,
.modal-panel {
    position: relative !important;
    display: flex !important;
    flex-direction: column !important;
    width: min(760px, 100%) !important;
    max-width: min(760px, 100%) !important;
    max-height: min(92dvh, 980px) !important;
    min-height: 0 !important;
    margin: 0 !important;
    overflow: hidden !important;
    border: 1px solid rgb(226 232 240 / 88%) !important;
    border-radius: 22px !important;
    background: #fff !important;
    color: #182230 !important;
    box-shadow: 0 36px 100px rgb(2 8 23 / 28%), 0 8px 24px rgb(2 8 23 / 10%), 0 0 0 1px rgb(255 255 255 / 34%) !important;
    animation: product-order-modal-in .2s ease-out both;
}
.modal-header {
    position: sticky !important;
    top: 0 !important;
    z-index: 5 !important;
    flex: 0 0 auto !important;
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
    gap: 16px !important;
    min-height: 82px !important;
    padding: 20px 24px !important;
    border-bottom: 1px solid #e8edf3 !important;
    background: radial-gradient(circle at 96% 0%, rgb(16 163 127 / 9%), transparent 34%), linear-gradient(135deg, #fff 0%, #fbfdfd 100%) !important;
}
.modal-header h2 {
    margin: 0 !important;
    color: #172333 !important;
    font-size: clamp(19px, 2vw, 24px) !important;
    font-weight: 780 !important;
    line-height: 1.2 !important;
    letter-spacing: -.04em !important;
}
.modal-header p {
    max-width: 680px !important;
    margin: 6px 0 0 !important;
    color: #667487 !important;
    font-size: 12px !important;
    line-height: 1.55 !important;
}
.modal-header .icon-btn,
.modal-header .modal-close {
    display: inline-grid !important;
    flex: 0 0 40px !important;
    width: 40px !important;
    height: 40px !important;
    place-items: center !important;
    border: 1px solid #dce4eb !important;
    border-radius: 12px !important;
    background: #fff !important;
    color: #344054 !important;
}
.modal-header .icon-btn:hover,
.modal-header .modal-close:hover {
    border-color: #0b9872 !important;
    background: #effaf6 !important;
    color: #087b5d !important;
}
.modal > form {
    display: flex !important;
    flex: 1 1 auto !important;
    flex-direction: column !important;
    min-height: 0 !important;
    overflow: hidden !important;
}
.modal-body {
    flex: 1 1 auto !important;
    min-height: 0 !important;
    padding: 22px 24px !important;
    overflow-x: hidden !important;
    overflow-y: auto !important;
    overscroll-behavior: contain !important;
    scrollbar-gutter: stable !important;
    background: #fff !important;
}
.modal-panel > .modal-body {
    display: flex !important;
    flex: 1 1 auto !important;
    flex-direction: column !important;
    min-height: 0 !important;
    overflow-x: hidden !important;
    overflow-y: auto !important;
    overscroll-behavior: contain !important;
    scrollbar-gutter: stable !important;
    background: #fff !important;
}
.modal-footer {
    position: sticky !important;
    bottom: 0 !important;
    z-index: 5 !important;
    flex: 0 0 auto !important;
    display: flex !important;
    justify-content: flex-end !important;
    align-items: center !important;
    gap: 9px !important;
    margin: 0 !important;
    padding: 15px 24px !important;
    border-top: 1px solid #e8edf3 !important;
    background: rgb(255 255 255 / 96%) !important;
    -webkit-backdrop-filter: blur(12px) !important;
    backdrop-filter: blur(12px) !important;
}
.modal-panel .modal-footer { margin-top: auto !important; }
.modal-footer .btn,
.modal-footer button {
    min-height: 42px !important;
    padding: 0 16px !important;
    border-radius: 12px !important;
    font-size: 12px !important;
    font-weight: 750 !important;
}
.modal-footer .btn-primary,
.modal-footer .btn.primary {
    border: 1px solid #07966e !important;
    background: linear-gradient(135deg, #0aa77c, #07845f) !important;
    color: #fff !important;
    box-shadow: 0 7px 18px rgb(7 150 110 / 18%) !important;
}
.modal-footer .btn:not(.btn-primary):not(.primary),
.modal-footer .btn.secondary {
    border: 1px solid #dce4eb !important;
    background: #fff !important;
    color: #344054 !important;
}
.modal input,
.modal textarea,
.modal select,
.modal-panel input,
.modal-panel textarea,
.modal-panel select {
    min-height: 40px;
    border: 1px solid #dce4eb !important;
    border-radius: 11px !important;
    background: #fff !important;
    color: #1d2939 !important;
    transition: border-color .16s ease, box-shadow .16s ease, background .16s ease;
}
.modal textarea,
.modal-panel textarea { min-height: 88px; }
.modal input:focus,
.modal textarea:focus,
.modal select:focus,
.modal-panel input:focus,
.modal-panel textarea:focus,
.modal-panel select:focus {
    outline: none !important;
    border-color: #0aa77c !important;
    box-shadow: 0 0 0 3px rgb(10 167 124 / 12%) !important;
}
.modal .field,
.modal-panel .field { min-width: 0; }
.modal .field label,
.modal-panel .field > span { color: #667487; font-size: 11px; font-weight: 700; }
.modal .field-error,
.modal-panel .field-error { color: #b42318; font-size: 10px; line-height: 1.45; }
.delete-backdrop {
    position: fixed !important;
    z-index: 2000 !important;
    isolation: isolate !important;
    inset: 0 !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    padding: clamp(12px, 2.4vw, 34px) !important;
    background: rgb(12 22 18 / 46%) !important;
    -webkit-backdrop-filter: blur(5px) saturate(120%) !important;
    backdrop-filter: blur(5px) saturate(120%) !important;
}
.delete-dialog {
    position: relative !important;
    display: grid !important;
    grid-template-columns: 46px minmax(0, 1fr) !important;
    align-items: start !important;
    gap: 14px !important;
    width: min(480px, 100%) !important;
    max-width: 480px !important;
    max-height: min(88dvh, 760px) !important;
    margin: 0 !important;
    padding: 24px !important;
    overflow: auto !important;
    border: 1px solid #e4eaf0 !important;
    border-radius: 20px !important;
    background: #fff !important;
    color: #182230 !important;
    box-shadow: 0 30px 100px rgb(2 8 23 / 35%) !important;
    animation: product-order-modal-in .18s ease-out both;
}
.delete-icon {
    display: grid !important;
    place-items: center !important;
    width: 46px !important;
    height: 46px !important;
    margin: 0 !important;
    border: 0 !important;
    border-radius: 14px !important;
    background: #fff4e8 !important;
    color: #c17b20 !important;
}
.delete-copy { min-width: 0 !important; }
.delete-copy h2 { margin: 0 !important; color: #172033 !important; font-size: 19px !important; font-weight: 800 !important; letter-spacing: -.03em !important; }
.delete-copy > p:last-child { margin: 8px 0 0 !important; color: #697586 !important; font-size: 12px !important; line-height: 1.6 !important; }
.delete-eyebrow { margin: 0 0 5px !important; color: #0f9670 !important; font-size: 9px !important; font-weight: 800 !important; letter-spacing: .13em !important; text-transform: uppercase !important; }
.delete-record,
.delete-warning,
.delete-actions { grid-column: 1 / -1 !important; }
.delete-record { margin-top: 2px !important; padding: 13px 14px !important; border: 1px solid #e6edf1 !important; border-radius: 12px !important; background: #f8fafb !important; }
.delete-warning { margin-top: 0 !important; padding: 11px 12px !important; border: 1px solid #f0dfb5 !important; border-radius: 11px !important; background: #fffaf0 !important; color: #78613a !important; font-size: 11px !important; line-height: 1.55 !important; }
.delete-actions { display: flex !important; justify-content: flex-end !important; gap: 9px !important; margin-top: 0 !important; padding-top: 14px !important; border-top: 1px solid #edf0f4 !important; }
.delete-actions .btn { min-height: 40px !important; padding: 0 15px !important; border-radius: 11px !important; font-size: 11px !important; font-weight: 750 !important; }
.delete-actions .btn-danger-solid { border: 1px solid #c92f35 !important; background: #d9363e !important; color: #fff !important; }
@keyframes product-order-modal-in { from { opacity: 0; transform: translateY(8px) scale(.99); } to { opacity: 1; transform: translateY(0) scale(1); } }
@media (max-width: 640px) {
    .modal-backdrop { padding: 10px !important; }
    .modal, .modal-panel { width: 100% !important; max-width: 100% !important; max-height: 94dvh !important; border-radius: 20px !important; }
    .modal-header { min-height: 72px !important; padding: 17px 18px !important; }
    .modal-body, .modal-panel > .modal-body { padding: 18px !important; }
    .modal-footer { padding: 12px 18px calc(12px + env(safe-area-inset-bottom)) !important; }
    .modal-footer .btn, .modal-footer button { flex: 1 1 auto; }
    .delete-backdrop { padding: 10px !important; }
    .delete-dialog { width: 100% !important; max-width: 100% !important; padding: 19px !important; }
    .delete-actions { flex-direction: column-reverse !important; }
    .delete-actions .btn { width: 100% !important; }
}
@media (prefers-reduced-motion: reduce) {
    .modal, .modal-panel, .delete-dialog { animation: none !important; }
}

</style>
