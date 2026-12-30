<script setup lang="ts">
import Swal from 'sweetalert2';
import { computed, onMounted, reactive, ref, watch } from "vue";
import ErpLayout from "@/layouts/ErpLayout.vue";
import Icon from "@/components/dashboard/Icon.vue";
import CmsImageField from "@/components/cms/CmsImageField.vue";

async function confirmDestructiveAction(title: string, text: string): Promise<boolean> {
    const result = await Swal.fire({
        title, text, icon: "warning",
        showCancelButton: true, confirmButtonText: "Continue", cancelButtonText: "Cancel",
        reverseButtons: true, focusCancel: true,
        confirmButtonColor: "#079866", cancelButtonColor: "#64748b",
        buttonsStyling: false,
        customClass: {
            popup: "madina-website-confirm",
            confirmButton: "madina-website-confirm-primary",
            cancelButton: "madina-website-confirm-cancel",
        },
    });
    return result.isConfirmed;
}


type CmsPage = {
  id: number;
  title: string;
  slug: string;
  excerpt: string | null;
  content: string | null;
  sections?: Array<{
    key: string;
    name: string;
    type: string;
    content: Record<string, unknown>;
  }>;
  featured_image: string | null;
  status: string;
  published_at: string | null;
  meta_title: string | null;
  meta_description: string | null;
  meta_keywords: string | null;
  canonical_url: string | null;
  robots_index: boolean;
  robots_follow: boolean;
};
const pages = ref<CmsPage[]>([]);
const loading = ref(false);
const saving = ref(false);
const error = ref("");
const search = ref("");
const statusFilter = ref("");
const currentPage = ref(1);
const perPage = ref(15);
const pagination = ref({ current_page: 1, last_page: 1, total: 0, from: 0, to: 0 });
const selectedIds = ref<number[]>([]);
const sortBy = ref<"updated_at" | "title" | "status">("updated_at");
const sortDirection = ref<"asc" | "desc">("desc");
const success = ref("");
const rowBusy = ref<number[]>([]);
const bulkBusy = ref(false);
const editingId = ref<number | null>(null);
const showEditor = ref(false);
const showPreview = ref(false);
const slugManuallyEdited = ref(false);
const slugChecking = ref(false);
const slugMessage = ref("");
let slugRequest = 0;
const revisionPage = ref<CmsPage | null>(null);
const sectionTemplates = ref<
  Array<{
    id: number;
    key: string;
    name: string;
    type: string;
    content: Record<string, unknown>;
  }>
>([]);
const selectedSectionKey = ref("");
const revisions = ref<
  Array<{
    id: number;
    version: number;
    change_note: string | null;
    created_at: string;
  }>
