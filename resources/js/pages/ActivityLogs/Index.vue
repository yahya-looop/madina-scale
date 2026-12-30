<script setup lang="ts">
import { computed, onMounted, ref , watch, onBeforeUnmount} from 'vue';
import Swal from 'sweetalert2';
import { Head } from '@inertiajs/vue3';

import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

/*
|--------------------------------------------------------------------------
| Types
|--------------------------------------------------------------------------
*/

const teamUsersToast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 4500,
    timerProgressBar: true,
    customClass: { popup: 'madina-team-users-toast' },
});

interface AuthUser {
    id: number;
    name: string;
    email: string;
}

interface ActivityActor {
    id: number;
    name: string;
    email: string;
}

interface ActivitySubject {
    id?: number;
    [key: string]: unknown;
}

interface ActivityLog {
    id: number;

    actor_user_id: number | null;
    actor_type: 'user' | 'system';

    actor?: ActivityActor | null;

    action: string;
    module: string;
    description: string;

    subject_type?: string | null;
    subject_id?: number | string | null;
    subject?: ActivitySubject | null;

    old_values?: Record<string, unknown> | null;
    new_values?: Record<string, unknown> | null;

    ip_address?: string | null;
    user_agent?: string | null;
    request_id?: string | null;

    metadata?: Record<string, unknown> | null;

    created_at: string;
    integrity_hash?: string | null;
}

interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

interface ActivityLogResponse {
    data: ActivityLog[];
    meta: PaginationMeta;
}

interface Props {
    userName?: string;
    userEmail?: string;
}

/*
|--------------------------------------------------------------------------
| Props
|--------------------------------------------------------------------------
*/

const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
});

/*
|--------------------------------------------------------------------------
| State
|--------------------------------------------------------------------------
*/

const logs = ref<ActivityLog[]>([]);

const isLoading = ref(false);
const isRefreshing = ref(false);

const search = ref('');
const moduleFilter = ref('');
const actorFilter = ref('');
const fromDate = ref('');
const toDate = ref('');

const currentPage = ref(1);
const perPage = ref(25);

const pagination = ref<PaginationMeta>({
    current_page: 1,
    last_page: 1,
    per_page: 25,
    total: 0,
    from: null,
    to: null,
});

const operationMessage = ref('');
const operationMessageType = ref<'success' | 'error' | 'info'>('info');

watch(operationMessage, (message) => {
    if (!message) return;
    const icon = operationMessageType.value === 'error'
        ? 'error'
        : operationMessageType.value === 'success' ? 'success' : 'info';
    void teamUsersToast.fire({ icon, title: message });
});

const selectedLog = ref<ActivityLog | null>(null);
const showDetailsModal = ref(false);
watch(showDetailsModal, (open) => {
    document.body.style.overflow = open ? 'hidden' : '';
});
onBeforeUnmount(() => { document.body.style.overflow = ''; });


/*
|--------------------------------------------------------------------------
| API helper
|--------------------------------------------------------------------------
*/

async function apiRequest<T>(
    url: string,
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE' = 'GET',
): Promise<T> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    const csrfToken = document
        .querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.getAttribute('content');

    if (csrfToken) {
        headers['X-CSRF-TOKEN'] = csrfToken;
    }

    const response = await fetch(url, {
        method,
        headers,
        credentials: 'same-origin',
    });

    const responseText = await response.text();

    let payload: unknown = null;

    if (responseText.trim() !== '') {
        try {
            payload = JSON.parse(responseText) as unknown;
        } catch {
            payload = null;
        }
    }

    if (!response.ok) {
        const errorPayload =
            payload && typeof payload === 'object'
                ? (payload as {
                      message?: string;
                  })
                : {};

        throw new Error(
            errorPayload.message ||
                `Request failed with status ${response.status}.`,
        );
    }

    return payload as T;
}

/*
|--------------------------------------------------------------------------
| Computed
|--------------------------------------------------------------------------
*/

const totalActivities = computed<number>(() => pagination.value.total);

const visibleFrom = computed<number>(() => pagination.value.from ?? 0);

const visibleTo = computed<number>(() => pagination.value.to ?? 0);

const filteredLogs = computed<ActivityLog[]>(() => {
    const query = search.value.trim().toLocaleLowerCase();

    if (!query) {
        return logs.value;
    }

    return logs.value.filter((log) => {
        const searchableText = [
            log.description,
            log.action,
            log.module,
            log.request_id ?? '',
            actorName(log),
            actorEmail(log),
            log.ip_address ?? '',
            subjectLabel(log),
        ]
            .join(' ')
            .toLocaleLowerCase();

        return searchableText.includes(query);
    });
});

const hasLogs = computed<boolean>(() => filteredLogs.value.length > 0);

const filteredCount = computed<number>(() => filteredLogs.value.length);

const moduleOptions = computed<string[]>(() => {
    const modules = new Set<string>();

    for (const log of logs.value) {
        if (log.module.trim() !== '') {
            modules.add(log.module);
        }
    }

    return Array.from(modules).sort((a, b) => a.localeCompare(b));
});

const actorOptions = computed<
    Array<{
        value: 'user' | 'system';
        label: string;
    }>
>(() => [
    {
        value: 'user',
        label: 'Users',
    },
    {
        value: 'system',
        label: 'System',
    },
]);

const pageNumbers = computed<number[]>(() => {
    const lastPage = pagination.value.last_page;
    const current = pagination.value.current_page;

    if (lastPage <= 1) {
        return [1];
    }

    const pages = new Set<number>();

    pages.add(1);
    pages.add(lastPage);

    for (let page = current - 2; page <= current + 2; page += 1) {
        if (page >= 1 && page <= lastPage) {
            pages.add(page);
        }
    }

    return Array.from(pages).sort((a, b) => a - b);
});

/*
|--------------------------------------------------------------------------
| Formatting
|--------------------------------------------------------------------------
*/

function formatDate(value?: string | null): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat(undefined, {
        month: 'short',
        day: '2-digit',
        year: 'numeric',
    }).format(date);
}

function formatTime(value?: string | null): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat(undefined, {
        hour: 'numeric',
        minute: '2-digit',
    }).format(date);
}

function formatDateTime(value?: string | null): string {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    return new Intl.DateTimeFormat(undefined, {
        month: 'short',
        day: '2-digit',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    }).format(date);
}

function actorName(log: ActivityLog): string {
    if (log.actor_type === 'system') {
        return 'System';
    }

    return log.actor?.name || 'Unknown user';
}

function actorEmail(log: ActivityLog): string {
    if (log.actor_type === 'system') {
        return 'system';
    }

    return log.actor?.email || 'Unknown user';
}

function actionLabel(action: string): string {
    return action
        .replace(/[._-]+/g, ' ')
        .replace(/\s+/g, ' ')
        .trim()
        .replace(/\b\w/g, (character) => character.toUpperCase());
}

function moduleLabel(module: string): string {
    return module
        .replace(/[._-]+/g, ' ')
        .replace(/\s+/g, ' ')
        .trim()
        .replace(/\b\w/g, (character) => character.toUpperCase());
}

function subjectLabel(log: ActivityLog): string {
    if (
        log.subject_type &&
        log.subject_id !== null &&
        log.subject_id !== undefined
    ) {
        const type = log.subject_type
            .split('\\')
            .pop()
            ?.replace(/([a-z])([A-Z])/g, '$1 $2');

        return `${type || 'Record'} #${log.subject_id}`;
    }

    return '—';
}

function jsonPreview(
    value: Record<string, unknown> | null | undefined,
): string {
    if (!value) {
        return 'No data recorded.';
    }

    try {
        return JSON.stringify(value, null, 2);
    } catch {
        return 'Unable to display data.';
    }
}

function hasSnapshot(
    value: Record<string, unknown> | null | undefined,
): boolean {
    return (
        value !== null && value !== undefined && Object.keys(value).length > 0
    );
}

function exportAuditLogs(): void {
    if (!fromDate.value || !toDate.value) {
        operationMessage.value =
            'Choose both date boundaries before exporting (maximum 90 days).';
        operationMessageType.value = 'error';
        return;
    }
    const params = new URLSearchParams(buildQuery());
    params.delete('page');
    params.delete('per_page');
    window.location.assign(
        `/api/v1/backend/activity-logs/export?${params.toString()}`,
    );
}

/*
|--------------------------------------------------------------------------
| API query
|--------------------------------------------------------------------------
*/

function buildQuery(): string {
    const params = new URLSearchParams();

    const searchValue = search.value.trim();

    if (searchValue) {
        params.set('search', searchValue);
    }

    if (moduleFilter.value) {
        params.set('module', moduleFilter.value);
    }

    if (actorFilter.value) {
        params.set('actor_type', actorFilter.value);
    }
    if (fromDate.value) params.set('from', fromDate.value);
    if (toDate.value) params.set('to', toDate.value);

    params.set('per_page', String(perPage.value));

    params.set('page', String(currentPage.value));

    return params.toString();
}

async function fetchLogs(
    options: {
        refresh?: boolean;
        silent?: boolean;
    } = {},
): Promise<void> {
    const { refresh = false, silent = false } = options;

    if (refresh) {
        isRefreshing.value = true;
    } else if (!silent) {
        isLoading.value = true;
    }

    operationMessage.value = '';

    try {
        const query = buildQuery();

        const response = await apiRequest<ActivityLogResponse>(
            `/api/v1/backend/activity-logs?${query}`,
        );

        logs.value = response.data ?? [];

        pagination.value = response.meta ?? {
            current_page: currentPage.value,
            last_page: 1,
            per_page: perPage.value,
            total: logs.value.length,
            from: logs.value.length > 0 ? 1 : null,
            to: logs.value.length > 0 ? logs.value.length : null,
        };

        currentPage.value = pagination.value.current_page;

        perPage.value = pagination.value.per_page;
    } catch (error) {
        operationMessageType.value = 'error';

        operationMessage.value =
            error instanceof Error
                ? error.message
                : 'Unable to load activity logs.';
    } finally {
        isLoading.value = false;
        isRefreshing.value = false;
    }
}

/*
|--------------------------------------------------------------------------
| Filters
|--------------------------------------------------------------------------
*/

function applyFilters(): void {
    currentPage.value = 1;

    void fetchLogs();
}

function resetFilters(): void {
    search.value = '';
    moduleFilter.value = '';
    actorFilter.value = '';
    fromDate.value = '';
    toDate.value = '';
    currentPage.value = 1;

    void fetchLogs();
}

/*
|--------------------------------------------------------------------------
| Pagination
|--------------------------------------------------------------------------
*/

