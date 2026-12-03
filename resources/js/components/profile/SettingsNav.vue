<script setup lang="ts">
import { t } from '../../i18n';
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const items = [
    { href: '/app/settings/profile', label: 'Profile' },
    { href: '/app/settings/availability', label: 'Availability' },
    { href: '/app/settings/security', label: 'Security' },
    { href: '/app/settings/notifications', label: 'Notifications' },
    { href: '/app/settings/privacy', label: 'Privacy' },
];
</script>

<template>
    <nav class="tabs mb-6 w-fit" :aria-label="t('Settings')">
        <Link
            v-for="item in items"
            :key="item.href"
            :href="item.href"
            class="tab"
            :class="{ 'tab-active': page.url.startsWith(item.href) }"
            :aria-current="page.url.startsWith(item.href) ? 'page' : undefined"
        >{{ t(item.label) }}</Link>
    </nav>
</template>
