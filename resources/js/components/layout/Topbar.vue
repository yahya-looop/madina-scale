<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Icon from '@/components/dashboard/Icon.vue';
import type { ThemeMode } from '@/composables/useTheme';

const emit = defineEmits<{
    toggleSidebar: [];
    setTheme: [value: ThemeMode];
    openChat: [];
    openCalendar: [];
}>();

const props = defineProps<{
    userName?: string;
    userEmail?: string;
    theme: ThemeMode;
    unreadMessages?: number;
}>();


const page = usePage<any>();
const authUser = computed(() => page.props.auth?.user || {});
const displayName = computed(() => String(props.userName || authUser.value.name || 'Workspace user'));
const displayEmail = computed(() => String(props.userEmail || authUser.value.email || ''));
const displayDesignation = computed(() => String(authUser.value.designation || 'MADINA Scale workspace'));
const profileAvatar = computed(() => {
    const avatar = String(authUser.value.avatar || '');
    return /^avatar-(0[1-9]|10)$/.test(avatar) ? `/avatars/${avatar}.svg` : '';
});
const profileInitial = computed(() => displayName.value.trim().charAt(0).toUpperCase() || 'U');

const themeOpen = ref(false);
const createOpen = ref(false);
const profileOpen = ref(false);
const searchQuery = ref('');
const searchResults = ref<any[]>([]);
const searchOpen = ref(false);
const searchLoading = ref(false);
const notificationOpen = ref(false);
const notifications = ref<any[]>([]);
const notificationCount = ref(0);
let searchTimer: ReturnType<typeof setTimeout> | null = null;
let notificationTimer: ReturnType<typeof setInterval> | null = null;
let searchRequest = 0;