function goToPage(page: number): void {
    if (
        page < 1 ||
        page > pagination.value.last_page ||
        page === currentPage.value
    ) {
        return;
    }

    currentPage.value = page;

    void fetchLogs();
}

function previousPage(): void {
    goToPage(pagination.value.current_page - 1);
}

function nextPage(): void {
    goToPage(pagination.value.current_page + 1);
}

function changePerPage(value: string): void {
    const parsed = Number(value);

    if (!Number.isFinite(parsed) || parsed < 10) {
        return;
    }

    perPage.value = parsed;
    currentPage.value = 1;

    void fetchLogs();
}

/*
|--------------------------------------------------------------------------
| Details
|--------------------------------------------------------------------------
*/

function openDetails(log: ActivityLog): void {
    selectedLog.value = log;
    showDetailsModal.value = true;
}

function closeDetails(): void {
    showDetailsModal.value = false;
    selectedLog.value = null;
}

/*
|--------------------------------------------------------------------------
| Keyboard / refresh
|--------------------------------------------------------------------------
*/

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && showDetailsModal.value) {
        closeDetails();
    }
}

/*
|--------------------------------------------------------------------------
| Lifecycle
|--------------------------------------------------------------------------
*/

onMounted(() => {
    void fetchLogs();

    window.addEventListener('keydown', handleKeydown);
});
</script>

<template>
    <Head title="Activity Logs" />

    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <div class="activity-page order-master-page">
            <!-- ============================================================ -->
            <!-- Page Header                                                   -->
            <!-- ============================================================ -->

            <header class="activity-header">
                <div class="activity-header-copy">
                    <div class="activity-breadcrumb">
                        <Icon name="settings" :size="13" />

                        <span>System</span>

                        <span class="activity-breadcrumb-separator"> / </span>

                        <span class="is-current"> Activity Logs </span>
                    </div>

                    <div class="activity-title-row">
                        <div class="activity-title-icon">
                            <Icon name="settings" :size="20" />
                        </div>

                        <div>
                            <h1>Activity Logs</h1>

                            <p>
                                Review immutable user, administrative and system
                                activity across Madina Scale.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="activity-header-actions">
                    <button
                        class="activity-btn activity-btn-secondary"
                        type="button"
                        :disabled="isLoading || isRefreshing"
                        @click="
                            fetchLogs({
                                refresh: true,
                            })
                        "
                    >
                        <Icon
                            name="refresh"
                            :size="14"
                            :class="{ 'is-spinning': isRefreshing }"
                        />

                        <span>Refresh</span>
                    </button>
                </div>
            </header>

            <!-- ============================================================ -->
            <!-- Feedback                                                      -->
            <!-- ============================================================ -->

            <Transition name="message">
                
            </Transition>

            <!-- ============================================================ -->
            <!-- KPI Cards                                                     -->
            <!-- ============================================================ -->

            <section class="activity-stat-grid">
                <article class="activity-stat-card" style="--card-index: 0">
                    <div class="activity-stat-icon green">
                        <Icon name="analytics" :size="17" />
                    </div>

                    <div class="activity-stat-content">
                        <span> Total activities </span>

                        <strong>
                            {{ totalActivities }}
                        </strong>

                        <small> Recorded audit events </small>
                    </div>
                </article>

                <article class="activity-stat-card" style="--card-index: 1">
                    <div class="activity-stat-icon blue">
                        <Icon name="developer" :size="17" />
                    </div>

                    <div class="activity-stat-content">
                        <span> Audit status </span>

                        <strong> Immutable </strong>

                        <small> Records cannot be edited </small>
                    </div>
                </article>

                <article class="activity-stat-card" style="--card-index: 2">
                    <div class="activity-stat-icon purple">
                        <Icon name="reports" :size="17" />
                    </div>

                    <div class="activity-stat-content">
                        <span> Showing </span>

                        <strong> {{ visibleFrom }}–{{ visibleTo }} </strong>

                        <small> of {{ totalActivities }} records </small>
                    </div>
                </article>
            </section>

            <!-- ============================================================ -->
            <!-- Filter Toolbar                                                 -->
            <!-- ============================================================ -->

            <section class="activity-toolbar-card">
                <div class="activity-toolbar">
                    <label class="activity-search">
                        <Icon name="search" :size="15" />

                        <input
                            v-model="search"
                            type="search"
                            placeholder="Search activity..."
                            autocomplete="off"
                        />
                    </label>

                    <div class="activity-toolbar-actions">
                        <input
                            v-model="fromDate"
                            class="activity-select"
                            type="date"
                            aria-label="From date"
                        />
                        <input
                            v-model="toDate"
                            class="activity-select"
                            type="date"
                            aria-label="To date"
                        />
                        <select
                            v-model="moduleFilter"
                            class="activity-select"
                            aria-label="Filter by module"
                        >
                            <option value="">All modules</option>

                            <option
                                v-for="module in moduleOptions"
                                :key="module"
                                :value="module"
                            >
                                {{ moduleLabel(module) }}
                            </option>
                        </select>

                        <select
                            v-model="actorFilter"
                            class="activity-select"
                            aria-label="Filter by actor"
                        >
                            <option value="">All actors</option>

                            <option
                                v-for="actor in actorOptions"
                                :key="actor.value"
                                :value="actor.value"
                            >
                                {{ actor.label }}
                            </option>
                        </select>

                        <button
                            class="activity-btn activity-btn-primary"
                            type="button"
                            :disabled="isLoading"
                            @click="applyFilters"
                        >
                            <Icon name="search" :size="14" />

                            Apply
                        </button>
                        <button
                            class="activity-btn"
                            type="button"
                            @click="exportAuditLogs"
                        >
                            Export CSV
                        </button>
                    </div>
                </div>

                <div class="activity-toolbar-meta">
                    <span>
                        {{ filteredCount }}
                        {{ filteredCount === 1 ? 'record' : 'records' }}
                        <template v-if="search.trim()">
                            of {{ totalActivities }}
                        </template>
                    </span>

                    <button
                        v-if="
                            search ||
                            moduleFilter ||
                            actorFilter ||
                            fromDate ||
                            toDate
                        "
                        class="toolbar-text-btn"
                        type="button"
                        @click="resetFilters"
                    >
                        Clear filters
                    </button>
                </div>
            </section>

            <!-- ============================================================ -->
            <!-- Activity Table                                                 -->
            <!-- ============================================================ -->

            <section class="activity-table-card activity-register-card" aria-labelledby="recent-activity-title">
                <header class="activity-table-header activity-register-header">
                    <div class="activity-section-title">
                        <div class="activity-section-icon">
                            <Icon name="analytics" :size="17" />
                        </div>
                        <div>
                            <h2 id="recent-activity-title">Recent activity</h2>
                            <p>Understand what happened, who performed it, and when it was recorded.</p>
                        </div>
                    </div>
                    <div class="activity-register-summary">
                        <span class="activity-live-dot"></span>
                        <strong>{{ filteredCount }}</strong>
                        <span>{{ filteredCount === 1 ? 'event' : 'events' }} on this page</span>
                    </div>
                </header>

                <div class="activity-register-guide" aria-label="Activity record information">
                    <span><i class="guide-dot actor"></i> Person or system responsible</span>
                    <span><i class="guide-dot module"></i> Area of the application</span>
                    <span><i class="guide-dot action"></i> Operation performed</span>
                    <span><i class="guide-dot time"></i> Recorded timestamp</span>
                </div>

                <div v-if="isLoading" class="activity-loading">
                    <span class="loading-spinner"></span>
                    <span>Loading activity records…</span>
                </div>

                <div v-else-if="!hasLogs" class="activity-empty">
                    <div class="activity-empty-icon"><Icon name="analytics" :size="22" /></div>
                    <h3>No activity found</h3>
                    <p>There are no activity records matching the current filters. Try changing or clearing your filters.</p>
                    <button
                        v-if="search || moduleFilter || actorFilter || fromDate || toDate"
                        class="activity-btn activity-btn-secondary"
                        type="button"
                        @click="resetFilters"
                    >Clear filters</button>
                </div>

                <div v-else class="activity-register-list">
                    <article v-for="log in filteredLogs" :key="log.id" class="activity-record">
                        <div class="activity-record-rail">
                            <span class="activity-record-marker" :class="{ system: log.actor_type === 'system' }">
                                <Icon :name="log.actor_type === 'system' ? 'developer' : 'users'" :size="15" />
                            </span>
                            <span class="activity-record-line"></span>
                        </div>

                        <div class="activity-record-main">
                            <div class="activity-record-topline">
                                <div class="activity-record-heading">
                                    <span class="activity-record-eyebrow">{{ actionLabel(log.action) }} · {{ moduleLabel(log.module) }}</span>
                                    <h3>{{ log.description || 'Activity recorded' }}</h3>
                                    <p v-if="subjectLabel(log) !== '—'" class="activity-record-subject">
                                        <Icon name="file-text" :size="12" />
                                        {{ subjectLabel(log) }}
                                    </p>
                                </div>
                                <button
                                    class="activity-record-details"
                                    type="button"
                                    @click="openDetails(log)"
                                    :aria-label="`View details for activity record ${log.id}`"
                                >
                                    View details <Icon name="chevron-right" :size="14" />
                                </button>
                            </div>

                            <div class="activity-record-facts">
                                <div class="activity-fact activity-fact-actor">
                                    <span class="activity-fact-icon"><Icon :name="log.actor_type === 'system' ? 'server' : 'user'" :size="14" /></span>
                                    <div><small>Performed by</small><strong>{{ actorName(log) }}</strong><span>{{ actorEmail(log) }}</span></div>
                                </div>
                                <div class="activity-fact">
                                    <span class="activity-fact-icon module"><Icon name="box" :size="14" /></span>
                                    <div><small>Module</small><strong>{{ moduleLabel(log.module) }}</strong><span>Application area</span></div>
                                </div>
                                <div class="activity-fact">
                                    <span class="activity-fact-icon action"><Icon name="activity" :size="14" /></span>
                                    <div><small>Action</small><strong>{{ actionLabel(log.action) }}</strong><span>Recorded operation</span></div>
                                </div>
                                <div class="activity-fact">
                                    <span class="activity-fact-icon time"><Icon name="clock" :size="14" /></span>
                                    <div><small>When</small><strong>{{ formatDate(log.created_at) }}</strong><span>{{ formatTime(log.created_at) }}</span></div>
                                </div>
                            </div>

                            <div class="activity-record-foot">
                                <span class="activity-foot-item"><Icon name="map-pin" :size="12" /> IP <strong>{{ log.ip_address || 'Not recorded' }}</strong></span>
                                <span v-if="log.request_id" class="activity-foot-item activity-request-id"><Icon name="hash" :size="12" /> Request <strong>{{ log.request_id }}</strong></span>
                                <span class="activity-record-id">Audit record #{{ log.id }}</span>
                            </div>
                        </div>
                    </article>
                </div>

                <!-- ======================================================== -->
                <!-- Pagination                                                  -->
                <!-- ======================================================== -->

                <footer
                    v-if="!isLoading && hasLogs && pagination.last_page > 1"
                    class="activity-table-footer"
                >
                    <div class="activity-page-summary">
                        Showing
                        <strong>
                            {{ visibleFrom }}
                        </strong>
                        –
                        <strong>
                            {{ visibleTo }}
                        </strong>
                        of
                        <strong>
                            {{ totalActivities }}
                        </strong>
                    </div>

                    <div class="activity-pagination">
                        <button
                            class="pagination-btn"
                            type="button"
                            :disabled="currentPage <= 1"
                            @click="previousPage"
                        >
                            <Icon name="chevron-left" :size="13" />
                        </button>

                        <button
                            v-for="pageNumber in pageNumbers"
                            :key="pageNumber"
                            class="pagination-btn"
                            :class="{
                                active: pageNumber === currentPage,
                            }"
                            type="button"
                            @click="goToPage(pageNumber)"
                        >
                            {{ pageNumber }}
                        </button>

                        <button
                            class="pagination-btn"
                            type="button"
                            :disabled="currentPage >= pagination.last_page"
                            @click="nextPage"
                        >
                            <Icon name="chevron-right" :size="13" />
                        </button>
                    </div>

                    <select
                        :value="String(perPage)"
                        class="pagination-size"
                        aria-label="Rows per page"
                        @change="
                            changePerPage(
                                ($event.target as HTMLSelectElement).value,
                            )
                        "
                    >
                        <option value="10">10 / page</option>

                        <option value="25">25 / page</option>

                        <option value="50">50 / page</option>

                        <option value="100">100 / page</option>
                    </select>
                </footer>
            </section>

            <!-- ============================================================ -->
            <!-- Footer                                                        -->
            <!-- ============================================================ -->

            <footer class="activity-footer">
                <div>
                    <span class="footer-status-dot"></span>

                    Authorization is enforced server-side
                </div>

                <span> Activity logs are immutable and read-only. </span>
            </footer>
        </div>

        <!-- ================================================================ -->
        <!-- Activity Details Modal                                            -->
        <!-- ================================================================ -->

        <Teleport to="body">
        <Transition name="modal">
            <div
                v-if="showDetailsModal && selectedLog"
                class="modal-backdrop"
                @click.self="closeDetails"
            >
                <section
                    class="activity-modal"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="activity-modal-title"
                >
                    <header class="activity-modal-header">
                        <div>
                            <span class="modal-kicker"> System Audit </span>

                            <h2 id="activity-modal-title">Activity Details</h2>

                            <p>Immutable audit record #{{ selectedLog.id }}</p>
                        </div>

                        <button
                            class="icon-only-btn"
                            type="button"
                            aria-label="Close"
                            @click="closeDetails"
                        >
                            <span class="ui-glyph"> × </span>
                        </button>
                    </header>

                    <div class="activity-modal-body">
                        <!-- Activity hero -->

                        <div class="activity-detail-hero">
                            <div
                                class="activity-detail-avatar"
                                :class="{
                                    system: selectedLog.actor_type === 'system',
                                }"
                            >
                                <Icon
                                    :name="
                                        selectedLog.actor_type === 'system'
                                            ? 'developer'
                                            : 'users'
                                    "
                                    :size="20"
                                />
                            </div>

                            <div>
                                <div class="activity-detail-title-row">
                                    <h3>
                                        {{ selectedLog.description }}
                                    </h3>

                                    <span class="activity-badge module">
                                        {{ moduleLabel(selectedLog.module) }}
                                    </span>
                                </div>

                                <p>
                                    {{ formatDateTime(selectedLog.created_at) }}
                                </p>
                            </div>
                        </div>

                        <!-- Metadata grid -->

                        <div class="activity-detail-grid">
                            <article>
                                <span> Actor </span>

                                <strong>
                                    {{ actorName(selectedLog) }}
                                </strong>

                                <small>
                                    {{ actorEmail(selectedLog) }}
                                </small>
                            </article>

                            <article>
                                <span> Actor type </span>

                                <strong>
                                    {{
                                        selectedLog.actor_type === 'system'
                                            ? 'System'
                                            : 'User'
                                    }}
                                </strong>

                                <small>
                                    {{
                                        selectedLog.actor_type === 'system'
                                            ? 'System-generated or privacy-protected'
                                            : selectedLog.actor_user_id
                                              ? `User #${selectedLog.actor_user_id}`
                                              : 'No user actor'
                                    }}
                                </small>
                            </article>

                            <article>
                                <span> Action </span>

                                <strong>
                                    {{ actionLabel(selectedLog.action) }}
                                </strong>

                                <small>
                                    {{ selectedLog.action }}
                                </small>
                            </article>

                            <article>
                                <span> Subject </span>

                                <strong>
                                    {{ subjectLabel(selectedLog) }}
                                </strong>

                                <small>
                                    {{
                                        selectedLog.subject_type || 'No subject'
                                    }}
                                </small>
                            </article>

                            <article>
                                <span> IP address </span>

                                <strong class="mono">
                                    {{ selectedLog.ip_address || '—' }}
                                </strong>

                                <small> Client address </small>
                            </article>

                            <article>
                                <span> Request ID </span>

                                <strong class="mono request-id">
                                    {{ selectedLog.request_id || '—' }}
                                </strong>

                                <small> Request trace </small>
                            </article>
                        </div>

                        <!-- Old / new values -->

                        <div
                            v-if="
                                hasSnapshot(selectedLog.old_values) ||
                                hasSnapshot(selectedLog.new_values)
                            "
                            class="snapshot-grid"
                        >
                            <article
                                v-if="hasSnapshot(selectedLog.old_values)"
                                class="snapshot-card"
                            >
                                <header>
                                    <div>
                                        <span> Before </span>

                                        <strong> Old values </strong>
                                    </div>
                                </header>

                                <pre>{{
                                    jsonPreview(selectedLog.old_values)
                                }}</pre>
                            </article>

                            <article
                                v-if="hasSnapshot(selectedLog.new_values)"
                                class="snapshot-card"
                            >
                                <header>
                                    <div>
                                        <span> After </span>

                                        <strong> New values </strong>
                                    </div>
                                </header>

                                <pre>{{
                                    jsonPreview(selectedLog.new_values)
                                }}</pre>
                            </article>
                        </div>

                        <!-- User agent -->

                        <div
                            v-if="selectedLog.user_agent"
                            class="activity-user-agent"
                        >
                            <span> User agent </span>

                            <code>
                                {{ selectedLog.user_agent }}
                            </code>
                        </div>
                    </div>

                    <footer class="activity-modal-footer">
                        <div>
                            <span class="footer-status-dot"></span>

                            Read-only audit record
                        </div>

                        <button
                            class="activity-btn activity-btn-secondary"
                            type="button"
                            @click="closeDetails"
                        >
                            Close
                        </button>
                    </footer>
                </section>
            </div>
        </Transition>
        </Teleport>
    </ErpLayout>
