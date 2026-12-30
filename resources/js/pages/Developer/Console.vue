<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import Swal from 'sweetalert2';

interface Summary {
    modules: number;
    disabled_modules: number;
    flags: number;
    enabled_flags: number;
    menus: number;
    hidden_menus: number;
}
const summary = ref<Summary>({
    modules: 0,
    disabled_modules: 0,
    flags: 0,
    enabled_flags: 0,
    menus: 0,
    hidden_menus: 0,
});
const loading = ref(true);
const error = ref('');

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


async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const headers = {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        };
        const [modules, flags, menus] = await Promise.all([
            fetch('/api/v1/backend/modules', {
                headers,
                credentials: 'same-origin',
            }),
            fetch('/api/v1/backend/feature-flags', {
                headers,
                credentials: 'same-origin',
            }),
            fetch('/api/v1/backend/menu-registry', {
                headers,
                credentials: 'same-origin',
            }),
        ]);
        if (!modules.ok || !flags.ok || !menus.ok)
            throw new Error('Unable to load the Developer Console summary.');
        const [m, f, n] = await Promise.all([
            modules.json(),
            flags.json(),
            menus.json(),
        ]);
        const moduleRows = Array.isArray(m.data) ? m.data : [];
        const flagRows = Array.isArray(f.data) ? f.data : [];
        const menuRows = Array.isArray(n.data) ? n.data : [];
        summary.value = {
            modules: moduleRows.length,
            disabled_modules: moduleRows.filter(
                (item: { state: string }) => item.state === 'disabled',
            ).length,
            flags: flagRows.length,
            enabled_flags: flagRows.filter(
                (item: { is_enabled: boolean }) => item.is_enabled,
            ).length,
            menus: menuRows.length,
            hidden_menus: menuRows.filter(
                (item: { is_visible: boolean }) => !item.is_visible,
            ).length,
        };
    } catch (cause) {
        notifyDeveloper(
            'error',
            'Unable to load Developer Console',
            cause instanceof Error ? cause.message : 'Unable to load system controls.',
        );
    } finally {
        loading.value = false;
    }
}
onMounted(() => {
    void load();
});
</script>