async function loadNotifications(): Promise<void> {
    try {
        const response = await fetch('/api/v1/backend/workspace/notifications', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!response.ok) return;
        const payload = await response.json();
        // Message notifications belong exclusively to the message icon.
        notifications.value = (payload.data || []).filter((item: any) => {
            const value = `${item.type || ''} ${item.data?.category || ''} ${item.data?.kind || ''}`.toLowerCase();
            return !value.includes('message') && !value.includes('chat');
        });
        notificationCount.value = notifications.value.filter((item: any) => !item.read_at).length;
    } catch { /* transient network failure; next poll retries */ }
}
async function runSearch(value: string): Promise<void> {
    const requestId = ++searchRequest;
    const query = value.trim();
    if (query.length < 2) { searchResults.value = []; searchLoading.value = false; return; }
    searchLoading.value = true;
    try {
        const response = await fetch(`/api/v1/backend/workspace/search?q=${encodeURIComponent(query)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (response.ok) { const payload = await response.json(); if (requestId === searchRequest) searchResults.value = payload.data || []; }
    } catch { searchResults.value = []; }
    finally { if (requestId === searchRequest) searchLoading.value = false; }
}
watch(searchQuery, value => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => void runSearch(value), 220);
});
function goToResult(item: any): void {
    searchOpen.value = false; searchQuery.value = ''; searchResults.value = [];
    window.location.href = item.url;
}
async function markNotification(item: any): Promise<void> {
    if (!item.read_at) {
        try {
            const csrfResponse = await fetch('/api/v1/storefront/csrf-token', { credentials: 'same-origin' });
            const token = csrfResponse.ok ? (await csrfResponse.json()).token : '';
            await fetch(`/api/v1/backend/workspace/notifications/${item.id}/read`, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
            item.read_at = new Date().toISOString();
            notificationCount.value = Math.max(0, notificationCount.value - 1);
        } catch { /* keep dropdown usable */ }
    }
    const url = item.data?.url;
    if (url) window.location.href = url;
}
function openNotifications(): void { notificationOpen.value = !notificationOpen.value; createOpen.value = false; searchOpen.value = false; if (notificationOpen.value) void loadNotifications(); }
function openSearch(): void { searchOpen.value = true; createOpen.value = false; notificationOpen.value = false; document.querySelector<HTMLInputElement>('.topbar-search input')?.focus(); }
function onWorkspaceKeydown(event: KeyboardEvent): void {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') { event.preventDefault(); openSearch(); }
    if (event.key === 'Escape') { searchOpen.value = false; notificationOpen.value = false; }
}


const themeLabel = computed(() => {
    switch (props.theme) {
        case 'dark':
            return 'Dark';
        case 'light':
            return 'Light';
        default:
            return 'System';
    }
});

const themeIcon = computed(() => {
    switch (props.theme) {
        case 'dark':
            return 'moon';
        case 'light':
            return 'sun';
        default:
            return 'settings';
    }
});

function selectTheme(value: ThemeMode): void {
    emit('setTheme', value);
    themeOpen.value = false;
}

function toggleThemeMenu(): void {
    themeOpen.value = !themeOpen.value;
    createOpen.value = false;
    profileOpen.value = false;
    notificationOpen.value = false;
    searchOpen.value = false;
}

function toggleCreateMenu(): void {
    createOpen.value = !createOpen.value;
    themeOpen.value = false;
    profileOpen.value = false;
    notificationOpen.value = false;
    searchOpen.value = false;
}
function navigateTo(url: string): void {
    closeMenus();
    window.location.href = url;
}
function logout(): void {
    closeMenus();
    router.post('/backend/logout');
}
async function toggleFullscreen(): Promise<void> {
    try {
        if (document.fullscreenElement) await document.exitFullscreen();
        else await document.documentElement.requestFullscreen();
    } catch { /* Fullscreen may be blocked by browser policy. */ }
}
function toggleProfileMenu(): void {
    profileOpen.value = !profileOpen.value;
    createOpen.value = false;
    themeOpen.value = false;
    notificationOpen.value = false;
    searchOpen.value = false;
}

function closeMenus(): void {
    createOpen.value = false;
    themeOpen.value = false;
    profileOpen.value = false;
    notificationOpen.value = false;
    searchOpen.value = false;
}

function handleDocumentClick(event: MouseEvent): void {
    const target = event.target;

    if (!(target instanceof Node)) {
        return;
    }

    const targetElement = target as HTMLElement;

    if (
        !targetElement.closest('.create-action-wrap') &&
        !targetElement.closest('.dashboard-theme-wrap') &&
        !targetElement.closest('.profile-wrap') &&
        !targetElement.closest('.workspace-action-wrap') &&
        !targetElement.closest('.topbar-search-wrap')
    ) {
        closeMenus();
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        closeMenus();
    }
}

onMounted(() => {
    document.addEventListener('click', handleDocumentClick);
    document.addEventListener('keydown', handleKeydown);
    document.addEventListener('keydown', onWorkspaceKeydown);
    void loadNotifications();
    notificationTimer = setInterval(() => void loadNotifications(), 5000);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('keydown', handleKeydown);
    document.removeEventListener('keydown', onWorkspaceKeydown);
    if (notificationTimer) clearInterval(notificationTimer);
    if (searchTimer) clearTimeout(searchTimer);
});
</script>

<template>
    <header class="topbar">
        <!-- Global Search -->
        <div class="topbar-search-wrap">
            <div class="topbar-search" :class="{ focused: searchOpen }">
                <Icon name="search" :size="19" />
                <input v-model="searchQuery" aria-label="Global search" type="search" autocomplete="off"
                    placeholder="Search orders, products, customers…" @focus="searchOpen = true; notificationOpen = false" />
                <kbd>Ctrl + K</kbd>
                <button v-if="searchQuery" class="search-clear" type="button" @click="searchQuery='';searchResults=[]" aria-label="Clear search">×</button>
            </div>
            <div v-if="searchOpen && searchQuery.trim().length >= 2" class="workspace-popover search-popover">
                <div class="workspace-popover-head"><strong>Search results</strong><small>{{ searchLoading ? 'Searching…' : `${searchResults.length} results` }}</small></div>
                <button v-for="(item,index) in searchResults" :key="`${item.type}-${item.url}-${index}`" class="search-result" @click="goToResult(item)">
                    <span class="result-type">{{ item.type }}</span><span class="result-copy"><strong>{{item.title}}</strong><small>{{item.subtitle}}</small></span><Icon name="chevron-right" :size="15"/>
                </button>
                <div v-if="!searchLoading && !searchResults.length" class="workspace-empty">No matching records found.</div>
            </div>
        </div>

        <!-- Topbar Actions -->
        <div class="topbar-actions">
            <!-- Create -->
            <div class="workspace-action-wrap create-action-wrap">
            <button
                class="icon-btn primary-action"
                type="button"
                aria-label="Create"
                :aria-expanded="createOpen"
                @click.stop="toggleCreateMenu"
            >
                <Icon name="plus" :size="22" />
            </button>
            <div v-if="createOpen" class="workspace-popover create-popover" @click.stop>
                <div class="workspace-popover-head"><div><strong>Quick create</strong><small>Start a common workspace task</small></div></div>
                <button class="quick-create-item" @click="navigateTo('/backend/products/create')"><Icon name="product-add" :size="17"/><span><strong>New product</strong><small>Add an item to your catalogue</small></span></button>
                <button class="quick-create-item" @click="navigateTo('/backend/orders')"><Icon name="orders" :size="17"/><span><strong>Sales orders</strong><small>Open order management</small></span></button>
                <button class="quick-create-item" @click="navigateTo('/backend/customers')"><Icon name="user-plus" :size="17"/><span><strong>Customers</strong><small>Manage customer records</small></span></button>
                <button class="quick-create-item" @click="emit('openCalendar');closeMenus()"><Icon name="calendar" :size="17"/><span><strong>Schedule task</strong><small>Create a reminder or follow-up</small></span></button>
            </div>
            </div>

            <!-- Notifications -->
            <div class="workspace-action-wrap">
                <button class="icon-btn notification-btn" type="button" aria-label="Notifications" :aria-expanded="notificationOpen" @click="openNotifications">
                    <Icon name="bell" :size="20" />
                    <span v-if="notificationCount">{{ notificationCount > 99 ? '99+' : notificationCount }}</span>
                </button>
                <div v-if="notificationOpen" class="workspace-popover notification-popover">
                    <div class="workspace-popover-head"><div><strong>Notifications</strong><small>Orders and ERP updates · Messages excluded</small></div><b v-if="notificationCount">{{notificationCount}} new</b></div>
                    <button v-for="item in notifications" :key="item.id" class="notification-item" :class="{unread:!item.read_at}" @click="markNotification(item)">
                        <span class="notification-dot"></span><span class="notification-copy"><strong>{{item.data?.title || item.data?.subject || 'System update'}}</strong><small>{{item.data?.body || item.data?.message || item.type.split('\\').pop()}}</small><time>{{item.created_at ? new Date(item.created_at).toLocaleString() : ''}}</time></span>
                    </button>
                    <div v-if="!notifications.length" class="workspace-empty">You're all caught up.</div>
                </div>
            </div>

            <!-- Live messaging -->
            <button class="icon-btn notification-btn" type="button" aria-label="Open messages" @click="emit('openChat')">
                <Icon name="message-circle" :size="20" />
                <span v-if="props.unreadMessages">{{ props.unreadMessages > 99 ? '99+' : props.unreadMessages }}</span>
            </button>

            <!-- Calendar -->
            <button class="icon-btn" type="button" aria-label="Open calendar and planner" title="Calendar & Planner" @click="emit('openCalendar')">
                <Icon name="calendar" :size="19" />
            </button>

            <!-- =========================================================
                 THEME CONTROL
                 ========================================================= -->
            <div class="dashboard-theme-wrap">
                <button
                    class="dashboard-theme-trigger"
                    type="button"
                    :aria-expanded="themeOpen"
                    aria-haspopup="menu"
                    aria-label="Change theme"
                    @click.stop="toggleThemeMenu"
                >
                    <span class="dashboard-theme-icon" aria-hidden="true">
                        <Icon :name="themeIcon" :size="17" />
                    </span>

                    <span class="dashboard-theme-label">
                        {{ themeLabel }}
                    </span>

                    <span class="dashboard-theme-chevron" aria-hidden="true">
                        <Icon name="chevron-down" :size="13" />
                    </span>
                </button>

                <!-- Theme dropdown -->
                <div
                    v-if="themeOpen"
                    class="dashboard-theme-menu"
                    role="menu"
                    aria-label="Theme options"
                    @click.stop
                >
                    <!-- Light -->
                    <button
                        type="button"
                        role="menuitem"
                        :class="{
                            selected: props.theme === 'light',
                        }"
                        @click="selectTheme('light')"
                    >
                        <span
                            class="dashboard-theme-option-icon theme-light-icon"
                            aria-hidden="true"
                        >
                            <Icon name="sun" :size="17" />
                        </span>

                        <span class="dashboard-theme-option-label">
                            Light
                        </span>

                        <span
                            v-if="props.theme === 'light'"
                            class="dashboard-theme-check"
                            aria-hidden="true"
                        >
                            <Icon name="check" :size="15" />
                        </span>
                    </button>

                    <!-- Dark -->
                    <button
                        type="button"
                        role="menuitem"
                        :class="{
                            selected: props.theme === 'dark',
                        }"
                        @click="selectTheme('dark')"
                    >
                        <span
                            class="dashboard-theme-option-icon theme-dark-icon"
                            aria-hidden="true"
                        >
                            <Icon name="moon" :size="17" />
                        </span>

                        <span class="dashboard-theme-option-label"> Dark </span>

                        <span
                            v-if="props.theme === 'dark'"
                            class="dashboard-theme-check"
                            aria-hidden="true"
                        >
                            <Icon name="check" :size="15" />
                        </span>
                    </button>

                    <!-- System -->
                    <button
                        type="button"
                        role="menuitem"
                        :class="{
                            selected: props.theme === 'system',
                        }"
                        @click="selectTheme('system')"
                    >
                        <span
                            class="dashboard-theme-option-icon theme-system-icon"
                            aria-hidden="true"
                        >
                            <Icon name="settings" :size="17" />
                        </span>

                        <span class="dashboard-theme-option-label">
                            System
                        </span>

                        <span
                            v-if="props.theme === 'system'"
                            class="dashboard-theme-check"
                            aria-hidden="true"
                        >
                            <Icon name="check" :size="15" />
                        </span>
                    </button>
                </div>
            </div>

            <!-- Fullscreen -->
            <button class="icon-btn" type="button" aria-label="Toggle fullscreen" title="Toggle fullscreen" @click="toggleFullscreen">
                <Icon name="expand" :size="18" />
            </button>

            <!-- Profile -->
            <div class="profile-wrap">
                <button
                    class="profile"
                    type="button"
                    :aria-expanded="profileOpen"
                    aria-haspopup="menu"
                    @click.stop="toggleProfileMenu"
                >
                    <span class="avatar">
                        <img v-if="profileAvatar" :src="profileAvatar" :alt="`${displayName} avatar`" />
                        <template v-else>{{ profileInitial }}</template>
                    </span>

                    <span class="profile-copy">
                        <strong>{{ displayName }}</strong>

                        <small>
                            <i></i>
                            Online
                        </small>
                    </span>

                    <Icon name="chevron-down" :size="14" />
                </button>

                <div
                    v-if="profileOpen"
                    class="profile-menu"
                    role="menu"
                    @click.stop
                >
                    <div class="profile-menu-identity">
                        <span class="profile-menu-avatar"><img v-if="profileAvatar" :src="profileAvatar" :alt="`${displayName} avatar`" /><template v-else>{{ profileInitial }}</template></span>
                        <div><strong>{{ displayName }}</strong><span>{{ displayEmail }}</span><small class="profile-menu-designation">{{ displayDesignation }}</small><small><i></i> Active session</small></div>
                    </div>
                    <div class="profile-menu-divider"></div>
                    <button type="button" role="menuitem" @click="navigateTo('/backend/profile')"><Icon name="user-profile" :size="16"/> My profile & account <Icon class="profile-menu-arrow" name="chevron-right" :size="14"/></button>
                    <button type="button" role="menuitem" @click="navigateTo('/backend/profile#security')"><Icon name="shield-check" :size="16"/> Account security <Icon class="profile-menu-arrow" name="chevron-right" :size="14"/></button>
                    <div class="profile-menu-divider"></div>
                    <button type="button" role="menuitem" class="profile-logout" @click="logout"><Icon name="power" :size="16"/> Sign out</button>
                </div>
            </div>
        </div>

        <!-- Mobile navigation -->
        <button
            class="mobile-menu"
            type="button"
            aria-label="Open navigation"
            @click="emit('toggleSidebar')"
        >
            <span></span>
            <span></span>
            <span></span>
        </button>
    </header>
</template>

<style scoped>
/* ============================================================
   TOPBAR THEME CONTROL
   ============================================================ */

.dashboard-theme-wrap {
    position: relative;
    display: flex;
    align-items: center;
    flex: 0 0 auto;
}

/* Main theme trigger */
.dashboard-theme-trigger {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;

    height: 42px;
    min-width: 42px;

    padding: 0 10px;

    border: 1px solid var(--border, #dce3ec);
    border-radius: 11px;

    background: var(--surface, #ffffff);
    color: var(--text-secondary, #526173);

    font-family: inherit;
    font-size: 12px;
    font-weight: 600;
    line-height: 1;

    cursor: pointer;

    transition:
        border-color 0.18s ease,
        background-color 0.18s ease,
        color 0.18s ease,
        box-shadow 0.18s ease,
        transform 0.12s ease;
}

.dashboard-theme-trigger:hover {
    border-color: rgba(19, 164, 108, 0.45);

    background: rgba(19, 164, 108, 0.07);

    color: var(--text-primary, #142033);

    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.08);
}

.dashboard-theme-trigger:active {
    transform: translateY(1px);
}

.dashboard-theme-trigger[aria-expanded='true'] {
    border-color: rgba(19, 164, 108, 0.55);

    background: rgba(19, 164, 108, 0.08);

    color: var(--text-primary, #142033);

    box-shadow: 0 5px 16px rgba(15, 23, 42, 0.09);
}

/* Theme icon container */
.dashboard-theme-icon {
    display: grid;

    width: 24px;
    height: 24px;

    place-items: center;

    flex: 0 0 24px;

    border-radius: 7px;

    background: rgba(19, 164, 108, 0.1);
    color: var(--primary, #13a46c);
}

/* Theme text */
.dashboard-theme-label {
    display: inline-flex;
    align-items: center;

    min-width: 30px;

    font-size: 12px;
    font-weight: 650;
    line-height: 1;

    white-space: nowrap;
}

/* Chevron */
.dashboard-theme-chevron {
    display: grid;

    width: 16px;
    height: 16px;

    place-items: center;

    flex: 0 0 16px;

    color: currentColor;

    opacity: 0.7;

    transition:
        transform 0.18s ease,
        opacity 0.18s ease;
}

.dashboard-theme-trigger[aria-expanded='true'] .dashboard-theme-chevron {
    transform: rotate(180deg);
    opacity: 1;
}

/* ============================================================
   THEME MENU
   ============================================================ */

.dashboard-theme-menu {
    position: absolute;

    top: calc(100% + 9px);
    right: 0;

    z-index: 1000;

    width: 170px;

    padding: 6px;

    border: 1px solid var(--border, #dce3ec);
    border-radius: 13px;

    background: var(--surface-elevated, var(--surface, #ffffff));

    color: var(--text-primary, #142033);

    box-shadow:
        0 18px 40px rgba(15, 23, 42, 0.16),
        0 3px 10px rgba(15, 23, 42, 0.06);

    animation: dashboard-theme-menu-in 0.14s ease-out;
}

@keyframes dashboard-theme-menu-in {
    from {
        opacity: 0;
        transform: translateY(-4px) scale(0.98);
    }

    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

/* Every option */
.dashboard-theme-menu button {
    display: flex;

    width: 100%;
    min-height: 38px;

    align-items: center;

    gap: 9px;

    padding: 7px 9px;

    border: 0;
    border-radius: 9px;

    background: transparent;

    /*
     * Important:
     * Explicit text color is used here so dark-mode hover
     * never turns the label white-on-white.
     */
    color: var(--text-secondary, #526173);

    font-family: inherit;
    font-size: 12px;
    font-weight: 550;

    text-align: left;

    cursor: pointer;

    transition:
        background-color 0.15s ease,
        color 0.15s ease,
        transform 0.12s ease;
}

/* Hover */
.dashboard-theme-menu button:hover {
    background: rgba(19, 164, 108, 0.1);

    color: var(--text-primary, #142033);
}

/* Keyboard focus */
.dashboard-theme-menu button:focus-visible {
    outline: 2px solid rgba(19, 164, 108, 0.45);
    outline-offset: -2px;

    background: rgba(19, 164, 108, 0.08);

    color: var(--text-primary, #142033);
}

/* Selected */
.dashboard-theme-menu button.selected {
    background: rgba(19, 164, 108, 0.12);

    color: var(--text-primary, #142033);
}

/* Selected + hover */
.dashboard-theme-menu button.selected:hover {
    background: rgba(19, 164, 108, 0.16);

    color: var(--text-primary, #142033);
}

/* Prevent text disappearing in dark theme */
.dashboard-theme-menu button > span {
    color: inherit;
}

.dashboard-theme-option-label {
    flex: 1;

    color: inherit;

    white-space: nowrap;
}

/* Option icons */
.dashboard-theme-option-icon {
    display: grid;

    width: 23px;
    height: 23px;

    place-items: center;

    flex: 0 0 23px;

    border-radius: 7px;

    color: currentColor;
}

.theme-light-icon {
    color: #d99a00;
    background: rgba(245, 158, 11, 0.1);
}

.theme-dark-icon {
    color: #6d7cff;
    background: rgba(99, 102, 241, 0.11);
}

.theme-system-icon {
    color: #64748b;
    background: rgba(100, 116, 139, 0.1);
}

/* Check mark */
.dashboard-theme-check {
    display: grid;

    width: 18px;
    height: 18px;

    place-items: center;

    margin-left: auto;

    flex: 0 0 18px;

    color: var(--primary, #13a46c);
}

/* ============================================================
   DARK MODE
   Explicit selectors make the dropdown readable even if the
   global CSS variables are imperfect.
   ============================================================ */

:global(.dark) .dashboard-theme-trigger,
:global([data-theme='dark']) .dashboard-theme-trigger {
    border-color: #2a394b;

    background: #111c2b;

    color: #b8c5d5;
}

:global(.dark) .dashboard-theme-trigger:hover,
:global(.dark) .dashboard-theme-trigger[aria-expanded='true'],
:global([data-theme='dark']) .dashboard-theme-trigger:hover,
:global([data-theme='dark']) .dashboard-theme-trigger[aria-expanded='true'] {
    border-color: rgba(19, 164, 108, 0.55);

    background: rgba(19, 164, 108, 0.1);

    color: #f5f8fc;
}

:global(.dark) .dashboard-theme-menu,
:global([data-theme='dark']) .dashboard-theme-menu {
    border-color: #2a394b;

    background: #111c2b;

    color: #e8eef6;

    box-shadow:
        0 20px 44px rgba(0, 0, 0, 0.38),
        0 5px 14px rgba(0, 0, 0, 0.22);
}

:global(.dark) .dashboard-theme-menu button,
:global([data-theme='dark']) .dashboard-theme-menu button {
    color: #aebdce;
}

:global(.dark) .dashboard-theme-menu button:hover,
:global([data-theme='dark']) .dashboard-theme-menu button:hover {
    background: rgba(19, 164, 108, 0.14);

    color: #ffffff;
}

:global(.dark) .dashboard-theme-menu button.selected,
:global([data-theme='dark']) .dashboard-theme-menu button.selected {
    background: rgba(19, 164, 108, 0.17);

    color: #ffffff;
}

:global(.dark) .dashboard-theme-menu button.selected:hover,
:global([data-theme='dark']) .dashboard-theme-menu button.selected:hover {
    background: rgba(19, 164, 108, 0.22);

    color: #ffffff;
}

:global(.dark) .dashboard-theme-option-icon,
:global([data-theme='dark']) .dashboard-theme-option-icon {
    color: inherit;
}

:global(.dark) .theme-light-icon,
:global([data-theme='dark']) .theme-light-icon {
    color: #fbbf24;

    background: rgba(251, 191, 36, 0.12);
}

:global(.dark) .theme-dark-icon,
:global([data-theme='dark']) .theme-dark-icon {
    color: #a5b4fc;

    background: rgba(129, 140, 248, 0.14);
}

:global(.dark) .theme-system-icon,
:global([data-theme='dark']) .theme-system-icon {
    color: #cbd5e1;

    background: rgba(203, 213, 225, 0.1);
}

/* ============================================================
   PROFILE MENU
   ============================================================ */

.profile-wrap {
    position: relative;
    flex: 0 0 auto;
}

/* Keep the global toolbar geometry identical on every backend page. */
:global(.topbar) {
    box-sizing: border-box;
    width: 100%;
    flex: 0 0 var(--topbar-height, 58px);
}
:global(.topbar-search-wrap) {
    flex: 1 1 610px;
    width: min(610px, 100%);
    max-width: 610px;
    min-width: 180px;
}
:global(.topbar-search) {
    width: 100%;
    max-width: none;
    box-sizing: border-box;
}
:global(.topbar-actions) {
    flex: 0 0 auto;
    gap: 7px;
}
:global(.profile) {
    min-width: 190px;
    max-width: 250px;
}
:global(.profile-copy) {
    min-width: 0;
    flex: 1 1 auto;
}
:global(.profile-copy strong) {
    overflow: hidden;
    max-width: 158px;
    text-overflow: ellipsis;
    white-space: nowrap;
}
:global(.profile-menu) {
    width: 280px;
    max-width: min(280px, calc(100vw - 24px));
}
:global(.profile-menu-designation) {
    color: var(--text-secondary, #64748b) !important;
    font-size: 9px !important;
    margin-top: 3px;
}

.profile-menu {
    position: absolute;

    top: calc(100% + 9px);
    right: 0;

    z-index: 1000;

    display: flex;
    min-width: 210px;

    flex-direction: column;

    padding: 12px;

    border: 1px solid var(--border, #dce3ec);
    border-radius: 13px;

    background: var(--surface-elevated, var(--surface, #ffffff));

    color: var(--text-primary, #142033);

    box-shadow: 0 18px 40px rgba(15, 23, 42, 0.16);
}

.profile-menu-identity{display:flex;align-items:center;gap:10px;padding:4px 4px 12px}.profile-menu-avatar{display:grid;place-items:center;width:42px;height:42px;flex:0 0 42px;border-radius:13px;background:linear-gradient(145deg,#0a9b62,#05633f);color:#fff;font-size:17px;font-weight:800}.profile-menu-identity strong,.profile-menu-identity span,.profile-menu-identity small{display:block}.profile-menu-identity strong{font-size:12px}.profile-menu-identity span{font-size:10px;color:var(--text-secondary,#64748b);margin-top:3px;overflow-wrap:anywhere}.profile-menu-identity small{font-size:9px;color:#07854e;margin-top:5px}.profile-menu-identity small i{display:inline-block;width:6px;height:6px;border-radius:50%;background:#10b981;margin-right:4px}.avatar img,.profile-menu-avatar img{width:100%;height:100%;display:block;object-fit:cover;border-radius:inherit}
.profile-menu-divider{height:1px;background:var(--border,#e2e8f0);margin:4px 0 7px}.profile-menu button{display:flex;align-items:center;gap:9px;min-height:37px}.profile-menu button svg{color:var(--text-secondary,#64748b)}.profile-menu-arrow{margin-left:auto}.profile-menu button.profile-logout{color:#c2413a}.profile-menu button.profile-logout svg{color:inherit}
.profile-menu strong {
    display: block;

    margin-bottom: 3px;

    color: inherit;

    font-size: 13px;
    font-weight: 700;
}

.profile-menu > span {
    display: block;

    margin-bottom: 10px;

    color: var(--text-secondary, #64748b);

    font-size: 11px;
}

.profile-menu button {
    width: 100%;

    padding: 8px 9px;

    border: 0;
    border-radius: 8px;

    background: transparent;

    color: var(--text-secondary, #526173);

    font-family: inherit;
    font-size: 12px;

    text-align: left;

    cursor: pointer;
}

.profile-menu button:hover {
    background: rgba(19, 164, 108, 0.09);

    color: var(--text-primary, #142033);
}

/* ============================================================
   MOBILE
   ============================================================ */

@media (max-width: 900px) {
    :global(.profile) { min-width: 0; }
    :global(.profile-copy) { display: none; }
}

@media (max-width: 760px) {
    :global(.topbar-search-wrap) { max-width: none; min-width: 0; }
    :global(.topbar-actions) { gap: 3px; }
    :global(.profile-menu) { position: fixed; top: 66px; right: 10px; }
    .dashboard-theme-label,
    .dashboard-theme-chevron {
        display: none;
    }

    .dashboard-theme-trigger {
        width: 42px;

        padding: 0;
    }

    .dashboard-theme-menu {
        right: -4px;
    }
}

.topbar-search-wrap{position:relative;flex:1 1 610px;min-width:180px;max-width:610px}
.topbar-search.focused{border-color:rgba(19,164,108,.55);box-shadow:0 0 0 3px rgba(19,164,108,.09)}
.search-clear{border:0;background:transparent;color:var(--text-secondary);font-size:20px;cursor:pointer}
.workspace-action-wrap{position:relative;display:flex}.create-popover{width:min(290px,calc(100vw - 24px))}.quick-create-item{display:flex;width:100%;align-items:center;gap:11px;padding:12px 15px;border:0;border-bottom:1px solid var(--border,#edf1f5);background:transparent;color:var(--text-primary,#142033);text-align:left;cursor:pointer}.quick-create-item:hover{background:var(--surface-secondary,#f8fafc)}.quick-create-item>svg{color:#07854e;flex:0 0 auto}.quick-create-item span,.quick-create-item strong,.quick-create-item small{display:block}.quick-create-item strong{font-size:12px}.quick-create-item small{font-size:10px;color:var(--text-secondary,#718096);margin-top:3px}
.workspace-popover{position:absolute;top:calc(100% + 11px);right:0;z-index:1300;background:var(--surface-elevated,var(--surface,#fff));border:1px solid var(--border,#dce3ec);border-radius:15px;box-shadow:0 22px 55px rgba(15,23,42,.18);color:var(--text-primary,#142033);overflow:hidden}
.search-popover{left:0;right:auto;width:min(520px,calc(100vw - 32px));max-height:440px;overflow:auto}
.notification-popover{width:min(390px,calc(100vw - 24px));max-height:520px;overflow:auto}
.workspace-popover-head{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:14px 16px;border-bottom:1px solid var(--border,#e2e8f0)}
.workspace-popover-head strong,.workspace-popover-head small{display:block}
.workspace-popover-head strong{font-size:13px}.workspace-popover-head small{font-size:10px;color:var(--text-secondary,#718096);margin-top:3px}
.workspace-popover-head b{font-size:10px;color:#07854e;background:#e8f7ef;padding:5px 8px;border-radius:20px}
.search-result,.notification-item{display:flex;width:100%;align-items:center;gap:11px;padding:11px 14px;border:0;border-bottom:1px solid var(--border,#edf1f5);background:transparent;color:inherit;text-align:left;cursor:pointer}
.search-result:hover,.notification-item:hover{background:var(--surface-secondary,#f8fafc)}
.result-type{min-width:68px;text-transform:uppercase;font-size:9px;font-weight:800;color:#07854e;background:#e8f7ef;padding:5px 7px;border-radius:6px;text-align:center}
.result-copy,.notification-copy{display:block;flex:1;min-width:0}.result-copy strong,.result-copy small,.notification-copy strong,.notification-copy small,.notification-copy time{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.result-copy strong,.notification-copy strong{font-size:12px}.result-copy small,.notification-copy small{font-size:10px;color:var(--text-secondary,#718096);margin-top:3px}
.notification-copy time{font-size:9px;color:var(--text-secondary,#94a3b8);margin-top:5px}
.notification-dot{width:8px;height:8px;border-radius:50%;background:transparent;flex:0 0 8px}.notification-item.unread .notification-dot{background:#0b9a61}.notification-item.unread{background:rgba(11,154,97,.045)}
.workspace-empty{padding:28px 16px;text-align:center;color:var(--text-secondary,#718096);font-size:11px}
@media(max-width:760px){.topbar-search-wrap{max-width:none}.search-popover{position:fixed;left:12px;right:12px;top:68px;width:auto}.notification-popover{position:fixed;right:10px;top:68px}}

.profile .avatar{overflow:hidden;display:grid;place-items:center}
.profile .avatar img,.profile-menu-avatar img{width:100%;height:100%;display:block;object-fit:cover;border-radius:inherit}
</style>
