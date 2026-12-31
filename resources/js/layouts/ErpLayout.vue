<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Sidebar from '@/components/layout/Sidebar.vue';
import Topbar from '@/components/layout/Topbar.vue';
import ChatDock from '@/components/layout/ChatDock.vue';
import CalendarDock from '@/components/layout/CalendarDock.vue';
import { useTheme } from '@/composables/useTheme';

interface ErpLayoutProps {
    userName?: string;
    userEmail?: string;
}

const props = defineProps<ErpLayoutProps>();

const collapsed = ref(false);
const SIDEBAR_STORAGE_KEY = 'madina-scale-sidebar-collapsed';
const mobileOpen = ref(false);
const chatOpen = ref(false);
const calendarOpen = ref(false);
const unreadMessages = ref(0);

function openCalendarFromDashboard(): void {
    calendarOpen.value = true;
    chatOpen.value = false;
}
onMounted(() => {
    collapsed.value = localStorage.getItem(SIDEBAR_STORAGE_KEY) === '1';
    window.addEventListener('workspace:open-calendar', openCalendarFromDashboard);
});
watch(collapsed, (value) => {
    if (typeof window !== 'undefined') {
        localStorage.setItem(SIDEBAR_STORAGE_KEY, value ? '1' : '0');
    }
});
onBeforeUnmount(() => window.removeEventListener('workspace:open-calendar', openCalendarFromDashboard));

const { mode, setTheme } = useTheme();
const page = usePage<any>();

// The authenticated Inertia payload is the single source of truth. Optional page
// props remain as a backwards-compatible fallback for older controllers.
const userName = computed(() => String(page.props.auth?.user?.name || props.userName || 'Workspace user'));
const userEmail = computed(() => String(page.props.auth?.user?.email || props.userEmail || ''));

function toggleSidebar(): void {
    collapsed.value = !collapsed.value;
}

function openMobileSidebar(): void {
    mobileOpen.value = true;
}

function closeMobileSidebar(): void {
    mobileOpen.value = false;
}
</script>

<template>
    <div class="erp-shell">
        <Sidebar
            :collapsed="collapsed"
            :mobile-open="mobileOpen"
            @toggle="toggleSidebar"
            @close-mobile="closeMobileSidebar"
        />

        <div class="erp-main" :class="{ 'sidebar-collapsed': collapsed }">
            <Topbar
                :user-name="userName"
                :user-email="userEmail"
                 :theme="mode" :unread-messages="unreadMessages" :chat-open="chatOpen" :calendar-open="calendarOpen"
                @toggle-sidebar="openMobileSidebar"
                @set-theme="setTheme"
                @open-chat="chatOpen = !chatOpen; calendarOpen = false"
                @open-calendar="calendarOpen = !calendarOpen; chatOpen = false"
            />
            <ChatDock :open="chatOpen" :user-name="userName" @close="chatOpen = false" @unread-count="unreadMessages = $event" />
            <CalendarDock :open="calendarOpen" @close="calendarOpen = false" />

            <main id="main-content" class="erp-content" tabindex="-1">
                <Transition name="erp-page" mode="out-in">
                    <div :key="page.url" class="erp-page-transition">
                        <slot />
                    </div>
                </Transition>
            </main>
        </div>
    </div>
</template>

<style scoped>
.erp-page-enter-active,
.erp-page-leave-active {
    transition:
        opacity 180ms ease,
        transform 180ms ease;
    will-change: opacity, transform;
}
.erp-page-enter-from {
    opacity: 0;
    transform: translateY(8px);
}
.erp-page-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}
.erp-page-transition {
    min-width: 0;
}
@media (prefers-reduced-motion: reduce) {
    .erp-page-enter-active,
    .erp-page-leave-active {
        transition: none;
    }
    .erp-page-enter-from,
    .erp-page-leave-to {
        opacity: 1;
        transform: none;
    }
}
</style>