</template>

<style scoped>
/*
|--------------------------------------------------------------------------
| Activity page
|--------------------------------------------------------------------------
*/

.activity-page {
    --activity-radius: 14px;
    --activity-radius-sm: 10px;
    --activity-accent: var(--primary);
    --activity-success: var(--success);

    width: 100%;
    min-width: 0;
    min-height: 100%;
    box-sizing: border-box;
    padding: 0;
    color: var(--text-primary);
}

.activity-header,
.activity-title-row,
.activity-header-actions,
.activity-toolbar,
.activity-toolbar-actions,
.activity-toolbar-meta,
.activity-section-title,
.activity-detail-title-row,
.activity-modal-header,
.activity-modal-footer,
.activity-footer {
    display: flex;
    align-items: center;
}

.activity-header {
    justify-content: space-between;
    gap: 24px;
    margin-bottom: 18px;
}

.activity-header-copy {
    min-width: 0;
}

.activity-breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
    color: var(--text-muted);
    font-size: 11px;
    font-weight: 600;
}

.activity-breadcrumb .is-current {
    color: var(--text-secondary);
}

.activity-breadcrumb-separator {
    color: var(--border-strong);
}

.activity-title-row {
    gap: 12px;
}

.activity-title-icon,
.activity-stat-icon,
.activity-section-icon,
.activity-empty-icon,
.activity-detail-avatar,
.actor-avatar {
    display: inline-flex;
    flex: 0 0 auto;
    align-items: center;
    justify-content: center;
}

.activity-title-icon {
    width: 42px;
    height: 42px;
    border: 1px solid color-mix(in srgb, var(--primary) 22%, var(--border));
    border-radius: 12px;
    background: color-mix(in srgb, var(--primary) 10%, var(--surface));
    color: var(--primary);
    box-shadow: 0 8px 22px color-mix(in srgb, var(--primary) 9%, transparent);
}

.activity-header h1 {
    margin: 0;
    font-size: 24px;
    line-height: 1.15;
    letter-spacing: -0.025em;
    font-weight: 750;
}

.activity-header p {
    margin: 5px 0 0;
    color: var(--text-secondary);
    font-size: 12px;
}

.activity-header-actions {
    flex-shrink: 0;
    gap: 8px;
}

/*
|--------------------------------------------------------------------------
| Buttons
|--------------------------------------------------------------------------
*/

.activity-btn {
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
    cursor: pointer;
    transition:
        transform 180ms ease,
        border-color 180ms ease,
        background-color 180ms ease,
        color 180ms ease,
        box-shadow 180ms ease;
}

.activity-btn:hover:not(:disabled) {
    border-color: var(--border-strong);
    color: var(--text-primary);
    transform: translateY(-1px);
}

.activity-btn:disabled {
    cursor: not-allowed;
    opacity: 0.5;
}

.activity-btn-primary {
    border-color: color-mix(in srgb, var(--primary) 80%, var(--border));
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--primary) 92%, white),
        var(--primary)
    );
    color: #fff;
    box-shadow: 0 9px 22px color-mix(in srgb, var(--primary) 17%, transparent);
}

.activity-btn-primary:hover:not(:disabled) {
    border-color: var(--primary);
    box-shadow: 0 12px 26px color-mix(in srgb, var(--primary) 22%, transparent);
}

.activity-btn-secondary {
    background: var(--surface);
}

/*
|--------------------------------------------------------------------------
| Feedback
|--------------------------------------------------------------------------
*/