<template>
    <Head title="Developer Console" />
    <ErpLayout>
        <div class="developer-console-page order-master-page">
            <header class="console-header">
                <div class="console-heading">
                    <nav class="console-breadcrumb" aria-label="Breadcrumb"><span>Workspace</span><span>›</span><strong>Developer</strong></nav>
                    <div class="console-title-row"><span class="console-title-icon"><Icon name="developer" :size="20" /></span><div><span class="console-eyebrow">PLATFORM CONTROL PLANE</span><h1>Developer Console</h1><p>Manage modules, feature rollout, navigation and external integrations from one workspace.</p></div></div>
                </div>
                <button class="console-refresh" type="button" :disabled="loading" @click="load"><Icon name="refresh" :size="15" /><span>{{ loading ? 'Refreshing…' : 'Refresh data' }}</span></button>
            </header>

            <section class="console-section-label"><div><span>CONTROL CENTRE</span><h2>System workspaces</h2><p>Live counts are loaded from the backend registries.</p></div><span class="console-live"><i></i>{{ loading ? 'Updating' : 'Connected' }}</span></section>
            <section class="console-workspace-grid">
                <Link href="/backend/developer/modules" class="console-workspace-card">
                    <div class="console-card-top"><span class="console-card-icon is-blue"><Icon name="developer" :size="18" /></span><span class="console-card-arrow">↗</span></div>
                    <span class="console-card-kicker">PLATFORM ARCHITECTURE</span><h3>Module Registry</h3><p>Manage module lifecycle, availability and system capabilities.</p>
                    <div class="console-card-metric"><strong>{{ loading ? '—' : summary.modules }}</strong><span>total modules</span><em>{{ summary.disabled_modules }} disabled</em></div>
                    <div class="console-card-footer">Open module management <span>→</span></div>
                </Link>
                <Link href="/backend/developer/feature-flags" class="console-workspace-card">
                    <div class="console-card-top"><span class="console-card-icon is-violet"><Icon name="activity" :size="18" /></span><span class="console-card-arrow">↗</span></div>
                    <span class="console-card-kicker">RELEASE MANAGEMENT</span><h3>Feature Flags</h3><p>Control feature rollout by environment and percentage.</p>
                    <div class="console-card-metric"><strong>{{ loading ? '—' : summary.flags }}</strong><span>registered flags</span><em>{{ summary.enabled_flags }} enabled</em></div>
                    <div class="console-card-footer">Manage feature rollout <span>→</span></div>
                </Link>
                <Link href="/backend/developer/menu-registry" class="console-workspace-card">
                    <div class="console-card-top"><span class="console-card-icon is-teal"><Icon name="developer" :size="18" /></span><span class="console-card-arrow">↗</span></div>
                    <span class="console-card-kicker">NAVIGATION CONTROL</span><h3>Menu Registry</h3><p>Manage sidebar structure, visibility and permission mapping.</p>
                    <div class="console-card-metric"><strong>{{ loading ? '—' : summary.menus }}</strong><span>navigation items</span><em>{{ summary.hidden_menus }} hidden</em></div>
                    <div class="console-card-footer">Manage navigation <span>→</span></div>
                </Link>
                <Link href="/backend/developer/api-providers" class="console-workspace-card">
                    <div class="console-card-top"><span class="console-card-icon is-amber"><Icon name="tool" :size="18" /></span><span class="console-card-arrow">↗</span></div>
                    <span class="console-card-kicker">INTEGRATION LAYER</span><h3>API & Providers</h3><p>Configure payment, courier, analytics and external services.</p>
                    <div class="console-card-metric"><strong>API</strong><span>provider settings</span><em>Encrypted credentials</em></div>
                    <div class="console-card-footer">Open integrations <span>→</span></div>
                </Link>
                <Link href="/backend/settings/system" class="console-workspace-card">
                    <div class="console-card-top"><span class="console-card-icon is-green"><Icon name="settings" :size="18" /></span><span class="console-card-arrow">↗</span></div>
                    <span class="console-card-kicker">SYSTEM CONFIGURATION</span><h3>System Settings</h3><p>Review business identity, localization, currency and security configuration.</p>
                    <div class="console-card-metric"><strong>Core</strong><span>platform settings</span><em>Permission protected</em></div>
                    <div class="console-card-footer">Open system settings <span>→</span></div>
                </Link>
                <Link href="/backend/settings/activity-logs" class="console-workspace-card">
                    <div class="console-card-top"><span class="console-card-icon is-rose"><Icon name="activity" :size="18" /></span><span class="console-card-arrow">↗</span></div>
                    <span class="console-card-kicker">AUDIT & GOVERNANCE</span><h3>Activity Logs</h3><p>Review immutable administrative and system activity records.</p>
                    <div class="console-card-metric"><strong>Audit</strong><span>event history</span><em>Traceable changes</em></div>
                    <div class="console-card-footer">Review audit trail <span>→</span></div>
                </Link>
            </section>
            <section class="console-principles">
                <div class="principles-heading"><span class="principles-icon"><Icon name="shield-check" :size="18" /></span><div><span class="console-card-kicker">GOVERNANCE MODEL</span><h2>Control-plane principles</h2><p>These controls are designed to keep configuration separate from authorization.</p></div></div>
                <div class="principles-grid"><div><b>01</b><strong>Authorization first</strong><p>Module state never replaces user permissions.</p></div><div><b>02</b><strong>Navigation is not access</strong><p>Hiding a menu does not grant or revoke backend access.</p></div><div><b>03</b><strong>Safe rollout</strong><p>Feature flags control rollout, not authorization.</p></div><div><b>04</b><strong>Auditable changes</strong><p>Administrative changes are recorded in the activity log.</p></div></div>
            </section>
        </div>
    </ErpLayout>
