<script setup lang="ts">
import CmsPageOverride from '../../components/cms/CmsPageOverride.vue';
import InfoPage from '../../components/ui/InfoPage.vue';
import AlertBox from '../../components/ui/AlertBox.vue';
import PublicLayout from '../../layouts/PublicLayout.vue';

defineOptions({ layout: PublicLayout });
</script>

<template>
    <CmsPageOverride slug="safety">
    <InfoPage title="Safety guide" intro="SathiConnect connects people; it cannot guarantee anyone's behaviour. These habits keep plans safer.">
        <AlertBox tone="warning" class="mb-6">
            In an emergency in Nepal call <strong>Police 100</strong>, <strong>Ambulance 102</strong> or the
            <strong>Tourist Police 1144</strong>. Do not rely on the app to get help.
        </AlertBox>

        <h2>Before you meet</h2>
        <ul>
            <li>Read the host's profile and visible reviews. Ask questions in the group chat before you commit.</li>
            <li>Meet first at the public meeting point shown on the activity — a busy, well-known place.</li>
            <li>Tell a trusted friend or family member where you are going, with whom and when you expect to be back.</li>
            <li>Keep your phone charged and carry some cash and identification.</li>
        </ul>

        <h2>During a trip or ride</h2>
        <ul>
            <li>Trust your instincts. You may leave at any time; you never owe anyone your company.</li>
            <li>For rides, check the vehicle and driver match the ride details before getting in.</li>
            <li>Rides on SathiConnect are free carpools. Nobody may charge you a fare through the platform.</li>
            <li>Trekking routes change with the weather — check conditions and permits, and do not overestimate your experience level.</li>
        </ul>

        <h2>Reporting and blocking</h2>
        <ul>
            <li>Use <strong>Report</strong> on a person, activity or message you received. Reports are private.</li>
            <li>Moderators review every report and may suspend accounts or cancel activities.</li>
            <li><strong>Block</strong> someone to end any connection, close your direct chat and hide you from each other.</li>
            <li>You can follow the status of your reports under <em>My reports</em>.</li>
        </ul>

        <h2>What we do and do not do</h2>
        <ul>
            <li>Staff review submitted identity documents before a member can host, join, share rides, connect or message — however, we do not run criminal background checks.</li>
            <li>We do not track anyone's live location.</li>
            <li>Match scores describe shared preferences only — never trustworthiness.</li>
        </ul>
    </InfoPage>
    </CmsPageOverride>
</template>