.operation-message {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 12px;
    padding: 10px 12px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface);
    color: var(--text-secondary);
    font-size: 11px;
    animation: activity-enter 280ms ease both;
}

.operation-message > span {
    flex: 1;
}

.operation-message button {
    width: 24px;
    height: 24px;
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--text-muted);
    cursor: pointer;
    font-size: 18px;
}

.operation-message.error {
    border-color: color-mix(in srgb, #dc4f4f 28%, var(--border));
    background: color-mix(in srgb, #dc4f4f 7%, var(--surface));
    color: #dc4f4f;
}

/*
|--------------------------------------------------------------------------
| KPI
|--------------------------------------------------------------------------
*/

.activity-stat-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 14px;
}

.activity-stat-card {
    display: flex;
    align-items: center;
    gap: 11px;
    min-height: 78px;
    padding: 12px 14px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: color-mix(in srgb, var(--surface) 96%, var(--surface-muted));
    box-shadow: var(--shadow);
    animation: activity-enter 480ms cubic-bezier(0.22, 1, 0.36, 1) both;
    animation-delay: calc(var(--card-index, 0) * 55ms + 80ms);
    transition:
        transform 220ms ease,
        border-color 220ms ease,
        box-shadow 220ms ease;
}

.activity-stat-card:hover {
    transform: translateY(-3px);
    border-color: color-mix(in srgb, var(--primary) 28%, var(--border));
    box-shadow: 0 16px 34px color-mix(in srgb, var(--primary) 9%, transparent);
}

.activity-stat-icon {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    transition: transform 220ms ease;
}

.activity-stat-card:hover .activity-stat-icon {
    transform: scale(1.08) rotate(-3deg);
}

.activity-stat-icon.green {
    background: color-mix(in srgb, var(--success) 12%, var(--surface));
    color: var(--success);
}

.activity-stat-icon.blue {
    background: color-mix(in srgb, #3976e8 11%, var(--surface));
    color: #3976e8;
}

.activity-stat-icon.purple {
    background: color-mix(in srgb, #8250e8 11%, var(--surface));
    color: #8250e8;
}

.activity-stat-content {
    min-width: 0;
}

.activity-stat-card span,
.activity-stat-card small {
    display: block;
    color: var(--text-muted);
    font-size: 10px;
}

.activity-stat-card strong {
    display: block;
    margin: 1px 0;
    color: var(--text-primary);
    font-size: 21px;
    line-height: 1.1;
    letter-spacing: -0.02em;
}

.activity-stat-card small {
    color: var(--text-muted);
}

/*
|--------------------------------------------------------------------------
| Toolbar
|--------------------------------------------------------------------------
*/

.activity-toolbar-card {
    margin-bottom: 14px;
    padding: 12px 14px;
    border: 1px solid var(--border);
    border-radius: var(--activity-radius);
    background: var(--surface);
    box-shadow: var(--shadow);
}

.activity-toolbar {
    justify-content: space-between;
    gap: 12px;
}

.activity-search {
    display: flex;
    align-items: center;
    gap: 8px;
    width: min(520px, 100%);
    height: 40px;
    padding: 0 11px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface-muted);
    color: var(--text-muted);
    transition:
        border-color 180ms ease,
        box-shadow 180ms ease;
}

.activity-search:focus-within {
    border-color: color-mix(in srgb, var(--primary) 55%, var(--border));
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary) 8%, transparent);
}

.activity-search input {
    width: 100%;
    border: 0;
    outline: 0;
    background: transparent;
    color: var(--text-primary);
    font-size: 11px;
}

.activity-search input::placeholder {
    color: var(--text-muted);
}

.activity-toolbar-actions {
    justify-content: flex-end;
    gap: 7px;
}

.activity-select {
    min-width: 130px;
    height: 40px;
    padding: 0 10px;
    border: 1px solid var(--border);
    border-radius: 9px;
    outline: 0;
    background: var(--surface);
    color: var(--text-secondary);
    font-size: 11px;
    cursor: pointer;
}

.activity-select:focus {
    border-color: color-mix(in srgb, var(--primary) 55%, var(--border));
}

.activity-toolbar-meta {
    justify-content: space-between;
    margin-top: 8px;
    color: var(--text-muted);
    font-size: 9px;
}

.toolbar-text-btn {
    padding: 4px 0;
    border: 0;
    background: transparent;
    color: var(--primary);
    font-size: 9px;
    font-weight: 700;
    cursor: pointer;
}

.toolbar-text-btn:hover {
    text-decoration: underline;
}

/*
|--------------------------------------------------------------------------
| Table card
|--------------------------------------------------------------------------
*/

.activity-table-card {
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: var(--activity-radius);
    background: var(--surface);
    box-shadow: var(--shadow);
    animation: activity-enter 500ms cubic-bezier(0.22, 1, 0.36, 1) 220ms both;
}

.activity-table-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 16px 18px 14px;
    border-bottom: 1px solid var(--border);
}

.activity-section-title {
    gap: 10px;
}

.activity-section-icon {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    background: color-mix(in srgb, var(--primary) 10%, var(--surface));
    color: var(--primary);
}

.activity-section-title h2 {
    margin: 0;
    color: var(--text-primary);
    font-size: 14px;
    letter-spacing: -0.01em;
}

.activity-section-title p {
    margin: 3px 0 0;
    color: var(--text-secondary);
    font-size: 10px;
}

.activity-record-count {
    color: var(--text-muted);
    font-size: 10px;
}

/*
|--------------------------------------------------------------------------
| Table
|--------------------------------------------------------------------------
*/

.activity-table-wrap {
    overflow-x: auto;
}

.activity-table {
    width: 100%;
    min-width: 980px;
    border-collapse: collapse;
}

.activity-table th {
    padding: 11px 12px;
    border-bottom: 1px solid var(--border);
    background: var(--surface-muted);
    color: var(--text-muted);
    font-size: 8px;
    font-weight: 750;
    letter-spacing: 0.055em;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
}

.activity-table td {
    padding: 11px 12px;
    border-bottom: 1px solid var(--border);
    color: var(--text-secondary);
    font-size: 10px;
    vertical-align: middle;
}

.activity-table tbody tr {
    transition: background-color 160ms ease;
}

.activity-table tbody tr:hover {
    background: color-mix(in srgb, var(--surface-muted) 65%, transparent);
}

.activity-table tbody tr:last-child td {
    border-bottom: 0;
}

.activity-description-cell {
    width: 32%;
    min-width: 260px;
}

.activity-description {
    min-width: 0;
}

.activity-description strong {
    display: block;
    overflow: hidden;
    color: var(--text-primary);
    font-size: 10px;
    font-weight: 700;
    line-height: 1.45;
    text-overflow: ellipsis;
}

.activity-description span {
    display: block;
    margin-top: 3px;
    color: var(--text-muted);
    font-size: 8px;
}

.activity-actor {
    display: flex;
    align-items: center;
    gap: 8px;
}

.actor-avatar {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    background: var(--surface-soft);
    color: var(--text-secondary);
}

.actor-avatar.system {
    background: color-mix(in srgb, var(--success) 11%, var(--surface));
    color: var(--success);
}

.actor-copy {
    min-width: 0;
}

.actor-copy strong,
.actor-copy small {
    display: block;
}

.actor-copy strong {
    overflow: hidden;
    color: var(--text-primary);
    font-size: 10px;
    font-weight: 700;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.actor-copy small {
    max-width: 150px;
    margin-top: 2px;
    overflow: hidden;
    color: var(--text-muted);
    font-size: 8px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.activity-badge {
    display: inline-flex;
    align-items: center;
    min-height: 20px;
    padding: 0 7px;
    border-radius: 999px;
    font-size: 8px;
    font-weight: 750;
    white-space: nowrap;
}

.activity-badge.module {
    background: color-mix(in srgb, var(--primary) 9%, var(--surface));
    color: var(--primary);
}

.activity-badge.action {
    background: var(--surface-muted);
    color: var(--text-secondary);
}

.activity-ip {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    color: var(--text-secondary);
    font-size: 9px;
}

.activity-time strong,
.activity-time small {
    display: block;
}

.activity-time strong {
    color: var(--text-secondary);
    font-size: 9px;
    font-weight: 650;
    white-space: nowrap;
}

.activity-time small {
    margin-top: 2px;
    color: var(--text-muted);
    font-size: 8px;
    white-space: nowrap;
}

.activity-action-column {
    width: 52px;
    text-align: right !important;
}

.activity-view-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface);
    color: var(--text-secondary);
    cursor: pointer;
    transition:
        transform 180ms ease,
        border-color 180ms ease,
        color 180ms ease,
        background-color 180ms ease;
}

.activity-view-btn:hover {
    border-color: color-mix(in srgb, var(--primary) 35%, var(--border));
    background: color-mix(in srgb, var(--primary) 7%, var(--surface));
    color: var(--primary);
    transform: translateY(-1px);
}

/*
|--------------------------------------------------------------------------
| Loading / Empty
|--------------------------------------------------------------------------
*/

.activity-loading {
    display: flex;
    min-height: 260px;
    align-items: center;
    justify-content: center;
    gap: 9px;
    color: var(--text-secondary);
    font-size: 11px;
}

.loading-spinner {
    display: inline-block;
    width: 16px;
    height: 16px;
    border: 2px solid color-mix(in srgb, var(--primary) 20%, transparent);
    border-top-color: var(--primary);
    border-radius: 50%;
    animation: activity-spin 750ms linear infinite;
}

.activity-empty {
    display: grid;
    justify-items: center;
    min-height: 300px;
    padding: 40px;
    text-align: center;
}

.activity-empty-icon {
    width: 52px;
    height: 52px;
    margin-bottom: 11px;
    border-radius: 14px;
    background: var(--surface-muted);
    color: var(--text-secondary);
}

.activity-empty h3 {
    margin: 0;
    color: var(--text-primary);
    font-size: 14px;
}

.activity-empty p {
    max-width: 400px;
    margin: 5px 0 13px;
    color: var(--text-secondary);
    font-size: 10px;
    line-height: 1.5;
}

/*
|--------------------------------------------------------------------------
| Pagination
|--------------------------------------------------------------------------
*/

.activity-table-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 11px 14px;
    border-top: 1px solid var(--border);
    background: var(--surface-muted);
}

.activity-page-summary {
    color: var(--text-muted);
    font-size: 9px;
}

.activity-page-summary strong {
    color: var(--text-secondary);
}

.activity-pagination {
    display: flex;
    align-items: center;
    gap: 4px;
}

