<script setup lang="ts">
import { computed } from 'vue';
import Swal from 'sweetalert2';
import { Head, router, useForm } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

interface TwoFactor { enabled: boolean; confirmed_at: string | null; recovery_codes_remaining: number; setup_secret: string | null; provisioning_uri: string | null; recovery_codes: string[] | null; }
interface Profile {
    id: number; name: string; email: string; designation: string | null; avatar: string;
    status: string; last_login_at: string | null; password_changed_at: string | null;
    created_at: string | null; roles: string[]; locations: string[]; locale: string; timezone: string; notification_preferences: { email: boolean; in_app: boolean; security: boolean };
}
const props = defineProps<{ profile: Profile; avatars: string[]; flashMessage?: string | null; section?: string; twoFactor: TwoFactor }>();
const activeTab = computed(() => props.section || 'profile');
function openSection(section: string) { router.get(section === 'profile' ? '/backend/account-center' : `/backend/account-center/${section}`, {}, { preserveScroll: true, preserveState: true }); }
const profileForm = useForm({
    name: props.profile.name,
    email: props.profile.email,
    designation: props.profile.designation ?? '',
    avatar: props.profile.avatar || 'avatar-01',
});
const preferencesForm = useForm({ locale: props.profile.locale || 'en', timezone: props.profile.timezone || 'Asia/Dhaka', notification_preferences: { email: props.profile.notification_preferences?.email ?? true, in_app: props.profile.notification_preferences?.in_app ?? true, security: props.profile.notification_preferences?.security ?? true } });
const twoFactorSetupForm = useForm({ current_password: '', code: '' });
const twoFactorDisableForm = useForm({ current_password: '', code: '' });
const recoveryForm = useForm({ current_password: '', code: '' });
const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});
const selectedAvatar = computed(() => `/avatars/${profileForm.avatar}.svg`);
const initials = computed(() => props.profile.name.split(/\\s+/).filter(Boolean).slice(0, 2).map(part => part[0]).join('').toUpperCase());
const passwordStrength = computed(() => {
    const value = passwordForm.password;
    if (!value) return 0;
    let score = 0;
    if (value.length >= 12) score++;
    if (/[A-Z]/.test(value) && /[a-z]/.test(value)) score++;
    if (/\\d/.test(value)) score++;
    if (/[^A-Za-z0-9]/.test(value)) score++;
    return score;
});
function notify(icon: 'success' | 'error' | 'warning' | 'info', title: string, text?: string) {
    void Swal.fire({
        toast: true,
        position: 'top-end',
        icon,
        title,
        text: text || undefined,
        showConfirmButton: false,
        timer: icon === 'error' ? 4800 : 3200,
        timerProgressBar: true,
        customClass: { popup: 'madina-account-toast' },
    });
}
function saveProfile() {
    profileForm.patch('/backend/profile', {
        preserveScroll: true,
        onSuccess: () => {
            notify('success', 'Profile updated', 'Your account information has been saved.');
            router.reload({ only: ['auth'], preserveScroll: true, preserveState: true });
        },
        onError: () => notify('error', 'Unable to save profile', 'Please review the highlighted fields and try again.'),
    });
}
function savePreferences() {
    preferencesForm.patch('/backend/account-center/preferences', {
        preserveScroll: true,
        onSuccess: () => notify('success', 'Preferences saved', 'Your account preferences have been updated.'),
        onError: () => notify('error', 'Unable to save preferences', 'Please review your selections and try again.'),
    });
}
async function changePassword() {
    const confirmation = await Swal.fire({
        icon: 'question',
        title: 'Update your password?',
        text: 'You will need to use the new password the next time you sign in.',
        showCancelButton: true,
        confirmButtonText: 'Update password',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusCancel: true,
        customClass: {
            popup: 'madina-account-swal',
            title: 'madina-account-swal-title',
            confirmButton: 'madina-account-swal-confirm',
            cancelButton: 'madina-account-swal-cancel',
        },
        buttonsStyling: false,
    });
    if (!confirmation.isConfirmed) return;
    passwordForm.patch('/backend/profile/password', {
        preserveScroll: true,
        onSuccess: () => {
            passwordForm.reset();
            notify('success', 'Password updated', 'Your account password has been changed.');
        },
        onError: () => notify('error', 'Password not updated', 'Check your current password and the new password requirements.'),
    });
}
function beginTwoFactor() {
    twoFactorSetupForm.post('/backend/account-center/security/two-factor/setup', { preserveScroll: true, onSuccess: () => notify('success', 'Setup started', 'Add the secret to your authenticator app, then verify it.'), onError: () => notify('error', 'Unable to start setup', 'Confirm your current password and try again.') });
}
function confirmTwoFactor() {
    twoFactorSetupForm.post('/backend/account-center/security/two-factor/confirm', { preserveScroll: true, onSuccess: () => { twoFactorSetupForm.reset(); notify('success', 'Two-factor authentication enabled', 'Save your recovery codes in a secure place.'); }, onError: () => notify('error', 'Verification failed', 'Check the code from your authenticator app.') });
}
async function disableTwoFactor() {
    const result = await Swal.fire({ icon: 'warning', title: 'Disable two-factor authentication?', text: 'Your account will no longer require an authenticator code at sign-in.', showCancelButton: true, confirmButtonText: 'Disable 2FA', cancelButtonText: 'Keep enabled', reverseButtons: true, customClass: { popup: 'madina-account-swal', confirmButton: 'madina-account-swal-confirm', cancelButton: 'madina-account-swal-cancel' }, buttonsStyling: false });
    if (!result.isConfirmed) return;
    twoFactorDisableForm.post('/backend/account-center/security/two-factor/disable', { preserveScroll: true, onSuccess: () => { twoFactorDisableForm.reset(); notify('success', 'Two-factor authentication disabled'); }, onError: () => notify('error', 'Could not disable 2FA', 'A valid password and authenticator or recovery code are required.') });
}
function regenerateRecoveryCodes() {
    recoveryForm.post('/backend/account-center/security/two-factor/recovery-codes', { preserveScroll: true, onSuccess: () => { recoveryForm.reset(); notify('success', 'Recovery codes regenerated', 'Your previous recovery codes are now invalid.'); }, onError: () => notify('error', 'Could not regenerate codes', 'Confirm your password and authenticator code.') });
}
function copyRecoveryCodes() {
    if (props.twoFactor.recovery_codes?.length) {
        void navigator.clipboard?.writeText(props.twoFactor.recovery_codes.join('\\n'));
        notify('success', 'Recovery codes copied');
    }
}
function formatDate(value: string | null) {
    if (!value) return 'Not available';
    return new Date(value).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
}
</script>

