<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import ActivityForm from '../../../components/activity/ActivityForm.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import type { Activity } from '../../../types/domain';

defineOptions({ layout: UserLayout });

const toast = useToast();

function saved(activity: Activity): void {
    toast.success('Draft saved. Review it and publish when you are ready.');
    router.visit(`/app/activities/${activity.id}/edit`);
}
</script>

<template>
    <Head title="Host an activity" />
    <main class="page-narrow">
        <PageHeader title="Host an activity" subtitle="Start as a draft. Nobody sees it until you publish." back="/app/my-activities" back-label="My activities" />
        <AlertBox tone="info" class="mb-6">
            Offering seats in a car or van? <Link href="/app/rides/create" class="link">Create a ride</Link> instead — rides use an ordered route.
        </AlertBox>
        <div class="card card-body">
            <ActivityForm @saved="saved" />
        </div>
    </main>
</template>
