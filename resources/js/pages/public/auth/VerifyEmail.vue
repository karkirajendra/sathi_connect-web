<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { RiMailLine } from '@remixicon/vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import AuthCard from '../../../components/ui/AuthCard.vue';
import { useSubmit } from '../../../composables/useForm';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { api, getData, USER } from '../../../services/api';
import type { Identity } from '../../../types/domain';
import { hardVisit, queryParam } from '../../../utils/navigation';

defineOptions({ layout: PublicLayout });

const identity = ref<Identity | null>(null);
const resent = ref(false);
const justRegistered = queryParam('registered') === '1';
const resend = useSubmit();

const checking = ref(false);
const stillUnverified = ref(false);

function nextStep(current: Identity): string {
    return current.adult_confirmed ? '/app/dashboard' : '/app/onboarding';
}

/** Re-reads the account; once the link has been opened it moves on by itself. */
async function refresh(manual = false): Promise<void> {
    if (checking.value) return;
    checking.value = true;
    try {
        identity.value = await getData<Identity>(`${USER}/auth/me`).catch(() => identity.value);
        if (identity.value?.email_verified) {
            hardVisit(nextStep(identity.value)); // full load so the portal gates see the new state
            return;
        }
        if (manual) stillUnverified.value = true;
    } finally {
        checking.value = false;
    }
}

// The link is usually opened in another tab: re-check when this tab regains focus.
const onFocus = () => { if (document.visibilityState === 'visible') void refresh(); };
onMounted(() => {
    void refresh();
    document.addEventListener('visibilitychange', onFocus);
});
onBeforeUnmount(() => document.removeEventListener('visibilitychange', onFocus));

async function sendAgain(): Promise<void> {
    resent.value = false;
    stillUnverified.value = false;
    await resend.run(() => api.post(`${USER}/auth/email/resend`));
    resent.value = !resend.error.value;
}

async function signOut(): Promise<void> {
    await api.post(`${USER}/auth/logout`).catch(() => undefined);
    hardVisit('/login');
}
</script>

<template>
    <AuthCard :title="identity?.email_verified ? 'Email verified' : 'Check your inbox'">
        <template v-if="identity?.email_verified">
            <AlertBox tone="success">Your email address is verified.</AlertBox>
            <Link :href="nextStep(identity)" class="btn btn-primary mt-5 w-full py-3">Continue</Link>
        </template>
        <template v-else>
            <div class="flex items-start gap-4">
                <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-emerald-50 text-emerald-800">
                    <RiMailLine class="size-6" aria-hidden="true" />
                </span>
                <p class="text-sm leading-6 text-stone-600">
                    <template v-if="justRegistered">Your account is ready. </template>
                    We sent a verification link to <strong class="text-stone-900">{{ identity?.email ?? 'your email address' }}</strong>.
                    Open it in this browser to continue.
                </p>
            </div>
            <AlertBox v-if="stillUnverified && !resent" tone="warning" class="mt-5">
                Your email isn't verified yet. Open the link in the email we sent (check spam too) in this browser while signed in — this page continues by itself once it's done. No email? Use “Resend link”.
            </AlertBox>
            <AlertBox v-if="resent" tone="success" class="mt-5">A new link is on its way.</AlertBox>
            <AlertBox v-if="resend.error.value" tone="error" class="mt-5">{{ resend.error.value }}</AlertBox>
            <div class="mt-6 grid gap-2">
                <button type="button" class="btn btn-primary py-3" :disabled="checking" @click="refresh(true)">{{ checking ? 'Checking…' : "I've verified — continue" }}</button>
                <button type="button" class="btn btn-secondary" :disabled="resend.busy.value" @click="sendAgain">
                    {{ resend.busy.value ? 'Sending…' : 'Resend link' }}
                </button>
            </div>
            <p class="mt-5 text-center text-sm text-stone-500">
                Wrong account? <button type="button" class="link" @click="signOut">Sign out</button>
            </p>
        </template>
    </AuthCard>
</template>