.pagination-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 29px;
    height: 29px;
    padding: 0 7px;
    border: 1px solid var(--border);
    border-radius: 7px;
    background: var(--surface);
    color: var(--text-secondary);
    font-size: 9px;
    cursor: pointer;
    transition:
        border-color 180ms ease,
        background-color 180ms ease,
        color 180ms ease;
}

.pagination-btn:hover:not(:disabled) {
    border-color: var(--border-strong);
    color: var(--text-primary);
}

.pagination-btn.active {
    border-color: var(--primary);
    background: var(--primary);
    color: #fff;
}

.pagination-btn:disabled {
    cursor: not-allowed;
    opacity: 0.4;
}

.pagination-size {
    height: 29px;
    padding: 0 8px;
    border: 1px solid var(--border);
    border-radius: 7px;
    outline: 0;
    background: var(--surface);
    color: var(--text-secondary);
    font-size: 9px;
}

/*
|--------------------------------------------------------------------------
| Footer
|--------------------------------------------------------------------------
*/

.activity-footer {
    justify-content: space-between;
    gap: 12px;
    padding: 9px 2px 0;
    color: var(--text-muted);
    font-size: 9px;
}

.footer-status-dot {
    display: inline-block;
    width: 6px;
    height: 6px;
    margin-right: 5px;
    border-radius: 50%;
    background: var(--success);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--success) 10%, transparent);
}

/*
|--------------------------------------------------------------------------
| Modal
|--------------------------------------------------------------------------
*/

.modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 12000;
    display: grid;
    place-items: center;
    padding: 20px;
    background: rgb(7 17 29 / 62%);
    backdrop-filter: blur(6px);
}

.activity-modal {
    width: min(860px, 100%);
    max-height: min(90dvh, 920px);
    min-height: 0;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: 15px;
    background: var(--surface);
    box-shadow: 0 24px 70px rgb(11 27 44 / 20%);
}

.activity-modal-header {
    flex: 0 0 auto;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 15px;
    padding: 18px;
    border-bottom: 1px solid var(--border);
}

.modal-kicker {
    display: block;
    margin-bottom: 4px;
    color: var(--primary);
    font-size: 8px;
    font-weight: 750;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.activity-modal-header h2 {
    margin: 0;
    color: var(--text-primary);
    font-size: 17px;
}

.activity-modal-header p {
    margin: 4px 0 0;
    color: var(--text-secondary);
    font-size: 10px;
}

.icon-only-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 31px;
    height: 31px;
    padding: 0;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface);
    color: var(--text-secondary);
    cursor: pointer;
    transition:
        transform 180ms ease,
        border-color 180ms ease,
        color 180ms ease;
}

.icon-only-btn:hover {
    border-color: var(--border-strong);
    color: var(--text-primary);
    transform: translateY(-1px);
}

.activity-modal-body {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    scrollbar-gutter: stable;
    display: grid;
    gap: 16px;
    padding: 18px;
}

.activity-detail-hero {
    display: flex;
    align-items: flex-start;
    gap: 11px;
}

.activity-detail-avatar {
    width: 46px;
    height: 46px;
    border-radius: 12px;
    background: var(--surface-muted);
    color: var(--text-secondary);
}

.activity-detail-avatar.system {
    background: color-mix(in srgb, var(--success) 12%, var(--surface));
    color: var(--success);
}

.activity-detail-title-row {
    flex-wrap: wrap;
    gap: 7px;
}

.activity-detail-title-row h3 {
    margin: 0;
    color: var(--text-primary);
    font-size: 14px;
    line-height: 1.4;
}

.activity-detail-hero p {
    margin: 5px 0 0;
    color: var(--text-secondary);
    font-size: 9px;
}

.activity-detail-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
}

.activity-detail-grid article {
    min-width: 0;
    padding: 11px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface-muted);
}

.activity-detail-grid span,
.activity-detail-grid strong,
.activity-detail-grid small {
    display: block;
}

.activity-detail-grid span {
    color: var(--text-muted);
    font-size: 8px;
}

.activity-detail-grid strong {
    margin-top: 4px;
    overflow: hidden;
    color: var(--text-primary);
    font-size: 10px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.activity-detail-grid small {
    margin-top: 3px;
    overflow: hidden;
    color: var(--text-muted);
    font-size: 8px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.mono {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
}

.request-id {
    font-size: 8px !important;
}

.snapshot-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}

.snapshot-card {
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface-muted);
}

.snapshot-card header {
    padding: 10px 11px;
    border-bottom: 1px solid var(--border);
}

.snapshot-card header span,
.snapshot-card header strong {
    display: block;
}

.snapshot-card header span {
    color: var(--text-muted);
    font-size: 8px;
}

.snapshot-card header strong {
    margin-top: 2px;
    color: var(--text-primary);
    font-size: 10px;
}

.snapshot-card pre {
    max-height: 220px;
    margin: 0;
    overflow: auto;
    padding: 11px;
    color: var(--text-secondary);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 8px;
    line-height: 1.55;
    white-space: pre-wrap;
    word-break: break-word;
}

.activity-user-agent {
    padding: 10px 11px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface-muted);
}

.activity-user-agent span {
    display: block;
    margin-bottom: 5px;
    color: var(--text-muted);
    font-size: 8px;
}

.activity-user-agent code {
    display: block;
    overflow: auto;
    color: var(--text-secondary);
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 8px;
    line-height: 1.5;
}

.activity-modal-footer {
    flex: 0 0 auto;
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 12px 18px;
    border-top: 1px solid var(--border);
    background: var(--surface-muted);
    color: var(--text-muted);
    font-size: 9px;
}

.ui-glyph {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 1em;
    line-height: 1;
    font-weight: 750;
}

/*
|--------------------------------------------------------------------------
| Transitions
|--------------------------------------------------------------------------
*/

.message-enter-active,
.message-leave-active {
    transition:
        opacity 180ms ease,
        transform 180ms ease;
}

.message-enter-from,
.message-leave-to {
    opacity: 0;
    transform: translateY(-5px);
}

.modal-enter-active,
.modal-leave-active {
    transition: opacity 200ms ease;
}

.modal-enter-active .activity-modal,
.modal-leave-active .activity-modal {
    transition:
        transform 240ms cubic-bezier(0.22, 1, 0.36, 1),
        opacity 200ms ease;
}

.modal-enter-from,
.modal-leave-to {
    opacity: 0;
}

.modal-enter-from .activity-modal,
.modal-leave-to .activity-modal {
    opacity: 0;
    transform: translateY(10px) scale(0.985);
}

/*
|--------------------------------------------------------------------------
| Utility
|--------------------------------------------------------------------------
*/

.sr-only {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}

.is-spinning {
    display: inline-block;
    animation: activity-spin 750ms linear infinite;
}

/*
|--------------------------------------------------------------------------
| Animations
|--------------------------------------------------------------------------
*/

