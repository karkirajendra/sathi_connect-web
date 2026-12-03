<script setup lang="ts">
import { RiRoadMapLine, RiSteering2Line } from '@remixicon/vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import ActivityCard from '../../../components/activity/ActivityCard.vue';
import RideSeriesList from '../../../components/ride/RideSeriesList.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import StatusBadge from '../../../components/ui/StatusBadge.vue';
import { useResource } from '../../../composables/useResource';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, USER, type Paginated } from '../../../services/api';
import type { Activity, Reservation } from '../../../types/domain';
import { formatDateTime, formatTime } from '../../../utils/format';

defineOptions({ layout: UserLayout });

const view = ref<'driver' | 'passenger'>('driver');
const page = ref(1);

const driving = useResource(() => api.get<Paginated<Activity>>(`${USER}/activities/mine`, { role: 'host', kind: 'ride', page: page.value, per_page: 12 }), { immediate: false });
const bookings = useResource(() => api.get<Paginated<Reservation>>(`${USER}/rides/reservations/mine`, { page: page.value }), { immediate: false });

const current = () => (view.value === 'driver' ? driving : bookings);
watch(view, () => { page.value = 1; void current().reload(); }, { immediate: true });
watch(page, () => { void current().reload(); });
</script>

<template>
    <Head title="My rides" />
    <main class="page">
        <PageHeader title="My rides" subtitle="Rides you offer and seats you've booked.">
            <template #actions>
                <Link href="/app/rides" class="btn btn-secondary">Find a ride</Link>
                <Link href="/app/rides/create" class="btn btn-primary">Offer a ride</Link>
            </template>
        </PageHeader>

        <div class="tabs mb-5 w-fit">
            <button type="button" class="tab" :class="{ 'tab-active': view === 'driver' }" @click="view = 'driver'">As driver</button>
            <button type="button" class="tab" :class="{ 'tab-active': view === 'passenger' }" @click="view = 'passenger'">As passenger</button>
        </div>

        <RideSeriesList v-if="view === 'driver'" @changed="driving.reload" />

        <StateBlock skeleton="cards" :rows="3" :empty-icon="RiSteering2Line" action-label="Offer a ride" action-href="/app/rides/create"
            v-if="view === 'driver'"
            :loading="driving.loading.value"
            :error="driving.error.value"
            :empty="!driving.data.value?.data.length"
            empty-title="You haven't offered a ride"
            empty-text="Driving somewhere with empty seats? Offer them as a free carpool."
            @retry="driving.reload"
        >
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <ActivityCard v-for="ride in driving.data.value?.data" :key="ride.id" :activity="ride" show-status />
            </div>
            <Pagination :page="page" :last-page="driving.data.value?.meta?.last_page ?? 1" @change="page = $event" />
        </StateBlock>

        <StateBlock skeleton="cards" :rows="3" :empty-icon="RiRoadMapLine" action-label="Find a ride" action-href="/app/rides"
            v-else
            :loading="bookings.loading.value"
            :error="bookings.error.value"
            :empty="!bookings.data.value?.data.length"
            empty-title="No seat bookings yet"
            empty-text="Search rides on your route and request a seat."
            @retry="bookings.reload"
        >
            <ul class="card divide-y divide-stone-100">
                <li v-for="booking in bookings.data.value?.data" :key="booking.id" class="flex flex-wrap items-start justify-between gap-3 p-4 sm:p-5">
                    <div class="min-w-0">
                        <Link :href="`/app/rides/${booking.ride?.id}?pickup=${booking.pickup?.id}&dropoff=${booking.dropoff?.id}`" class="font-medium text-stone-900 hover:text-emerald-800">
                            {{ booking.ride?.title ?? 'Ride' }}
                        </Link>
                        <p class="mt-0.5 text-sm text-stone-600">
                            {{ booking.pickup?.location?.name }} → {{ booking.dropoff?.location?.name }}
                        </p>
                        <p class="text-xs text-stone-500">
                            Pickup {{ formatDateTime(booking.requested_pickup_from) }}–{{ formatTime(booking.requested_pickup_to) }}
                            <template v-if="booking.ride?.host"> · driver {{ booking.ride.host.display_name }}</template>
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <StatusBadge :status="booking.status" />
                        <StatusBadge v-if="booking.ride && booking.ride.status !== 'published'" :status="booking.ride.status" />
                    </div>
                </li>
            </ul>
            <Pagination :page="page" :last-page="bookings.data.value?.meta?.last_page ?? 1" @change="page = $event" />
        </StateBlock>
    </main>
</template>
