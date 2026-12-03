<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import RideForm from '../../../components/ride/RideForm.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import type { Activity } from '../../../types/domain';

defineOptions({ layout: UserLayout });

const toast = useToast();

function saved(ride: Activity): void {
    toast.success('Ride saved as a draft. Publish it so passengers can find it.');
    router.visit(`/app/rides/${ride.ride!.id}/edit`);
}
</script>

<template>
    <Head title="Offer a ride" />
    <main class="page-narrow">
        <PageHeader title="Offer a ride" subtitle="Share empty seats on a trip you are already making." back="/app/my-rides" back-label="My rides" />
        <div class="card card-body">
            <RideForm @saved="saved" />
        </div>
    </main>
</template>
