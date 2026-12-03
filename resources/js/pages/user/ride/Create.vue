<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { getData, USER } from '../../../services/api';
import { queryParam } from '../../../utils/navigation';
import AlertBox from '../../../components/ui/AlertBox.vue';
import RideForm from '../../../components/ride/RideForm.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import type { Activity } from '../../../types/domain';

defineOptions({ layout: UserLayout });

const toast = useToast();

// "Offer the return trip": start from one of my rides with the route reversed.
const returnId = Number(queryParam('return')) || null;
const template = ref<Activity | null>(null);
const ready = ref(returnId === null);
onMounted(async () => {
    if (returnId === null) return;
    template.value = await getData<Activity>(`${USER}/rides/${returnId}`).catch(() => null);
    ready.value = true;
});

function saved(ride: Activity): void {
    toast.success('Ride saved as a draft. Publish it so passengers can find it.');
    router.visit(`/app/rides/${ride.ride!.id}/edit`);
}

function seriesSaved(result: { published: number }): void {
    toast.success(result.published
        ? `Published ${result.published} ride${result.published === 1 ? '' : 's'}. New dates are added automatically.`
        : 'Repeating ride saved. Dates are published two weeks ahead.');
    router.visit('/app/my-rides');
}
</script>

<template>
    <Head title="Offer a ride" />
    <main class="page-narrow">
        <PageHeader title="Offer a ride" subtitle="Share empty seats on a trip you are already making." back="/app/my-rides" back-label="My rides" />
        <AlertBox v-if="template" tone="info" class="mb-4">Return trip: the route is reversed. Set the times for the way back, then save.</AlertBox>
        <div class="card card-body">
            <div v-if="!ready" class="space-y-3" aria-hidden="true"><div v-for="i in 5" :key="i" class="skeleton h-10 w-full rounded-xl" /></div>
            <RideForm v-else :template="template" @saved="saved" @series="seriesSaved" />
        </div>
    </main>
</template>