>([]);
const form = reactive({
  title: "",
  slug: "",
  excerpt: "",
  content: "",
  sections: [] as Array<{
    key: string;
    name: string;
    type: string;
    content: Record<string, unknown>;
  }>,
  featured_image: "",
  status: "draft",
  published_at: "",
  meta_title: "",
  meta_description: "",
  meta_keywords: "",
  canonical_url: "",
  robots_index: true,
  robots_follow: true,
});
const pageUrl = computed(
  () => `${window.location.origin}/pages/${form.slug || "your-page-slug"}`
);
const previewTitle = computed(
  () => form.meta_title.trim() || form.title.trim() || "Your page title"
);
const publishedCount = computed(
  () => pages.value.filter((p) => p.status === "published").length
);
const draftCount = computed(() => pages.value.filter((p) => p.status === "draft").length);
function csrf(): string {
  return (
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? ""
  );
}
async function api(url: string, method = "GET", body?: unknown): Promise<any> {
  const response = await fetch(url, {
    method,
    credentials: "same-origin",
    headers: {
      Accept: "application/json",
      "X-Requested-With": "XMLHttpRequest",
      "X-CSRF-TOKEN": csrf(),
      ...(body ? { "Content-Type": "application/json" } : {}),
    },
    ...(body ? { body: JSON.stringify(body) } : {}),
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    const validationMessage = Object.values(data.errors ?? {}).flat()[0];
    throw new Error(
      (typeof validationMessage === "string" ? validationMessage : "") ||
        data.message ||
        "The request could not be completed."
    );
  }
  return data;
}
async function load(): Promise<void> {
  loading.value = true;
  error.value = "";
  try {
    const params = new URLSearchParams();
    if (search.value.trim()) params.set("search", search.value.trim());
    if (statusFilter.value) params.set("status", statusFilter.value);
    params.set("per_page", String(perPage.value));
    params.set("page", String(currentPage.value));
    const result = await api(`/api/v1/backend/cms/pages?${params.toString()}`);
    pages.value = result.data ?? [];
    pagination.value = result.meta ?? pagination.value;
    selectedIds.value = selectedIds.value.filter((id) =>
      pages.value.some((page) => page.id === id)
    );
  } catch (e) {
    error.value = e instanceof Error ? e.message : "Unable to load pages.";
  } finally {
    loading.value = false;
  }
}
function resetForm(): void {
  slugManuallyEdited.value = false;
  slugMessage.value = "";
  showPreview.value = false;
  Object.assign(form, {
    title: "",
    slug: "",
    excerpt: "",
    content: "",
    sections: [] as Array<{
      key: string;
      name: string;
      type: string;
      content: Record<string, unknown>;
    }>,
    featured_image: "",
    status: "draft",
    published_at: "",
    meta_title: "",
    meta_description: "",
    meta_keywords: "",
    canonical_url: "",
    robots_index: true,
    robots_follow: true,
  });
  editingId.value = null;
}
async function loadSectionTemplates(): Promise<void> {
  try {
    const result = await api("/api/v1/backend/cms/sections");
    sectionTemplates.value = (result.data ?? []).filter(
      (item: { is_active: boolean }) => item.is_active
    );
  } catch {
    sectionTemplates.value = [];
  }
}
function addSection(): void {
  const item = sectionTemplates.value.find(
    (section) => section.key === selectedSectionKey.value
  );
  if (!item) return;
  form.sections.push({
    key: item.key,
    name: item.name,
    type: item.type,
    content: item.content,
  });
  selectedSectionKey.value = "";
}
function removeSection(index: number): void {
  form.sections.splice(index, 1);
}
async function createPage(): Promise<void> {
  resetForm();
  await loadSectionTemplates();
  showEditor.value = true;
}
function editPage(page: CmsPage): void {
  resetForm();
  void loadSectionTemplates();
  editingId.value = page.id;
  slugManuallyEdited.value = true;
  slugMessage.value = "";
  Object.assign(form, {
    ...page,
    excerpt: page.excerpt ?? "",
    content: page.content ?? "",
    featured_image: page.featured_image ?? "",
    sections: page.sections ?? [],
    published_at: page.published_at ? page.published_at.slice(0, 16) : "",
    meta_title: page.meta_title ?? "",
    meta_description: page.meta_description ?? "",
    meta_keywords: page.meta_keywords ?? "",
    canonical_url: page.canonical_url ?? "",
  });
  showEditor.value = true;
}
async function save(): Promise<void> {
  if (!form.slug.trim()) {
    slugMessage.value = "A page URL is required. Enter a title to generate one.";
    return;
  }
  saving.value = true;
  error.value = "";
  try {
    const payload = {
      ...form,
      slug: form.slug.trim(),
      published_at: form.published_at || null,
    };
    await api(
      editingId.value
        ? `/api/v1/backend/cms/pages/${editingId.value}`
        : "/api/v1/backend/cms/pages",
      editingId.value ? "PUT" : "POST",
      payload
    );
    showEditor.value = false;
    showPreview.value = false;
    await load();
  } catch (e) {
    error.value = e instanceof Error ? e.message : "Unable to save page.";
  } finally {
    saving.value = false;
  }
}
async function copyPageUrl(page: CmsPage): Promise<void> {
  try {
    await navigator.clipboard.writeText(publicPageUrl(page));
    success.value = "Public page URL copied.";
    error.value = "";
  } catch {
    error.value = "Could not copy the URL. You can copy it from the page link.";
  }
}
function publicPageUrl(page: Pick<CmsPage, "slug">): string {
  const configured = (import.meta.env.VITE_STOREFRONT_URL as string | undefined)?.trim();
  if (configured)
    return `${configured.replace(/\/$/, "")}/pages/${encodeURIComponent(page.slug)}`;
  const url = new URL(window.location.origin);
  if (url.port === "8001") url.port = "8000";
  return `${url.origin}/pages/${encodeURIComponent(page.slug)}`;
}
function isRowBusy(id: number): boolean {
  return rowBusy.value.includes(id);
}
function setRowBusy(id: number, busy: boolean): void {
  rowBusy.value = busy
    ? [...rowBusy.value, id]
    : rowBusy.value.filter((value) => value !== id);
}
function toggleSelected(id: number): void {
  selectedIds.value = selectedIds.value.includes(id)
    ? selectedIds.value.filter((value) => value !== id)
    : [...selectedIds.value, id];
}
const allVisibleSelected = computed(
  () =>
    pages.value.length > 0 &&
    pages.value.every((page) => selectedIds.value.includes(page.id))
);
function toggleSelectVisible(): void {
  selectedIds.value = allVisibleSelected.value
    ? selectedIds.value.filter((id) => !pages.value.some((page) => page.id === id))
    : [...new Set([...selectedIds.value, ...pages.value.map((page) => page.id)])];
}
function changeSort(field: "updated_at" | "title" | "status"): void {
  if (sortBy.value === field)
    sortDirection.value = sortDirection.value === "asc" ? "desc" : "asc";
  else {
    sortBy.value = field;
    sortDirection.value = field === "updated_at" ? "desc" : "asc";
  }
}
const sortedPages = computed(() =>
  [...pages.value].sort((a, b) => {
    const left = String((a as any)[sortBy.value] ?? "").toLowerCase();
    const right = String((b as any)[sortBy.value] ?? "").toLowerCase();
    return left.localeCompare(right) * (sortDirection.value === "asc" ? 1 : -1);
  })
);
async function duplicatePage(page: CmsPage): Promise<void> {
  if (isRowBusy(page.id)) return;
  setRowBusy(page.id, true);
  error.value = "";
  success.value = "";
  try {
    const result = await api(`/api/v1/backend/cms/pages/${page.id}`);
    const original = result.data as CmsPage;
    const copy = {
      title: `${original.title} (Copy)`,
      slug: `${original.slug}-copy`,
      excerpt: original.excerpt ?? "",
      content: original.content ?? "",
      sections: original.sections ?? [],
      featured_image: original.featured_image ?? null,
      status: "draft",
      published_at: null,
      meta_title: original.meta_title ?? "",
      meta_description: original.meta_description ?? "",
      meta_keywords: original.meta_keywords ?? "",
      canonical_url: null,
      robots_index: false,
      robots_follow: true,
    };
    const created = await api("/api/v1/backend/cms/pages", "POST", copy);
    success.value = `Draft copy “${created.data.title}” created.`;
    currentPage.value = 1;
    await load();
    if (created.data?.id) editPage(created.data);
  } catch (e) {
    error.value = e instanceof Error ? e.message : "Unable to duplicate this page.";
  } finally {
    setRowBusy(page.id, false);
  }
}
async function togglePublish(page: CmsPage): Promise<void> {
  if (isRowBusy(page.id)) return;
  const nextStatus = page.status === "published" ? "draft" : "published";
  const confirmed = await confirmDestructiveAction(
    nextStatus === "published" ? "Publish this page?" : "Unpublish this page?",
    nextStatus === "published"
      ? `“${page.title}” will become publicly visible.`
      : `“${page.title}” will be moved back to drafts.`
  );
  if (!confirmed) return;
  setRowBusy(page.id, true);
  error.value = "";
  success.value = "";
  try {
    const result = await api(`/api/v1/backend/cms/pages/${page.id}`);
    const current = result.data as CmsPage;
    await api(`/api/v1/backend/cms/pages/${page.id}`, "PUT", {
      title: current.title,
      slug: current.slug,
      excerpt: current.excerpt ?? "",
      content: current.content ?? "",
      sections: current.sections ?? [],
      featured_image: current.featured_image ?? null,
      status: nextStatus,
      published_at:
        nextStatus === "published"
          ? current.published_at ?? new Date().toISOString()
          : null,
      meta_title: current.meta_title ?? "",
      meta_description: current.meta_description ?? "",
      meta_keywords: current.meta_keywords ?? "",
      canonical_url: current.canonical_url ?? null,
      robots_index: current.robots_index ?? true,
      robots_follow: current.robots_follow ?? true,
    });
    success.value =
      nextStatus === "published"
        ? "Page published successfully."
        : "Page moved to drafts.";
    await load();
  } catch (e) {
    error.value = e instanceof Error ? e.message : "Unable to update publishing status.";
  } finally {
    setRowBusy(page.id, false);
  }
}
async function bulkUpdate(status: "published" | "draft"): Promise<void> {
  const targets = pages.value.filter((page) => selectedIds.value.includes(page.id));
  if (!targets.length || bulkBusy.value) return;
  if (!(await confirmDestructiveAction(
    status === "published" ? "Publish selected pages?" : "Move selected pages to drafts?",
    `${targets.length} page(s) will be updated.`
  ))) return;
  bulkBusy.value = true;
  error.value = "";
  success.value = "";
  try {
    for (const page of targets) {
      const current = (await api(`/api/v1/backend/cms/pages/${page.id}`)).data as CmsPage;
      await api(`/api/v1/backend/cms/pages/${page.id}`, "PUT", {
        title: current.title,
        slug: current.slug,
        excerpt: current.excerpt ?? "",
        content: current.content ?? "",
        sections: current.sections ?? [],
        featured_image: current.featured_image ?? null,
        status,
        published_at:
          status === "published"
            ? current.published_at ?? new Date().toISOString()
            : null,
        meta_title: current.meta_title ?? "",
        meta_description: current.meta_description ?? "",
        meta_keywords: current.meta_keywords ?? "",
        canonical_url: current.canonical_url ?? null,
        robots_index: current.robots_index ?? true,
        robots_follow: current.robots_follow ?? true,
      });
    }
    success.value = `${targets.length} page(s) updated.`;
    selectedIds.value = [];
    await load();
  } catch (e) {
    error.value = e instanceof Error ? e.message : "Bulk update could not be completed.";
    await load();
  } finally {
    bulkBusy.value = false;
  }
}
async function bulkDelete(): Promise<void> {
  const targets = pages.value.filter((page) => selectedIds.value.includes(page.id));
  if (!targets.length || bulkBusy.value) return;
  if (targets.some((page) => page.status === "published")) {
    error.value = "Unpublish selected published pages before deleting them.";
    return;
  }
  if (!(await confirmDestructiveAction(
    "Delete selected pages?",
    `${targets.length} page(s) will be permanently deleted. This cannot be undone.`
  ))) return;
  bulkBusy.value = true;
  error.value = "";
  success.value = "";
  try {
    for (const page of targets)
      await api(`/api/v1/backend/cms/pages/${page.id}`, "DELETE");
    success.value = `${targets.length} page(s) deleted.`;
    selectedIds.value = [];
    await load();
  } catch (e) {
    error.value = e instanceof Error ? e.message : "Bulk delete could not be completed.";
    await load();
  } finally {
    bulkBusy.value = false;
  }
}
async function removePage(page: CmsPage): Promise<void> {
  if (!(await confirmDestructiveAction("Delete this page?", `“${page.title}” will be permanently deleted.`))) return;
  try {
    await api(`/api/v1/backend/cms/pages/${page.id}`, "DELETE");
    await load();
  } catch (e) {
    error.value = e instanceof Error ? e.message : "Unable to delete page.";
  }
}

async function openRevisions(page: CmsPage): Promise<void> {
  revisionPage.value = page;
  revisions.value = [];
  try {
    const result = await api(`/api/v1/backend/cms/pages/${page.id}/revisions`);
    revisions.value = result.data ?? [];
  } catch (e) {
    error.value = e instanceof Error ? e.message : "Unable to load revisions.";
  }
}
async function restoreRevision(revisionId: number): Promise<void> {
  if (!revisionPage.value || !(await confirmDestructiveAction(
    "Restore this revision?",
    "The current page will be saved as a new revision first."
  ))) return;
  try {
    await api(
      `/api/v1/backend/cms/pages/${revisionPage.value.id}/revisions/${revisionId}/restore`,
      "POST",
      {}
    );
    revisionPage.value = null;
    await load();
  } catch (e) {
    error.value = e instanceof Error ? e.message : "Unable to restore revision.";
  }
}

async function uploadImage(event: Event): Promise<void> {
  const file = (event.target as HTMLInputElement).files?.[0];
  if (!file) return;
  const data = new FormData();
  data.append("file", file);
  try {
    const response = await fetch("/api/v1/backend/cms/media-library", {
      method: "POST",
      credentials: "same-origin",
      headers: { Accept: "application/json", "X-CSRF-TOKEN": csrf() },
      body: data,
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.message || "Upload failed.");
    form.featured_image = result.data.url;
  } catch (e) {
    error.value = e instanceof Error ? e.message : "Image upload failed.";
  }
}
function localSlug(value: string): string {
  return value
    .normalize("NFKD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "")
    .slice(0, 190);
}
let slugDebounce: ReturnType<typeof setTimeout> | null = null;
watch(
  () => form.title,
  (title) => {
    if (slugManuallyEdited.value || editingId.value !== null) return;
    const fallback = localSlug(title);
    form.slug = fallback;
    slugMessage.value = fallback ? "Checking URL availability…" : "";
    if (slugDebounce) clearTimeout(slugDebounce);
    if (!fallback) return;
    const requestId = ++slugRequest;
    slugChecking.value = true;
    slugDebounce = setTimeout(async () => {
      try {
        const params = new URLSearchParams({ title });
        const result = await api(`/api/v1/backend/cms/pages/slug-suggestion?${params}`);
        if (requestId !== slugRequest || slugManuallyEdited.value) return;
        form.slug = result.data.slug;
        slugMessage.value = result.data.available
          ? "This URL is available."
          : "A unique URL suggestion is ready.";
      } catch {
        if (requestId === slugRequest)
          slugMessage.value =
            "Suggested locally. The server will validate the URL when saving.";
      } finally {
        if (requestId === slugRequest) slugChecking.value = false;
      }
    }, 350);
  }
);
watch([search, statusFilter], () => {
  currentPage.value = 1;
});
watch(currentPage, () => {
  void load();
});
onMounted(load);

const websiteToast = Swal.mixin({
  toast: true,
  position: 'top-end',
  showConfirmButton: false,
  timer: 4500,
  timerProgressBar: true,
  background: '#ffffff',
  color: '#172033',
  customClass: { popup: 'madina-website-toast' },
});

// Website Management feedback is presented as global SweetAlert2 toasts.
watch(error, (message) => {
  if (message) {
    void websiteToast.fire({ icon: 'error', title: message });
  }
});

watch(success, (message) => {
  if (message) {
    void websiteToast.fire({ icon: 'success', title: message });
  }
});
</script>

<template>
  <ErpLayout
    ><div class="cms-page order-master-page">
      <header class="wm-page-heading">
        <div class="wm-heading-left">
          <nav class="wm-breadcrumb" aria-label="Breadcrumb">
            <span>Workspace</span><span aria-hidden="true">›</span>
            <span>Website Management</span><span aria-hidden="true">›</span>
            <strong>Content Pages</strong>
          </nav>
          <div class="wm-heading-row">
            <span class="wm-heading-icon"><Icon name="cms" :size="20" /></span>
            <div class="wm-heading-copy">
              <h1>Content Management</h1>
              <p>Create, edit and publish pages for the public website.</p>
            </div>
          </div>
        </div>
        <button class="primary wm-heading-action" @click="createPage">
          <Icon name="plus" :size="16" /> Create page
        </button>
      </header>
      <div class="intro-strip">
        <div>
          <strong>Website pages</strong
          ><span
            >Manage your public website content, URLs and search appearance in one
            place.</span
          >
        </div>
        <div class="intro-tip">
          Tip: use short, readable URLs such as <code>/pages/about-us</code>.
        </div>
      </div>
      <div class="stats">
        <article>
          <span>Total pages</span><strong>{{ pagination.total }}</strong>
        </article>
        <article>
          <span>Published on this page</span><strong>{{ publishedCount }}</strong>
        </article>
        <article>
          <span>Drafts on this page</span><strong>{{ draftCount }}</strong>
        </article>
      </div>
      <div class="toolbar">
        <div class="search-wrap">
          <span>⌕</span>
          <input
            v-model="search"
            placeholder="Search pages by title or slug"
            @keyup.enter="load"
          />
        </div>
        <select v-model="statusFilter" @change="load">
          <option value="">All statuses</option>
          <option value="draft">Draft</option>
          <option value="published">Published</option>
          <option value="scheduled">Scheduled</option>
          <option value="archived">Archived</option></select
        ><button @click="load">Search</button>
      </div>
      <p v-if="false" class="error" role="alert">{{ error }}</p>
      <div v-if="false" class="notice success" role="status">
        {{ success }}<button type="button" @click="success = ''">Dismiss</button>
      </div>
      <div class="table-wrap">
        <div class="table-caption">
          <div>
            <strong>All pages</strong
            ><span
              >{{ pagination.total }} total · showing {{ pagination.from ?? 0 }}–{{
                pagination.to ?? 0
              }}</span
            >
          </div>
          <div class="caption-actions">
            <label
              >Rows
              <select
                v-model.number="perPage"
                @change="
                  currentPage = 1;
                  load();
                "
              >
                <option :value="10">10</option>
                <option :value="15">15</option>
                <option :value="25">25</option>
                <option :value="50">50</option>
                <option :value="100">100</option>
              </select></label
            ><button type="button" @click="load" :disabled="loading">↻ Refresh</button>
          </div>
        </div>
        <div v-if="selectedIds.length" class="bulk-toolbar">
          <strong>{{ selectedIds.length }} selected</strong>
          <button type="button" @click="bulkUpdate('published')" :disabled="bulkBusy">
            Publish
          </button>
          <button type="button" @click="bulkUpdate('draft')" :disabled="bulkBusy">
            Move to drafts
          </button>
          <button
            type="button"
            class="bulk-danger"
            @click="bulkDelete"
            :disabled="bulkBusy"
          >
            Delete selected
          </button>
          <button type="button" class="bulk-clear" @click="selectedIds = []">
            Clear
          </button>
        </div>
        <div class="table-scroll">
          <table>
            <thead>
              <tr>
                <th class="select-col">
                  <input
                    type="checkbox"
                    :checked="allVisibleSelected"
                    @change="toggleSelectVisible"
                    aria-label="Select all visible pages"
                  />
                </th>
                <th>
                  <button class="sort-button" @click="changeSort('title')">
                    Page
                    <span>{{
                      sortBy === "title" ? (sortDirection === "asc" ? "↑" : "↓") : "↕"
                    }}</span>
                  </button>
                </th>
                <th>Public URL</th>
                <th>
                  <button class="sort-button" @click="changeSort('status')">
                    Status
                    <span>{{
                      sortBy === "status" ? (sortDirection === "asc" ? "↑" : "↓") : "↕"
                    }}</span>
                  </button>
                </th>
                <th>Published</th>
                <th>
                  <button class="sort-button" @click="changeSort('updated_at')">
                    Last updated
                    <span>{{
                      sortBy === "updated_at"
                        ? sortDirection === "asc"
                          ? "↑"
                          : "↓"
                        : "↕"
                    }}</span>
                  </button>
                </th>
                <th class="actions-heading">Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="page in sortedPages" :key="page.id">
                <td class="select-col">
                  <input
                    type="checkbox"
                    :checked="selectedIds.includes(page.id)"
                    @change="toggleSelected(page.id)"
                    :aria-label="`Select ${page.title}`"
                  />
                </td>
                <td>
                  <div class="page-cell">
                    <span class="page-mark"><Icon name="file-text" :size="16" /></span>
                    <div>
                      <strong>{{ page.title }}</strong
                      ><small>{{ page.meta_title || "SEO title not configured" }}</small>
                    </div>
                  </div>
                </td>
                <td>
                  <div class="url-cell">
                    <code>/pages/{{ page.slug }}</code
                    ><button
                      type="button"
                      class="icon-action"
                      title="Copy public URL"
                      aria-label="Copy public URL"
                      @click="copyPageUrl(page)"
                    >
                      <Icon name="copy" :size="14" />
                    </button>
                  </div>
                </td>
                <td>
                  <span class="status" :class="page.status">{{ page.status }}</span>
                </td>
                <td>
                  {{
                    page.published_at
                      ? new Date(page.published_at).toLocaleDateString()
                      : "—"
                  }}
                </td>
                <td>
                  {{ (page as any).updated_at ? new Date((page as any).updated_at).toLocaleDateString() : '—' }}
                </td>
                <td>
                  <div class="actions">
                    <button type="button" class="action-primary" @click="editPage(page)">
                      Edit
                    </button>
                    <button type="button" @click="openRevisions(page)">History</button>
                    <a
                      :href="publicPageUrl(page)"
                      target="_blank"
                      rel="noopener noreferrer"
                      :aria-disabled="page.status !== 'published'"
                      :class="{ disabled: page.status !== 'published' }"
                      @click="page.status !== 'published' && $event.preventDefault()"
                      >View</a
                    >
                    <button
                      type="button"
                      @click="duplicatePage(page)"
                      :disabled="isRowBusy(page.id)"
                    >
                      Duplicate
                    </button>
                    <button
                      type="button"
                      @click="togglePublish(page)"
                      :disabled="isRowBusy(page.id)"
                    >
                      {{
                        isRowBusy(page.id)
                          ? "Working…"
                          : page.status === "published"
                          ? "Unpublish"
                          : "Publish"
                      }}
                    </button>
                    <button
                      type="button"
                      class="danger"
                      :disabled="page.status === 'published' || isRowBusy(page.id)"
                      :title="
                        page.status === 'published'
                          ? 'Unpublish before deleting'
                          : 'Delete page'
                      "
                      @click="removePage(page)"
                    >
                      Delete
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="!loading && pages.length === 0">
                <td colspan="7" class="empty">
                  <strong>No pages found</strong
                  ><span>Adjust your search or create your first website page.</span>
                </td>
              </tr>
              <tr v-if="loading">
                <td colspan="7" class="empty">Loading pages…</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="pagination-bar">
          <span>Page {{ pagination.current_page }} of {{ pagination.last_page }}</span>
          <div>
            <button
              type="button"
              @click="currentPage = 1"
              :disabled="currentPage <= 1 || loading"
            >
              First</button
            ><button
              type="button"
              @click="currentPage = Math.max(1, currentPage - 1)"
              :disabled="currentPage <= 1 || loading"
            >
              Previous</button
            ><button
              type="button"
              @click="currentPage = Math.min(pagination.last_page, currentPage + 1)"
              :disabled="currentPage >= pagination.last_page || loading"
            >
              Next</button
            ><button
              type="button"
              @click="currentPage = pagination.last_page"
              :disabled="currentPage >= pagination.last_page || loading"
            >
              Last
            </button>
          </div>
        </div>
      </div>

      <Teleport to="body">
<div v-if="revisionPage" class="overlay" @click.self="revisionPage = null">
        <section class="editor page-revision-modal" role="dialog" aria-modal="true" aria-labelledby="page-editor-title">
          <header>
            <div>
              <p class="eyebrow">VERSION HISTORY</p>
              <h2>{{ revisionPage.title }}</h2>
            </div>
            <button class="close" @click="revisionPage = null">×</button>
          </header>
          <div class="revision-list">
            <p v-if="!revisions.length" class="empty">
              No previous revisions have been recorded yet. Revisions are created
              automatically when a page is updated.
            </p>
            <div v-for="revision in revisions" :key="revision.id" class="revision">
              <div>
                <strong>Version {{ revision.version }}</strong
                ><small
                  >{{ revision.change_note || "Saved revision" }}
                  ·
                  {{ new Date(revision.created_at).toLocaleString() }}</small
                >
              </div>
              <button class="primary" @click="restoreRevision(revision.id)">Restore</button>
            </div>
          </div>
        </section>
      </div>
</Teleport>
      <Teleport to="body">
<div v-if="showEditor" class="overlay" @click.self="showEditor = false">
        <section class="editor page-editor-modal" role="dialog" aria-modal="true" aria-labelledby="page-editor-heading">
          <header>
            <div>
              <p class="eyebrow">PAGE EDITOR</p>
              <h2 id="page-editor-heading">
                {{ editingId ? "Edit page" : "Create page" }}
              </h2>
              <p class="muted">
                Build the content, choose a clean URL and preview before publishing.
              </p>
            </div>
            <button class="close" @click="showEditor = false">×</button>
          </header>
          <form @submit.prevent="save">
            <div class="editor-grid">
              <div class="editor-main">
                <div class="field">
                  <label>Page title *</label
                  ><input v-model="form.title" required maxlength="180" />
                </div>
                <div class="field">
                  <label>URL slug</label
                  ><input
                    v-model="form.slug"
                    placeholder="auto-generated-from-title"
                    @input="
                      slugManuallyEdited = true;
                      slugMessage =
                        'Custom URL — availability will be checked when saved.';
                    "
                  />
                  <div class="url-preview">
                    <span class="url-prefix">{{ pageUrl }}</span
                    ><span v-if="slugChecking" class="url-state">Checking…</span
                    ><span v-else class="url-state">{{ slugMessage }}</span
                    ><button
                      type="button"
                      @click="
                        slugManuallyEdited = false;
                        form.slug = localSlug(form.title);
                      "
                    >
                      Auto
                    </button>
                  </div>
                </div>
                <div class="field">
                  <label>Short description</label
                  ><textarea v-model="form.excerpt" rows="2" maxlength="500"></textarea>
                </div>
                <div class="field">
                  <label>Page content</label
                  ><textarea
                    v-model="form.content"
                    rows="12"
                    placeholder="Write plain text here. Use reusable sections for structured content; HTML is displayed as text."
                  ></textarea>
                </div>
                <h3>Reusable content sections</h3>
                <div class="field">
                  <label>Add a saved section</label>
                  <div class="section-picker">
                    <select v-model="selectedSectionKey">
                      <option value="">Choose a reusable section</option>
                      <option
                        v-for="section in sectionTemplates"
                        :key="section.id"
                        :value="section.key"
                      >
                        {{ section.name }} ({{ section.type }})
                      </option></select
                    ><button
                      type="button"
                      @click="addSection"
                      :disabled="!selectedSectionKey"
                    >
                      Add section
                    </button>
                  </div>
                </div>
                <div
                  v-for="(section, index) in form.sections"
                  :key="`${section.key}-${index}`"
                  class="revision"
                >
                  <div>
                    <strong>{{ section.name }}</strong
                    ><small>{{ section.type }} · {{ section.key }}</small>
                  </div>
                  <button type="button" @click="removeSection(index)">Remove</button>
                </div>
                <div class="field">
                  <CmsImageField
                    v-model="form.featured_image"
                    label="Featured image"
                    hint="Upload a page cover image or paste an existing image URL."
                  />
                </div>
                <div class="field">
                  <label>Publishing status</label
                  ><select v-model="form.status">
                    <option value="draft">Draft</option>
                    <option value="published">Published</option>
                    <option value="scheduled">Scheduled</option>
                    <option value="archived">Archived</option>
                  </select>
                </div>
                <div class="field" v-if="form.status === 'scheduled'">
                  <label>Publish at</label
                  ><input v-model="form.published_at" type="datetime-local" />
                </div>
                <h3>Search engine metadata</h3>
                <p class="helper">
                  These details control how this page may appear in search results and
                  shared links.
                </p>
                <div class="field">
                  <label>Meta title</label
                  ><input v-model="form.meta_title" maxlength="180" />
                </div>
                <div class="field">
                  <label>Meta description</label
                  ><textarea
                    v-model="form.meta_description"
                    rows="2"
                    maxlength="320"
                  ></textarea>
                </div>
                <div class="field">
                  <label>Meta keywords</label
                  ><input v-model="form.meta_keywords" maxlength="500" />
                </div>
                <div class="field">
                  <label>Canonical URL</label
                  ><input
                    v-model="form.canonical_url"
                    type="url"
                    placeholder="https://example.com/page"
                  />
                </div>
                <div class="checks">
                  <label
                    ><input v-model="form.robots_index" type="checkbox" /> Allow search
                    indexing</label
                  ><label
                    ><input v-model="form.robots_follow" type="checkbox" /> Allow link
                    following</label
                  >
                </div>
                <p v-if="false" class="error" role="alert">{{ error }}</p>
                <p v-if="slugMessage && !slugChecking" class="helper">
                  {{ slugMessage }}
                </p>
              </div>
              <aside class="editor-aside">
                <div class="preview-card">
                  <div class="preview-top">
                    <span>LIVE PREVIEW</span
                    ><button type="button" @click="showPreview = true">Expand ↗</button>
                  </div>
                  <div class="preview-image" v-if="form.featured_image">
                    <img :src="form.featured_image" alt="Featured image preview" />
                  </div>
                  <div class="preview-copy">
                    <span class="preview-domain">{{ pageUrl }}</span>
                    <h3>{{ previewTitle }}</h3>
                    <p>
                      {{
                        form.meta_description ||
                        form.excerpt ||
                        "Your page description will appear here. Add a short summary to help visitors and search engines understand this page."
                      }}
                    </p>
                  </div>
                </div>
                <div class="publish-card">
                  <strong>Publishing checklist</strong
                  ><span :class="{ done: !!form.title.trim() }">✓ Page title</span
                  ><span :class="{ done: !!form.slug.trim() }">✓ URL slug</span
                  ><span :class="{ done: !!(form.meta_title || form.title) }"
                    >✓ Search title</span
                  ><span :class="{ done: !!(form.meta_description || form.excerpt) }"
                    >✓ Description</span
                  >
                </div>
              </aside>
            </div>
            <footer>
              <button type="button" class="preview-action" @click="showPreview = true">
                Preview page</button
              ><button type="button" @click="showEditor = false">Cancel</button
              ><button class="primary" type="submit" :disabled="saving">
                {{ saving ? "Saving…" : "Save page" }}
              </button>
            </footer>
          </form>
        </section>
      </div>
</Teleport>
      <Teleport to="body">
<div
        v-if="showPreview"
        class="overlay preview-overlay"
        @click.self="showPreview = false"
      >
        <section class="preview-modal" role="dialog" aria-modal="true" aria-labelledby="page-preview-title">
          <header class="preview-dialog-header">
            <div class="preview-heading">
              <span class="preview-kicker">WEBSITE CONTENT · LIVE PREVIEW</span>
              <h2 id="page-preview-title">{{ previewTitle }}</h2>
              <p>Review how this page will appear to visitors before publishing.</p>
            </div>
            <button class="preview-close" type="button" aria-label="Close page preview" @click="showPreview = false">×</button>
          </header>
          <div class="preview-browser">
            <div class="browser-bar">
              <i></i><i></i><i></i><span>{{ pageUrl }}</span>
            </div>
            <article>
              <img
                v-if="form.featured_image"
                :src="form.featured_image"
                alt="Page featured image"
              />
              <h1>{{ form.title || "Your page title" }}</h1>
              <p class="preview-excerpt">
                {{
                  form.excerpt ||
                  form.meta_description ||
                  "Your page introduction will appear here."
                }}
              </p>
              <div class="preview-content">
                {{
                  form.content ||
                  "Your page content will appear here as visitors read the page."
                }}
              </div>
              <div
                v-for="(section, index) in form.sections"
                :key="`${section.key}-preview-${index}`"
                class="preview-section"
              >
                <strong>{{ section.name }}</strong
                ><span>{{ section.type }} section</span>
              </div>
            </article>
          </div>
        </section>
      </div>
</Teleport>
    </div></ErpLayout
  >
</template>

<style scoped>
.cms-page {
  padding: 0;
  color: var(--text-primary, #172033);
}
.page-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
  margin-bottom: 22px;
}
.eyebrow {
  font-size: 11px;
  letter-spacing: 0.12em;
  color: #64748b;
  font-weight: 700;
  margin: 0 0 6px;
}
.page-head h1 {
  font-size: 25px;
  margin: 0;
}
.muted,
small {
  color: #64748b;
}
.stats {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 14px;
  margin-bottom: 18px;
}
.stats article,
.table-wrap {
  background: var(--surface, #fff);
  border: 1px solid var(--border, #e2e8f0);
  border-radius: 12px;
}
.stats article {
  padding: 16px;
  display: grid;
  gap: 8px;
}
.stats span {
  font-size: 13px;
  color: #64748b;
}
.stats strong {
  font-size: 24px;
}
.toolbar {
  display: flex;
  gap: 10px;
  margin-bottom: 14px;
}
.toolbar input {
  flex: 1;
}
.toolbar input,
.toolbar select,
.field input,
.field textarea,
.field select {
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  padding: 10px 12px;
  background: white;
  color: #172033;
  min-width: 0;
}
.toolbar button,
.actions button,
.actions a,
footer button,
.primary {
  border: 1px solid #cbd5e1;
  border-radius: 8px;
  padding: 9px 13px;
  background: white;
  color: #334155;
  text-decoration: none;
  cursor: pointer;
}
.primary {
  background: #174c3c;
  color: white;
  border-color: #174c3c;
}
.table-wrap {
  overflow: auto;
}
table {
  width: 100%;
  border-collapse: collapse;
  text-align: left;
}
th,
td {
  padding: 13px 15px;
  border-bottom: 1px solid #edf0f4;
  font-size: 13px;
}
th {
  color: #64748b;
  font-weight: 600;
  background: #f8fafc;
}
td small {
  display: block;
  margin-top: 4px;
}
.status {
  padding: 4px 8px;
  border-radius: 20px;
  background: #f1f5f9;
  text-transform: capitalize;
}
.status.published {
  background: #dcfce7;
  color: #166534;
}
.status.draft {
  background: #fef3c7;
  color: #92400e;
}
.status.archived {
  background: #e2e8f0;
}
.actions {
  white-space: nowrap;
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
}
.actions button,
.actions a {
  padding: 6px 9px;
}
.danger {
  color: #b91c1c !important;
}
.empty {
  text-align: center;
  color: #64748b;
  padding: 32px;
}
.overlay {
  position: fixed;
  inset: 0;
  background: #0f172a88;
  z-index: 1000;
  display: flex;
  justify-content: flex-end;
}
.editor {
  width: min(680px, 100%);
  height: 100%;
  overflow: auto;
  background: white;
  padding: 24px;
  box-shadow: -12px 0 40px #0002;
}
.editor header,
footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.editor h2 {
  margin: 0 0 20px;
}
.close {
  font-size: 26px;
  border: 0;
  background: transparent;
  cursor: pointer;
}
.field {
  display: grid;
  gap: 6px;
  margin: 14px 0;
}
.field label {
  font-size: 13px;
  font-weight: 650;
  color: #334155;
}
.field textarea {
  resize: vertical;
}
.editor h3 {
  margin: 24px 0 8px;
  font-size: 15px;
}
.checks {
  display: flex;
  gap: 20px;
  flex-wrap: wrap;
  font-size: 13px;
  margin: 18px 0;
}
.error {
  color: #b91c1c;
  background: #fef2f2;
  padding: 10px;
  border-radius: 8px;
}
.editor footer {
  justify-content: flex-end;
  border-top: 1px solid #e2e8f0;
  padding-top: 16px;
  margin-top: 20px;
}
@media (max-width: 640px) {
  .cms-page {
    padding: 0;
  }
  .page-head {
    align-items: flex-start;
    flex-direction: column;
  }
  .stats {
    grid-template-columns: 1fr;
  }
  .toolbar {
    flex-wrap: wrap;
  }
  .toolbar input {
    flex-basis: 100%;
  }
}

.intro-strip {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 16px;
  padding: 16px 18px;
  margin: 0 0 18px;
  background: linear-gradient(110deg, #f0fdf7, #fff);
  border: 1px solid #d8eee3;
  border-radius: 14px;
}
.intro-strip div:first-child {
  display: grid;
  gap: 4px;
}
.intro-strip span,
.intro-tip {
  font-size: 12px;
  color: #64748b;
}
.intro-tip {
  padding: 8px 12px;
  background: #fff;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
}
.stats article {
  box-shadow: 0 3px 14px #0f172a06;
}
.stats article strong {
  font-size: 28px;
  letter-spacing: -0.04em;
}
.toolbar {
  align-items: center;
}
.search-wrap {
  display: flex;
  align-items: center;
  gap: 8px;
  flex: 1;
  background: #fff;
  border: 1px solid #dbe3ed;
  border-radius: 10px;
  padding: 0 12px;
}
.search-wrap input {
  border: 0 !important;
  outline: 0;
  box-shadow: none !important;
  width: 100%;
}
.search-wrap span {
  font-size: 20px;
  color: #94a3b8;
}
.table-wrap {
  box-shadow: 0 4px 18px #0f172a07;
}
.table-caption {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 14px 16px;
  border-bottom: 1px solid #e8edf3;
}
.table-caption div {
  display: grid;
  gap: 3px;
}
.table-caption span {
  font-size: 12px;
  color: #64748b;
}
.table-caption button {
  border: 1px solid #dbe3ed;
  background: white;
  border-radius: 8px;
  padding: 7px 10px;
  color: #475569;
  cursor: pointer;
}
.editor {
  width: min(1120px, 100%);
  padding: 0;
  background: #f8fafc;
}
.editor > header {
  position: sticky;
  top: 0;
  z-index: 3;
  background: #fff;
  padding: 20px 26px;
  border-bottom: 1px solid #e5eaf0;
}
.editor > header h2 {
  margin: 0;
  font-size: 22px;
}
.editor > header .muted {
  margin: 6px 0 0;
  font-size: 13px;
}
.editor form {
  padding: 22px 26px;
}
.editor-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 600px);
  gap: 22px;
  align-items: start;
}
.editor-main,
.editor-aside {
  min-width: 0;
}
.editor .field {
  margin: 0 0 16px;
}
.editor .field input,
.editor .field textarea,
.editor .field select {
  width: 100%;
  border: 1px solid #d8e0e9;
  border-radius: 10px;
  padding: 11px 13px;
  box-shadow: 0 1px 2px #0f172a05;
}
.editor .field input:focus,
.editor .field textarea:focus,
.editor .field select:focus {
  outline: 3px solid #10b98120;
  border-color: #10a878;
}
.editor h3 {
  margin: 22px 0 6px;
}
.helper {
  font-size: 12px;
  color: #64748b;
  margin: 4px 0 14px;
}
.url-preview {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  padding: 8px 10px;
  background: #f8fafc;
  border: 1px solid #e5eaf0;
  border-radius: 9px;
}
.url-prefix {
  font-size: 12px;
  color: #0f766e;
  overflow-wrap: anywhere;
  flex: 1;
}
.url-state {
  font-size: 11px;
  color: #64748b;
}
.url-preview button,
.preview-top button {
  border: 0;
  background: #e8f7f0;
  color: #047857;
  border-radius: 7px;
  padding: 5px 9px;
  font-size: 11px;
  font-weight: 700;
  cursor: pointer;
}
.preview-card,
.publish-card {
  background: #fff;
  border: 1px solid #e1e8ef;
  border-radius: 13px;
  overflow: hidden;
  box-shadow: 0 4px 18px #0f172a08;
  margin-bottom: 14px;
}
.preview-top {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 11px 13px;
  border-bottom: 1px solid #edf1f5;
}
.preview-top span {
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0.1em;
  color: #64748b;
}
.preview-image {
  height: 130px;
  background: #f1f5f9;
}
.preview-image img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.preview-copy {
  padding: 14px;
}
.preview-domain {
  font-size: 10px;
  color: #0f766e;
  overflow-wrap: anywhere;
}
.preview-copy h3 {
  font-size: 17px;
  line-height: 1.3;
  margin: 8px 0;
}
.preview-copy p {
  font-size: 12px;
  line-height: 1.6;
  color: #64748b;
  margin: 0;
}
.publish-card {
  display: grid;
  gap: 10px;
  padding: 14px;
}
.publish-card strong {
  font-size: 13px;
  margin-bottom: 3px;
}
.publish-card span {
  font-size: 12px;
  color: #94a3b8;
}
.publish-card span.done {
  color: #059669;
}
.editor footer {
  position: sticky;
  bottom: 0;
  background: #fff;
  padding: 14px 0 0;
  margin-top: 20px;
}
.preview-action {
  border: 1px solid #b7e5d0 !important;
  color: #047857 !important;
  background: #f0fdf4 !important;
}
.preview-overlay {
  z-index: 1100;
  display: flex;
  justify-content: center;
  align-items: center;
  padding: clamp(10px, 3vw, 36px);
}
.preview-modal {
  width: 90vw;
  height: 90dvh;
  max-width: 1680px;
  min-width: 0;
  max-height: 90dvh;
  min-height: 0;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  background: #f7f9fc;
  border: 1px solid rgba(226,232,240,.95);
  border-radius: clamp(14px, 1.5vw, 24px);
  box-shadow: 0 32px 100px rgba(2, 8, 23, .30), 0 4px 18px rgba(2,8,23,.08);
}
.preview-modal > .preview-dialog-header {
  flex: 0 0 auto;
  min-height: 104px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  padding: clamp(16px, 2vw, 26px) clamp(18px, 2.4vw, 36px);
  background: linear-gradient(135deg, #ffffff 0%, #f7fbf9 100%);
  border-bottom: 1px solid #e7edf2;
}
.preview-heading { min-width: 0; }
.preview-kicker {
  display: block;
  margin-bottom: 7px;
  color: #07845b;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: .14em;
}
.preview-dialog-header h2 {
  margin: 0;
  color: #172033;
  font-size: clamp(18px, 1.5vw, 24px);
  font-weight: 780;
  line-height: 1.25;
  overflow-wrap: anywhere;
}
.preview-dialog-header p {
  margin: 6px 0 0;
  color: #718096;
  font-size: clamp(11px, .9vw, 13px);
  line-height: 1.5;
}
.preview-close {
  flex: 0 0 auto;
  width: 42px;
  height: 42px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  background: #fff;
  color: #475569;
  font-size: 25px;
  line-height: 1;
  cursor: pointer;
  transition: background .18s ease, border-color .18s ease, color .18s ease, transform .18s ease;
}
.preview-close:hover { background: #f1f5f9; border-color: #cbd5e1; color: #0f172a; transform: translateY(-1px); }
.preview-close:focus-visible { outline: 3px solid rgba(5,150,105,.25); outline-offset: 2px; }
.preview-browser {
  flex: 1 1 auto;
  min-width: 0;
  min-height: 0;
  display: flex;
  flex-direction: column;
  margin: clamp(12px, 1.7vw, 24px);
  overflow: hidden;
  background: #fff;
  border: 1px solid #e2e8f0;
  border-radius: 16px;
  box-shadow: 0 8px 28px rgba(15,23,42,.045);
}
.browser-bar {
  flex: 0 0 auto;
  min-height: 44px;
  display: flex;
  align-items: center;
  gap: 7px;
  padding: 0 16px;
  background: linear-gradient(180deg, #fff, #f8fafc);
  border-bottom: 1px solid #e8edf2;
}
.browser-bar i { width: 8px; height: 8px; flex: 0 0 auto; border-radius: 50%; background: #cbd5e1; }
.browser-bar i:first-child { background: #fda4af; }
.browser-bar i:nth-child(2) { background: #fcd34d; }
.browser-bar i:nth-child(3) { background: #86efac; }
.browser-bar span {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  margin-left: 8px;
  color: #64748b;
  font-size: 12px;
}
.preview-browser article {
  width: min(100%, 1040px);
  min-width: 0;
  margin: 0 auto;
  padding: clamp(22px, 4vw, 64px);
  color: #172033;
}
.preview-browser article > img {
  display: block;
  width: 100%;
  max-height: min(42vh, 460px);
  object-fit: cover;
  border-radius: 16px;
  margin: 0 0 clamp(20px, 2.5vw, 34px);
}
.preview-browser article h1 {
  margin: 0 0 14px;
  color: #101828;
  font-size: clamp(28px, 3.2vw, 46px);
  font-weight: 780;
  letter-spacing: -.035em;
  line-height: 1.12;
  overflow-wrap: anywhere;
}
.preview-excerpt {
  max-width: 820px;
  margin: 0;
  color: #64748b;
  font-size: clamp(15px, 1.35vw, 19px);
  line-height: 1.7;
}
.preview-content {
  margin-top: clamp(22px, 3vw, 40px);
  color: #344054;
  font-size: 15px;
  line-height: 1.85;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}
.preview-section {
  display: grid;
  gap: 8px;
  margin-top: 18px;
  padding: clamp(16px, 2vw, 24px);
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  background: #fbfcfe;
}
.preview-section span { color: #64748b; font-size: 12px; }
@media (max-width: 850px) {
  .preview-overlay { padding: 10px; }
  .preview-modal { width: calc(100vw - 20px); height: calc(100dvh - 20px); max-height: calc(100dvh - 20px); border-radius: 14px; }
  .preview-modal > .preview-dialog-header { min-height: 84px; padding: 14px 16px; }
  .preview-close { width: 38px; height: 38px; }
  .preview-browser { margin: 10px; border-radius: 12px; }
  .browser-bar { min-height: 40px; padding: 0 11px; }
  .preview-browser article { padding: 22px 18px; }
}
@media (max-width: 480px) {
  .preview-dialog-header p { max-width: 260px; }
  .preview-browser article h1 { font-size: 28px; }
  .preview-browser article { padding: 20px 15px; }
}
@media (max-width: 850px) {
  .editor-grid {
    grid-template-columns: 1fr;
  }
  .editor-aside {
    order: -1;
    width: 100%;
  }
  .preview-card {
    max-width: none;
  }
  .intro-strip {
    align-items: flex-start;
    flex-direction: column;
  }
  .editor {
    width: 100%;
  }
}

/* Shared Website Management dialog behaviour */
.overlay { isolation:isolate; backdrop-filter:blur(8px); background:rgba(15,23,42,.58); }
.editor {
  width:min(1120px,100%); height:min(94dvh,100%); min-height:0;
  display:flex; flex-direction:column; overflow:hidden;
  border-left:1px solid var(--border,#e5eaf0);
  background:var(--card,#fff);
}
.editor > header { flex:0 0 auto; min-height:88px; }
.editor > form { flex:1 1 auto; min-height:0; display:flex; flex-direction:column; overflow:hidden; }
.editor-grid {
  flex:1 1 auto; min-height:0; overflow-y:auto; overscroll-behavior:contain;
  scrollbar-gutter:stable; padding:22px 26px;
}
.editor > form > footer {
  flex:0 0 auto; margin:0; box-shadow:0 -8px 22px rgba(15,23,42,.035);
  background:var(--card,#fff); padding:14px 26px;
}
.preview-modal { border:1px solid #e5eaf0; display:flex; flex-direction:column; overflow:hidden; }
.preview-modal > header { flex:0 0 auto; }
.preview-browser { flex:1 1 auto; min-height:0; overflow-y:auto; overscroll-behavior:contain; }
.table-caption > div:first-child { display:grid; gap:3px; }
.table-caption > .caption-actions {
  display:flex; flex-direction:row; align-items:center; justify-content:flex-end;
  flex-wrap:nowrap; gap:10px; min-width:0; white-space:nowrap;
}
@media (max-width:700px) {
  .editor { width:100%; height:100%; }
  .editor > header { padding:16px 18px; }
  .editor-grid { padding:16px 18px; }
  .editor > form > footer { padding:12px 18px; flex-wrap:wrap; }
  .table-caption { align-items:flex-start; gap:12px; flex-direction:column; }
  .table-caption > .caption-actions { width:100%; justify-content:space-between; flex-wrap:wrap; }
}


/* Global top-right SweetAlert2 notification styling */
:global(.swal2-container.swal2-top-end) { z-index: 21000 !important; }
:global(.madina-website-toast) {
  border: 1px solid #e5eaf0 !important;
  border-radius: 14px !important;
  box-shadow: 0 14px 38px rgba(15, 23, 42, .16) !important;
  padding: 13px 16px !important;
  font-size: 13px !important;
}

:global(.madina-website-confirm) {
  width: min(440px, calc(100vw - 28px)) !important;
  padding: 26px 24px 22px !important;
  border: 1px solid #e4eaf0 !important;
  border-radius: 20px !important;
  box-shadow: 0 24px 70px rgba(15, 23, 42, .24) !important;
}
:global(.madina-website-confirm .swal2-title) { color: #172033 !important; font-size: 19px !important; font-weight: 800 !important; }
:global(.madina-website-confirm .swal2-html-container) { color: #64748b !important; font-size: 13px !important; line-height: 1.6 !important; }
:global(.madina-website-confirm-primary), :global(.madina-website-confirm-cancel) {
  min-height: 40px !important; padding: 0 18px !important; border: 0 !important;
  border-radius: 10px !important; font-size: 13px !important; font-weight: 750 !important;
}
:global(.madina-website-confirm-primary) { background: #079866 !important; color: #fff !important; }
:global(.madina-website-confirm-cancel) { background: #eef2f6 !important; color: #344054 !important; }

:global(.madina-website-toast .swal2-title) {
  font-size: 13px !important;
  font-weight: 650 !important;
  line-height: 1.5 !important;
  text-align: left !important;
}


/* Website Management — global SweetAlert2 notification layer */
:global(.swal2-container) {
  z-index: 32000 !important;
}
:global(.swal2-container.swal2-top-end) {
  inset: 0 0 auto auto !important;
  padding: max(14px, env(safe-area-inset-top)) max(14px, env(safe-area-inset-right)) 14px 14px !important;
}
:global(.madina-website-toast) {
  width: min(420px, calc(100vw - 28px)) !important;
  border: 1px solid #e4eaf0 !important;
  border-radius: 14px !important;
  box-shadow: 0 16px 42px rgba(15, 23, 42, .20) !important;
  padding: 13px 16px !important;
}
:global(.madina-website-toast .swal2-title) {
  margin: 0 !important;
  color: #172033 !important;
  font-size: 13px !important;
  font-weight: 650 !important;
  line-height: 1.5 !important;
  text-align: left !important;
}

/* Page editor, revision history and preview are viewport-level dialogs. */
.overlay {
  position: fixed !important; inset: 0 !important; z-index: 24000 !important;
  width: 100vw !important; height: 100dvh !important; min-height: 100dvh !important;
  display: grid !important; place-items: center !important;
  padding: clamp(12px, 2.5vw, 28px) !important; overflow: hidden !important;
  background: rgba(15, 23, 42, .60) !important; backdrop-filter: blur(8px);
}
.editor {
  width: min(1120px, 100%) !important; height: min(94dvh, 980px) !important;
  max-height: 94dvh !important; min-height: 0 !important; padding: 0 !important;
  display: flex !important; flex-direction: column !important; overflow: hidden !important;
  border: 1px solid #e3e9ee !important; border-radius: 20px !important;
  background: #fff !important; box-shadow: 0 28px 90px rgba(15,23,42,.28) !important;
}
.editor > header { flex: 0 0 auto !important; padding: 20px 24px !important; border-bottom: 1px solid #e8edf2; }
.page-editor-modal {
  width: 95vw !important;
  max-width: 1800px !important;
  height: 95dvh !important;
  max-height: 95dvh !important;
  margin: auto !important;
}
.page-editor-modal > form {
  display: flex !important; flex: 1 1 auto !important; flex-direction: column !important;
  min-height: 0 !important; overflow: hidden !important;
}
.page-editor-modal .editor-grid {
  flex: 1 1 auto !important; min-height: 0 !important; overflow-y: auto !important;
  overscroll-behavior: contain; scrollbar-gutter: stable; -webkit-overflow-scrolling: touch;
  padding: 20px 24px !important;
}
.page-editor-modal form > footer {
  flex: 0 0 auto !important; margin: 0 !important; padding: 14px 24px !important;
  border-top: 1px solid #e8edf2; background: #fff;
}
.page-revision-modal { width: min(760px, 100%) !important; }
.page-revision-modal .revision-list { flex: 1 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain; scrollbar-gutter: stable; padding: 18px 24px; }
.page-revision-modal .revision { margin: 0 0 10px; }
.page-revision-modal > .revision { flex: 0 0 auto; }
.preview-modal {
  width: 90vw !important; height: 90dvh !important;
  max-width: 90vw !important; max-height: 90dvh !important; min-height: 0 !important;
  display: flex !important; flex-direction: column !important; overflow: hidden !important;
  border: 1px solid #e3e9ee !important; border-radius: 20px !important; background: #fff !important;
}
.preview-modal > header { flex: 0 0 auto !important; padding: 18px 22px; border-bottom: 1px solid #e8edf2; }
.preview-browser { flex: 1 1 auto !important; min-height: 0 !important; overflow-y: auto !important; overscroll-behavior: contain; }
@media (max-width: 700px) {
  .overlay { padding: 8px !important; }
  .editor { width: 100% !important; height: 96dvh !important; max-height: 96dvh !important; border-radius: 16px !important; }
  .editor > header, .page-editor-modal .editor-grid, .page-editor-modal form > footer { padding-left: 16px !important; padding-right: 16px !important; }
  .preview-modal { width: 100% !important; max-height: 96dvh !important; }
}

</style>

<style scoped>
/* CMS page list workspace refinement */
.table-wrap {
  border-radius: 16px;
  box-shadow: 0 8px 28px rgba(15, 23, 42, 0.055);
}
.table-caption {
  min-height: 68px;
  padding: 16px 18px;
}
.caption-actions,
.caption-actions label {
  display: flex;
  align-items: center;
  gap: 9px;
}
.caption-actions label {
  font-size: 11px;
  color: #64748b;
}
.caption-actions select {
  border: 1px solid #dbe4ec;
  border-radius: 8px;
  padding: 7px 9px;
  background: #fff;
  color: #334155;
}
.table-scroll {
  overflow-x: auto;
}
table {
  min-width: 1080px;
}
th {
  font-size: 10px;
  letter-spacing: 0.045em;
}
td {
  padding: 14px 12px;
  vertical-align: middle;
}
.select-col {
  width: 38px;
  text-align: center;
}
.select-col input {
  width: 15px;
  height: 15px;
  accent-color: #07834b;
  cursor: pointer;
}
.page-cell {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 190px;
}
.page-mark {
  width: 34px;
  height: 34px;
  display: grid;
  place-items: center;
  border-radius: 10px;
  background: #eff8f3;
  color: #07834b;
  flex: none;
}
.page-cell strong {
  display: block;
  font-size: 12px;
  color: #1e293b;
}
.page-cell small {
  display: block;
  font-size: 10px;
  color: #94a3b8;
  margin-top: 4px;
}
.url-cell {
  display: flex;
  align-items: center;
  gap: 5px;
  white-space: nowrap;
}
.url-cell code {
  font-size: 10px;
  background: #f5f7fa;
  padding: 6px 7px;
  border-radius: 6px;
  color: #526176;
}
.icon-action {
  display: grid;
  place-items: center;
  border: 0 !important;
  background: transparent !important;
  padding: 5px !important;
  color: #8291a3 !important;
}
.sort-button {
  border: 0;
  background: transparent;
  padding: 0;
  color: inherit;
  font: inherit;
  font-weight: 700;
  cursor: pointer;
}
.sort-button span {
  color: #07834b;
  margin-left: 3px;
}
.status {
  display: inline-flex;
  align-items: center;
  border-radius: 30px;
  padding: 5px 9px;
  font-size: 10px;
  font-weight: 750;
  text-transform: capitalize;
}
.status.scheduled {
  background: #eaf2ff;
  color: #315fa8;
}
.status.published {
  background: #e6f8ee;
  color: #087a48;
}
.status.draft {
  background: #fff5df;
  color: #966500;
}
.status.archived {
  background: #eef1f5;
  color: #64748b;
}
.actions {
  min-width: 370px;
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: nowrap;
}
.actions button,
.actions a {
  font-size: 10px;
  padding: 7px 9px;
  border-radius: 8px;
  background: #fff;
  transition: background 0.15s, border-color 0.15s, color 0.15s;
}
.actions button:hover,
.actions a:hover {
  background: #f5faf7;
  border-color: #b9dfca;
  color: #087a48;
}
.actions .action-primary {
  background: #078b52;
  border-color: #078b52;
  color: #fff;
}
.actions .action-primary:hover {
  background: #067344;
  color: #fff;
}
.actions .disabled {
  opacity: 0.4;
  pointer-events: auto;
  cursor: not-allowed;
}
.actions button:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.actions .danger {
  color: #b42318 !important;
}
.actions .danger:hover {
  background: #fff3f2;
  border-color: #f4c7c3;
}
.bulk-toolbar {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  padding: 11px 18px;
  background: #f4faf6;
  border-bottom: 1px solid #e2eee6;
}
.bulk-toolbar strong {
  font-size: 11px;
  color: #087a48;
  margin-right: 5px;
}
.bulk-toolbar button,
.pagination-bar button {
  border: 1px solid #d9e4dd;
  border-radius: 8px;
  background: #fff;
  padding: 7px 10px;
  font-size: 10px;
  color: #475569;
  cursor: pointer;
}
.bulk-toolbar button:disabled,
.pagination-bar button:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
.bulk-toolbar .bulk-danger {
  color: #b42318;
  border-color: #f0d1ce;
}
.bulk-toolbar .bulk-clear {
  margin-left: auto;
  border-color: transparent;
  background: transparent;
}
.pagination-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 13px 17px;
  border-top: 1px solid #edf1f5;
  color: #64748b;
  font-size: 10px;
}
.pagination-bar > div {
  display: flex;
  gap: 6px;
}
.notice.success {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 13px;
  margin: 0 0 12px;
  border: 1px solid #ccebd8;
  background: #effaf3;
  color: #087a48;
  border-radius: 10px;
  font-size: 11px;
}
.notice.success button {
  border: 0;
  background: transparent;
  color: inherit;
  font-weight: 750;
  cursor: pointer;
}
.empty {
  display: table-cell !important;
  padding: 40px 20px !important;
}
.empty strong,
.empty span {
  display: block;
}
@media (max-width: 700px) {
  .intro-strip {
    align-items: flex-start;
    flex-direction: column;
  }
  .table-caption {
    align-items: flex-start;
    gap: 12px;
    flex-direction: column;
  }
  .pagination-bar {
    align-items: flex-start;
    flex-direction: column;
  }
  .pagination-bar > div {
    flex-wrap: wrap;
  }
  .caption-actions {
    width: 100%;
    justify-content: space-between;
  }
}

/* Premium Website Management page heading */
.cms-hero-header {
  display:flex; align-items:center; justify-content:space-between; gap:22px;
  padding:22px 24px; margin-bottom:22px; border:1px solid #e3ece8;
  border-radius:20px; background:linear-gradient(135deg,#fff 0%,#f3fbf7 100%);
  box-shadow:0 8px 26px rgba(15,55,42,.045);
}
.cms-hero-header .erp-page-heading { min-width:0; display:grid; gap:14px; }
.cms-hero-header .erp-page-breadcrumb {
  display:flex; align-items:center; flex-wrap:wrap; gap:9px;
  color:#84918f; font-size:12px; font-weight:600;
}
.cms-hero-header .erp-page-breadcrumb strong { color:#334155; }
.cms-hero-header .erp-page-title-line { display:flex; align-items:center; gap:16px; }
.cms-hero-header .erp-page-title-icon {
  width:54px; height:54px; display:grid; place-items:center; flex:none;
  border-radius:16px; color:#078b62; background:#e8f7f1; border:1px solid #ccebdd;
}
.cms-hero-header h1 {
  margin:3px 0 5px; color:#172536; font-size:clamp(24px,2.1vw,31px);
  line-height:1.15; font-weight:780; letter-spacing:-.045em;
}
.cms-hero-header .muted { margin:0; color:#718096; line-height:1.55; }
.cms-hero-header .primary {
  flex:none; min-height:46px; padding:0 18px; border-radius:12px;
  box-shadow:0 7px 16px rgba(7,139,98,.16);
  transition:transform .18s ease,box-shadow .18s ease,background .18s ease;
}
.cms-hero-header .primary:hover {
  transform:translateY(-2px); background:#06734f; box-shadow:0 11px 22px rgba(7,139,98,.22);
}
.cms-hero-header .primary:focus-visible { outline:3px solid rgba(16,185,129,.25); outline-offset:3px; }
@media(max-width:760px) {
  .cms-hero-header { align-items:flex-start; flex-direction:column; padding:18px; border-radius:16px; }
  .cms-hero-header .erp-page-title-line { align-items:flex-start; gap:12px; }
  .cms-hero-header .erp-page-title-icon { width:46px; height:46px; border-radius:14px; }
  .cms-hero-header .primary { width:100%; justify-content:center; }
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