@keyframes activity-enter {
    from {
        opacity: 0;
        transform: translateY(8px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes activity-spin {
    to {
        transform: rotate(360deg);
    }
}

/*
|--------------------------------------------------------------------------
| Focus
|--------------------------------------------------------------------------
*/

.activity-btn:focus-visible,
.activity-select:focus-visible,
.activity-view-btn:focus-visible,
.pagination-btn:focus-visible,
.pagination-size:focus-visible,
.icon-only-btn:focus-visible,
.toolbar-text-btn:focus-visible {
    outline: 2px solid color-mix(in srgb, var(--primary) 55%, transparent);
    outline-offset: 2px;
}

/*
|--------------------------------------------------------------------------
| Responsive
|--------------------------------------------------------------------------
*/

@media (max-width: 1100px) {
    .activity-toolbar {
        align-items: stretch;
        flex-direction: column;
    }

    .activity-search {
        width: 100%;
    }

    .activity-toolbar-actions {
        justify-content: flex-end;
    }

    .activity-detail-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 820px) {
    .activity-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .activity-header-actions {
        width: 100%;
    }

    .activity-header-actions .activity-btn {
        width: 100%;
    }

    .activity-table-footer {
        align-items: flex-start;
        flex-direction: column;
    }

    .activity-pagination {
        width: 100%;
        justify-content: center;
    }

    .pagination-size {
        width: 100%;
    }
}

@media (max-width: 700px) {
    .activity-stat-grid {
        grid-template-columns: 1fr;
    }

    .activity-toolbar-actions {
        align-items: stretch;
        flex-direction: column;
    }

    .activity-select,
    .activity-toolbar-actions .activity-btn {
        width: 100%;
    }

    .activity-table-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .activity-detail-grid,
    .snapshot-grid {
        grid-template-columns: 1fr;
    }

    .activity-modal {
        max-height: calc(100vh - 24px);
    }

    .modal-backdrop {
        padding: 12px;
    }
}

@media (max-width: 560px) {
    .activity-page {
        padding: 16px 12px 24px;
    }

    .activity-footer {
        align-items: flex-start;
        flex-direction: column;
    }

    .activity-modal-footer {
        align-items: flex-start;
        flex-direction: column;
    }

    .activity-modal-footer .activity-btn {
        width: 100%;
    }
}

/*
|--------------------------------------------------------------------------
| Reduced motion
|--------------------------------------------------------------------------
*/

@media (prefers-reduced-motion: reduce) {
    .activity-stat-card,
    .activity-table-card,
    .operation-message {
        animation: none;
    }

    *,
    *::before,
    *::after {
        scroll-behavior: auto !important;
        transition-duration: 0.01ms !important;
        animation-duration: 0.01ms !important;
    }
}


/* ==========================================================================
   Recent activity — premium audit register presentation
   Keeps the semantic table, record data, pagination and details actions.
   ========================================================================== */
.activity-page .activity-table-card {
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: 16px;
    background: var(--surface);
    box-shadow: 0 4px 16px rgb(15 23 42 / 4%);
}
.activity-page .activity-table-header {
    min-height: 76px;
    padding: 17px 20px;
    border-bottom: 1px solid var(--border);
}
.activity-page .activity-section-title {
    gap: 12px;
}
.activity-page .activity-section-icon {
    width: 40px;
    height: 40px;
    border-radius: 11px;
}
.activity-page .activity-table-header h2 {
    font-size: 15px;
    letter-spacing: -.025em;
}
.activity-page .activity-table-header p {
    margin-top: 4px;
    font-size: 10px;
}
.activity-page .activity-record-count {
    padding: 7px 11px;
    border: 1px solid color-mix(in srgb, var(--primary) 16%, var(--border));
    border-radius: 999px;
    background: color-mix(in srgb, var(--primary) 5%, var(--surface));
    color: var(--primary);
    font-size: 9px;
    font-weight: 750;
}
.activity-page .activity-table-wrap {
    padding: 0 14px 8px;
    overflow-x: auto;
}
.activity-page .activity-table {
    width: 100%;
    min-width: 920px;
    border-collapse: separate;
    border-spacing: 0 8px;
}
.activity-page .activity-table thead th {
    padding: 12px 12px 8px;
    border: 0;
    background: transparent;
    color: var(--text-muted);
    font-size: 8px;
    letter-spacing: .075em;
}
.activity-page .activity-table tbody tr {
    background: var(--surface);
    box-shadow: 0 1px 4px rgb(15 23 42 / 3%);
    transition: transform 160ms ease, box-shadow 160ms ease, background 160ms ease;
}
.activity-page .activity-table tbody tr:hover {
    background: color-mix(in srgb, var(--primary) 3%, var(--surface));
    box-shadow: 0 5px 14px rgb(15 23 42 / 6%);
    transform: translateY(-1px);
}
.activity-page .activity-table tbody td {
    padding: 14px 12px;
    border-top: 1px solid var(--border);
    border-bottom: 1px solid var(--border);
    color: var(--text-secondary);
    font-size: 10px;
}
.activity-page .activity-table tbody td:first-child {
    border-left: 1px solid var(--border);
    border-radius: 11px 0 0 11px;
}
.activity-page .activity-table tbody td:last-child {
    border-right: 1px solid var(--border);
    border-radius: 0 11px 11px 0;
}
.activity-page .activity-description-cell {
    width: 31%;
    min-width: 270px;
}
.activity-page .activity-description strong {
    display: -webkit-box;
    overflow: hidden;
    color: var(--text-primary);
    font-size: 10px;
    font-weight: 750;
    line-height: 1.5;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
}
.activity-page .activity-description span {
    margin-top: 5px;
    color: var(--text-muted);
    font-size: 9px;
}
.activity-page .activity-actor {
    gap: 9px;
}
.activity-page .actor-avatar {
    display: grid;
    width: 36px;
    height: 36px;
    flex: 0 0 auto;
    place-items: center;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface-muted);
}
.activity-page .actor-avatar.system {
    border-color: color-mix(in srgb, var(--success) 20%, var(--border));
    background: color-mix(in srgb, var(--success) 8%, var(--surface));
}
.activity-page .actor-copy strong {
    color: var(--text-primary);
    font-size: 10px;
    font-weight: 750;
}
.activity-page .actor-copy small {
    margin-top: 3px;
    font-size: 8px;
}
.activity-page .activity-badge {
    display: inline-flex;
    align-items: center;
    min-height: 25px;
    padding: 4px 9px;
    border-radius: 7px;
    font-size: 8px;
    font-weight: 750;
    white-space: nowrap;
}
.activity-page .activity-ip {
    display: inline-block;
    padding: 5px 8px;
    border: 1px solid var(--border);
    border-radius: 7px;
    background: var(--surface-muted);
    font-size: 9px;
    font-variant-numeric: tabular-nums;
}
.activity-page .activity-time strong {
    color: var(--text-primary);
    font-size: 9px;
    font-weight: 700;
}
.activity-page .activity-time small {
    margin-top: 4px;
    font-size: 8px;
}
.activity-page .activity-view-btn {
    width: 34px;
    height: 34px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface);
    color: var(--text-secondary);
    transition: border-color 160ms ease, background 160ms ease, color 160ms ease;
}
.activity-page .activity-view-btn:hover {
    border-color: color-mix(in srgb, var(--primary) 35%, var(--border));
    background: color-mix(in srgb, var(--primary) 8%, var(--surface));
    color: var(--primary);
}
.activity-page .activity-table-footer {
    padding: 14px 18px;
    border-top: 1px solid var(--border);
    background: color-mix(in srgb, var(--surface-muted) 45%, var(--surface));
}
.activity-page .activity-table-wrap::-webkit-scrollbar {
    height: 9px;
}
.activity-page .activity-table-wrap::-webkit-scrollbar-thumb {
    border: 2px solid var(--surface);
    border-radius: 99px;
    background: color-mix(in srgb, var(--text-muted) 32%, transparent);
}
@media (max-width: 700px) {
    .activity-page .activity-table-header {
        padding: 14px;
    }
    .activity-page .activity-table-wrap {
        padding-right: 10px;
        padding-left: 10px;
    }
}


:global(.swal2-container) { z-index: 32000 !important; }
:global(.swal2-container.swal2-top-end) { padding: max(14px, env(safe-area-inset-top)) max(14px, env(safe-area-inset-right)) 14px 14px !important; }
:global(.madina-team-users-toast) { width: min(420px, calc(100vw - 28px)) !important; border: 1px solid #e4eaf0 !important; border-radius: 14px !important; box-shadow: 0 16px 42px rgba(15,23,42,.20) !important; padding: 13px 16px !important; }
:global(.madina-team-users-toast .swal2-title) { margin: 0 !important; color: #172033 !important; font-size: 13px !important; font-weight: 650 !important; line-height: 1.5 !important; text-align: left !important; }
@media (max-width: 640px) {
  .modal-backdrop { padding: 10px; }
  .activity-modal { width: 100%; max-height: calc(100dvh - 20px); border-radius: 14px; }
  .activity-modal-header, .activity-modal-body, .activity-modal-footer { padding-left: 16px; padding-right: 16px; }
}

/* Activity details modal refinement */
.activity-modal {
    width: min(1080px, calc(100vw - 48px));
    max-height: min(92dvh, 960px);
    display: grid;
    grid-template-rows: auto minmax(0, 1fr) auto;
    overflow: hidden;
    border: 1px solid rgba(203, 213, 225, .78);
    border-radius: 22px;
    box-shadow: 0 28px 90px rgba(15, 23, 42, .24);
}
.activity-modal-header {
    position: relative;
    z-index: 2;
    background: var(--surface, #fff);
    border-bottom: 1px solid var(--border, #e5eaf0);
}
.activity-modal-body {
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    scrollbar-gutter: stable;
}
.activity-modal-footer {
    position: relative;
    z-index: 2;
    background: var(--surface, #fff);
    border-top: 1px solid var(--border, #e5eaf0);
}
:global(.madina-team-users-toast) {
    width: min(420px, calc(100vw - 28px)) !important;
    padding: 14px 16px !important;
    border: 1px solid #dce9e3 !important;
    border-radius: 14px !important;
    box-shadow: 0 18px 48px rgba(15, 23, 42, .16) !important;
    font-family: inherit !important;
}
:global(.madina-team-users-toast .swal2-title) { color: #172b25 !important; font-size: 13px !important; font-weight: 650 !important; }
@media (max-width: 720px) {
    .activity-modal { width: calc(100vw - 20px); max-height: calc(100dvh - 20px); border-radius: 16px; }
}


/* --------------------------------------------------------------------------
   Madina Scale · Activity Log visual refresh
   Keeps the existing API, filtering, export and audit-detail behaviour intact.
   -------------------------------------------------------------------------- */
.activity-page {
    --activity-ink: #172b25;
    --activity-muted: #718078;
    --activity-line: #e7eee9;
    --activity-soft: #f7faf8;
    --activity-green: #0b9870;
    --activity-green-dark: #087a5b;
    --activity-shadow: 0 12px 34px rgba(20, 47, 36, .055);
    width: 100%;
    max-width: 100%;
    color: var(--activity-ink);
}
.activity-header {
    align-items: flex-end;
    gap: 22px;
    margin-bottom: 22px;
}
.activity-breadcrumb {
    color: #89958e;
    font-size: 11px;
    font-weight: 650;
    letter-spacing: .025em;
}
.activity-breadcrumb .is-current { color: #3c594c; }
.activity-title-row { gap: 14px; align-items: center; }
.activity-title-icon {
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    flex: 0 0 48px;
    color: var(--activity-green);
    background: linear-gradient(145deg, #eaf8f2, #f4fbf7);
    border: 1px solid #d6eee2;
    border-radius: 15px;
    box-shadow: inset 0 1px 0 rgba(255,255,255,.9);
}
.activity-title-row h1 {
    color: var(--activity-ink);
    font-size: clamp(22px, 2vw, 27px);
    font-weight: 760;
    letter-spacing: -.045em;
}
.activity-title-row p {
    max-width: 650px;
    margin-top: 5px;
    color: var(--activity-muted);
    font-size: 12px;
    line-height: 1.65;
}
.activity-header-actions { gap: 9px; }
.activity-btn {
    min-height: 39px;
    padding: 0 14px;
    border: 1px solid #dfe8e2;
    border-radius: 10px;
    color: #40564a;
    background: #fff;
    font-size: 11px;
    font-weight: 700;
    transition: border-color .18s ease, background .18s ease, box-shadow .18s ease, transform .18s ease;
}
.activity-btn:hover:not(:disabled) {
    border-color: #b8d9c8;
    background: #f7fbf8;
    box-shadow: 0 4px 12px rgba(20, 70, 48, .07);
    transform: translateY(-1px);
}
.activity-btn:focus-visible,
.activity-view-btn:focus-visible,
.pagination-btn:focus-visible,
.toolbar-text-btn:focus-visible {
    outline: 3px solid rgba(11, 152, 112, .2);
    outline-offset: 2px;
}
.activity-btn-primary {
    color: #fff;
    border-color: var(--activity-green);
    background: linear-gradient(135deg, #0b9b72, #07845f);
    box-shadow: 0 5px 12px rgba(11, 152, 112, .14);
}
.activity-btn-primary:hover:not(:disabled) {
    color: #fff;
    border-color: var(--activity-green-dark);
    background: linear-gradient(135deg, #078b66, #066f52);
}
.activity-stat-grid { gap: 14px; margin-bottom: 16px; }
.activity-stat-card {
    position: relative;
    min-height: 112px;
    overflow: hidden;
    display: flex;
    align-items: flex-start;
    gap: 13px;
    padding: 18px 19px;
    border: 1px solid var(--activity-line);
    border-radius: 15px;
    background: linear-gradient(145deg, #fff 0%, #fcfefd 100%);
    box-shadow: var(--activity-shadow);
    transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
}
.activity-stat-card::after {
    content: '';
    position: absolute;
    right: -28px;
    bottom: -40px;
    width: 104px;
    height: 104px;
    border-radius: 50%;
    background: rgba(11, 152, 112, .035);
    pointer-events: none;
}
.activity-stat-card:hover {
    transform: translateY(-2px);
    border-color: #d6e8dd;
    box-shadow: 0 16px 34px rgba(20, 47, 36, .085);
}
.activity-stat-icon {
    width: 39px;
    height: 39px;
    flex: 0 0 39px;
    display: grid;
    place-items: center;
    border-radius: 12px;
}
.activity-stat-icon.green { color: #07845f; background: #e9f7f0; }
.activity-stat-icon.blue { color: #3679bd; background: #edf5fd; }
.activity-stat-icon.purple { color: #8061ba; background: #f3effb; }
.activity-stat-content { min-width: 0; display: flex; flex-direction: column; gap: 5px; }
.activity-stat-content > span {
    color: #718078;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .045em;
    text-transform: uppercase;
}
.activity-stat-content strong {
    color: #1b3328;
    font-size: 23px;
    line-height: 1.15;
    font-weight: 760;
    letter-spacing: -.04em;
}
.activity-stat-content small { color: #8a968f; font-size: 10px; }
.activity-toolbar-card,
.activity-table-card {
    border: 1px solid var(--activity-line);
    border-radius: 15px;
    background: #fff;
    box-shadow: var(--activity-shadow);
}
.activity-toolbar-card { margin-bottom: 16px; padding: 15px 16px 12px; }
.activity-toolbar { align-items: center; gap: 12px; }
.activity-search {
    min-width: 220px;
    min-height: 40px;
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 0 12px;
    color: #829088;
    border: 1px solid #e3ebe5;
    border-radius: 10px;
    background: #fbfdfb;
    transition: border-color .18s ease, box-shadow .18s ease, background .18s ease;
}
.activity-search:focus-within {
    border-color: #8ccbb0;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(11, 152, 112, .09);
}
.activity-search input {
    min-width: 0;
    width: 100%;
    color: #253b30;
    background: transparent;
    border: 0;
    outline: 0;
    font-size: 11px;
}
.activity-search input::placeholder { color: #9aa69f; }
.activity-toolbar-actions { gap: 8px; }
.activity-select {
    min-height: 39px;
    min-width: 112px;
    padding: 0 10px;
    color: #52645a;
    border: 1px solid #e2eae4;
    border-radius: 9px;
    background-color: #fff;
    font-size: 10px;
    font-weight: 600;
    outline: 0;
    transition: border-color .18s ease, box-shadow .18s ease;
}
.activity-select:focus {
    border-color: #8ccbb0;
    box-shadow: 0 0 0 3px rgba(11, 152, 112, .09);
}
.activity-toolbar-meta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 11px;
    padding-top: 10px;
    border-top: 1px solid #f0f4f1;
    color: #89968e;
    font-size: 10px;
    font-weight: 600;
}
.toolbar-text-btn {
    padding: 3px 0;
    color: #07845f;
    font-size: 10px;
    font-weight: 750;
}
.activity-table-card { overflow: hidden; }
.activity-table-header {
    min-height: 74px;
    padding: 16px 19px;
    border-bottom: 1px solid #edf2ee;
}
.activity-section-title { gap: 11px; }
.activity-section-icon {
    width: 37px;
    height: 37px;
    display: grid;
    place-items: center;
    color: #07845f;
    border: 1px solid #dcefe4;
    border-radius: 11px;
    background: #eff9f3;
}
.activity-section-title h2 {
    color: #20382c;
    font-size: 13px;
    font-weight: 760;
    letter-spacing: -.015em;
}
.activity-section-title p { margin-top: 3px; color: #89968e; font-size: 10px; }
.activity-record-count {
    padding: 6px 10px;
    color: #47705a;
    border: 1px solid #dcefe3;
    border-radius: 999px;
    background: #f1faf4;
    font-size: 10px;
    font-weight: 750;
}
.activity-table-wrap { width: 100%; overflow-x: auto; overscroll-behavior-inline: contain; }
.activity-table {
    width: 100%;
    min-width: 890px;
    border-collapse: separate;
    border-spacing: 0;
}
.activity-table thead th {
    height: 42px;
    padding: 0 14px;
    color: #87948c;
    border-bottom: 1px solid #eaf0eb;
    background: #f9fbf9;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .065em;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
}
.activity-table thead th:first-child,
.activity-table tbody td:first-child { padding-left: 20px; }
.activity-table tbody td {
    height: 67px;
    padding: 10px 14px;
    color: #42564a;
    border-bottom: 1px solid #f0f3f1;
    background: #fff;
    font-size: 10px;
    vertical-align: middle;
}
.activity-table tbody tr:last-child td { border-bottom: 0; }
.activity-table tbody tr { transition: background .15s ease; }
.activity-table tbody tr:hover td { background: #fbfefc; }
.activity-description { max-width: 280px; gap: 4px; }
.activity-description strong {
    display: block;
    color: #2b4034;
    font-size: 10px;
    font-weight: 700;
    line-height: 1.45;
}
.activity-description span { color: #94a098; font-size: 9px; }
.activity-actor { gap: 9px; min-width: 145px; }
.actor-avatar {
    width: 32px;
    height: 32px;
    flex: 0 0 32px;
    display: grid;
    place-items: center;
    color: #087e5c;
    border: 1px solid #dcefe4;
    border-radius: 10px;
    background: #eff9f3;
}
.actor-avatar.system { color: #64748b; border-color: #e5eaf0; background: #f3f6f9; }
.actor-copy strong { color: #30473a; font-size: 10px; font-weight: 700; }
.actor-copy small { color: #929e96; font-size: 9px; }
.activity-badge {
    display: inline-flex;
    align-items: center;
    min-height: 23px;
    padding: 0 8px;
    border: 1px solid #e5eee8;
    border-radius: 7px;
    background: #f8fbf9;
    color: #557063;
    font-size: 9px;
    font-weight: 750;
    white-space: nowrap;
}
.activity-badge.action { color: #53719a; border-color: #e1eaf5; background: #f5f8fc; }
.activity-ip { color: #65766b; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 9px; white-space: nowrap; }
.activity-time { gap: 3px; white-space: nowrap; }
.activity-time strong { color: #40564a; font-size: 10px; font-weight: 700; }
.activity-time small { color: #96a199; font-size: 9px; }
.activity-view-btn {
    width: 31px;
    height: 31px;
    display: grid;
    place-items: center;
    color: #5c7968;
    border: 1px solid #e1ebe4;
    border-radius: 9px;
    background: #fff;
    transition: color .16s ease, border-color .16s ease, background .16s ease;
}
.activity-view-btn:hover { color: #087e5c; border-color: #bfe2ce; background: #f0faf4; }
.activity-table-footer {
    min-height: 62px;
    padding: 11px 18px;
    border-top: 1px solid #edf2ee;
    background: #fcfdfc;
}
.activity-page-summary { color: #829087; font-size: 10px; }
.activity-page-summary strong { color: #40584a; font-weight: 750; }
.pagination-btn {
    width: 31px;
    height: 31px;
    color: #65766b;
    border: 1px solid #e2eae4;
    border-radius: 8px;
    background: #fff;
    font-size: 10px;
    font-weight: 700;
    transition: all .15s ease;
}
.pagination-btn:hover:not(:disabled) { color: #087e5c; border-color: #bfe2ce; background: #f2faf5; }
.pagination-btn.active { color: #fff; border-color: #0b9870; background: #0b9870; box-shadow: 0 3px 8px rgba(11,152,112,.16); }
.pagination-btn:disabled { opacity: .38; cursor: not-allowed; }
.pagination-size {
    min-height: 32px;
    padding: 0 9px;
    color: #65766b;
    border: 1px solid #e2eae4;
    border-radius: 8px;
    background: #fff;
    font-size: 9px;
    font-weight: 650;
}
.activity-loading,
.activity-empty { padding: 54px 20px; color: #829087; }
.activity-empty-icon {
    width: 52px;
    height: 52px;
    display: grid;
    place-items: center;
    color: #0b9870;
    border: 1px solid #dcefe4;
    border-radius: 16px;
    background: #f0faf4;
}
.activity-empty h3 { margin-top: 13px; color: #294235; font-size: 14px; font-weight: 750; }
.activity-empty p { max-width: 360px; margin: 5px auto 15px; color: #8a968f; font-size: 10px; line-height: 1.6; }
.activity-footer {
    margin-top: 13px;
    padding: 0 3px;
    color: #89968e;
    font-size: 9px;
}
.activity-footer > div { color: #668071; font-weight: 650; }
.footer-status-dot { width: 7px; height: 7px; background: #0b9870; box-shadow: 0 0 0 3px rgba(11,152,112,.1); }

/* Details dialog */
.modal-backdrop {
    padding: 22px;
    background: rgba(12, 25, 19, .48);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
}
.activity-modal {
    width: min(820px, calc(100vw - 36px));
    max-height: min(88dvh, 900px);
    overflow: hidden;
    border: 1px solid rgba(224, 237, 228, .9);
    border-radius: 19px;
    background: #fff;
    box-shadow: 0 28px 90px rgba(9, 31, 20, .25);
}
.activity-modal-header {
    min-height: 91px;
    padding: 20px 23px;
    border-bottom: 1px solid #eaf0eb;
    background: linear-gradient(135deg, #fff 0%, #f8fcf9 100%);
}
.modal-kicker {
    display: inline-flex;
    margin-bottom: 5px;
    color: #0b9870;
    font-size: 9px;
    font-weight: 850;
    letter-spacing: .09em;
    text-transform: uppercase;
}
.activity-modal-header h2 { color: #1b3327; font-size: 18px; font-weight: 780; letter-spacing: -.035em; }
.activity-modal-header p { margin-top: 4px; color: #89968e; font-size: 10px; }
.icon-only-btn {
    width: 35px;
    height: 35px;
    color: #68796e;
    border: 1px solid #e1eae3;
    border-radius: 10px;
    background: #fff;
    transition: all .16s ease;
}
.icon-only-btn:hover { color: #087e5c; border-color: #bfe2ce; background: #f2faf5; }
.activity-modal-body {
    max-height: calc(min(88dvh, 900px) - 155px);
    padding: 20px 23px;
    background: #fff;
}
.activity-detail-hero {
    gap: 13px;
    padding: 15px;
    border: 1px solid #e4eee7;
    border-radius: 13px;
    background: linear-gradient(135deg, #f8fcf9, #fff);
}
.activity-detail-avatar {
    width: 43px;
    height: 43px;
    flex: 0 0 43px;
    display: grid;
    place-items: center;
    color: #087e5c;
    border: 1px solid #d7eee0;
    border-radius: 13px;
    background: #eaf8f0;
}
.activity-detail-avatar.system { color: #64748b; border-color: #e2e8f0; background: #f1f5f9; }
.activity-detail-title-row { align-items: center; gap: 9px; }
.activity-detail-title-row h3 { color: #263d30; font-size: 12px; font-weight: 750; line-height: 1.5; }
.activity-detail-hero p { margin-top: 5px; color: #87948c; font-size: 10px; }
.activity-detail-grid { gap: 10px; margin-top: 15px; }
.activity-detail-grid article {
    min-width: 0;
    padding: 13px 14px;
    border: 1px solid #e8efea;
    border-radius: 11px;
    background: #fff;
}
.activity-detail-grid article > span { color: #89968e; font-size: 9px; font-weight: 750; letter-spacing: .04em; text-transform: uppercase; }
.activity-detail-grid article strong { display: block; margin-top: 6px; color: #30483a; font-size: 11px; font-weight: 750; overflow-wrap: anywhere; }
.activity-detail-grid article small { display: block; margin-top: 4px; color: #91a097; font-size: 9px; overflow-wrap: anywhere; }
.activity-detail-grid .mono,
.activity-detail-grid .request-id { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 10px; }
.snapshot-grid { gap: 12px; margin-top: 15px; }
.snapshot-card {
    min-width: 0;
    overflow: hidden;
    border: 1px solid #e4ece6;
    border-radius: 12px;
    background: #fbfdfb;
}
.snapshot-card header { padding: 11px 13px; border-bottom: 1px solid #e8efea; background: #f7faf8; }
.snapshot-card header span { color: #0b9870; font-size: 8px; font-weight: 850; letter-spacing: .08em; text-transform: uppercase; }
.snapshot-card header strong { display: block; margin-top: 3px; color: #40564a; font-size: 10px; }
.snapshot-card pre {
    max-height: 240px;
    overflow: auto;
    padding: 13px;
    color: #46594d;
    background: #fbfdfb;
    font-size: 9px;
    line-height: 1.65;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}
.activity-user-agent {
    display: grid;
    gap: 7px;
    margin-top: 14px;
    padding: 13px;
    border: 1px solid #e8efea;
    border-radius: 11px;
    background: #fbfdfb;
}
.activity-user-agent > span { color: #89968e; font-size: 9px; font-weight: 750; text-transform: uppercase; }
.activity-user-agent code { color: #52675a; font-size: 9px; line-height: 1.6; overflow-wrap: anywhere; white-space: pre-wrap; }
.activity-modal-footer {
    min-height: 64px;
    padding: 12px 22px;
    border-top: 1px solid #eaf0eb;
    background: #fcfdfc;
}
.activity-modal-footer > div { color: #718078; font-size: 10px; font-weight: 650; }
.modal-enter-active, .modal-leave-active { transition: opacity .2s ease; }
.modal-enter-active .activity-modal, .modal-leave-active .activity-modal { transition: transform .2s ease, opacity .2s ease; }
.modal-enter-from, .modal-leave-to { opacity: 0; }
.modal-enter-from .activity-modal, .modal-leave-to .activity-modal { opacity: 0; transform: translateY(10px) scale(.99); }

@media (max-width: 1080px) {
    .activity-toolbar { align-items: stretch; flex-direction: column; }
    .activity-search { width: 100%; }
    .activity-toolbar-actions { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .activity-toolbar-actions .activity-btn { justify-content: center; }
}
@media (max-width: 720px) {
    .activity-header { align-items: stretch; flex-direction: column; }
    .activity-header-actions { width: 100%; }
    .activity-header-actions .activity-btn { flex: 1; justify-content: center; }
    .activity-stat-grid { grid-template-columns: 1fr; }
    .activity-stat-card { min-height: 88px; padding: 14px; }
    .activity-toolbar-card { padding: 12px; }
    .activity-toolbar-actions { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .activity-toolbar-actions .activity-select { min-width: 0; width: 100%; }
    .activity-toolbar-actions .activity-btn { width: 100%; }
    .activity-table-header { padding: 13px; }
    .activity-table-footer { align-items: flex-start; flex-direction: column; gap: 10px; }
    .activity-pagination { flex-wrap: wrap; }
    .activity-modal { width: calc(100vw - 18px); max-height: calc(100dvh - 18px); border-radius: 15px; }
    .activity-modal-header { padding: 16px; }
    .activity-modal-body { max-height: calc(100dvh - 150px); padding: 14px; }
    .activity-detail-grid { grid-template-columns: 1fr; }
    .activity-detail-title-row { align-items: flex-start; flex-direction: column; }
    .activity-modal-footer { padding: 11px 15px; }
}
@media (prefers-reduced-motion: reduce) {
    .activity-page *, .activity-page *::before, .activity-page *::after,
    .activity-modal, .activity-modal * { transition-duration: .01ms !important; animation-duration: .01ms !important; }
}



/* Recent activity: readable audit register */
.activity-page .activity-register-card { overflow: hidden; border: 1px solid #e6eee9; border-radius: 18px; background: #fff; box-shadow: 0 5px 22px rgba(22, 54, 38, .045); }
.activity-page .activity-register-header { min-height: 88px; padding: 20px 24px; align-items: center; border-bottom: 1px solid #edf2ee; }
.activity-page .activity-register-header h2 { color: #1c3026; font-size: 16px; font-weight: 780; letter-spacing: -.025em; }
.activity-page .activity-register-header p { max-width: 560px; margin-top: 5px; color: #7d8b82; font-size: 11px; line-height: 1.55; }
.activity-register-summary { display: inline-flex; align-items: center; gap: 7px; padding: 9px 13px; border: 1px solid #dcebe3; border-radius: 999px; background: #f7fbf8; color: #63756a; font-size: 10px; white-space: nowrap; }
.activity-register-summary strong { color: #07875e; font-size: 12px; }
.activity-live-dot { width: 7px; height: 7px; border-radius: 50%; background: #0da678; box-shadow: 0 0 0 3px #e1f5ec; }
.activity-register-guide { display: flex; flex-wrap: wrap; gap: 10px 22px; padding: 12px 24px; border-bottom: 1px solid #edf2ee; background: #fbfdfb; }
.activity-register-guide > span { display: inline-flex; align-items: center; gap: 7px; color: #75847a; font-size: 9px; font-weight: 600; }
.guide-dot { width: 7px; height: 7px; border-radius: 50%; background: #9aa8a0; }
.guide-dot.actor { background: #4b8b75; }.guide-dot.module { background: #66a99a; }.guide-dot.action { background: #d4a34e; }.guide-dot.time { background: #7d91b5; }
.activity-register-list { padding: 5px 20px 12px; }
.activity-record { display: grid; grid-template-columns: 34px minmax(0,1fr); gap: 10px; padding: 19px 4px 18px; border-bottom: 1px solid #edf1ee; }
.activity-record:last-child { border-bottom: 0; }
.activity-record-rail { position: relative; display: flex; justify-content: center; }
.activity-record-marker { position: relative; z-index: 1; display: grid; place-items: center; width: 32px; height: 32px; border: 1px solid #d6e9df; border-radius: 11px; background: #eff8f3; color: #168760; }
.activity-record-marker.system { border-color: #dce5ef; background: #f2f6fb; color: #657d9c; }
.activity-record-line { position: absolute; top: 39px; bottom: -20px; width: 1px; background: #e7eee9; }
.activity-record:last-child .activity-record-line { display: none; }
.activity-record-main { min-width: 0; }
.activity-record-topline { display: flex; align-items: flex-start; justify-content: space-between; gap: 18px; }
.activity-record-heading { min-width: 0; }
.activity-record-eyebrow { display: block; margin: 0 0 5px; color: #15936b; font-size: 9px; font-weight: 800; letter-spacing: .055em; text-transform: uppercase; }
.activity-record-heading h3 { margin: 0; color: #26352d; font-size: 12px; font-weight: 720; line-height: 1.65; overflow-wrap: anywhere; }
.activity-record-subject { display: inline-flex; align-items: center; gap: 5px; margin: 5px 0 0; color: #87948b; font-size: 10px; }
.activity-record-details { display: inline-flex; flex: 0 0 auto; align-items: center; gap: 5px; padding: 8px 10px; border: 1px solid #e2ebe5; border-radius: 9px; background: #fff; color: #4e7661; font-size: 10px; font-weight: 700; cursor: pointer; transition: .18s ease; }
.activity-record-details:hover { border-color: #b8d9c7; background: #f4faf6; color: #087c55; }
.activity-record-facts { display: grid; grid-template-columns: minmax(170px,1.35fr) repeat(3,minmax(115px,1fr)); gap: 10px; margin-top: 15px; padding: 12px; border: 1px solid #edf2ee; border-radius: 12px; background: #fbfdfb; }
.activity-fact { display: flex; min-width: 0; align-items: flex-start; gap: 8px; }
.activity-fact-icon { display: grid; flex: 0 0 auto; place-items: center; width: 27px; height: 27px; border: 1px solid #e2ebe5; border-radius: 8px; background: #fff; color: #668273; }
.activity-fact-icon.module { color: #328b7a; }.activity-fact-icon.action { color: #b17c29; }.activity-fact-icon.time { color: #7187aa; }
.activity-fact > div { display: grid; min-width: 0; gap: 3px; }
.activity-fact small { color: #96a198; font-size: 8px; font-weight: 750; letter-spacing: .055em; text-transform: uppercase; }
.activity-fact strong { color: #35483c; font-size: 10px; font-weight: 730; line-height: 1.4; overflow-wrap: anywhere; }
.activity-fact > div > span { color: #97a198; font-size: 9px; overflow-wrap: anywhere; }
.activity-record-foot { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 17px; margin-top: 11px; }
.activity-foot-item { display: inline-flex; align-items: center; gap: 5px; color: #98a39b; font-size: 9px; }
.activity-foot-item strong { color: #728078; font-weight: 650; overflow-wrap: anywhere; }
.activity-record-id { margin-left: auto; color: #a0aaa3; font-size: 9px; font-variant-numeric: tabular-nums; }
@media (max-width: 980px) { .activity-record-facts { grid-template-columns: repeat(2,minmax(0,1fr)); } }
@media (max-width: 640px) {
 .activity-page .activity-register-header { align-items: flex-start; flex-direction: column; gap: 12px; padding: 16px; }
 .activity-register-guide { gap: 8px 13px; padding: 11px 16px; }
 .activity-register-list { padding: 3px 12px 8px; }
 .activity-record { grid-template-columns: 27px minmax(0,1fr); gap: 7px; padding: 15px 0; }
 .activity-record-marker { width: 27px; height: 27px; border-radius: 9px; }
 .activity-record-line { top: 34px; }
 .activity-record-topline { flex-direction: column; gap: 9px; }
 .activity-record-details { align-self: flex-start; }
 .activity-record-facts { grid-template-columns: 1fr 1fr; gap: 12px 8px; padding: 10px; }
 .activity-record-id { width: 100%; margin-left: 0; }
}
@media (max-width: 390px) { .activity-record-facts { grid-template-columns: 1fr; } }

</style>