</template>

<style scoped>
.developer-console-page{width:100%;min-width:0;padding:0 0 24px;color:var(--ms-text-body,#334155)}.console-header{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;margin-bottom:25px}.console-heading{min-width:0}.console-breadcrumb{display:flex;gap:8px;align-items:center;margin-bottom:11px;color:var(--ms-text-muted,#8490a1);font-size:11px;font-weight:650}.console-breadcrumb strong{color:var(--ms-text-heading,#172033)}.console-title-row{display:flex;align-items:center;gap:13px}.console-title-icon{display:grid;place-items:center;width:46px;height:46px;flex:0 0 46px;border:1px solid #cdece0;border-radius:14px;background:#effaf5;color:#07966d}.console-eyebrow,.console-card-kicker{display:block;color:#07966d;font-size:9px;font-weight:850;letter-spacing:.14em}.console-title-row h1{margin:2px 0 4px;color:var(--ms-text-heading,#172033);font-size:25px;font-weight:780;letter-spacing:-.04em}.console-title-row p{max-width:690px;margin:0;color:var(--ms-text-muted,#7b8797);font-size:12px;line-height:1.55}.console-refresh{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:40px;padding:0 14px;border:1px solid var(--ms-border,#e2e8f0);border-radius:10px;background:var(--ms-surface,#fff);color:var(--ms-text-body,#334155);font-size:11px;font-weight:750;transition:.16s}.console-refresh:hover{border-color:#9bd9c4;background:#f4fbf8}.console-refresh:disabled{opacity:.55;cursor:wait}.console-alert{display:flex;align-items:center;gap:9px;margin-bottom:18px;padding:12px 14px;border:1px solid #f2cccc;border-radius:11px;background:#fff7f7;color:#b42332;font-size:12px}.console-section-label{display:flex;align-items:flex-end;justify-content:space-between;gap:12px;margin:0 0 13px}.console-section-label>div>span{color:#07966d;font-size:9px;font-weight:850;letter-spacing:.14em}.console-section-label h2{margin:3px 0;color:var(--ms-text-heading,#172033);font-size:17px;font-weight:780;letter-spacing:-.02em}.console-section-label p{margin:0;color:var(--ms-text-muted,#8792a1);font-size:11px}.console-live{display:flex;align-items:center;gap:7px;padding:6px 10px;border:1px solid #dcefe7;border-radius:20px;background:#f3fbf7;color:#07845f;font-size:10px;font-weight:750}.console-live i{width:6px;height:6px;border-radius:50%;background:#0ba875;box-shadow:0 0 0 3px rgba(11,168,117,.1)}.console-workspace-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.console-workspace-card{display:flex;min-width:0;flex-direction:column;padding:17px;border:1px solid var(--ms-border,#e4e9f0);border-radius:15px;background:var(--ms-surface,#fff);box-shadow:0 3px 12px rgba(15,23,42,.025);text-decoration:none;transition:transform .18s,border-color .18s,box-shadow .18s}.console-workspace-card:hover{transform:translateY(-2px);border-color:#b8e4d3;box-shadow:0 9px 22px rgba(15,23,42,.06)}.console-card-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:14px}.console-card-icon{display:grid;place-items:center;width:38px;height:38px;border-radius:11px}.console-card-icon.is-blue{background:#eff6ff;color:#3676d9}.console-card-icon.is-violet{background:#f3efff;color:#7955c8}.console-card-icon.is-teal{background:#eaf8f6;color:#0d9585}.console-card-icon.is-amber{background:#fff7e8;color:#b7791f}.console-card-icon.is-green{background:#eaf8f1;color:#07966d}.console-card-icon.is-rose{background:#fff0f1;color:#d04c64}.console-card-arrow{color:#a3adba;font-size:17px}.console-workspace-card .console-card-kicker{font-size:8px}.console-workspace-card h3{margin:4px 0 5px;color:var(--ms-text-heading,#172033);font-size:15px;font-weight:780;letter-spacing:-.02em}.console-workspace-card>p{min-height:34px;margin:0;color:var(--ms-text-muted,#7b8797);font-size:11px;line-height:1.55}.console-card-metric{display:flex;align-items:baseline;gap:7px;margin-top:17px;padding-top:13px;border-top:1px solid #eef1f4}.console-card-metric strong{color:var(--ms-text-heading,#172033);font-size:23px;font-weight:800;letter-spacing:-.04em}.console-card-metric span{color:var(--ms-text-muted,#8490a1);font-size:10px}.console-card-metric em{margin-left:auto;color:var(--ms-text-faint,#9aa3af);font-size:9px;font-style:normal}.console-card-footer{display:flex;justify-content:space-between;align-items:center;margin-top:13px;color:#078e68;font-size:10px;font-weight:800}.console-principles{margin-top:17px;padding:18px;border:1px solid var(--ms-border,#e4e9f0);border-radius:15px;background:var(--ms-surface,#fff);box-shadow:0 3px 12px rgba(15,23,42,.02)}.principles-heading{display:flex;align-items:center;gap:11px}.principles-icon{display:grid;place-items:center;width:36px;height:36px;border-radius:10px;background:#effaf5;color:#07966d}.principles-heading h2{margin:3px 0;color:var(--ms-text-heading,#172033);font-size:14px;font-weight:780}.principles-heading p{margin:0;color:var(--ms-text-muted,#8792a1);font-size:10px}.principles-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-top:16px}.principles-grid>div{padding:12px;border:1px solid #edf0f4;border-radius:11px;background:#fbfcfd}.principles-grid b{display:block;margin-bottom:7px;color:#07966d;font-size:9px;letter-spacing:.1em}.principles-grid strong{color:var(--ms-text-heading,#172033);font-size:11px}.principles-grid p{margin:4px 0 0;color:var(--ms-text-muted,#8490a1);font-size:10px;line-height:1.5}@media(max-width:1050px){.console-workspace-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.principles-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:620px){.console-header{align-items:stretch;flex-direction:column}.console-refresh{align-self:flex-start}.console-title-row h1{font-size:21px}.console-workspace-grid{grid-template-columns:1fr}.console-workspace-card>p{min-height:0}.principles-grid{grid-template-columns:1fr}.console-section-label{align-items:flex-start;flex-direction:column}}

.console-alert{display:flex;align-items:flex-start;gap:10px;padding:13px 15px;border:1px solid #fecdd3;border-radius:12px;background:#fff1f2;color:#be123c;font-size:11px;font-weight:650;line-height:1.5}
.console-alert :deep(svg){flex:0 0 auto;margin-top:1px}

:global(.madina-developer-toast){display:flex!important;align-items:center!important;gap:10px!important;min-width:min(360px,calc(100vw - 28px))!important;padding:13px 15px!important;border:1px solid #e5eaf0!important;border-radius:14px!important;background:#fff!important;box-shadow:0 16px 42px rgba(15,23,42,.16)!important}
:global(.madina-developer-toast .swal2-title){margin:0!important;padding:0!important;color:#172033!important;font-size:12px!important;font-weight:800!important;line-height:1.35!important;text-align:left!important}
:global(.madina-developer-toast .swal2-html-container){margin:3px 0 0!important;color:#64748b!important;font-size:10px!important;line-height:1.45!important;text-align:left!important}
:global(.madina-developer-toast .swal2-icon){width:25px!important;height:25px!important;margin:0!important;border-width:2px!important;font-size:8px!important}
:global(.madina-developer-toast .swal2-timer-progress-bar){height:3px!important;background:#07966d!important}
</style>
