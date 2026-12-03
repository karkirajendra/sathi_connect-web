<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AlertBox from '../../../components/ui/AlertBox.vue';
import AuthCard from '../../../components/ui/AuthCard.vue';
import PublicLayout from '../../../layouts/PublicLayout.vue';

defineOptions({ layout: PublicLayout });

defineProps<{ state: 'verified' | 'invalid' | 'signin' | 'unsubscribed'; title: string; message: string }>();
</script>

<template>
    <AuthCard :title="title">
        <AlertBox :tone="state === 'verified' || state === 'unsubscribed' ? 'success' : state === 'invalid' ? 'error' : 'info'">{{ message }}</AlertBox>
        <Link v-if="state === 'verified'" href="/app/onboarding" class="btn btn-primary mt-5 w-full py-3">Set up your profile</Link>
        <Link v-else-if="state === 'unsubscribed'" href="/app/settings/notifications" class="btn btn-secondary mt-5 w-full">Notification settings</Link>
        <Link v-else-if="state === 'signin'" href="/login" class="btn btn-primary mt-5 w-full py-3">Log in</Link>
        <Link v-else href="/email/verify" class="btn btn-secondary mt-5 w-full">Request a new link</Link>
    </AuthCard>
</template>
