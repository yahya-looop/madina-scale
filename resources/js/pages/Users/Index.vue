<script setup lang="ts">
import { computed, defineComponent, h, onMounted, ref , watch} from 'vue';
import Swal from 'sweetalert2';
import { Head, router } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
const teamUsersToast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 4500,
    timerProgressBar: true,
    customClass: { popup: 'madina-team-users-toast' },
});

interface Role {
    id: number;
    name: string;
    slug: string;
    isSystem: boolean;
    isActive: boolean;
}
interface User {
    id: number;
    name: string;
    email: string;
    status: 'active' | 'inactive';
    roles?: Role[];
    last_login_at?: string | null;
    last_login_ip?: string | null;
    failed_login_attempts?: number;
    locked_until?: string | null;
    password_changed_at?: string | null;
    email_verified_at?: string | null;
    created_at?: string | null;
    updated_at?: string | null;
}
interface Capabilities {
    canCreate: boolean;
    canUpdate: boolean;
    canView: boolean;
    canDelete?: boolean;
    isDeveloper?: boolean;
}
interface Props {
    users?: User[];
    roles?: Role[];
    capabilities?: Capabilities;
    userName?: string;
    userEmail?: string;
}
/* Page-local icons avoid dependencies on shared icon names. */
type IconName =
    | 'users'
    | 'refresh'
    | 'plus'
    | 'check'
    | 'lock'
    | 'search'
    | 'close'
    | 'eye'
    | 'edit'
    | 'chevron-right'
    | 'developer'
    | 'trash';
const iconPaths: Record<IconName, ReturnType<typeof h>[]> = {
    users: [
        h('path', {
            d: 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2',
        }),
        h('circle', {
            cx: '9',
            cy: '7',
            r: '4',
        }),
        h('path', {
            d: 'M22 21v-2a4 4 0 0 0-3-3.87',
        }),
        h('path', {
            d: 'M16 3.13a4 4 0 0 1 0 7.75',
        }),
    ],
    refresh: [
        h('path', {
            d: 'M20 11a8.1 8.1 0 0 0-15.5-2',
        }),
        h('path', {
            d: 'M4 4v5h5',
        }),
        h('path', {
            d: 'M4 13a8.1 8.1 0 0 0 15.5 2',
        }),
        h('path', {
            d: 'M20 20v-5h-5',
        }),
    ],
    plus: [
        h('path', {
            d: 'M12 5v14',
        }),
        h('path', {
            d: 'M5 12h14',
        }),
    ],
    check: [
        h('path', {
            d: 'm5 12 4 4L19 6',
        }),
    ],
    lock: [
        h('rect', {
            x: '4',
            y: '10',
            width: '16',
            height: '11',
            rx: '2',
        }),
        h('path', {
            d: 'M8 10V7a4 4 0 0 1 8 0v3',
        }),
    ],
    search: [
        h('circle', {
            cx: '11',
            cy: '11',
            r: '7',
        }),
        h('path', {
            d: 'm20 20-4-4',
        }),
    ],
    close: [
        h('path', {
            d: 'm6 6 12 12',
        }),
        h('path', {
            d: 'm18 6-12 12',
        }),
    ],
    eye: [
        h('path', {
            d: 'M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z',
        }),
        h('circle', {
            cx: '12',
            cy: '12',
            r: '2.5',
        }),
    ],
    edit: [
        h('path', {
            d: 'M12 20h9',
        }),
        h('path', {
            d: 'M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z',
        }),
    ],
    'chevron-right': [
        h('path', {
            d: 'm9 18 6-6-6-6',
        }),
    ],
    trash: [
        h('path', { d: 'M3 6h18' }),
        h('path', { d: 'M8 6V4h8v2' }),
        h('path', { d: 'm19 6-1 14H6L5 6' }),
        h('path', { d: 'M10 11v5M14 11v5' }),
    ],
    developer: [
        h('path', {
            d: 'M8 3h8l3 3v15H5V3h3Z',
        }),
        h('path', {
            d: 'M8 3v5h8V3',
        }),
        h('path', {
            d: 'M9 13h6',
        }),
        h('path', {
            d: 'M9 16h4',
        }),
    ],
};
const AppIcon = defineComponent({
    name: 'UsersPageIcon',
    props: {
        name: {
            type: String as () => IconName,
            required: true,
        },
        size: {
            type: Number,
            default: 16,
        },
        strokeWidth: {
            type: Number,
            default: 1.8,
        },
    },
    setup(iconProps) {
        return () =>
            h(
                'svg',
                {
                    width: iconProps.size,
                    height: iconProps.size,
                    viewBox: '0 0 24 24',
                    fill: 'none',
                    stroke: 'currentColor',
                    'stroke-width': iconProps.strokeWidth,
                    'stroke-linecap': 'round',
                    'stroke-linejoin': 'round',
                    'aria-hidden': 'true',
                    focusable: 'false',
                },
                iconPaths[iconProps.name],
            );
    },
});
const props = withDefaults(defineProps<Props>(), {
    users: () => [],
    roles: () => [],
    capabilities: () => ({
        canCreate: false,
        canUpdate: false,
        canView: false,
        canDelete: false,
        isDeveloper: false,
    }),
    userName: '',
    userEmail: '',
});
const search = ref('');
const statusFilter = ref<'all' | 'active' | 'inactive'>('all');
const isLoading = ref(false);
const operationMessage = ref('');
const operationMessageType = ref<'success' | 'error'>('success');

