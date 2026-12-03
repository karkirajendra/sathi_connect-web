<script setup lang="ts">
import CmsPageOverride from '../../components/cms/CmsPageOverride.vue';
import InfoPage from '../../components/ui/InfoPage.vue';
import PublicLayout from '../../layouts/PublicLayout.vue';

defineOptions({ layout: PublicLayout });
</script>

<template>
    <CmsPageOverride slug="privacy">
    <InfoPage title="Privacy" intro="What we store, who can see it, and how to leave." updated="December 2026">
        <h2>What we store</h2>
        <ul>
            <li><strong>Account</strong>: name, username, mobile number, email and a hashed password. Optional two-factor settings.</li>
            <li><strong>Identity verification</strong>: encrypted identity document details, family names, emergency contact and document images — reviewed only by authorised staff, with every access logged.</li>
            <li><strong>Profile</strong>: optional photo, short bio, interests, preferred activity types, experience level, budget and a general area chosen from public places.</li>
            <li><strong>Availability</strong>: time windows you add, used only to rank suggestions for you.</li>
            <li><strong>Activity data</strong>: activities, rides, requests, reviews, reports and messages you create.</li>
        </ul>

        <h2>Who can see what</h2>
        <ul>
            <li>Other members see your <strong>display name</strong> (first name and last initial), username, photo, bio, interests and experience level.</li>
            <li>Your <strong>general area</strong> is shown only if you turn on "Show my area". Your email and availability are never shown.</li>
            <li>You appear in <strong>Find Sathi</strong> only if you turn on discovery. It is off by default.</li>
            <li>Activity details and group chats are visible to the host and accepted members. Drafts are visible only to the host.</li>
            <li>Blocked people cannot see you or your activities, and you cannot see theirs.</li>
            <li>Administrators cannot browse private messages. A moderator may view a specific reported message while reviewing that report, and that access is logged.</li>
        </ul>

        <h2>What we do not collect</h2>
        <ul>
            <li>No live GPS or background location.</li>
            <li>No payment or card details — the platform handles no money.</li>
            <li>No third-party advertising or tracking scripts.</li>
        </ul>

        <h2>Retention</h2>
        <p>
            Messages, reports and audit records are kept while the project is running so that safety reports can be investigated.
            Fixed retention periods are being agreed with the project supervisor and will be published here before any wider use.
        </p>

        <h2>Closing your account</h2>
        <p>
            Go to <em>Settings → Privacy → Close account</em>. Closing your account immediately signs you out everywhere, removes you
            from discovery, ends your connections, withdraws you from upcoming activities and deactivates your profile. Records needed
            for safety (for example, reports about you or by you) are retained.
        </p>
    </InfoPage>
    </CmsPageOverride>
</template>
