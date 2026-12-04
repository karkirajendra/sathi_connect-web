<script setup lang="ts">
import { copyText } from '../../../utils/clipboard';
import { Head, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { RiShieldCheckLine } from '@remixicon/vue';
import ReauthDialog from '../../../components/profile/ReauthDialog.vue';
import SettingsNav from '../../../components/profile/SettingsNav.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import FormField from '../../../components/ui/FormField.vue';
import Modal from '../../../components/ui/Modal.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import PasswordInput from '../../../components/ui/PasswordInput.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useSubmit } from '../../../composables/useForm';
import { useResource } from '../../../composables/useResource';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, ApiError, getData, postData, putData, USER } from '../../../services/api';
import type { AuthState, Identity, MfaEnrollment, MfaStatus, SharedProps } from '../../../types/domain';
import { formatDate } from '../../../utils/format';

defineOptions({ layout: UserLayout });

const toast = useToast();
const me = useResource(() => getData<Identity>(`${USER}/auth/me`));
const mfa = useResource(() => getData<MfaStatus>(`${USER}/auth/mfa/status`));
const mfaEnabled = computed(() => mfa.data.value?.enabled ?? false);

// Step-up: run an action; if the server needs a fresh confirmation, ask and retry once.
const reauthOpen = ref(false);
const reauthAction = ref('continue');
let pending: (() => Promise<void>) | null = null;

async function withReauth(label: string, action: () => Promise<void>, alwaysAsk = false): Promise<void> {
    if (alwaysAsk) {
        pending = action;
        reauthAction.value = label;
        reauthOpen.value = true;
        return;
    }
    try {
        await action();
    } catch (caught) {
        if (caught instanceof ApiError && caught.code === 'REAUTH_REQUIRED') {
            pending = action;
            reauthAction.value = label;
            reauthOpen.value = true;
            return;
        }
        throw caught;
    }
}

async function reauthConfirmed(): Promise<void> {
    reauthOpen.value = false;
    const action = pending;
    pending = null;
    if (action) await action().catch((caught) => toast.error(caught instanceof Error ? caught.message : 'Something went wrong.'));
}

// Password
const sharedPage = usePage<SharedProps>();
const mustChange = computed(() => Boolean(sharedPage.props.currentUser?.mustChangePassword));
const pw = reactive({ current_password: '', password: '', password_confirmation: '' });
const pwSubmit = useSubmit();
async function changePassword(): Promise<void> {
    await pwSubmit.run(() => withReauth('change your password', async () => {
        await putData(`${USER}/auth/password`, pw);
        Object.assign(pw, { current_password: '', password: '', password_confirmation: '' });
        toast.success('Password changed. Other devices were signed out.');
        // Was a temporary password from our team: reload so the whole portal unlocks.
        if (mustChange.value) window.location.assign('/app/dashboard');
    }));
}

// Forgot the current password: email a reset link to the signed-in account.
const resetSubmit = useSubmit();
const resetSent = ref(false);
async function sendResetLink(): Promise<void> {
    await resetSubmit.run(() => postData(`${USER}/auth/password/reset-link`));
    if (!resetSubmit.error.value) resetSent.value = true;
}

// Email
const email = reactive({ email: '', password: '' });
const emailSubmit = useSubmit();
async function changeEmail(): Promise<void> {
    await emailSubmit.run(() => withReauth('change your email', async () => {
        await putData(`${USER}/auth/email`, email);
        toast.success('Email updated. Check your inbox to verify the new address.');
        window.location.assign('/email/verify');
    }));
}

// Two-step verification
const enrollment = ref<MfaEnrollment | null>(null);
const enrollCode = ref('');
const recoveryCodes = ref<string[] | null>(null);
const mfaSubmit = useSubmit();
const qrSrc = computed(() => enrollment.value ? `data:image/svg+xml;base64,${btoa(enrollment.value.qr_svg)}` : '');

function startEnrollment(): void {
    void withReauth('turn on two-step verification', async () => {
        enrollment.value = await postData<MfaEnrollment>(`${USER}/auth/mfa/enroll`);
        enrollCode.value = '';
    }, true);
}