watch(operationMessage, (message) => {
    if (!message) return;
    const icon = operationMessageType.value === 'error'
        ? 'error'
        : operationMessageType.value === 'success' ? 'success' : 'info';
    void teamUsersToast.fire({ icon, title: message });
});
const localUsers = ref<User[]>([...props.users]);
const filteredUsers = computed(() => {
    const query = search.value.trim().toLowerCase();
    return localUsers.value.filter((user) => {
        const searchable = [
            user.name,
            user.email,
            ...(user.roles ?? []).map((role) => role.name),
        ]
            .join(' ')
            .toLowerCase();
        const matchesSearch = query.length === 0 || searchable.includes(query);
        const matchesStatus =
            statusFilter.value === 'all' || user.status === statusFilter.value;
        return matchesSearch && matchesStatus;
    });
});
const totalUsers = computed(() => localUsers.value.length);
const activeUsers = computed(
    () => localUsers.value.filter((user) => user.status === 'active').length,
);
const inactiveUsers = computed(
    () => localUsers.value.filter((user) => user.status === 'inactive').length,
);
function initials(name: string): string {
    return (
        name
            .trim()
            .split(/\s+/)
            .slice(0, 2)
            .map((part) => part.charAt(0).toUpperCase())
            .join('') || '?'
    );
}
function formatDate(value?: string | null): string {
    if (!value) {
        return '—';
    }
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return '—';
    }
    return new Intl.DateTimeFormat(undefined, {
        year: 'numeric',
        month: 'short',
        day: '2-digit',
    }).format(date);
}
function formatLastLogin(value?: string | null): string {
    if (!value) {
        return 'Never';
    }
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return 'Never';
    }
    return new Intl.DateTimeFormat(undefined, {
        year: 'numeric',
        month: 'short',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    }).format(date);
}
function formatLastLoginIp(value?: string | null): string {
    return value ?? '';
}
/* Refresh current user data from the API. */
async function refreshUsers(): Promise<void> {
    isLoading.value = true;
    operationMessage.value = '';
    try {
        const response = await fetch('/api/v1/backend/users', {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            cache: 'no-store',
        });
        const payload = (await response.json()) as {
            data?: User[];
            message?: string;
        };
        if (!response.ok) {
            throw new Error(payload.message ?? 'Unable to load users.');
        }
        localUsers.value = Array.isArray(payload.data) ? payload.data : [];
        operationMessageType.value = 'success';
    } catch (error) {
        operationMessageType.value = 'error';
        operationMessage.value =
            error instanceof Error ? error.message : 'Unable to load users.';
    } finally {
        isLoading.value = false;
    }
}
function openCreate(): void {
    if (!props.capabilities.canCreate) {
        return;
    }
    router.visit('/backend/users/create');
}
function openUser(user: User): void {
    if (!props.capabilities.canView) {
        return;
    }
    router.visit(`/backend/users/${user.id}`);
}
function editUser(user: User): void {
    if (!props.capabilities.canUpdate) {
        return;
    }
    router.visit(`/backend/users/${user.id}/edit`);
}

