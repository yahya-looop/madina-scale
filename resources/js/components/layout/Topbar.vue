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
    chatOpen?: boolean;
    calendarOpen?: boolean;
}>();


const page = usePage<any>();
const authUser = computed(() => page.props.auth?.user || {});
const displayName = computed(() => String(props.userName || authUser.value.name || 'Workspace user'));
const displayEmail = computed(() => String(props.userEmail || authUser.value.email || ''));
const displayDesignation = computed(() => String(authUser.value.designation || 'MADINA Scale workspace'));
const displayRole = computed(() => {
    const roles = page.props.auth?.roles;
    if (Array.isArray(roles) && roles.length) {
        return roles.map((role: any) => String(role?.name || '')).filter(Boolean).join(' · ');
    }
    return String(authUser.value.designation || 'Team member');
});
const accountStatus = computed(() => String(authUser.value.status || 'active').toLowerCase());

const profileAvatar = computed(() => {
    const avatar = String(authUser.value.avatar || '');
    return /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(avatar) ? `/avatars/${avatar}.svg?v=${encodeURIComponent(avatar)}` : '';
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
    searchTimer = setTimeout(() => void runSearch(value), 180);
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
                    placeholder="Search name, phone, order ID, invoice, product, model…" @focus="searchOpen = true; notificationOpen = false" />
                <kbd>Ctrl + K</kbd>
                <button v-if="searchQuery" class="search-clear" type="button" @click="searchQuery='';searchResults=[]" aria-label="Clear search">×</button>
            </div>
            <div v-if="searchOpen && searchQuery.trim().length >= 2" class="workspace-popover search-popover">
                <div class="workspace-popover-head"><div><strong>Workspace search</strong><small>Names, phone, order IDs, invoices, products & models</small></div><small>{{ searchLoading ? 'Searching…' : `${searchResults.length} results` }}</small></div>
                <button v-for="(item,index) in searchResults" :key="`${item.type}-${item.url}-${index}`" class="search-result" @click="goToResult(item)">
                    <span class="result-type">{{ item.type }}</span><span class="result-copy"><strong>{{item.title}}</strong><small>{{item.subtitle}}</small></span><Icon name="chevron-right" :size="15"/>
                </button>
                <div v-if="!searchLoading && !searchResults.length" class="workspace-empty">No matching records found. Try a name, phone number, ID, SKU or model.</div>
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
                <button class="icon-btn notification-btn" :class="{ active: notificationOpen }" type="button" aria-label="Notifications" :aria-expanded="notificationOpen" @click="openNotifications">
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
            <button class="icon-btn notification-btn" :class="{ active: props.chatOpen }" type="button" aria-label="Open messages" @click="emit('openChat')">
                <Icon name="message-circle" :size="20" />
                <span v-if="props.unreadMessages">{{ props.unreadMessages > 99 ? '99+' : props.unreadMessages }}</span>
            </button>

            <!-- Calendar -->
            <button class="icon-btn" :class="{ active: props.calendarOpen }" type="button" aria-label="Open calendar and planner" title="Calendar & Planner" @click="emit('openCalendar')">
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

            <!-- Profile & account menu -->
            <div class="profile-wrap">
                <button
                    class="profile"
                    :class="{ 'is-open': profileOpen }"
                    type="button"
                    :aria-expanded="profileOpen"
                    aria-haspopup="menu"
                    aria-controls="topbar-profile-menu"
                    aria-label="Open profile and account menu"
                    @click.stop="toggleProfileMenu"
                >
                    <span class="avatar">
                        <img v-if="profileAvatar" :src="profileAvatar" :alt="`${displayName} avatar`" />
                        <template v-else>{{ profileInitial }}</template>
                        <i class="profile-online-indicator" aria-label="Online"></i>
                    </span>

                    <span class="profile-copy">
                        <strong>{{ displayName }}</strong>
                        <small><i></i> Online</small>
                    </span>

                    <span class="profile-chevron" :class="{ rotated: profileOpen }" aria-hidden="true">
                        <Icon name="chevron-down" :size="15" />
                    </span>
                </button>

                <Transition name="profile-menu">
                    <div
                        v-if="profileOpen"
                        id="topbar-profile-menu"
                        class="profile-menu"
                        role="menu"
                        aria-label="Profile and account"
                        @click.stop
                    >
                        <div class="profile-menu-top">
                            <div class="profile-menu-identity">
                                <span class="profile-menu-avatar">
                                    <img v-if="profileAvatar" :src="profileAvatar" :alt="`${displayName} avatar`" />
                                    <template v-else>{{ profileInitial }}</template>
                                    <i class="profile-online-indicator" aria-hidden="true"></i>
                                </span>
                                <div class="profile-menu-user-copy">
                                    <strong>{{ displayName }}</strong>
                                    <span>{{ displayEmail || 'Email not provided' }}</span>
                                    <small class="profile-menu-designation">{{ displayDesignation }}</small>
                                </div>
                            </div>
                            <div class="profile-menu-meta">
                                <span class="profile-role"><Icon name="shield-check" :size="13" />{{ displayRole }}</span>
                                <span class="profile-session" :class="{ 'is-inactive': accountStatus !== 'active' }">
                                    <i></i>{{ accountStatus === 'active' ? 'Active account' : accountStatus }}
                                </span>
                            </div>
                        </div>

                        <div class="profile-menu-section-label">ACCOUNT</div>
                        <button type="button" role="menuitem" class="profile-menu-item" @click="navigateTo('/backend/account-center')">
                            <span class="profile-menu-item-icon"><Icon name="user-profile" :size="17" /></span>
                            <span class="profile-menu-item-copy"><strong>Account Center</strong><small>Profile, preferences and activity</small></span>
                            <Icon class="profile-menu-arrow" name="chevron-right" :size="15" />
                        </button>
                        <button type="button" role="menuitem" class="profile-menu-item" @click="navigateTo('/backend/account-center/preferences')">
                            <span class="profile-menu-item-icon"><Icon name="adjustments-horizontal" :size="17" /></span>
                            <span class="profile-menu-item-copy"><strong>Preferences</strong><small>Language, timezone and notifications</small></span>
                            <Icon class="profile-menu-arrow" name="chevron-right" :size="15" />
                        </button>
                        <button type="button" role="menuitem" class="profile-menu-item" @click="navigateTo('/backend/account-center/activity')">
                            <span class="profile-menu-item-icon"><Icon name="activity" :size="17" /></span>
                            <span class="profile-menu-item-copy"><strong>Account activity</strong><small>Recent account events</small></span>
                            <Icon class="profile-menu-arrow" name="chevron-right" :size="15" />
                        </button>
                        <button type="button" role="menuitem" class="profile-menu-item" @click="navigateTo('/backend/account-center/security')">
                            <span class="profile-menu-item-icon"><Icon name="shield-check" :size="17" /></span>
                            <span class="profile-menu-item-copy"><strong>Security</strong><small>Password and sign-in protection</small></span>
                            <Icon class="profile-menu-arrow" name="chevron-right" :size="15" />
                        </button>

                        <div class="profile-menu-footer">
                            <button type="button" role="menuitem" class="profile-menu-item profile-logout" @click="logout">
                                <span class="profile-menu-item-icon"><Icon name="power" :size="17" /></span>
                                <span class="profile-menu-item-copy"><strong>Sign out</strong><small>Securely end this session</small></span>
                                <Icon class="profile-menu-arrow" name="chevron-right" :size="15" />
                            </button>
                        </div>
                    </div>
                </Transition>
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
:global(.topbar .icon-btn.active) {
    color: #047a50 !important;
    background: rgba(13, 157, 99, 0.12) !important;
    border-color: rgba(13, 157, 99, 0.42) !important;
    box-shadow: inset 0 0 0 1px rgba(13, 157, 99, 0.08), 0 3px 10px rgba(13, 157, 99, 0.08);
}
:global(.topbar .icon-btn.active::after) {
    content: '';
    position: absolute;
    width: 5px;
    height: 5px;
    right: 5px;
    bottom: 5px;
    border-radius: 50%;
    background: #07965a;
}
:global(.topbar .icon-btn) { position: relative; transition: background .16s ease, border-color .16s ease, color .16s ease, box-shadow .16s ease; }
:global(.dark .topbar .icon-btn.active),
:global([data-theme='dark'] .topbar .icon-btn.active) {
    color: #5ee0a8 !important;
    background: rgba(13, 157, 99, 0.2) !important;
    border-color: rgba(74, 222, 160, 0.42) !important;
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

/* ============================================================
   CLEAN, THEME-AWARE PROFILE CONTROL & POPOVER
   ============================================================ */
.profile-wrap { position: relative; flex: 0 0 auto; }
.profile {
    display:flex; align-items:center; gap:9px;
    min-width:208px; max-width:258px; min-height:48px;
    padding:5px 9px 5px 6px;
    border:1px solid var(--border,#dce3ec); border-radius:13px;
    background:var(--surface,#fff); color:var(--text-primary,#172334);
    text-align:left; cursor:pointer;
    transition:border-color .16s ease,background .16s ease,box-shadow .16s ease;
}
.profile:hover,.profile.is-open {
    border-color:rgba(8,145,92,.42);
    background:var(--surface-secondary,#f7faf8);
    box-shadow:0 3px 12px rgba(15,23,42,.06);
}
.profile:focus-visible { outline:3px solid rgba(8,145,92,.2); outline-offset:2px; }
.profile .avatar {
    position:relative; display:grid; place-items:center;
    width:36px;height:36px;flex:0 0 36px;overflow:visible;
    border:1px solid var(--border,#dce3ec);border-radius:11px;
    background:var(--surface-secondary,#f1f5f3);
    color:var(--text-primary,#172334);font-size:14px;font-weight:750;
}
.profile .avatar img { display:block;width:100%;height:100%;object-fit:cover;object-position:center;border-radius:10px; }
.profile-online-indicator {
    position:absolute;right:-2px;bottom:-2px;width:9px;height:9px;
    border:2px solid var(--surface,#fff);border-radius:50%;background:#10b981;
}
.profile-copy { display:flex;flex:1 1 auto;flex-direction:column;gap:3px;min-width:0; }
.profile-copy strong { display:block;max-width:165px;overflow:hidden;color:var(--text-primary,#172334);font-size:11px;font-weight:700;line-height:1.25;text-overflow:ellipsis;white-space:nowrap; }
.profile-copy small { display:flex;align-items:center;gap:5px;color:#07854e;font-size:9px;font-weight:650;line-height:1.2; }
.profile-copy small i { width:6px;height:6px;flex:0 0 6px;border-radius:50%;background:#10b981; }
.profile-chevron { display:grid;place-items:center;width:25px;height:25px;flex:0 0 25px;border-radius:8px;color:var(--text-secondary,#718096);transition:transform .16s ease,background .16s ease; }
.profile-chevron.rotated { transform:rotate(180deg);background:var(--surface-secondary,#edf7f1);color:var(--primary,#07854e); }

.profile-menu {
    position:absolute;top:calc(100% + 8px);right:0;z-index:1500;
    display:block;width:304px;max-width:min(304px,calc(100vw - 20px));
    padding:0;overflow:hidden;
    border:1px solid var(--border,#dce3ec);border-radius:15px;
    background:var(--surface-elevated,var(--surface,#fff));
    color:var(--text-primary,#172334);
    box-shadow:0 16px 42px rgba(15,23,42,.14),0 3px 10px rgba(15,23,42,.05);
}
.profile-menu-top { padding:15px 15px 12px;background:var(--surface-elevated,var(--surface,#fff));border-bottom:1px solid var(--border,#edf0f4); }
.profile-menu-identity { display:flex;align-items:center;gap:11px;padding:0;min-width:0; }
.profile-menu-avatar {
    position:relative;display:grid;place-items:center;
    width:48px;height:48px;flex:0 0 48px;overflow:visible;
    border:1px solid var(--border,#dce3ec);border-radius:13px;
    background:var(--surface-secondary,#f1f5f3);
    color:var(--text-primary,#172334);font-size:17px;font-weight:750;
}
.profile-menu-avatar img { display:block;width:100%;height:100%;object-fit:cover;object-position:center;border-radius:12px; }
.profile-menu-user-copy { display:flex;flex:1;flex-direction:column;align-items:flex-start;gap:3px;min-width:0;text-align:left; }
.profile-menu-user-copy strong { display:block;max-width:100%;overflow:hidden;color:var(--text-primary,#172334);font-size:12px;font-weight:750;line-height:1.3;text-overflow:ellipsis;white-space:nowrap; }
.profile-menu-user-copy>span { max-width:100%;overflow-wrap:anywhere;color:var(--text-secondary,#718096);font-size:10px;line-height:1.35; }
.profile-menu-user-copy .profile-menu-designation { margin:1px 0 0;color:var(--text-secondary,#718096)!important;font-size:9px!important;line-height:1.35; }
.profile-menu-meta { display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:12px; }
.profile-role,.profile-session {
    display:inline-flex;align-items:center;justify-content:center;gap:5px;
    min-height:25px;padding:4px 8px;border-radius:7px;
    font-size:9px;font-weight:650;line-height:1.2;
}
.profile-role { max-width:62%;border:1px solid var(--border,#dce9e1);background:var(--surface-secondary,#f7faf8);color:var(--text-secondary,#526173); }
.profile-role :deep(svg) { flex:0 0 auto; }
.profile-session { color:#07854e;white-space:nowrap; }
.profile-session i { width:6px;height:6px;flex:0 0 6px;border-radius:50%;background:#10b981; }
.profile-session.is-inactive { color:#b45309; }
.profile-session.is-inactive i { background:#f59e0b; }
.profile-menu-section-label { padding:10px 14px 4px;color:var(--text-secondary,#8793a2);font-size:8px;font-weight:750;letter-spacing:.1em; }
.profile-menu-item {
    display:flex;align-items:center;gap:10px;
    width:calc(100% - 16px);min-height:52px;margin:2px 8px;padding:7px 8px;
    border:0;border-radius:9px;background:transparent;
    color:var(--text-primary,#263446);text-align:left;cursor:pointer;
    transition:background .14s ease,color .14s ease;
}
.profile-menu-item:hover,.profile-menu-item:focus-visible { outline:none;background:var(--surface-secondary,#f3f8f5);color:var(--primary,#087a4c); }
.profile-menu-item-icon {
    display:grid;place-items:center;width:32px;height:32px;flex:0 0 32px;
    border:1px solid var(--border,#e3ebe6);border-radius:9px;
    background:var(--surface-secondary,#f7faf8);color:var(--primary,#07854e);
}
.profile-menu-item-copy { display:flex;flex:1;flex-direction:column;align-items:flex-start;gap:3px;min-width:0;text-align:left; }
.profile-menu-item-copy strong { display:block;color:inherit;font-size:10px;font-weight:700;line-height:1.3; }
.profile-menu-item-copy small { display:block;color:var(--text-secondary,#8793a2);font-size:9px;font-weight:400;line-height:1.3; }
.profile-menu-arrow { display:block;flex:0 0 auto;margin-left:auto;color:var(--text-secondary,#9aa5b1); }
.profile-menu-footer { margin-top:5px;padding:5px 0 7px;border-top:1px solid var(--border,#edf0f4);background:var(--surface-secondary,#fafbfc); }
.profile-menu-item.profile-logout { min-height:46px;color:var(--danger,#b42318); }
.profile-menu-item.profile-logout .profile-menu-item-icon { border-color:#f1dfdc;background:#fff7f5;color:#b42318; }
.profile-menu-item.profile-logout:hover { background:#fff3f1;color:#a51f17; }
.profile-menu-enter-active,.profile-menu-leave-active { transition:opacity .14s ease,transform .14s ease; }
.profile-menu-enter-from,.profile-menu-leave-to { opacity:0;transform:translateY(-4px);transform-origin:top right; }
:global(.dark) .profile-menu,:global([data-theme='dark']) .profile-menu { border-color:#2b3948;background:#111c2b;color:#e7edf5; }
:global(.dark) .profile-menu-top,:global([data-theme='dark']) .profile-menu-top { background:#111c2b;border-color:#2b3948; }
:global(.dark) .profile-menu-user-copy strong,:global([data-theme='dark']) .profile-menu-user-copy strong { color:#eef4f8; }
:global(.dark) .profile-menu-user-copy>span,:global(.dark) .profile-menu-user-copy .profile-menu-designation,:global([data-theme='dark']) .profile-menu-user-copy>span,:global([data-theme='dark']) .profile-menu-user-copy .profile-menu-designation { color:#9eacbb!important; }
:global(.dark) .profile-menu-item,:global([data-theme='dark']) .profile-menu-item { color:#d9e3ec; }
:global(.dark) .profile-menu-item:hover,:global([data-theme='dark']) .profile-menu-item:hover { background:#1a2b3b;color:#6ee7b7; }
:global(.dark) .profile-menu-item-icon,:global([data-theme='dark']) .profile-menu-item-icon { border-color:#304254;background:#1a2b3b;color:#6ee7b7; }
:global(.dark) .profile-menu-footer,:global([data-theme='dark']) .profile-menu-footer { border-color:#2b3948;background:#0f1926; }
:global(.dark) .profile-menu-item-copy small,:global([data-theme='dark']) .profile-menu-item-copy small { color:#9eacbb; }
@media(max-width:900px) {
    .profile { min-width:44px;width:44px;min-height:44px;justify-content:center;padding:4px;gap:0; }
    .profile-copy,.profile-chevron { display:none; }
}
@media(max-width:760px) {
    .profile-menu { position:fixed;top:66px;right:10px;width:304px; }
}
@media(prefers-reduced-motion:reduce) {
    .profile,.profile-chevron,.profile-menu-enter-active,.profile-menu-leave-active,.profile-menu-item { transition:none; }
}

/* Final profile popover alignment overrides.
   These selectors intentionally outrank the legacy generic span/button rules above. */
.profile-menu .profile-menu-top { padding:14px 15px 12px; }
.profile-menu .profile-menu-identity {
    display:grid;
    grid-template-columns:48px minmax(0,1fr);
    align-items:center;
    column-gap:12px;
    min-height:52px;
    padding:0;
}
.profile-menu .profile-menu-identity > .profile-menu-avatar {
    display:grid !important;
    place-items:center;
    position:relative;
    width:48px;height:48px;min-width:48px;min-height:48px;
    margin:0;padding:0;flex:none;
    overflow:hidden;
    border:1px solid var(--border,#dce3ec);
    border-radius:13px;
    background:var(--surface-secondary,#f1f5f3);
    color:var(--text-primary,#172334);
    font-size:16px;font-weight:750;line-height:1;
    box-sizing:border-box;
}
.profile-menu .profile-menu-identity > .profile-menu-avatar img {
    display:block;width:100%;height:100%;max-width:none;max-height:none;
    margin:0;padding:0;object-fit:cover;object-position:center;
    border:0;border-radius:12px;
}
.profile-menu .profile-menu-identity > .profile-menu-avatar .profile-online-indicator {
    position:absolute;right:0;bottom:0;display:block;
    width:9px;height:9px;min-width:9px;min-height:9px;
    margin:0;padding:0;border:2px solid var(--surface,#fff);
    border-radius:50%;background:#10b981;box-sizing:content-box;
}
.profile-menu .profile-menu-identity > .profile-menu-user-copy {
    display:flex;flex-direction:column;align-items:flex-start;justify-content:center;
    gap:4px;min-width:0;margin:0;padding:0;text-align:left;
}
.profile-menu .profile-menu-identity > .profile-menu-user-copy > strong {
    display:block;width:100%;margin:0;padding:0;
    color:var(--text-primary,#172334);font-size:12px;font-weight:750;
    line-height:1.35;letter-spacing:-.01em;
}
.profile-menu .profile-menu-identity > .profile-menu-user-copy > span {
    display:block;width:100%;margin:0;padding:0;
    color:var(--text-secondary,#718096);font-size:10px;font-weight:450;
    line-height:1.35;overflow-wrap:anywhere;
}
.profile-menu .profile-menu-identity > .profile-menu-user-copy > small.profile-menu-designation {
    display:block;width:100%;margin:0;padding:0;
    color:var(--text-secondary,#718096)!important;font-size:9px!important;
    font-weight:500;line-height:1.35;
}
.profile-menu .profile-menu-meta {
    display:flex;align-items:center;justify-content:space-between;
    min-height:28px;gap:8px;margin:11px 0 0;padding:0;
}
.profile-menu .profile-role {
    display:inline-flex;align-items:center;justify-content:center;gap:5px;
    min-height:25px;margin:0;padding:4px 8px;line-height:1;
}
.profile-menu .profile-session {
    display:inline-flex;align-items:center;justify-content:center;gap:6px;
    min-height:25px;margin:0;padding:4px 0;line-height:1;
}
.profile-menu .profile-menu-section-label {
    display:flex;align-items:center;min-height:29px;
    margin:0;padding:7px 15px 4px;
    color:var(--text-secondary,#8793a2);font-size:8px;font-weight:750;
    line-height:1;letter-spacing:.1em;
}
.profile-menu button.profile-menu-item {
    display:grid !important;
    grid-template-columns:34px minmax(0,1fr) 16px;
    align-items:center;column-gap:10px;
    width:calc(100% - 16px);min-height:57px;
    margin:2px 8px;padding:8px 9px;
    border:0;border-radius:9px;box-sizing:border-box;
    text-align:left;line-height:normal;
}
.profile-menu button.profile-menu-item > .profile-menu-item-icon {
    display:grid;place-items:center;
    width:34px;height:34px;min-width:34px;min-height:34px;
    margin:0;padding:0;box-sizing:border-box;
}
.profile-menu button.profile-menu-item > .profile-menu-item-icon :deep(svg) {
    display:block;width:17px;height:17px;margin:0;
}
.profile-menu button.profile-menu-item > .profile-menu-item-copy {
    display:flex;flex-direction:column;align-items:flex-start;justify-content:center;
    gap:4px;min-width:0;margin:0;padding:0;text-align:left;
}
.profile-menu button.profile-menu-item > .profile-menu-item-copy > strong {
    display:block;width:100%;margin:0;padding:0;
    color:inherit;font-size:10px;font-weight:700;line-height:1.3;
}
.profile-menu button.profile-menu-item > .profile-menu-item-copy > small {
    display:block;width:100%;margin:0;padding:0;
    color:var(--text-secondary,#8793a2);font-size:9px;font-weight:400;line-height:1.35;
}
.profile-menu button.profile-menu-item > .profile-menu-item-copy > strong,
.profile-menu button.profile-menu-item > .profile-menu-item-copy > small { text-align:left; }
.profile-menu button.profile-menu-item > .profile-menu-item-copy > strong { overflow-wrap:anywhere; }
.profile-menu button.profile-menu-item > .profile-menu-arrow {
    display:block;width:15px;height:15px;justify-self:end;
    margin:0;color:var(--text-secondary,#9aa5b1);
}
.profile-menu .profile-menu-footer {
    margin:6px 0 0;padding:5px 0 7px;
}
.profile-menu button.profile-menu-item.profile-logout { min-height:55px; }
@media(max-width:760px) {
    .profile-menu .profile-menu-identity { grid-template-columns:46px minmax(0,1fr);column-gap:10px; }
    .profile-menu .profile-menu-identity > .profile-menu-avatar { width:46px;height:46px;min-width:46px;min-height:46px; }
}

</style>