async function confirmEnrollment(): Promise<void> {
    const state = await mfaSubmit.run(() => postData<AuthState>(`${USER}/auth/mfa/confirm`, { code: enrollCode.value.replace(/\D/g, '') }));
    if (state) {
        enrollment.value = null;
        recoveryCodes.value = state.recovery_codes ?? null;
        await mfa.reload();
    }
}

function disableMfa(): void {
    void withReauth('turn off two-step verification', async () => {
        await api.delete(`${USER}/auth/mfa`);
        toast.info('Two-step verification is off.');
        await mfa.reload();
    }, true);
}

function regenerateCodes(): void {
    void withReauth('create new recovery codes', async () => {
        recoveryCodes.value = (await postData<{ recovery_codes: string[] }>(`${USER}/auth/mfa/recovery-codes/regenerate`)).recovery_codes;
        await mfa.reload();
    }, true);
}

function copyCodes(): void {
    void copyText(recoveryCodes.value?.join('\n') ?? '').then((ok) => (ok ? toast.success('Copied.') : toast.error('Could not copy. Select the codes and copy them instead.')));
}
</script>

<template>
    <Head title="Security" />
    <main class="page-narrow">
        <PageHeader title="Settings" />
        <SettingsNav />

        <section class="card card-body mb-6">
            <div class="flex items-start gap-3">
                <RiShieldCheckLine class="mt-0.5 size-6 shrink-0" :class="mfaEnabled ? 'text-emerald-700' : 'text-stone-500'" aria-hidden="true" />
                <div class="flex-1">
                    <h2 class="section-title">Two-step verification</h2>
                    <StateBlock skeleton="form" :rows="3" :loading="mfa.loading.value" :error="mfa.error.value" @retry="mfa.reload">
                        <template v-if="mfa.data.value">
                            <p v-if="mfaEnabled" class="muted mt-1">
                                On since {{ formatDate(mfa.data.value.confirmed_at) }} · {{ mfa.data.value.recovery_codes_remaining }} recovery codes left.
                            </p>
                            <p v-else class="muted mt-1">Add a code from an authenticator app (Google Authenticator, Aegis, 1Password…) when you sign in.</p>
                            <div class="mt-4 flex flex-wrap gap-2">
                                <button v-if="!mfaEnabled" type="button" class="btn btn-primary btn-sm" @click="startEnrollment">Turn on</button>
                                <template v-else>
                                    <button type="button" class="btn btn-secondary btn-sm" @click="regenerateCodes">New recovery codes</button>
                                    <button v-if="!mfa.data.value.mandatory" type="button" class="btn btn-danger-outline btn-sm" @click="disableMfa">Turn off</button>
                                </template>
                            </div>
                        </template>
                    </StateBlock>
                </div>
            </div>
        </section>

        <AlertBox v-if="mustChange" tone="warning" class="mb-6">
            <strong>Choose your own password to continue.</strong> Our team set a temporary password for your account and emailed it to you.
            Enter it below as your current password, then pick a new one. The rest of SathiConnect opens after that.
        </AlertBox>

        <section id="change-password" class="card card-body mb-6" :class="mustChange ? 'ring-2 ring-amber-400' : ''">
            <h2 class="section-title mb-4">Change password</h2>
            <form class="space-y-4" novalidate @submit.prevent="changePassword">
                <FormField label="Current password" for="sec-current" :error="pwSubmit.fieldErrors.current_password">
                    <PasswordInput id="sec-current" v-model="pw.current_password" />
                </FormField>
                <div class="-mt-2 text-sm">
                    <p v-if="resetSent" class="text-emerald-800" role="status">
                        We sent a reset link to <strong>{{ me.data.value?.email ?? 'your email' }}</strong>. Open it to set a new password. You'll be signed out everywhere afterwards.
                    </p>
                    <template v-else>
                        <span class="text-stone-500">Forgot your current password?</span>
                        <button type="button" class="link ml-1" :disabled="resetSubmit.busy.value" @click="sendResetLink">
                            {{ resetSubmit.busy.value ? 'Sending…' : 'Email me a reset link' }}
                        </button>
                    </template>
                    <p v-if="resetSubmit.error.value" class="mt-1 text-rose-700" role="alert">{{ resetSubmit.error.value }}</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="New password" for="sec-new" :error="pwSubmit.fieldErrors.password" hint="At least 12 characters.">
                        <PasswordInput id="sec-new" v-model="pw.password" autocomplete="new-password" />
                    </FormField>
                    <FormField label="Confirm new password" for="sec-confirm">
                        <PasswordInput id="sec-confirm" v-model="pw.password_confirmation" autocomplete="new-password" />
                    </FormField>
                </div>
                <AlertBox v-if="pwSubmit.error.value" tone="error">{{ pwSubmit.error.value }}</AlertBox>
                <div class="flex justify-end">
                    <button type="submit" class="btn btn-primary" :disabled="pwSubmit.busy.value || !pw.current_password || !pw.password">Change password</button>
                </div>
            </form>
        </section>

        <section class="card card-body">
            <h2 class="section-title">Email address</h2>
            <p class="muted mt-1 mb-4">Currently <strong class="text-stone-800">{{ me.data.value?.email }}</strong>. You'll need to verify the new address.</p>
            <form class="space-y-4" novalidate @submit.prevent="changeEmail">
                <div class="grid gap-4 sm:grid-cols-2">
                    <FormField label="New email" for="sec-email" :error="emailSubmit.fieldErrors.email">
                        <input id="sec-email" v-model.trim="email.email" type="email" class="input" autocomplete="email" />
                    </FormField>
                    <FormField label="Password" for="sec-email-pw" :error="emailSubmit.fieldErrors.password">
                        <PasswordInput id="sec-email-pw" v-model="email.password" />
                    </FormField>
                </div>
                <AlertBox v-if="emailSubmit.error.value" tone="error">{{ emailSubmit.error.value }}</AlertBox>
                <div class="flex justify-end">
                    <button type="submit" class="btn btn-primary" :disabled="emailSubmit.busy.value || !email.email || !email.password">Change email</button>
                </div>
            </form>
        </section>

        <ReauthDialog :open="reauthOpen" :mfa-enabled="mfaEnabled" :action="reauthAction" @close="reauthOpen = false" @confirmed="reauthConfirmed" />

        <Modal :open="enrollment !== null" title="Set up two-step verification" @close="enrollment = null">
            <div v-if="enrollment" class="space-y-4">
                <p class="text-sm text-stone-600">Scan this QR code with your authenticator app, then enter the 6-digit code it shows.</p>
                <img :src="qrSrc" alt="QR code for your authenticator app" class="mx-auto size-48 rounded-xl border border-stone-200 bg-white p-2" />
                <details class="text-sm">
                    <summary class="cursor-pointer text-stone-500">Can't scan? Enter this key instead</summary>
                    <code class="mt-2 block break-all rounded-lg bg-stone-100 px-3 py-2 font-mono text-xs">{{ enrollment.secret }}</code>
                </details>
                <form id="enroll-form" @submit.prevent="confirmEnrollment">
                    <FormField label="Code from the app" for="enroll-code" :error="mfaSubmit.fieldErrors.code">
                        <input id="enroll-code" v-model="enrollCode" class="input text-center tracking-[0.4em]" inputmode="numeric" autocomplete="one-time-code" maxlength="6" />
                    </FormField>
                </form>
                <AlertBox v-if="mfaSubmit.error.value" tone="error">{{ mfaSubmit.error.value }}</AlertBox>
            </div>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="enrollment = null">Cancel</button>
                <button type="submit" form="enroll-form" class="btn btn-primary" :disabled="mfaSubmit.busy.value || enrollCode.length < 6">Turn on</button>
            </template>
        </Modal>

        <Modal :open="recoveryCodes !== null" title="Save your recovery codes" @close="recoveryCodes = null">
            <AlertBox tone="warning">These codes are shown only once. Each works once if you lose your phone. Store them somewhere safe.</AlertBox>
            <ul class="mt-4 grid grid-cols-2 gap-2 font-mono text-sm">
                <li v-for="c in recoveryCodes" :key="c" class="rounded-lg bg-stone-100 px-3 py-2 text-center">{{ c }}</li>
            </ul>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="copyCodes">Copy</button>
                <button type="button" class="btn btn-primary" @click="recoveryCodes = null">I've saved them</button>
            </template>
        </Modal>
    </main>
</template>