<template>
    <Head title="My Profile & Account" />
    <ErpLayout :user-name="profile.name" :user-email="profile.email">
        <div class="account-page order-master-page">
            <header class="account-heading">
                <div>
                    <div class="account-breadcrumb"><span>Workspace</span><Icon name="chevron-right" :size="13"/><strong>My account</strong></div>
                    <span class="account-eyebrow">PERSONAL WORKSPACE</span>
                    <h1>Account centre</h1>
                    <p>Manage your identity, personal information and account protection in one place.</p>
                </div>
                <div class="account-state" :class="{inactive:profile.status!=='active'}"><i></i>{{ profile.status === 'active' ? 'Account active' : profile.status }}</div>
            </header>


            <section class="account-hero">
                <div class="hero-glow"></div>
                <div class="hero-identity">
                    <div class="hero-avatar"><img :src="selectedAvatar" :alt="`${profile.name} avatar`"/></div>
                    <div class="hero-copy">
                        <span>YOUR ACCOUNT</span>
                        <h2>{{ profile.name }}</h2>
                        <p>{{ profile.designation || 'MADINA Scale team member' }} <b>·</b> {{ profile.email }}</p>
                        <div class="hero-tags"><span><Icon name="shield-check" :size="13"/> Verified workspace access</span><span v-if="profile.roles.length"><Icon name="users" :size="13"/> {{ profile.roles.join(' · ') }}</span></div>
                    </div>
                </div>
                <div class="hero-meta"><span>MEMBER SINCE</span><strong>{{ formatDate(profile.created_at) }}</strong><span>LAST SIGN-IN</span><strong>{{ formatDate(profile.last_login_at) }}</strong></div>
            </section>

            <nav class="account-tabs" aria-label="Account sections">
                <button type="button" :class="{active:activeTab==='profile'}" @click="openSection('profile')"><Icon name="user-round" :size="17"/> Overview</button>
                <button type="button" :class="{active:activeTab==='security'}" @click="openSection('security')"><Icon name="shield-check" :size="17"/> Security <span class="tab-status">Protected</span></button>
                <button type="button" :class="{active:activeTab==='preferences'}" @click="openSection('preferences')"><Icon name="sliders-horizontal" :size="17"/> Preferences</button>
                <button type="button" :class="{active:activeTab==='activity'}" @click="openSection('activity')"><Icon name="activity" :size="17"/> Activity</button>
            </nav>

            <div v-if="activeTab==='profile'" class="account-content">
                <section class="account-panel avatar-panel">
                    <div class="panel-heading"><div class="panel-icon green"><Icon name="palette" :size="19"/></div><div><h3>Choose your avatar</h3><p>Pick a profile illustration that represents you across MADINA Scale.</p></div></div>
                    <div class="avatar-picker">
                        <button v-for="(avatar,index) in avatars" :key="avatar" type="button" class="avatar-choice" :class="{selected:profileForm.avatar===avatar}" :aria-label="`Choose ${avatar.replaceAll('-', ' ') } avatar`" :aria-pressed="profileForm.avatar===avatar" @click="profileForm.avatar=avatar">
                            <span class="avatar-image-wrap"><img :src="`/avatars/${avatar}.svg`" :alt="avatar.replaceAll('-', ' ') + ' avatar'"/><span v-if="profileForm.avatar===avatar" class="avatar-check"><Icon name="check" :size="12"/></span></span>
                            <span class="avatar-name">{{ avatar.replaceAll('-', ' ').replace(/\b\w/g, letter => letter.toUpperCase()) }}</span>
                        </button>
                    </div>
                    <div class="avatar-note"><Icon name="info" :size="14"/> Your avatar is visible in your workspace profile and top navigation.</div>
                    <p v-if="profileForm.errors.avatar" class="field-error">{{ profileForm.errors.avatar }}</p>
                </section>

                <section class="account-panel">
                    <div class="panel-heading"><div class="panel-icon blue"><Icon name="user" :size="19"/></div><div><h3>Personal information</h3><p>Update the details associated with your employee account.</p></div></div>
                    <form class="account-form" @submit.prevent="saveProfile">
                        <div class="form-grid">
                            <label>Full name<input v-model="profileForm.name" autocomplete="name" required maxlength="120" placeholder="Your full name"/><small v-if="profileForm.errors.name" class="field-error">{{ profileForm.errors.name }}</small></label>
                            <label>Work email<input v-model="profileForm.email" type="email" autocomplete="email" required maxlength="190" placeholder="name@company.com"/><small v-if="profileForm.errors.email" class="field-error">{{ profileForm.errors.email }}</small></label>
                            <label class="full-field">Job title / designation<input v-model="profileForm.designation" autocomplete="organization-title" maxlength="120" placeholder="e.g. Operations Manager"/><small v-if="profileForm.errors.designation" class="field-error">{{ profileForm.errors.designation }}</small></label>
                        </div>
                        <div class="readonly-info"><Icon name="lock-keyhole" :size="15"/><span>Roles, permissions and assigned locations are controlled by your system administrator.</span></div>
                        <div class="form-footer"><span>Changes are saved to your account immediately.</span><button type="submit" :disabled="profileForm.processing"><Icon name="check" :size="16"/>{{ profileForm.processing ? 'Saving changes…' : 'Save changes' }}</button></div>
                    </form>
                </section>

                <section class="account-panel access-panel">
                    <div class="panel-heading"><div class="panel-icon violet"><Icon name="building" :size="19"/></div><div><h3>Workspace access</h3><p>Your current role and operational access assignments.</p></div></div>
                    <div class="access-grid"><div><span>ASSIGNED ROLES</span><strong>{{ profile.roles.join(', ') || 'No role assigned' }}</strong></div><div><span>ASSIGNED LOCATIONS</span><strong>{{ profile.locations.join(', ') || 'No location assigned' }}</strong></div><div><span>ACCOUNT STATUS</span><strong class="status-text">{{ profile.status }}</strong></div><div><span>ACCOUNT CREATED</span><strong>{{ formatDate(profile.created_at) }}</strong></div></div>
                </section>
            </div>

            <div v-else-if="activeTab==='security'" class="account-content security-content">
                <section class="account-panel security-intro">
                    <div class="security-shield"><Icon name="shield-check" :size="27"/></div>
                    <div><span class="account-eyebrow">ACCOUNT PROTECTION</span><h3>Sign-in & security</h3><p>Keep your account safe. Use a unique password that you do not reuse on other services.</p></div>
                    <span class="secure-pill"><i></i> Security settings</span>
                </section>
                <section class="security-kpi-grid" aria-label="Security overview">
                    <article class="security-kpi-card">
                        <span class="security-kpi-icon security-kpi-green"><Icon name="shield-check" :size="19"/></span>
                        <div class="security-kpi-copy"><span>Two-factor protection</span><strong>{{ props.twoFactor.enabled ? 'Enabled' : 'Not enabled' }}</strong><small>{{ props.twoFactor.enabled ? 'Authenticator verification is active' : 'Add another layer to sign-in' }}</small></div>
                        <span class="security-kpi-indicator" :class="{ active: props.twoFactor.enabled }"></span>
                    </article>
                    <article class="security-kpi-card">
                        <span class="security-kpi-icon security-kpi-blue"><Icon name="key" :size="19"/></span>
                        <div class="security-kpi-copy"><span>Recovery codes</span><strong>{{ props.twoFactor.enabled ? props.twoFactor.recovery_codes_remaining : '—' }}</strong><small>{{ props.twoFactor.enabled ? 'Unused backup codes available' : 'Available after enabling 2FA' }}</small></div>
                    </article>
                    <article class="security-kpi-card">
                        <span class="security-kpi-icon security-kpi-violet"><Icon name="clock" :size="19"/></span>
                        <div class="security-kpi-copy"><span>Password last changed</span><strong>{{ props.profile.password_changed_at ? formatDate(props.profile.password_changed_at) : 'Not recorded' }}</strong><small>Keep your password up to date</small></div>
                    </article>
                </section>
                <section class="account-panel password-panel">
                    <div class="panel-heading"><div class="panel-icon violet"><Icon name="key" :size="19"/></div><div><h3>Change password</h3><p>Confirm your current password before setting a new one.</p></div></div>
                    <form class="account-form" @submit.prevent="changePassword">
                        <div class="password-fields">
                            <label>Current password<input v-model="passwordForm.current_password" type="password" autocomplete="current-password" required placeholder="Enter current password"/><small v-if="passwordForm.errors.current_password" class="field-error">{{ passwordForm.errors.current_password }}</small></label>
                            <label>New password<input v-model="passwordForm.password" type="password" autocomplete="new-password" minlength="12" required placeholder="At least 12 characters"/><small>Use at least 12 characters with a mix of letters, numbers and symbols.</small><small v-if="passwordForm.errors.password" class="field-error">{{ passwordForm.errors.password }}</small></label>
                            <div v-if="passwordForm.password" class="strength-wrap"><div class="strength-label"><span>Password strength</span><strong>{{ ['','Getting started','Fair','Good','Strong'][passwordStrength] }}</strong></div><div class="strength-track"><i v-for="n in 4" :key="n" :class="{filled:n<=passwordStrength}"></i></div></div>
                            <label>Confirm new password<input v-model="passwordForm.password_confirmation" type="password" autocomplete="new-password" required placeholder="Re-enter new password"/></label>
                        </div>
                        <div class="password-footnote"><Icon name="info" :size="15"/> Your current password is required to authorize this change. New passwords must be at least 12 characters.</div>
                        <div class="form-footer"><span>Last changed: {{ formatDate(profile.password_changed_at) }}</span><button type="submit" :disabled="passwordForm.processing"><Icon name="lock" :size="16"/>{{ passwordForm.processing ? 'Updating password…' : 'Update password' }}</button></div>
                    </form>
                </section>
                <section class="account-panel two-factor-panel" aria-labelledby="two-factor-title">
                    <header class="two-factor-premium-header">
                        <div class="two-factor-premium-title">
                            <span class="two-factor-premium-icon"><Icon name="shield-check" :size="23"/></span>
                            <div><span class="two-factor-overline">ADVANCED ACCOUNT PROTECTION</span><h3 id="two-factor-title">Two-factor authentication</h3><p>Secure every sign-in with a rotating code from your authenticator app.</p></div>
                        </div>
                        <span class="two-factor-state" :class="{ enabled: props.twoFactor.enabled }"><i></i>{{ props.twoFactor.enabled ? 'Protection active' : 'Protection inactive' }}</span>
                    </header>
                    <div class="two-factor-premium-body">
                        <div class="two-factor-feature-row" aria-label="Authentication features">
                            <div class="two-factor-feature"><span><Icon name="smartphone" :size="17"/></span><div><strong>Authenticator app</strong><small>Google · Microsoft · Authy</small></div></div>
                            <div class="two-factor-feature"><span><Icon name="timer" :size="17"/></span><div><strong>Time-based OTP</strong><small>Rotating 6-digit codes</small></div></div>
                            <div class="two-factor-feature"><span><Icon name="key" :size="17"/></span><div><strong>Recovery access</strong><small>Single-use backup codes</small></div></div>
                        </div>

                        <div v-if="!props.twoFactor.enabled && !props.twoFactor.setup_secret" class="two-factor-onboarding">
                            <div class="two-factor-onboarding-copy">
                                <span class="two-factor-step-number">01</span>
                                <div><h4>Enable an extra layer of security</h4><p>Confirm your password to generate a private setup key. You will verify your authenticator code before 2FA is turned on.</p></div>
                            </div>
                            <form class="two-factor-inline-form" @submit.prevent="beginTwoFactor">
                                <label for="two-factor-start-password">Current password</label>
                                <div class="two-factor-inline-controls"><input id="two-factor-start-password" v-model="twoFactorSetupForm.current_password" type="password" autocomplete="current-password" required placeholder="Enter current password"/><button type="submit" :disabled="twoFactorSetupForm.processing || !twoFactorSetupForm.current_password"><Icon name="shield-check" :size="16"/>{{ twoFactorSetupForm.processing ? 'Preparing…' : 'Set up authenticator' }}</button></div>
                                <small v-if="twoFactorSetupForm.errors.current_password" class="field-error">{{ twoFactorSetupForm.errors.current_password }}</small>
                            </form>
                        </div>

                        <div v-if="props.twoFactor.setup_secret" class="two-factor-setup-panel">
                            <div class="two-factor-step-heading"><span>01</span><div><h4>Connect your authenticator app</h4><p>Choose “Enter setup key manually” in your authenticator app and add this account.</p></div></div>
                            <div class="two-factor-secret-row"><div><small>PRIVATE AUTHENTICATOR SETUP KEY</small><code class="secret-key">{{ props.twoFactor.setup_secret }}</code></div><button type="button" class="two-factor-copy-button" @click="() => { void navigator.clipboard?.writeText(props.twoFactor.setup_secret || ''); notify('success','Setup key copied'); }"><Icon name="copy" :size="15"/> Copy key</button></div>
                            <div class="two-factor-step-heading"><span>02</span><div><h4>Verify and activate protection</h4><p>Enter the current code shown in your authenticator app.</p></div></div>
                            <form class="two-factor-verify-form" @submit.prevent="confirmTwoFactor">
                                <label for="two-factor-confirm-password">Current password<input id="two-factor-confirm-password" v-model="twoFactorSetupForm.current_password" type="password" autocomplete="current-password" required placeholder="Confirm your password"/></label>
                                <label for="two-factor-confirm-code">6-digit verification code<input id="two-factor-confirm-code" v-model="twoFactorSetupForm.code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required placeholder="000000"/></label>
                                <small v-if="twoFactorSetupForm.errors.code" class="field-error">{{ twoFactorSetupForm.errors.code }}</small>
                                <button type="submit" :disabled="twoFactorSetupForm.processing || twoFactorSetupForm.code.length !== 6"><Icon name="check-circle" :size="16"/>{{ twoFactorSetupForm.processing ? 'Verifying…' : 'Verify and enable 2FA' }}</button>
                            </form>
                        </div>

                        <div v-if="props.twoFactor.enabled" class="two-factor-active-panel">
                            <div class="two-factor-active-banner"><span><Icon name="check-circle" :size="19"/></span><div><strong>Your account is protected</strong><small>A second verification step is required when you sign in.</small></div><b>ACTIVE</b></div>
                            <div class="two-factor-recovery-summary"><span class="two-factor-recovery-symbol"><Icon name="key" :size="20"/></span><div><strong>Backup recovery codes</strong><small>Keep unused codes in a secure location.</small></div><div class="two-factor-recovery-number"><strong>{{ props.twoFactor.recovery_codes_remaining }}</strong><small>remaining</small></div></div>
                            <div class="two-factor-management-grid">
                                <form class="two-factor-management-card" @submit.prevent="regenerateRecoveryCodes">
                                    <div class="two-factor-management-heading"><span><Icon name="refresh-cw" :size="17"/></span><div><h4>Regenerate recovery codes</h4><p>Old codes are invalidated when new codes are generated.</p></div></div>
                                    <label for="two-factor-recovery-password">Current password<input id="two-factor-recovery-password" v-model="recoveryForm.current_password" type="password" autocomplete="current-password" required placeholder="Enter current password"/></label>
                                    <label for="two-factor-recovery-otp">Authenticator code<input id="two-factor-recovery-otp" v-model="recoveryForm.code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" required placeholder="6-digit code"/></label>
                                    <small v-if="recoveryForm.errors.code || recoveryForm.errors.current_password" class="field-error">{{ recoveryForm.errors.code || recoveryForm.errors.current_password }}</small>
                                    <button type="submit" :disabled="recoveryForm.processing || !recoveryForm.current_password || recoveryForm.code.length !== 6"><Icon name="refresh-cw" :size="15"/>{{ recoveryForm.processing ? 'Regenerating…' : 'Generate new codes' }}</button>
                                </form>
                                <form class="two-factor-management-card two-factor-disable-card" @submit.prevent="disableTwoFactor">
                                    <div class="two-factor-management-heading"><span><Icon name="lock" :size="17"/></span><div><h4>Disable two-factor authentication</h4><p>Turn off the additional sign-in verification for this account.</p></div></div>
                                    <label for="two-factor-disable-password">Current password<input id="two-factor-disable-password" v-model="twoFactorDisableForm.current_password" type="password" autocomplete="current-password" required placeholder="Enter current password"/></label>
                                    <label for="two-factor-disable-code">Authenticator or recovery code<input id="two-factor-disable-code" v-model="twoFactorDisableForm.code" maxlength="20" autocomplete="one-time-code" required placeholder="Enter verification code"/></label>
                                    <small v-if="twoFactorDisableForm.errors.code || twoFactorDisableForm.errors.current_password" class="field-error">{{ twoFactorDisableForm.errors.code || twoFactorDisableForm.errors.current_password }}</small>
                                    <button type="submit" :disabled="twoFactorDisableForm.processing || !twoFactorDisableForm.current_password || !twoFactorDisableForm.code"><Icon name="lock" :size="15"/>{{ twoFactorDisableForm.processing ? 'Disabling…' : 'Disable 2FA' }}</button>
                                </form>
                            </div>
                        </div>

                        <section v-if="props.twoFactor.recovery_codes?.length" class="two-factor-recovery-codes" aria-label="New recovery codes">
                            <div><strong>Save your recovery codes</strong><p>Each code works once. Copy and store these securely; they will not be displayed again after leaving this page.</p></div>
                            <div class="two-factor-recovery-code-grid"><code v-for="code in props.twoFactor.recovery_codes" :key="code">{{ code }}</code></div>
                            <button type="button" class="two-factor-copy-button" @click="copyRecoveryCodes"><Icon name="copy" :size="15"/> Copy all recovery codes</button>
                        </section>
                    </div>
                </section>
                <section class="account-panel security-tip"><Icon name="info" :size="19"/><div><strong>Good security habits</strong><p>Never share your password. Sign out when using a shared device and contact your administrator if you notice unfamiliar account activity.</p></div></section>
            </div>

            <div v-else-if="activeTab==='preferences'" class="account-content security-content">
                <section class="account-panel">
                    <div class="panel-heading"><div class="panel-icon green"><Icon name="sliders-horizontal" :size="19"/></div><div><h3>Workspace preferences</h3><p>Choose how your account displays dates, language and notifications.</p></div></div>
                    <form class="account-form" @submit.prevent="savePreferences">
                        <div class="form-grid">
                            <label>Display language<select v-model="preferencesForm.locale"><option value="en">English</option><option value="bn">বাংলা</option></select></label>
                            <label>Time zone<select v-model="preferencesForm.timezone"><option value="Asia/Dhaka">Asia/Dhaka (UTC+06:00)</option><option value="UTC">UTC</option><option value="Asia/Kolkata">Asia/Kolkata</option><option value="Asia/Dubai">Asia/Dubai</option><option value="Europe/London">Europe/London</option><option value="America/New_York">America/New_York</option></select></label>
                        </div>
                        <div class="preference-list">
                            <label><span><strong>Email notifications</strong><small>Receive important workspace updates by email.</small></span><input v-model="preferencesForm.notification_preferences.email" type="checkbox"/></label>
                            <label><span><strong>In-app notifications</strong><small>Show updates and reminders inside MADINA Scale.</small></span><input v-model="preferencesForm.notification_preferences.in_app" type="checkbox"/></label>
                            <label><span><strong>Security alerts</strong><small>Keep security-related notifications enabled.</small></span><input v-model="preferencesForm.notification_preferences.security" type="checkbox"/></label>
                        </div>
                        <small v-if="preferencesForm.errors.timezone || preferencesForm.errors.locale" class="field-error">{{ preferencesForm.errors.timezone || preferencesForm.errors.locale }}</small>
                        <div class="form-footer"><span>Preferences are saved to your account.</span><button type="submit" :disabled="preferencesForm.processing"><Icon name="check" :size="16"/>{{ preferencesForm.processing ? 'Saving…' : 'Save preferences' }}</button></div>
                    </form>
                </section>
            </div>

            <div v-else class="account-content security-content">
                <section class="account-panel">
                    <div class="panel-heading"><div class="panel-icon blue"><Icon name="activity" :size="19"/></div><div><h3>Account activity</h3><p>Available account timestamps and access information recorded by the system.</p></div></div>
                    <div class="activity-list">
                        <div><span class="activity-dot"></span><section><strong>Account created</strong><small>{{ formatDate(profile.created_at) }}</small></section><span class="activity-tag">Account</span></div>
                        <div><span class="activity-dot"></span><section><strong>Last successful sign-in</strong><small>{{ formatDate(profile.last_login_at) }}</small></section><span class="activity-tag">Sign-in</span></div>
                        <div><span class="activity-dot"></span><section><strong>Password last changed</strong><small>{{ formatDate(profile.password_changed_at) }}</small></section><span class="activity-tag">Security</span></div>
                    </div>
                    <p class="activity-disclaimer"><Icon name="info" :size="14"/> Detailed device/session history is not currently recorded by this project; this page only displays verified account timestamps.</p>
                </section>
            </div>
        </div>
    </ErpLayout>
