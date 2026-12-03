<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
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

async function refresh(): Promise<void> {
    identity.value = await getData<Identity>(`${USER}/auth/me`).catch(() => null);
}

onMounted(refresh);

async function sendAgain(): Promise<void> {
    resent.value = false;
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
            <Link :href="identity.adult_confirmed ? '/app/dashboard' : '/app/onboarding'" class="btn btn-primary mt-5 w-full py-3">Continue</Link>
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
            <AlertBox v-if="resent" tone="success" class="mt-5">A new link is on its way.</AlertBox>
            <AlertBox v-if="resend.error.value" tone="error" class="mt-5">{{ resend.error.value }}</AlertBox>
            <div class="mt-6 grid gap-2">
                <button type="button" class="btn btn-primary py-3" @click="refresh">I've verified — continue</button>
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
