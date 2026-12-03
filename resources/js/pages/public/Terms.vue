<script setup lang="ts">
import CmsPageOverride from '../../components/cms/CmsPageOverride.vue';
import InfoPage from '../../components/ui/InfoPage.vue';
import PublicLayout from '../../layouts/PublicLayout.vue';

defineOptions({ layout: PublicLayout });
</script>

<template>
    <CmsPageOverride slug="terms">
    <InfoPage title="Terms of use" intro="Short, plain rules for using the SathiConnect prototype." updated="December 2026">
        <h2>1. A student prototype</h2>
        <p>SathiConnect is a BCA final-year project. It is provided as-is, without guarantees of availability, accuracy or fitness for any purpose.</p>

        <h2>2. Adults only</h2>
        <p>You must be 18 or older. You confirm this when you register and before you take part in any activity.</p>

        <h2>3. No commercial transport or payments</h2>
        <ul>
            <li>Rides are free carpools between people already travelling the same route. Charging fares or running a taxi service is not allowed.</li>
            <li>The platform does not process payments. The optional trip expense ledger only records what members agree to share; it moves no money.</li>
        </ul>

        <h2>4. Your responsibility</h2>
        <ul>
            <li>You are responsible for your own safety and decisions, including whether to join a plan or get into a vehicle.</li>
            <li>Give accurate information about yourself, your activities and your experience level.</li>
            <li>Respect other members. Harassment, discrimination, spam, impersonation and misleading activities are not allowed.</li>
        </ul>

        <h2>5. Moderation</h2>
        <p>Moderators may hide reviews, cancel activities or suspend accounts that break these rules, and they record a reason for every action.</p>

        <h2>6. Changes</h2>
        <p>These terms may change as the project develops. Continued use after a change means you accept the updated terms.</p>
    </InfoPage>
    </CmsPageOverride>
</template>