</template>

<style scoped>
.account-page{width:100%;max-width:1380px;margin:0 auto;padding:26px 28px 48px;color:var(--text-primary,#172334)}
.account-heading{display:flex;align-items:flex-end;justify-content:space-between;gap:20px;margin-bottom:20px}.account-breadcrumb{display:flex;align-items:center;gap:8px;margin-bottom:18px;color:var(--text-secondary,#8793a2);font-size:11px}.account-breadcrumb strong{color:var(--text-primary,#263446);font-weight:700}.account-eyebrow{display:block;color:#07854e;font-size:9px;font-weight:850;letter-spacing:.15em}.account-heading h1{font-size:27px;letter-spacing:-.045em;margin:6px 0}.account-heading p{font-size:12px;color:var(--text-secondary,#718096);margin:0}.account-state{display:flex;align-items:center;gap:8px;border:1px solid #ccebd9;background:#effaf3;color:#087b4b;border-radius:30px;padding:8px 12px;font-size:10px;font-weight:750;white-space:nowrap}.account-state i,.secure-pill i{width:7px;height:7px;border-radius:50%;background:#12a66a;box-shadow:0 0 0 3px #12a66a20}.account-state.inactive{background:#fff4f2;color:#b42318;border-color:#f5d1cc}.account-state.inactive i{background:#d92d20;box-shadow:none}.account-alert{display:flex;align-items:center;gap:9px;padding:12px 15px;margin-bottom:15px;border:1px solid #ccebd9;background:#effaf3;color:#087b4b;border-radius:12px;font-size:12px}
.account-hero{position:relative;display:flex;align-items:center;justify-content:space-between;gap:24px;overflow:hidden;padding:25px 27px;border:1px solid #d8e8df;border-radius:19px;background:linear-gradient(115deg,#f0faf4,#f7fbff 78%);margin-bottom:17px}.hero-glow{position:absolute;width:240px;height:240px;border-radius:50%;right:24%;top:-175px;background:#0a9b6220;filter:blur(2px)}.hero-identity{display:flex;align-items:center;gap:18px;min-width:0;z-index:1}.hero-avatar{width:82px;height:82px;flex:0 0 82px;border-radius:23px;background:white;padding:4px;box-shadow:0 8px 25px #0b68451a}.hero-avatar img{width:100%;height:100%;object-fit:cover;border-radius:19px}.hero-copy{min-width:0}.hero-copy>span{font-size:9px;font-weight:850;letter-spacing:.14em;color:#07854e}.hero-copy h2{font-size:22px;letter-spacing:-.035em;margin:5px 0}.hero-copy p{font-size:11px;color:#647487;margin:0;overflow-wrap:anywhere}.hero-copy p b{padding:0 5px;color:#0b9b63}.hero-tags{display:flex;flex-wrap:wrap;gap:7px;margin-top:11px}.hero-tags span{display:inline-flex;align-items:center;gap:5px;padding:5px 8px;border:1px solid #dcebe3;border-radius:20px;background:#ffffffa8;color:#4b6358;font-size:9px;font-weight:650}.hero-meta{z-index:1;display:grid;grid-template-columns:1fr 1fr;gap:5px 18px;min-width:250px;padding-left:23px;border-left:1px solid #dce9e2}.hero-meta span{font-size:8px;font-weight:800;letter-spacing:.1em;color:#87958e}.hero-meta strong{font-size:10px;color:#30463b;margin-bottom:7px}
.account-tabs{display:flex;align-items:center;gap:5px;padding:5px;border:1px solid var(--border,#e4eaf0);border-radius:13px;background:var(--surface,#fff);width:max-content;max-width:100%;margin-bottom:17px}.account-tabs button{display:flex;align-items:center;gap:8px;min-height:39px;padding:0 14px;border:0;border-radius:9px;background:transparent;color:var(--text-secondary,#718096);font:inherit;font-size:11px;font-weight:700;cursor:pointer;white-space:nowrap}.account-tabs button.active{background:#eaf8f0;color:#087b4b}.tab-status{font-size:8px;padding:3px 6px;border-radius:10px;background:#eaf8f0;color:#07854e}
.account-content{display:flex;flex-direction:column;gap:16px;align-items:stretch;width:100%}.account-content>.account-panel{width:100%;max-width:none;min-width:0}.account-panel{min-width:0;background:var(--surface,#fff);border:1px solid var(--border,#e4eaf0);border-radius:16px;box-shadow:0 4px 17px #15243a08;overflow:hidden}.panel-heading{display:flex;align-items:center;gap:11px;padding:18px 20px;border-bottom:1px solid var(--border,#edf0f4)}.panel-icon{display:grid;place-items:center;width:38px;height:38px;flex:0 0 38px;border-radius:12px}.panel-icon.green{background:#e9f8f0;color:#07854e}.panel-icon.blue{background:#edf4ff;color:#3674ce}.panel-icon.violet{background:#f1efff;color:#665bd2}.panel-heading h3,.security-intro h3{font-size:13px;margin:0 0 4px}.panel-heading p,.security-intro p{font-size:10px;color:var(--text-secondary,#7a8796);margin:0;line-height:1.55}
.avatar-panel{width:100%;max-width:none}.avatar-picker{display:flex;flex-wrap:wrap;align-items:flex-start;gap:9px;padding:16px}.avatar-choice{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:flex-start;gap:7px;min-width:0;padding:8px 6px 9px;border:1px solid #e7ece9;border-radius:12px;background:#fbfdfc;cursor:pointer;transition:transform .16s,border-color .16s,box-shadow .16s,background .16s}.avatar-choice:hover{transform:translateY(-2px);border-color:#a7ddc1;background:#f7fcf8}.avatar-choice.selected{border:1.5px solid #07965c;background:#edfaf2;box-shadow:0 0 0 2px #07965c12}.avatar-choice{flex:0 0 86px;max-width:86px}.avatar-image-wrap{position:relative;display:grid;place-items:center;width:54px;height:54px;overflow:visible}.avatar-choice img{display:block;width:54px;height:54px;object-fit:contain;border-radius:10px}.avatar-name{display:block;width:100%;min-height:24px;color:#526258;font-size:9px;font-weight:700;line-height:1.25;text-align:center;text-transform:capitalize;overflow-wrap:anywhere}.avatar-choice.selected .avatar-name{color:#087b4b}.avatar-check{position:absolute;right:-5px;top:-5px;width:18px;height:18px;display:grid;place-items:center;border-radius:50%;background:#07854e;color:white;border:2px solid white}.avatar-note{display:flex;align-items:center;gap:7px;margin:0 20px 18px;padding:10px 11px;border-radius:9px;background:#f5f9f7;color:#728278;font-size:9px;line-height:1.45}
.account-form{padding:19px 20px}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}.account-form label{display:grid;gap:7px;color:var(--text-secondary,#637184);font-size:10px;font-weight:750}.account-form input,.account-form select{width:100%;height:42px;padding:0 12px;border:1px solid var(--border,#dce3ec);border-radius:10px;background:var(--surface,#fff);color:var(--text-primary,#172334);font:inherit;font-size:11px;outline:none;transition:border-color .15s,box-shadow .15s}.account-form input:focus,.account-form select:focus{border-color:#0a9b62;box-shadow:0 0 0 3px #0a9b6218}.account-form input::placeholder{color:#a3adba;font-weight:400}.full-field{grid-column:1/-1}.readonly-info,.password-footnote{display:flex;align-items:flex-start;gap:8px;padding:10px 11px;margin-top:16px;border-radius:9px;background:#f5f8fb;color:#748194;font-size:9px;line-height:1.5}.readonly-info svg,.password-footnote svg{flex:0 0 auto;color:#6681a2}.form-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;padding-top:17px;margin-top:17px;border-top:1px solid var(--border,#edf0f4)}.form-footer>span{font-size:9px;color:var(--text-secondary,#8491a2)}.form-footer button{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:39px;padding:0 15px;border:0;border-radius:10px;background:#07854e;color:white;font:inherit;font-size:10px;font-weight:750;cursor:pointer;white-space:nowrap}.form-footer button:hover{background:#066e41}.form-footer button:disabled{opacity:.55;cursor:wait}.access-panel{grid-column:1/-1}.access-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:15px;padding:18px 20px}.access-grid div{display:grid;gap:6px;min-width:0}.access-grid span{font-size:8px;letter-spacing:.08em;color:#8793a2;font-weight:800}.access-grid strong{font-size:10px;line-height:1.5;overflow-wrap:anywhere}.status-text{text-transform:capitalize;color:#07854e}
.security-content{grid-template-columns:minmax(0,1fr)}.security-intro{display:flex;align-items:center;gap:15px;padding:20px 22px;background:linear-gradient(110deg,#f2f0ff,#fff 65%)}.security-shield{width:50px;height:50px;display:grid;place-items:center;flex:0 0 50px;border-radius:15px;background:#e9e7ff;color:#6257cb}.security-intro>div:nth-child(2){flex:1}.security-intro h3{font-size:16px;margin:5px 0}.secure-pill{display:inline-flex;align-items:center;gap:7px;padding:7px 10px;border-radius:20px;background:#eaf8f0;color:#087b4b;font-size:9px;font-weight:750;white-space:nowrap}.password-panel{max-width:760px;width:100%}.password-fields{display:grid;gap:15px;max-width:530px}.password-fields label small{font-size:9px;font-weight:450;color:#8491a2;line-height:1.5}.strength-wrap{display:grid;gap:6px}.strength-label{display:flex;justify-content:space-between;font-size:9px;color:#778596}.strength-label strong{color:#07854e}.strength-track{display:grid;grid-template-columns:repeat(4,1fr);gap:5px}.strength-track i{height:4px;border-radius:4px;background:#e9edf1}.strength-track i.filled{background:#0b9a60}.security-tip{display:flex;gap:12px;align-items:flex-start;padding:16px 18px;background:#fffbef;border-color:#f2e8c8;color:#987329}.security-tip>div{display:grid;gap:4px}.security-tip strong{font-size:11px}.security-tip p{font-size:10px;line-height:1.55;margin:0;color:#8c805d}.preference-list{display:grid;gap:0;margin-top:18px;border:1px solid var(--border,#e4eaf0);border-radius:12px;overflow:hidden}.preference-list>label{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:13px 15px;border-bottom:1px solid var(--border,#edf0f4)}.preference-list>label:last-child{border-bottom:0}.preference-list span{display:grid;gap:4px}.preference-list strong{font-size:11px;color:var(--text-primary,#172334)}.preference-list small{font-size:9px;color:var(--text-secondary,#8793a2);font-weight:450}.preference-list input[type=checkbox]{width:17px;height:17px;accent-color:#07854e;flex:0 0 auto}.activity-list{padding:8px 20px}.activity-list>div{display:flex;align-items:center;gap:12px;padding:15px 0;border-bottom:1px solid var(--border,#edf0f4)}.activity-list>div:last-child{border-bottom:0}.activity-dot{width:9px;height:9px;border-radius:50%;background:#0b9a60;box-shadow:0 0 0 4px #0b9a6018;flex:0 0 auto}.activity-list section{display:grid;gap:4px;flex:1}.activity-list strong{font-size:11px}.activity-list small{font-size:9px;color:var(--text-secondary,#8793a2)}.activity-tag{padding:4px 8px;border-radius:20px;background:#edf8f1;color:#087b4b;font-size:8px;font-weight:750}.activity-disclaimer{display:flex;align-items:flex-start;gap:7px;margin:0 20px 18px;padding:10px;border-radius:9px;background:#f5f8fb;color:#748194;font-size:9px;line-height:1.5}.field-error{font-size:9px;color:#c03434!important}
@media(max-width:950px){.account-content{grid-template-columns:1fr}.avatar-panel,.access-panel{grid-column:auto;width:100%}.access-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.account-hero{align-items:flex-start;flex-direction:column}.hero-meta{width:100%;padding:14px 0 0;border-left:0;border-top:1px solid #dce9e2}}
@media(max-width:600px){.avatar-picker{grid-template-columns:repeat(auto-fill,minmax(82px,1fr));gap:8px;padding:12px}.avatar-image-wrap,.avatar-choice img{width:58px;height:58px}.avatar-choice{padding:7px 4px}.avatar-name{font-size:8px}.account-page{padding:17px 12px 30px}.account-heading{align-items:flex-start;flex-direction:column;gap:12px}.account-heading h1{font-size:23px}.account-heading p{line-height:1.55}.account-hero{padding:18px 15px;border-radius:15px}.hero-identity{align-items:flex-start;gap:12px}.hero-avatar{width:64px;height:64px;flex-basis:64px;border-radius:18px}.hero-avatar img{border-radius:14px}.hero-copy h2{font-size:17px}.hero-copy p{line-height:1.5}.hero-tags{gap:5px}.hero-meta{min-width:0;grid-template-columns:1fr;gap:4px}.hero-meta strong{margin-bottom:5px}.account-tabs{width:100%}.account-tabs button{flex:1;justify-content:center;padding:0 7px;font-size:10px}.avatar-picker{gap:8px;padding:15px}.avatar-choice{border-radius:12px;padding:3px}.panel-heading{padding:15px}.account-form{padding:15px}.form-grid{grid-template-columns:1fr}.full-field{grid-column:auto}.form-footer{align-items:stretch;flex-direction:column}.form-footer button{width:100%}.access-grid{grid-template-columns:1fr 1fr;padding:15px}.security-intro{align-items:flex-start;flex-wrap:wrap;padding:16px}.secure-pill{margin-left:65px}.password-fields{max-width:none}}
@media(prefers-reduced-motion:reduce){.avatar-choice{transition:none}.avatar-choice:hover{transform:none}}

:global(.swal2-container .madina-account-toast){border:1px solid #dce8e1;border-radius:14px;box-shadow:0 14px 40px rgba(18,38,31,.16);padding:13px 16px;font-family:inherit}
:global(.swal2-container .madina-account-swal){border:1px solid #e4eaf0;border-radius:18px;padding:25px;font-family:inherit}
:global(.madina-account-swal-title){font-size:19px!important;font-weight:750!important;color:#172334!important}
:global(.madina-account-swal-confirm),:global(.madina-account-swal-cancel){border:0;border-radius:10px;padding:11px 17px;font-size:12px;font-weight:700;cursor:pointer;margin:5px}
:global(.madina-account-swal-confirm){background:#07854e;color:#fff}
:global(.madina-account-swal-cancel){background:#eef2f5;color:#334155}

.two-factor-panel{grid-column:1/-1}.two-factor-state{margin-left:auto;padding:6px 10px;border-radius:20px;background:#fff5e8;color:#a65c08;font-size:9px;font-weight:800;white-space:nowrap}.two-factor-state.enabled{background:#eaf8f0;color:#087b4b}.two-factor-body{padding:18px 20px}.two-factor-benefits{display:flex;flex-wrap:wrap;gap:10px 20px;margin-bottom:18px}.two-factor-benefits span{display:flex;align-items:center;gap:7px;color:#5d7064;font-size:10px}.two-factor-benefits svg{color:#07854e}.two-factor-action{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;align-items:end;padding:14px;border:1px solid #e6eee8;border-radius:12px;background:#fbfdfb}.two-factor-action button,.two-factor-setup button,.recovery-codes button{min-height:40px;padding:0 14px;border:0;border-radius:9px;background:#087b4b;color:white;font-size:10px;font-weight:800;cursor:pointer}.two-factor-action button:disabled,.two-factor-setup button:disabled{opacity:.55;cursor:not-allowed}.two-factor-setup{display:grid;grid-template-columns:1fr 1fr;gap:11px;padding:15px;border:1px solid #d8eade;border-radius:12px;background:#f7fcf8}.two-factor-setup>strong,.two-factor-setup>p,.secret-key,.copy-secret{grid-column:1/-1}.two-factor-setup>strong{font-size:11px;color:#234333}.two-factor-setup>p{margin:-5px 0 2px;color:#718177;font-size:10px}.secret-key{display:block;padding:12px;border:1px dashed #9bc8ad;border-radius:9px;background:white;color:#075c38;font-size:13px;letter-spacing:.08em;overflow-wrap:anywhere}.copy-secret{justify-self:start;min-height:30px!important;background:#e8f5ec!important;color:#087b4b!important}.two-factor-enabled>p{display:flex;align-items:center;gap:7px;color:#087b4b;font-size:11px;font-weight:700}.recovery-status{display:flex;align-items:center;gap:9px;margin:12px 0;padding:10px 12px;border-radius:9px;background:#f1f8f3}.recovery-status strong{font-size:20px;color:#087b4b}.recovery-status span{font-size:10px;color:#62766a}.two-factor-enabled .two-factor-action{margin-top:12px}.danger-action{border-color:#f1d9d6;background:#fffafa}.danger-action button{background:#b42318}.recovery-codes{margin-top:14px;padding:15px;border:1px solid #d8eade;border-radius:12px;background:#f7fcf8}.recovery-codes>strong{font-size:12px;color:#234333}.recovery-codes>p{font-size:10px;color:#6f7d74}.recovery-code-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px;margin:12px 0}.recovery-code-grid code{padding:8px;border-radius:7px;background:white;border:1px solid #e1ebe4;color:#075c38;text-align:center;font-size:11px}.security-content .two-factor-panel{grid-column:1/-1}@media(max-width:640px){.two-factor-action,.two-factor-setup{grid-template-columns:1fr}.recovery-code-grid{grid-template-columns:1fr 1fr}.two-factor-state{font-size:8px}}


/* Security-only KPI overview and premium 2FA presentation */
.security-kpi-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px;width:100%;min-width:0}
.security-kpi-card{position:relative;display:flex;align-items:center;gap:12px;min-width:0;padding:16px 17px;border:1px solid #e4ece7;border-radius:14px;background:linear-gradient(135deg,#fff 0%,#fbfefc 100%);box-shadow:0 5px 18px rgba(24,56,39,.035)}
.security-kpi-icon{display:grid;place-items:center;width:40px;height:40px;flex:0 0 40px;border-radius:12px}
.security-kpi-green{background:#e8f7ee;color:#07854e}.security-kpi-blue{background:#edf4ff;color:#3974c8}.security-kpi-violet{background:#f1efff;color:#665bd2}
.security-kpi-copy{display:grid;gap:3px;min-width:0;flex:1}
.security-kpi-copy>span{color:#718076;font-size:9px;font-weight:750}
.security-kpi-copy>strong{color:#20362a;font-size:17px;font-weight:850;letter-spacing:-.025em;overflow-wrap:anywhere}
.security-kpi-copy>small{color:#8a968e;font-size:8px;line-height:1.4}
.security-kpi-indicator{width:8px;height:8px;flex:0 0 8px;border-radius:50%;background:#d99b3c;box-shadow:0 0 0 4px #d99b3c18}
.security-kpi-indicator.active{background:#0b9b62;box-shadow:0 0 0 4px #0b9b6218}
.two-factor-panel{border-color:#dce9e1;background:#fff;box-shadow:0 9px 28px rgba(22,58,39,.055)}
.two-factor-premium-header{display:flex;align-items:center;justify-content:space-between;gap:18px;padding:21px 23px;border-bottom:1px solid #e9f0eb;background:linear-gradient(110deg,#f1faf4 0%,#fff 62%,#f7faff 100%)}
.two-factor-premium-title{display:flex;align-items:center;gap:13px;min-width:0}
.two-factor-premium-icon{display:grid;place-items:center;width:48px;height:48px;flex:0 0 48px;border:1px solid #d7efdf;border-radius:15px;background:#e7f7ed;color:#07854e}
.two-factor-overline{display:block;margin-bottom:4px;color:#07854e;font-size:8px;font-weight:900;letter-spacing:.13em}
.two-factor-premium-title h3{margin:0 0 4px;color:#1d3226;font-size:15px;font-weight:850;letter-spacing:-.02em}
.two-factor-premium-title p{margin:0;color:#7a897f;font-size:10px;line-height:1.5}
.two-factor-state{display:inline-flex;align-items:center;gap:7px;flex:0 0 auto;padding:8px 12px;border:1px solid #f0e3cb;border-radius:30px;background:#fff8ed;color:#a56a17;font-size:9px;font-weight:850;white-space:nowrap}
.two-factor-state i{width:7px;height:7px;border-radius:50%;background:#d99b3c}
.two-factor-state.enabled{border-color:#cdebd8;background:#effaf3;color:#087b4b}
.two-factor-state.enabled i{background:#0b9b62;box-shadow:0 0 0 3px #0b9b6220}
.two-factor-premium-body{display:grid;gap:17px;padding:20px 23px}
.two-factor-feature-row{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
.two-factor-feature{display:flex;align-items:center;gap:10px;min-width:0;padding:11px 12px;border:1px solid #e8efea;border-radius:11px;background:#fbfdfb}
.two-factor-feature>span{display:grid;place-items:center;width:34px;height:34px;flex:0 0 34px;border-radius:10px;background:#eaf7ef;color:#07854e}
.two-factor-feature>div{display:grid;gap:3px;min-width:0}
.two-factor-feature strong{color:#34483b;font-size:9px;font-weight:850}
.two-factor-feature small{color:#89958c;font-size:8px;line-height:1.35}
.two-factor-onboarding{display:grid;grid-template-columns:minmax(0,1fr) minmax(280px,.9fr);align-items:center;gap:18px;padding:17px;border:1px solid #dcece1;border-radius:13px;background:linear-gradient(105deg,#f6fcf8,#fff 76%)}
.two-factor-onboarding-copy{display:flex;align-items:flex-start;gap:11px}
.two-factor-step-number{display:grid;place-items:center;width:33px;height:33px;flex:0 0 33px;border-radius:10px;background:#e3f5e9;color:#07854e;font-size:10px;font-weight:900}
.two-factor-onboarding-copy h4,.two-factor-step-heading h4{margin:0 0 5px;color:#294033;font-size:11px;font-weight:850}
.two-factor-onboarding-copy p,.two-factor-step-heading p{margin:0;color:#7e8b82;font-size:9px;line-height:1.55}
.two-factor-inline-form{display:grid;gap:7px}
.two-factor-inline-form>label,.two-factor-verify-form label,.two-factor-management-card label{color:#66766c;font-size:9px;font-weight:800}
.two-factor-inline-controls{display:flex;gap:8px;min-width:0}
.two-factor-inline-controls input,.two-factor-verify-form input,.two-factor-management-card input{width:100%;min-width:0;height:39px;padding:0 11px;border:1px solid #dfe8e2;border-radius:9px;background:#fff;color:#25372c;font:inherit;font-size:10px;outline:none;transition:border-color .15s,box-shadow .15s}
.two-factor-inline-controls input:focus,.two-factor-verify-form input:focus,.two-factor-management-card input:focus{border-color:#36a875;box-shadow:0 0 0 3px rgba(7,133,78,.1)}
.two-factor-inline-controls button,.two-factor-verify-form button,.two-factor-management-card>button{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:39px;padding:0 13px;border:0;border-radius:9px;background:linear-gradient(135deg,#07854e,#079b61);color:#fff;font-size:9px;font-weight:850;white-space:nowrap;cursor:pointer;box-shadow:0 5px 12px rgba(7,133,78,.13)}
.two-factor-inline-controls button:disabled,.two-factor-verify-form button:disabled,.two-factor-management-card>button:disabled{opacity:.55;cursor:not-allowed;box-shadow:none}
.two-factor-setup-panel{display:grid;gap:14px;padding:17px;border:1px solid #dcece1;border-radius:13px;background:#fbfefc}
.two-factor-step-heading{display:flex;align-items:flex-start;gap:10px}
.two-factor-step-heading>span{display:grid;place-items:center;width:28px;height:28px;flex:0 0 28px;border-radius:9px;background:#e7f6ec;color:#07854e;font-size:9px;font-weight:900}
.two-factor-secret-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px;border:1px solid #e1ece4;border-radius:10px;background:#fff}
.two-factor-secret-row>div{display:grid;gap:6px;min-width:0}
.two-factor-secret-row small{color:#829087;font-size:8px;font-weight:900;letter-spacing:.1em}
.two-factor-secret-row .secret-key{color:#075c38;font-size:12px;font-weight:850;letter-spacing:.08em;overflow-wrap:anywhere}
.two-factor-copy-button{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:34px;padding:0 11px;border:1px solid #d7e9dd;border-radius:9px;background:#f2faf4;color:#087b4b;font-size:9px;font-weight:850;cursor:pointer;white-space:nowrap}
.two-factor-verify-form{display:grid;grid-template-columns:1fr 1fr;align-items:end;gap:9px 12px;padding:13px;border:1px solid #e7eee9;border-radius:10px;background:#fff}
.two-factor-verify-form label,.two-factor-management-card label{display:grid;gap:6px}
.two-factor-verify-form button,.two-factor-verify-form .field-error{grid-column:1/-1;justify-self:start}
.two-factor-active-panel{display:grid;gap:13px}
.two-factor-active-banner{display:flex;align-items:center;gap:10px;padding:13px 15px;border:1px solid #cfead8;border-radius:11px;background:linear-gradient(100deg,#effaf3,#fbfefc)}
.two-factor-active-banner>span{display:grid;place-items:center;width:34px;height:34px;flex:0 0 34px;border-radius:10px;background:#ddf4e5;color:#07854e}
.two-factor-active-banner>div{display:grid;gap:3px;flex:1}
.two-factor-active-banner strong{color:#17623f;font-size:10px}.two-factor-active-banner small{color:#718579;font-size:8px}
.two-factor-active-banner b{padding:5px 8px;border-radius:20px;background:#ddf4e5;color:#087b4b;font-size:8px;letter-spacing:.08em}
.two-factor-recovery-summary{display:flex;align-items:center;gap:10px;padding:12px 14px;border:1px solid #e5eee7;border-radius:11px;background:#fff}
.two-factor-recovery-symbol{display:grid;place-items:center;width:35px;height:35px;flex:0 0 35px;border-radius:10px;background:#eef3ff;color:#526fc4}
.two-factor-recovery-summary>div:nth-child(2){display:grid;gap:3px;flex:1}
.two-factor-recovery-summary strong{color:#34483b;font-size:10px}.two-factor-recovery-summary small{color:#87938a;font-size:8px}
.two-factor-recovery-number{display:flex;align-items:baseline;gap:5px}
.two-factor-recovery-number strong{color:#07854e;font-size:22px;font-weight:900}.two-factor-recovery-number small{font-size:8px}
.two-factor-management-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.two-factor-management-card{display:grid;align-content:start;gap:8px;min-width:0;padding:14px;border:1px solid #e5ece7;border-radius:11px;background:#fff}
.two-factor-management-heading{display:flex;align-items:flex-start;gap:9px;min-height:42px;margin-bottom:2px}
.two-factor-management-heading>span{display:grid;place-items:center;width:31px;height:31px;flex:0 0 31px;border-radius:9px;background:#eef8f1;color:#07854e}
.two-factor-management-heading h4{margin:0 0 4px;color:#34483b;font-size:9px;font-weight:900}
.two-factor-management-heading p{margin:0;color:#87938a;font-size:8px;line-height:1.45}
.two-factor-management-card>button{justify-self:start;margin-top:3px}
.two-factor-disable-card{border-color:#f0e1df;background:#fffdfd}
.two-factor-disable-card .two-factor-management-heading>span{background:#fff0ee;color:#b42318}
.two-factor-disable-card>button{background:linear-gradient(135deg,#b42318,#d04437);box-shadow:0 5px 12px rgba(180,35,24,.11)}
.two-factor-recovery-codes{display:grid;gap:10px;padding:14px;border:1px solid #dcece1;border-radius:11px;background:#f7fcf8}
.two-factor-recovery-codes>div:first-child strong{color:#234333;font-size:10px}.two-factor-recovery-codes>div:first-child p{margin:4px 0 0;color:#718177;font-size:8px;line-height:1.5}
.two-factor-recovery-code-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:7px}
.two-factor-recovery-code-grid code{padding:8px 5px;border:1px solid #e1ebe4;border-radius:8px;background:#fff;color:#075c38;text-align:center;font-size:9px;font-weight:800;overflow-wrap:anywhere}
@media(max-width:900px){.security-kpi-grid{grid-template-columns:1fr}.two-factor-feature-row{grid-template-columns:1fr}.two-factor-onboarding{grid-template-columns:1fr}.two-factor-management-grid{grid-template-columns:1fr}.two-factor-recovery-code-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:600px){.two-factor-premium-header{align-items:flex-start;flex-direction:column;padding:16px}.two-factor-premium-body{padding:14px}.two-factor-premium-icon{width:42px;height:42px;flex-basis:42px}.two-factor-inline-controls{flex-direction:column}.two-factor-secret-row{align-items:flex-start;flex-direction:column}.two-factor-verify-form{grid-template-columns:1fr}.two-factor-verify-form button,.two-factor-verify-form .field-error{grid-column:auto}.two-factor-active-banner{align-items:flex-start;flex-wrap:wrap}.two-factor-active-banner>b{margin-left:44px}}

</style>