async function deleteUser(user: User): Promise<void> {
    if (!props.capabilities.canDelete) return;

    const confirmation = await Swal.fire({
        icon: 'warning',
        title: 'Delete user account?',
        html: `<p style="margin:0;color:#64748b">You are about to permanently delete <strong>${user.name.replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c] ?? c))}</strong> and remove their role and location assignments.</p>`,
        showCancelButton: true,
        confirmButtonText: 'Yes, delete user',
        cancelButtonText: 'Keep user',
        reverseButtons: true,
        focusCancel: true,
        confirmButtonColor: '#b42318',
        cancelButtonColor: '#64748b',
    });

    if (!confirmation.isConfirmed) return;

    try {
        const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const response = await fetch(`/api/v1/backend/users/${user.id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
            },
        });
        const payload = await response.json().catch(() => ({})) as { message?: string };
        if (!response.ok) throw new Error(payload.message ?? 'Unable to delete user.');

        localUsers.value = localUsers.value.filter((item) => item.id !== user.id);
        operationMessageType.value = 'success';
        operationMessage.value = payload.message ?? 'User deleted successfully.';
    } catch (error) {
        operationMessageType.value = 'error';
        operationMessage.value = error instanceof Error ? error.message : 'Unable to delete user.';
    }
}
function clearFilters(): void {
    search.value = '';
    statusFilter.value = 'all';
}
/* Refresh persisted data on mount so login metadata stays current. */
onMounted(() => {
    void refreshUsers();
});
</script>
<template>
    <Head title="Users" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <div class="users-page order-master-page">
            <!-- =========================================================
        PAGE HEADER
        ========================================================= -->
            <header class="users-page-header">
                <div class="users-page-heading">
                    <nav class="users-breadcrumb" aria-label="Breadcrumb">
                        <span>Identity &amp; Access</span>
                        <AppIcon
                            name="chevron-right"
                            :size="12"
                            class="breadcrumb-icon"
                        />
                        <span class="is-current">Users</span>
                    </nav>
                    <div class="users-title-row">
                        <div class="users-title-icon" aria-hidden="true">
                            <AppIcon name="users" :size="22" />
                        </div>
                        <div class="users-title-copy">
                            <h1>User Management</h1>
                            <p>
                                Manage platform users, account status and
                                assigned roles from one workspace.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="users-header-actions">
                    <button
                        class="btn btn-secondary"
                        type="button"
                        :disabled="isLoading"
                        @click="refreshUsers"
                    >
                        <AppIcon name="refresh" :size="15" />
                        <span>
                            {{ isLoading ? 'Refreshing...' : 'Refresh' }}
                        </span>
                    </button>
                    <button
                        v-if="props.capabilities.canCreate"
                        class="btn btn-primary"
                        type="button"
                        @click="openCreate"
                    >
                        <AppIcon name="plus" :size="15" />
                        <span>Add user</span>
                    </button>
                </div>
            </header>
            <!-- =========================================================
        OPERATION MESSAGE
        ========================================================= -->
            
            <!-- =========================================================
        STATISTICS
        ========================================================= -->
            <section class="users-stats-grid" aria-label="User statistics">
                <article class="users-stat-card users-stat-total">
                    <div class="users-stat-content">
                        <span>Total users</span>
                        <strong>{{ totalUsers }}</strong>
                        <small>Accounts in this workspace</small>
                    </div>
                    <div class="users-stat-icon">
                        <AppIcon name="users" :size="19" />
                    </div>
                </article>
                <article class="users-stat-card users-stat-active">
                    <div class="users-stat-content">
                        <span>Active users</span>
                        <strong>{{ activeUsers }}</strong>
                        <small>Accounts with active access</small>
                    </div>
                    <div class="users-stat-icon">
                        <AppIcon name="check" :size="19" />
                    </div>
                </article>
                <article class="users-stat-card users-stat-inactive">
                    <div class="users-stat-content">
                        <span>Inactive users</span>
                        <strong>{{ inactiveUsers }}</strong>
                        <small>Accounts currently disabled</small>
                    </div>
                    <div class="users-stat-icon">
                        <AppIcon name="lock" :size="19" />
                    </div>
                </article>
            </section>
            <!-- =========================================================
        USERS WORKSPACE
        ========================================================= -->
            <section class="workspace-card users-directory-card" aria-labelledby="users-table-title">
                <div class="users-directory-header">
                    <div class="users-directory-copy">
                        <span class="users-section-eyebrow">IDENTITY &amp; ACCESS</span>
                        <h2 id="users-table-title">User Directory</h2>
                        <p>Search accounts, review assigned roles and manage user access.</p>
                    </div>
                    <div class="users-directory-count" aria-live="polite">
                        <strong>{{ filteredUsers.length }}</strong>
                        <span>of {{ totalUsers }} users</span>
                    </div>
                </div>
                <!-- Toolbar -->
                <div class="toolbar">
                    <label class="search-field">
                        <AppIcon name="search" :size="16" />
                        <input
                            v-model="search"
                            type="search"
                            placeholder="Search by name, email or role..."
                            autocomplete="off"
                        />
                    </label>
                    <div class="toolbar-actions">
                        <label class="sr-only" for="user-status-filter">
                            Filter users by status
                        </label>
                        <select id="user-status-filter" v-model="statusFilter">
                            <option value="all">All statuses</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                        <button
                            v-if="search || statusFilter !== 'all'"
                            class="btn btn-ghost"
                            type="button"
                            @click="clearFilters"
                        >
                            <AppIcon name="close" :size="14" />
                            <span>Clear</span>
                        </button>
                    </div>
                </div>
                <!-- Table -->
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>User</th>
                                <th>Status</th>
                                <th>Roles</th>
                                <th>Last Login</th>
                                <th>Created</th>
                                <th class="actions-column">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="user in filteredUsers"
                                :key="user.id"
                                :class="{
                                    'is-clickable': props.capabilities.canView,
                                }"
                                :tabindex="
                                    props.capabilities.canView ? 0 : undefined
                                "
                                :aria-label="
                                    props.capabilities.canView
                                        ? `View details for ${user.name}`
                                        : undefined
                                "
                                @click="openUser(user)"
                                @keydown.enter.prevent="openUser(user)"
                                @keydown.space.prevent="openUser(user)"
                            >
                                <!-- User -->
                                <td>
                                    <button
                                        class="user-cell"
                                        type="button"
                                        :disabled="!props.capabilities.canView"
                                        @click.stop="openUser(user)"
                                    >
                                        <span class="avatar">
                                            {{ initials(user.name) }}
                                        </span>
                                        <span class="user-copy">
                                            <strong>
                                                {{ user.name }}
                                            </strong>
                                            <small>
                                                {{ user.email }}
                                            </small>
                                        </span>
                                    </button>
                                </td>
                                <!-- Status -->
                                <td>
                                    <span
                                        class="status-badge"
                                        :class="user.status"
                                    >
                                        <i></i>
                                        {{ user.status }}
                                    </span>
                                </td>
                                <!-- Roles -->
                                <td>
                                    <div class="roles-cell">
                                        <span
                                            v-for="role in (
                                                user.roles ?? []
                                            ).slice(0, 2)"
                                            :key="role.id"
                                            class="role-chip"
                                            :class="{
                                                system: role.isSystem,
                                            }"
                                        >
                                            {{ role.name }}
                                        </span>
                                        <span
                                            v-if="(user.roles ?? []).length > 2"
                                            class="role-more"
                                        >
                                            +{{ (user.roles ?? []).length - 2 }}
                                        </span>
                                        <span
                                            v-if="
                                                (user.roles ?? []).length === 0
                                            "
                                            class="muted"
                                        >
                                            No role
                                        </span>
                                    </div>
                                </td>
                                <!-- Last Login -->
                                <td class="last-login-cell">
                                    <div class="last-login">
                                        <span
                                            class="last-login-time"
                                            :class="{
                                                never: !user.last_login_at,
                                            }"
                                        >
                                            {{
                                                formatLastLogin(
                                                    user.last_login_at,
                                                )
                                            }}
                                        </span>
                                        <small
                                            v-if="user.last_login_ip"
                                            class="last-login-ip"
                                        >
                                            {{
                                                formatLastLoginIp(
                                                    user.last_login_ip,
                                                )
                                            }}
                                        </small>
                                    </div>
                                </td>
                                <!-- Created -->
                                <td class="date-cell">
                                    {{ formatDate(user.created_at) }}
                                </td>
                                <!-- Actions -->
                                <td class="actions-column">
                                    <div class="row-actions">
                                        <button
                                            v-if="props.capabilities.canView"
                                            class="icon-btn"
                                            type="button"
                                            title="View user"
                                            aria-label="View user"
                                            @click.stop="openUser(user)"
                                        >
                                            <AppIcon name="eye" :size="15" />
                                        </button>
                                        <button
                                            v-if="props.capabilities.canUpdate"
                                            class="icon-btn"
                                            type="button"
                                            title="Edit user"
                                            aria-label="Edit user"
                                            @click.stop="editUser(user)"
                                        >
                                            <AppIcon name="edit" :size="15" />
                                        </button>
                                        <button
                                            v-if="props.capabilities.canDelete"
                                            class="icon-btn danger"
                                            type="button"
                                            title="Delete user"
                                            :aria-label="`Delete ${user.name}`"
                                            @click.stop="deleteUser(user)"
                                        >
                                            <AppIcon name="trash" :size="15" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <!-- Empty state -->
                            <tr v-if="filteredUsers.length === 0">
                                <td colspan="6">
                                    <div class="empty-state">
                                        <div class="empty-icon">
                                            <AppIcon name="users" :size="20" />
                                        </div>
                                        <strong> No users found </strong>
                                        <p>
                                            Try another search or clear the
                                            current filters.
                                        </p>
                                        <button
                                            v-if="
                                                search || statusFilter !== 'all'
                                            "
                                            class="btn btn-ghost empty-clear"
                                            type="button"
                                            @click="clearFilters"
                                        >
                                            Clear filters
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <!-- Footer -->
                <footer class="table-footer">
                    <span>
                        Showing
                        <strong>
                            {{ filteredUsers.length }}
                        </strong>
                        of
                        <strong>
                            {{ totalUsers }}
                        </strong>
                        users
                    </span>
                    <span
                        v-if="props.capabilities.isDeveloper"
                        class="developer-note"
                    >
                        <AppIcon name="developer" :size="13" />
                        Developer access
                    </span>
                </footer>
            </section>
        </div>
    </ErpLayout>
</template>
<style scoped>
/* ================================================================
 PAGE
 ================================================================ */
.users-page {
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
    color: var(--text-primary, #17202a);
    padding: 0;
    animation: users-page-enter 500ms cubic-bezier(0.22, 1, 0.36, 1) both;
}
/* ================================================================
 ACCESSIBILITY
 ================================================================ */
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
/* ================================================================
 PAGE HEADER
 ================================================================ */
.page-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 24px;
    margin-bottom: 18px;
    animation: users-header-enter 480ms cubic-bezier(0.22, 1, 0.36, 1) 20ms both;
}
.page-header-copy {
    min-width: 0;
}
.page-breadcrumb {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 9px;
    color: var(--text-tertiary, #7b8794);
    font-size: 11px;
    font-weight: 600;
    line-height: 1.2;
}
.page-breadcrumb .is-current {
    color: var(--text-secondary, #596573);
}
.breadcrumb-icon {
    flex: 0 0 auto;
    color: var(--border-strong, #cdd4dd);
}
.page-title-row {
    display: flex;
    align-items: center;
    gap: 12px;
}
.page-title-icon {
    display: inline-flex;
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    align-items: center;
    justify-content: center;
    border: 1px solid
        color-mix(in srgb, var(--primary, #1f8f68) 22%, var(--border, #e5e9ee));
    border-radius: 12px;
    color: var(--primary, #1f8f68);
    background: color-mix(
        in srgb,
        var(--primary, #1f8f68) 10%,
        var(--surface, #ffffff)
    );
}
.page-title-row h1 {
    margin: 0;
    color: var(--text-primary, #17202a);
    font-size: 23px;
    font-weight: 750;
    line-height: 1.15;
    letter-spacing: -0.025em;
}
.page-title-row p {
    max-width: 620px;
    margin: 5px 0 0;
    color: var(--text-secondary, #596573);
    font-size: 12px;
    line-height: 1.5;
}
/* ================================================================
 HEADER ACTIONS
 ================================================================ */
.header-actions,
.toolbar-actions,
.row-actions {
    display: flex;
    align-items: center;
    gap: 8px;
}
.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 38px;
    padding: 0 13px;
    border: 1px solid transparent;
    border-radius: 9px;
    font: inherit;
    font-size: 12px;
    font-weight: 650;
    cursor: pointer;
    transition:
        transform 140ms ease,
        border-color 140ms ease,
        background 140ms ease,
        color 140ms ease,
        opacity 140ms ease,
        box-shadow 140ms ease;
}
.btn:disabled {
    cursor: not-allowed;
    opacity: 0.55;
}
.btn:not(:disabled):hover {
    transform: translateY(-1px);
}
.btn-primary {
    color: #ffffff;
    background: var(--primary, #1f8f68);
    box-shadow: 0 5px 14px
        color-mix(in srgb, var(--primary, #1f8f68) 18%, transparent);
}
.btn-secondary,
.btn-ghost {
    color: var(--text-primary, #17202a);
    border-color: var(--border, #e5e9ee);
    background: var(--surface, #ffffff);
}
.btn-ghost {
    background: transparent;
}
.btn-secondary:hover,
.btn-ghost:hover {
    border-color: var(--border-strong, #d4dbe3);
    background: var(--surface-muted, #f8fafb);
}
/* ================================================================
 OPERATION MESSAGE
 ================================================================ */
.operation-message {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 18px;
    padding: 11px 14px;
    border: 1px solid var(--border, #e5e9ee);
    border-radius: 10px;
    font-size: 13px;
}
.operation-message.error {
    border-color: #f1b8b8;
    color: #a52d2d;
    background: #fff6f6;
}
/* ================================================================
 STATISTICS
 ================================================================ */
.stat-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 14px;
}
.stat-card {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 70px;
    padding: 12px 14px;
    border: 1px solid var(--border, #e5e9ee);
    border-radius: 12px;
    background: var(--surface, #ffffff);
    box-shadow: 0 5px 18px rgb(15 23 42 / 3%);
}
.stat-icon {
    display: grid;
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    place-items: center;
    border-radius: 10px;
    color: var(--text-secondary, #596573);
    background: var(--surface-muted, #f3f5f7);
}
.stat-icon.active {
    color: #19734f;
    background: #eaf7f1;
}
.stat-icon.inactive {
    color: #9a6518;
    background: #fff5e4;
}
.stat-card span {
    display: block;
    color: var(--text-tertiary, #7b8794);
    font-size: 12px;
}
.stat-card strong {
    display: block;
    margin-top: 3px;
    color: var(--text-primary, #17202a);
    font-size: 21px;
    font-weight: 750;
    line-height: 1.1;
}
/* ================================================================
 WORKSPACE
 ================================================================ */
.workspace-card {
    overflow: hidden;
    border: 1px solid var(--border, #e5e9ee);
    border-radius: 14px;
    background: var(--surface, #ffffff);
    box-shadow: var(--shadow, 0 8px 24px rgb(15 23 42 / 4%));
    animation: workspace-enter 520ms cubic-bezier(0.22, 1, 0.36, 1) 80ms both;
}
/* ================================================================
 TOOLBAR
 ================================================================ */
.toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 14px 15px;
    border-bottom: 1px solid var(--border, #e5e9ee);
}
.search-field {
    display: flex;
    align-items: center;
    gap: 9px;
    width: min(470px, 100%);
    height: 38px;
    padding: 0 10px;
    border: 1px solid var(--border, #e5e9ee);
    border-radius: 8px;
    color: var(--text-tertiary, #7b8794);
    background: var(--surface-muted, #f8fafb);
    transition:
        border-color 140ms ease,
        box-shadow 140ms ease,
        background 140ms ease;
}
.search-field:focus-within {
    border-color: color-mix(
        in srgb,
        var(--primary, #1f8f68) 45%,
        var(--border, #e5e9ee)
    );
    background: var(--surface, #ffffff);
    box-shadow: 0 0 0 3px
        color-mix(in srgb, var(--primary, #1f8f68) 10%, transparent);
}
.search-field input {
    width: 100%;
    min-width: 0;
    border: 0;
    outline: 0;
    color: inherit;
    background: transparent;
    font: inherit;
    font-size: 12px;
}
.search-field input::placeholder {
    color: var(--text-tertiary, #9aa4b2);
}
.toolbar select {
    height: 38px;
    padding: 0 34px 0 10px;
    border: 1px solid var(--border, #e5e9ee);
    border-radius: 8px;
    outline: 0;
    color: var(--text-primary, #17202a);
    background: var(--surface, #ffffff);
    font: inherit;
    font-size: 12px;
    cursor: pointer;
}
/* ================================================================
 TABLE
 ================================================================ */
.table-wrap {
    overflow-x: auto;
}
table {
    width: 100%;
    border-collapse: collapse;
    border-spacing: 0;
}
th {
    padding: 12px 16px;
    color: var(--text-tertiary, #7b8794);
    background: var(--surface-muted, #fafbfc);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-align: left;
    text-transform: uppercase;
    white-space: nowrap;
}
td {
    padding: 13px 16px;
    border-top: 1px solid var(--border, #eef1f4);
    vertical-align: middle;
    color: var(--text-primary, #17202a);
    font-size: 13px;
}
tbody tr {
    transition: background 140ms ease;
}
tbody tr:hover {
    background: var(--surface-muted, #fafbfc);
}

tbody tr.is-clickable {
    cursor: pointer;
}

tbody tr.is-clickable:focus-visible {
    outline: 2px solid
        color-mix(in srgb, var(--primary, #1f8f68) 65%, transparent);
    outline-offset: -2px;
}
/* ================================================================
 USER CELL
 ================================================================ */
.user-cell {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 0;
    border: 0;
    color: inherit;
    background: transparent;
    text-align: left;
    cursor: pointer;
}
.user-cell:disabled {
    cursor: default;
}
.avatar {
    display: grid;
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    place-items: center;
    border-radius: 11px;
    color: var(--primary, #1f8f68);
    background: var(--primary-soft, #eaf7f1);
    font-size: 12px;
    font-weight: 800;
}
.user-copy {
    display: grid;
    gap: 3px;
    min-width: 0;
}
.user-copy strong {
    overflow: hidden;
    max-width: 280px;
    color: var(--text-primary, #17202a);
    font-weight: 700;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.user-copy small {
    overflow: hidden;
    max-width: 280px;
    color: var(--text-tertiary, #7b8794);
    font-size: 12px;
    text-overflow: ellipsis;
    white-space: nowrap;
}
/* ================================================================
 STATUS
 ================================================================ */
.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 9px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 800;
    text-transform: capitalize;
}
.status-badge i {
    width: 6px;
    height: 6px;
    flex: 0 0 6px;
    border-radius: 50%;
    background: currentColor;
}
.status-badge.active {
    color: #17714e;
    background: #eaf7f1;
}
.status-badge.inactive {
    color: #9a6518;
    background: #fff5e4;
}
/* ================================================================
 ROLES
 ================================================================ */
.roles-cell {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    min-width: 190px;
}
.role-chip,
.role-more {
    display: inline-flex;
    align-items: center;
    min-height: 25px;
    padding: 0 8px;
    border: 1px solid var(--border, #e5e9ee);
    border-radius: 7px;
    color: var(--text-secondary, #596573);
    background: var(--surface-muted, #f8fafb);
    font-size: 11px;
    font-weight: 700;
}
.role-chip.system {
    color: #6c4b9e;
    border-color: #dfd3f0;
    background: #f7f2fc;
}
.role-more {
    color: var(--text-tertiary, #7b8794);
}
.muted {
    color: var(--text-tertiary, #7b8794);
}
/* ================================================================
 LAST LOGIN
 ================================================================ */
.last-login-cell {
    min-width: 155px;
}
.last-login {
    display: grid;
    gap: 3px;
}
.last-login-time {
    color: var(--text-secondary, #596573);
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}
.last-login-time.never {
    color: var(--text-tertiary, #9aa4b2);
    font-weight: 500;
}
.last-login-ip {
    color: var(--text-tertiary, #8a94a5);
    font-size: 10px;
    line-height: 1.2;
    white-space: nowrap;
}
/* ================================================================
 CREATED
 ================================================================ */
.date-cell {
    color: var(--text-secondary, #596573);
    white-space: nowrap;
}
/* ================================================================
 ACTIONS
 ================================================================ */
.actions-column {
    width: 110px;
    text-align: right;
}
.icon-btn {
    display: grid;
    width: 32px;
    height: 32px;
    place-items: center;
    border: 1px solid var(--border, #e5e9ee);
    border-radius: 8px;
    color: var(--text-secondary, #596573);
    background: var(--surface, #ffffff);
    cursor: pointer;
    transition:
        color 140ms ease,
        border-color 140ms ease,
        background 140ms ease,
        transform 140ms ease;
}
.icon-btn.danger { color: #b42318; }
.icon-btn.danger:hover {
    color: #ffffff;
    border-color: #b42318;
    background: #b42318;
}
.icon-btn:hover {
    color: var(--primary, #1f8f68);
    border-color: color-mix(
        in srgb,
        var(--primary, #1f8f68) 50%,
        var(--border, #e5e9ee)
    );
    background: var(--surface-muted, #fafbfc);
    transform: translateY(-1px);
}
.icon-btn:focus-visible,
.btn:focus-visible,
.user-cell:focus-visible,
.search-field:focus-within,
.toolbar select:focus-visible {
    outline: 2px solid
        color-mix(in srgb, var(--primary, #1f8f68) 65%, transparent);
    outline-offset: 2px;
}
/* ================================================================
 EMPTY STATE
 ================================================================ */
.empty-state {
    display: grid;
    min-height: 250px;
    place-items: center;
    align-content: center;
    padding: 40px 20px;
    text-align: center;
}
.empty-icon {
    display: grid;
    width: 44px;
    height: 44px;
    margin-bottom: 10px;
    place-items: center;
    border-radius: 12px;
    color: var(--text-tertiary, #7b8794);
    background: var(--surface-muted, #f3f5f7);
}
.empty-state strong {
    color: var(--text-primary, #394457);
    font-size: 14px;
}
.empty-state p {
    margin: 6px 0 0;
    color: var(--text-tertiary, #7b8794);
    font-size: 12px;
}
.empty-clear {
    margin-top: 14px;
}
/* ================================================================
 FOOTER
 ================================================================ */
.table-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 12px 16px;
    border-top: 1px solid var(--border, #e5e9ee);
    color: var(--text-tertiary, #7b8794);
    font-size: 12px;
}
.table-footer strong {
    color: var(--text-secondary, #596573);
}
.developer-note {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    color: #6c4b9e;
    font-weight: 700;
}
/* ================================================================
 PAGE ANIMATION
 ================================================================ */
@keyframes users-page-enter {
    from {
        opacity: 0;
        transform: translateY(8px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
@keyframes users-header-enter {
    from {
        opacity: 0;
        transform: translateY(7px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
@keyframes workspace-enter {
    from {
        opacity: 0;
        transform: translateY(9px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
/* ================================================================
 RESPONSIVE
 ================================================================ */
@media (max-width: 1100px) {
    .last-login-cell {
        min-width: 125px;
    }
    .last-login-ip {
        display: none;
    }
}
@media (max-width: 900px) {
    .page-header {
        align-items: flex-start;
        flex-direction: column;
    }
    .header-actions {
        width: 100%;
    }
    .stat-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .toolbar {
        align-items: stretch;
        flex-direction: column;
    }
    .search-field {
        width: 100%;
    }
    .toolbar-actions {
        justify-content: space-between;
    }
}
@media (max-width: 720px) {
    .page-title-row {
        align-items: flex-start;
    }
    .page-title-icon {
        width: 38px;
        height: 38px;
        flex-basis: 38px;
    }
    .page-title-row h1 {
        font-size: 20px;
    }
    .header-actions,
    .header-actions .btn {
        width: 100%;
    }
    .header-actions {
        flex-direction: column;
    }
    .toolbar-actions {
        align-items: stretch;
        flex-direction: column;
    }
    .toolbar select {
        width: 100%;
    }
    .table-footer {
        align-items: flex-start;
        flex-direction: column;
    }
}
@media (max-width: 560px) {
    .stat-grid {
        grid-template-columns: 1fr;
    }
    .page-header {
        gap: 18px;
        margin-bottom: 18px;
    }
    .page-title-row p {
        font-size: 12px;
    }
    .stat-card {
        min-height: 76px;
        padding: 14px;
    }
    th,
    td {
        padding-right: 12px;
        padding-left: 12px;
    }
}
/* ================================================================
 FINAL UI POLISH — user index workspace
 Presentation-only overrides; existing data and actions are preserved.
 ================================================================ */
.users-page {
    isolation: isolate;
    --users-accent: var(--primary, #1f8f68);
}
.page-header {
    position: relative;
    padding: 4px 0 8px;
}
.page-title-icon {
    box-shadow: 0 8px 20px
        color-mix(in srgb, var(--primary, #1f8f68) 12%, transparent);
}
.header-actions .btn {
    min-height: 40px;
}
.stat-card {
    position: relative;
    overflow: hidden;
    transition:
        transform 180ms ease,
        border-color 180ms ease,
        box-shadow 180ms ease;
}
.stat-card::after {
    position: absolute;
    right: -18px;
    bottom: -25px;
    width: 78px;
    height: 78px;
    border: 1px solid
        color-mix(in srgb, var(--primary, #1f8f68) 10%, transparent);
    border-radius: 50%;
    content: '';
    pointer-events: none;
}
.stat-card:hover {
    transform: translateY(-2px);
    border-color: color-mix(
        in srgb,
        var(--primary, #1f8f68) 28%,
        var(--border, #e5e9ee)
    );
    box-shadow: 0 10px 26px rgb(15 23 42 / 6%);
}
.workspace-card {
    border-radius: 16px;
    box-shadow:
        0 12px 34px rgb(15 23 42 / 5%),
        0 1px 2px rgb(15 23 42 / 3%);
}
.toolbar {
    background: linear-gradient(
        180deg,
        var(--surface, #fff),
        var(--surface-muted, #fafbfc)
    );
}
.search-field,
.toolbar select {
    min-height: 40px;
    border-radius: 10px;
}
table {
    min-width: 880px;
}
thead th {
    position: sticky;
    top: 0;
    z-index: 1;
    border-bottom: 1px solid var(--border, #e5e9ee);
}
tbody tr {
    transition: background-color 150ms ease;
}
tbody tr:hover {
    background: color-mix(
        in srgb,
        var(--primary, #1f8f68) 3%,
        var(--surface, #fff)
    );
}
.user-cell {
    border-radius: 9px;
}
.user-cell:not(:disabled):hover .user-copy strong {
    color: var(--primary, #1f8f68);
}
.avatar {
    border: 1px solid
        color-mix(in srgb, var(--primary, #1f8f68) 15%, transparent);
    box-shadow: inset 0 1px 0 rgb(255 255 255 / 55%);
}
.status-badge {
    border: 1px solid transparent;
}
.status-badge.active {
    border-color: #d1efdf;
}
.status-badge.inactive {
    border-color: #f3e2c2;
}
.role-chip,
.role-more {
    max-width: 160px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.icon-btn {
    width: 34px;
    height: 34px;
    transition:
        color 150ms ease,
        border-color 150ms ease,
        background-color 150ms ease,
        transform 150ms ease,
        box-shadow 150ms ease;
}
.icon-btn.danger { color: #b42318; }
.icon-btn.danger:hover {
    color: #ffffff;
    border-color: #b42318;
    background: #b42318;
}
.icon-btn:hover {
    box-shadow: 0 4px 12px rgb(15 23 42 / 7%);
}
.operation-message.success {
    color: #176b4b;
    border-color: #cdebdc;
    background: #f0faf5;
}
.operation-message.error {
    color: #a52d2d;
}
.table-footer {
    background: var(--surface-muted, #fafbfc);
}
.btn:focus-visible,
.icon-btn:focus-visible,
.user-cell:focus-visible,
.search-field:focus-within,
.toolbar select:focus-visible {
    outline-offset: 3px;
}
@media (max-width: 720px) {
    .workspace-card {
        border-radius: 12px;
    }
    .toolbar {
        padding: 12px;
    }
    .stat-grid {
        gap: 10px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .users-page,
    .page-header,
    .workspace-card {
        animation: none !important;
    }
    .stat-card,
    .btn,
    .icon-btn,
    tbody tr {
        transition: none !important;
    }
}

/* =====================================================================
   USER MANAGEMENT — refreshed ERP directory design
   Presentation-only styles. Existing API, filters and row actions remain.
   ===================================================================== */
.users-page {
    --users-green: var(--primary, #079b70);
    --users-line: var(--border, #e7ebef);
    --users-muted: var(--text-tertiary, #87919e);
    min-width: 0;
}
.users-page-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 24px;
    margin: 0 0 20px;
}
.users-page-heading {
    min-width: 0;
}
.users-breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 9px;
    color: var(--text-tertiary, #8993a0);
    font-size: 11px;
    font-weight: 650;
    line-height: 1.3;
}
.users-breadcrumb .is-current {
    color: var(--text-secondary, #596573);
}
.users-title-row {
    display: flex;
    align-items: center;
    gap: 13px;
    min-width: 0;
}
.users-title-icon {
    display: inline-flex;
    width: 48px;
    height: 48px;
    flex: 0 0 48px;
    align-items: center;
    justify-content: center;
    border: 1px solid color-mix(in srgb, var(--users-green) 20%, var(--users-line));
    border-radius: 14px;
    color: var(--users-green);
    background: color-mix(in srgb, var(--users-green) 9%, var(--surface, #fff));
    box-shadow: 0 7px 20px color-mix(in srgb, var(--users-green) 8%, transparent);
}
.users-title-copy {
    min-width: 0;
}
.users-title-copy h1 {
    margin: 0;
    color: var(--text-primary, #17202a);
    font-size: clamp(22px, 2vw, 25px);
    font-weight: 760;
    line-height: 1.16;
    letter-spacing: -0.035em;
}
.users-title-copy p {
    max-width: 650px;
    margin: 5px 0 0;
    color: var(--text-secondary, #687383);
    font-size: 12px;
    line-height: 1.55;
}
.users-header-actions {
    display: flex;
    flex: 0 0 auto;
    align-items: center;
    gap: 9px;
}
.users-header-actions .btn {
    min-height: 42px;
    padding-inline: 15px;
    border-radius: 10px;
}
.users-header-actions .btn-primary {
    color: #fff;
    background: var(--users-green);
}
.users-stats-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 18px;
}
.users-stat-card {
    position: relative;
    display: flex;
    min-width: 0;
    min-height: 112px;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    overflow: hidden;
    padding: 17px 18px 15px;
    border: 1px solid var(--users-line);
    border-radius: 15px;
    background: var(--surface, #fff);
    box-shadow: 0 5px 18px rgb(15 23 42 / 3%);
    transition: transform 160ms ease, box-shadow 160ms ease, border-color 160ms ease;
}
.users-stat-card::after {
    position: absolute;
    right: -23px;
    bottom: -43px;
    width: 104px;
    height: 104px;
    border: 1px solid color-mix(in srgb, currentColor 9%, transparent);
    border-radius: 50%;
    content: '';
    pointer-events: none;
}
.users-stat-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 26px rgb(15 23 42 / 6%);
}
.users-stat-content {
    display: grid;
    min-width: 0;
    gap: 4px;
}
.users-stat-content > span {
    color: var(--text-secondary, #7a8491);
    font-size: 12px;
    font-weight: 650;
}
.users-stat-content strong {
    color: var(--text-primary, #17202a);
    font-size: 25px;
    font-weight: 780;
    line-height: 1.1;
    letter-spacing: -0.035em;
    font-variant-numeric: tabular-nums;
}
.users-stat-content small {
    color: var(--text-tertiary, #929ba6);
    font-size: 11px;
    line-height: 1.35;
}
.users-stat-icon {
    display: grid;
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    place-items: center;
    border: 1px solid transparent;
    border-radius: 12px;
}
.users-stat-total .users-stat-icon {
    color: #2874d8;
    border-color: #e0ebfc;
    background: #eff6ff;
}
.users-stat-active .users-stat-icon {
    color: #079b70;
    border-color: #d9f2e7;
    background: #ecfbf4;
}
.users-stat-inactive .users-stat-icon {
    color: #b7791f;
    border-color: #f5e9ce;
    background: #fff8e9;
}
.users-directory-card {
    border-radius: 16px;
}
.users-directory-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    padding: 19px 18px 16px;
    border-bottom: 1px solid var(--users-line);
    background: var(--surface, #fff);
}
.users-directory-copy {
    min-width: 0;
}
.users-section-eyebrow {
    display: inline-block;
    margin-bottom: 5px;
    color: var(--users-green);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .075em;
}
.users-directory-copy h2 {
    margin: 0;
    color: var(--text-primary, #17202a);
    font-size: 16px;
    font-weight: 760;
    letter-spacing: -.02em;
}
.users-directory-copy p {
    margin: 4px 0 0;
    color: var(--text-secondary, #7b8794);
    font-size: 11px;
    line-height: 1.45;
}
.users-directory-count {
    display: inline-flex;
    flex: 0 0 auto;
    align-items: baseline;
    gap: 5px;
    padding: 8px 11px;
    border: 1px solid color-mix(in srgb, var(--users-green) 15%, var(--users-line));
    border-radius: 999px;
    color: var(--text-secondary, #697585);
    background: color-mix(in srgb, var(--users-green) 5%, var(--surface, #fff));
    font-size: 11px;
}
.users-directory-count strong {
    color: var(--users-green);
    font-size: 13px;
    font-weight: 800;
    font-variant-numeric: tabular-nums;
}
.users-directory-card .toolbar {
    padding: 13px 17px;
    background: var(--surface-muted, #fbfcfd);
}
.users-directory-card .search-field {
    width: min(560px, 100%);
    height: 42px;
    border-radius: 10px;
    background: var(--surface, #fff);
}
.users-directory-card .toolbar select {
    min-width: 155px;
    height: 42px;
    border-radius: 10px;
}
.users-directory-card .table-wrap {
    max-width: 100%;
}
.users-directory-card table {
    min-width: 880px;
}
.users-directory-card thead th {
    padding-top: 13px;
    padding-bottom: 13px;
    background: var(--surface-muted, #f4f7fa);
}
.users-directory-card tbody td {
    padding-top: 14px;
    padding-bottom: 14px;
}
.users-directory-card .table-footer {
    background: var(--surface-muted, #fbfcfd);
}
@media (max-width: 900px) {
    .users-page-header {
        align-items: flex-start;
        flex-direction: column;
        gap: 15px;
    }
    .users-header-actions {
        width: 100%;
    }
    .users-header-actions .btn {
        flex: 1 1 0;
    }
    .users-stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 620px) {
    .users-title-icon {
        width: 42px;
        height: 42px;
        flex-basis: 42px;
    }
    .users-title-copy h1 {
        font-size: 21px;
    }
    .users-title-copy p {
        font-size: 11px;
    }
    .users-stats-grid {
        grid-template-columns: 1fr;
        gap: 10px;
    }
    .users-stat-card {
        min-height: 96px;
        padding: 14px 15px;
    }
    .users-directory-header {
        align-items: flex-start;
        flex-direction: column;
        gap: 10px;
        padding: 16px 14px 13px;
    }
    .users-directory-card .toolbar {
        padding: 12px;
    }
    .users-directory-card .search-field,
    .users-directory-card .toolbar select {
        width: 100%;
    }
    .users-directory-card .toolbar-actions {
        width: 100%;
    }
    .users-directory-card .toolbar-actions .btn {
        justify-content: center;
    }
}
@media (prefers-reduced-motion: reduce) {
    .users-stat-card {
        transition: none;
    }
    .users-stat-card:hover {
        transform: none;
    }
}

/* =====================================================================
   USER MANAGEMENT — refined KPI + directory finish
   Removes decorative circular artwork and gives the directory a clearer,
   more structured register layout. Data and interactions remain untouched.
   ===================================================================== */
.users-stat-card {
    min-height: 116px;
    align-items: center;
    padding: 18px 19px;
    border-radius: 14px;
    box-shadow: 0 3px 12px rgb(15 23 42 / 2.5%);
}
.users-stat-card::after {
    display: none;
    content: none;
}
.users-stat-card::before {
    position: absolute;
    inset: 0 auto 0 0;
    width: 3px;
    border-radius: 14px 0 0 14px;
    background: var(--users-accent, var(--users-green));
    content: '';
    opacity: .9;
}
.users-stat-total {
    --users-accent: #3979d8;
}
.users-stat-active {
    --users-accent: #079b70;
}
.users-stat-inactive {
    --users-accent: #c58a2b;
}
.users-stat-content {
    gap: 6px;
    padding-left: 2px;
}
.users-stat-content > span {
    color: var(--text-secondary, #697586);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .005em;
}
.users-stat-content strong {
    font-size: clamp(25px, 2.2vw, 29px);
    line-height: 1;
}
.users-stat-content small {
    margin-top: 1px;
    font-size: 11px;
}
.users-stat-icon {
    width: 40px;
    height: 40px;
    flex-basis: 40px;
    border-radius: 11px;
}
.users-stat-card:hover {
    transform: translateY(-1px);
    border-color: color-mix(in srgb, var(--users-accent, var(--users-green)) 22%, var(--users-line));
    box-shadow: 0 8px 20px rgb(15 23 42 / 5%);
}
.users-directory-card {
    overflow: hidden;
    border: 1px solid var(--users-line);
    border-radius: 15px;
    box-shadow: 0 4px 18px rgb(15 23 42 / 2.5%);
}
.users-directory-header {
    align-items: center;
    padding: 20px 20px 17px;
    background: var(--surface, #fff);
}
.users-section-eyebrow {
    margin-bottom: 6px;
    font-size: 10px;
    letter-spacing: .09em;
}
.users-directory-copy h2 {
    font-size: 17px;
    letter-spacing: -.025em;
}
.users-directory-copy p {
    margin-top: 5px;
    font-size: 12px;
}
.users-directory-count {
    padding: 9px 12px;
    border-radius: 10px;
    font-size: 11px;
    font-weight: 650;
}
.users-directory-count strong {
    font-size: 14px;
}
.users-directory-card .toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    padding: 13px 18px;
    border-bottom: 1px solid var(--users-line);
    background: var(--surface-muted, #f8fafc);
}
.users-directory-card .search-field {
    width: min(620px, 100%);
    height: 43px;
    border: 1px solid var(--users-line);
    border-radius: 10px;
    box-shadow: none;
    transition: border-color 150ms ease, box-shadow 150ms ease;
}
.users-directory-card .search-field:focus-within {
    border-color: color-mix(in srgb, var(--users-green) 55%, var(--users-line));
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--users-green) 10%, transparent);
}
.users-directory-card .toolbar select {
    min-width: 165px;
    height: 43px;
    border: 1px solid var(--users-line);
    border-radius: 10px;
    background-color: var(--surface, #fff);
}
.users-directory-card .table-wrap {
    padding: 0;
    overflow-x: auto;
    background: var(--surface, #fff);
}
.users-directory-card table {
    width: 100%;
    min-width: 900px;
    border-collapse: separate;
    border-spacing: 0;
}
.users-directory-card thead th {
    padding: 13px 16px;
    border-bottom: 1px solid var(--users-line);
    color: var(--text-tertiary, #7d8896);
    background: var(--surface-muted, #f5f7fa);
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .065em;
    text-transform: uppercase;
    white-space: nowrap;
}
.users-directory-card tbody td {
    padding: 13px 16px;
    border-bottom: 1px solid color-mix(in srgb, var(--users-line) 78%, transparent);
    color: var(--text-secondary, #596573);
    font-size: 12px;
    vertical-align: middle;
}
.users-directory-card tbody tr:last-child td {
    border-bottom: 0;
}
.users-directory-card tbody tr:not(:has(.empty-state)) {
    transition: background-color 140ms ease;
}
.users-directory-card tbody tr:not(:has(.empty-state)):hover td {
    background: color-mix(in srgb, var(--users-green) 3.5%, var(--surface, #fff));
}
.users-directory-card .user-cell {
    gap: 11px;
    width: 100%;
}
.users-directory-card .avatar {
    width: 40px;
    height: 40px;
    flex-basis: 40px;
    border: 1px solid color-mix(in srgb, var(--users-green) 15%, var(--users-line));
    border-radius: 12px;
    font-size: 11px;
}
.users-directory-card .user-copy {
    gap: 4px;
}
.users-directory-card .user-copy strong {
    font-size: 12px;
    font-weight: 750;
}
.users-directory-card .user-copy small {
    font-size: 11px;
}
.users-directory-card .status-badge {
    min-height: 25px;
    padding: 5px 9px;
    border: 1px solid transparent;
    border-radius: 8px;
    font-size: 10px;
    letter-spacing: .01em;
}
.users-directory-card .status-badge.active {
    border-color: #d8eee4;
    background: #eff9f4;
}
.users-directory-card .status-badge.inactive {
    border-color: #f1e4c9;
    background: #fff9ed;
}
.users-directory-card .roles-cell {
    min-width: 180px;
    gap: 5px;
}
.users-directory-card .role-chip,
.users-directory-card .role-more {
    min-height: 26px;
    padding: 0 9px;
    border-radius: 7px;
    font-size: 10px;
    font-weight: 650;
}
.users-directory-card .last-login-time,
.users-directory-card .date-cell {
    color: var(--text-secondary, #596573);
    font-size: 11px;
    font-weight: 650;
    white-space: nowrap;
}
.users-directory-card .last-login-ip {
    margin-top: 3px;
    color: var(--text-tertiary, #929ba6);
    font-size: 10px;
}
.users-directory-card .row-actions {
    justify-content: flex-end;
    gap: 6px;
}
.users-directory-card .icon-btn {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    background: var(--surface, #fff);
}
.users-directory-card .icon-btn.danger { color: #b42318; }
.icon-btn.danger:hover {
    color: #ffffff;
    border-color: #b42318;
    background: #b42318;
}
.icon-btn:hover {
    color: var(--users-green);
    border-color: color-mix(in srgb, var(--users-green) 30%, var(--users-line));
    background: color-mix(in srgb, var(--users-green) 5%, var(--surface, #fff));
}
.users-directory-card .table-footer {
    padding: 12px 18px;
    border-top: 1px solid var(--users-line);
    color: var(--text-tertiary, #7d8896);
    font-size: 11px;
}
@media (max-width: 900px) {
    .users-stat-card {
        min-height: 108px;
    }
    .users-directory-card .toolbar {
        align-items: stretch;
    }
}
@media (max-width: 620px) {
    .users-stat-card {
        min-height: 94px;
        padding: 14px 15px;
    }
    .users-stat-content strong {
        font-size: 25px;
    }
    .users-directory-header {
        align-items: flex-start;
        flex-direction: column;
        gap: 12px;
        padding: 16px 14px;
    }
    .users-directory-count {
        align-self: flex-start;
    }
    .users-directory-card .toolbar {
        flex-direction: column;
        padding: 12px;
    }
    .users-directory-card .search-field,
    .users-directory-card .toolbar select {
        width: 100%;
        min-width: 0;
    }
    .users-directory-card .toolbar-actions {
        width: 100%;
        flex-wrap: wrap;
    }
    .users-directory-card .toolbar-actions select {
        flex: 1 1 160px;
    }
    .users-directory-card .table-wrap {
        overscroll-behavior-x: contain;
    }
}


:global(.swal2-container) { z-index: 32000 !important; }
:global(.swal2-container.swal2-top-end) { padding: max(14px, env(safe-area-inset-top)) max(14px, env(safe-area-inset-right)) 14px 14px !important; }
:global(.madina-team-users-toast) { width: min(420px, calc(100vw - 28px)) !important; border: 1px solid #e4eaf0 !important; border-radius: 14px !important; box-shadow: 0 16px 42px rgba(15,23,42,.20) !important; padding: 13px 16px !important; }
:global(.madina-team-users-toast .swal2-title) { margin: 0 !important; color: #172033 !important; font-size: 13px !important; font-weight: 650 !important; line-height: 1.5 !important; text-align: left !important; }
</style>
