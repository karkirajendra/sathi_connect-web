<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AvailabilityEditor from '../../../components/profile/AvailabilityEditor.vue';
import SettingsNav from '../../../components/profile/SettingsNav.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import UserLayout from '../../../layouts/UserLayout.vue';

defineOptions({ layout: UserLayout });
</script>

<template>
    <Head title="Availability" />
    <main class="page-narrow">
        <PageHeader title="Settings" />
        <SettingsNav />
        <section class="card card-body">
            <h2 class="section-title mb-1">When are you free?</h2>
            <AvailabilityEditor />
        </section>
    </main>
</template>
