<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import CmsPageOverride from '../../components/cms/CmsPageOverride.vue';
import InfoPage from '../../components/ui/InfoPage.vue';
import PublicLayout from '../../layouts/PublicLayout.vue';

defineOptions({ layout: PublicLayout });
</script>

<template>
    <CmsPageOverride slug="about">
    <InfoPage title="About SathiConnect" intro="A companion-finding platform for people in Nepal who would rather not walk, trek or travel alone.">
        <h2>Why it exists</h2>
        <p>
            Many people want to hike to Nagarkot, cycle around the valley or share a car to Pokhara, but do not have a group that
            shares the same interests or schedule. SathiConnect ("sathi" means companion) helps adults find each other for
            these plans — and see clearly why a person or activity was suggested.
        </p>

        <h2>What you can do</h2>
        <ul>
            <li><strong>Local activities</strong> — morning walks, sports, cycling or photography meetups.</li>
            <li><strong>Trips</strong> — multi-stop plans with an itinerary, capacity and an optional shared-expense ledger.</li>
            <li><strong>Planned ride sharing</strong> — free carpools along an ordered route. Passengers choose a pickup and drop-off stop.</li>
            <li><strong>Find Sathi</strong> — discover people who opted in, connect, and chat once both accept.</li>
        </ul>

        <h2>How matching works</h2>
        <p>
            Suggestions are ranked by shared interests, distance from your general area, overlapping availability, budget and
            experience. Each result shows its reasons and a preference-match score. That score is <strong>not</strong> a measure of
            trust or safety. The weights are versioned and reviewed by administrators.
        </p>

        <h2>Limits</h2>
        <ul>
            <li>Adults (18+) only.</li>
            <li>No payments, fares or commissions. Rides are free carpools between people already travelling the same way.</li>
            <li>No live GPS tracking. Locations are public meeting points or a general area you choose to show.</li>
            <li>This is a BCA final-year project prototype, not a commercial service.</li>
        </ul>

        <p class="mt-8"><Link href="/register" class="btn btn-primary">Create an account</Link></p>
    </InfoPage>
    </CmsPageOverride>
</template>
