<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import {
    RiCalendarCheckLine,
    RiCarLine,
    RiChat3Line,
    RiCloseLine,
    RiCompass3Line,
    RiDashboard3Line,
    RiFlagLine,
    RiInboxLine,
    RiLogoutBoxRLine,
    RiMenuLine,
    RiNotification3Line,
    RiSettings3Line,
    RiSteering2Line,
    RiTeamLine,
    RiUserHeartLine,
} from '@remixicon/vue';
import NotificationCenter from '../components/notifications/NotificationCenter.vue';
import Avatar from '../components/ui/Avatar.vue';
import BrandMark from '../components/ui/BrandMark.vue';
import Toaster from '../components/ui/Toaster.vue';
import { api, onSessionLost, USER } from '../services/api';
import type { SharedProps } from '../types/domain';

const page = usePage<SharedProps>();
const user = computed(() => page.props.currentUser);
const drawerOpen = ref(false);
const menuOpen = ref(false);
const signingOut = ref(false);

const groups = [
    {
        label: 'Discover',
        items: [
            { href: '/app/dashboard', label: 'Dashboard', icon: RiDashboard3Line },
            { href: '/app/explore', label: 'Explore activities', icon: RiCompass3Line },
            { href: '/app/rides', label: 'Find a ride', icon: RiCarLine },
            { href: '/app/find-sathi', label: 'Find Sathi', icon: RiUserHeartLine },
        ],
    },
    {
        label: 'My plans',
        items: [
            { href: '/app/my-activities', label: 'My activities', icon: RiCalendarCheckLine },
            { href: '/app/my-rides', label: 'My rides', icon: RiSteering2Line },
            { href: '/app/requests', label: 'Requests', icon: RiInboxLine },
        ],
    },
    {
        label: 'People',
        items: [
            { href: '/app/messages', label: 'Messages', icon: RiChat3Line },
            { href: '/app/connections', label: 'Connections', icon: RiTeamLine },
            { href: '/app/notifications', label: 'Notifications', icon: RiNotification3Line },
        ],
    },
    {
        label: 'Account',
        items: [
            { href: '/app/reports', label: 'My reports', icon: RiFlagLine },
            { href: '/app/settings/profile', label: 'Settings', icon: RiSettings3Line },
        ],
    },
];

const path = computed(() => page.url.split('?')[0]);
function isActive(href: string): boolean {
    if (href === '/app/settings/profile') return path.value.startsWith('/app/settings');
    if (href === '/app/explore') return path.value === href || (path.value.startsWith('/app/activities') && !path.value.includes('/expenses'));
    if (href === '/app/rides') return path.value.startsWith('/app/rides');
    if (href === '/app/find-sathi') return path.value === href || path.value.startsWith('/app/people');

    return path.value === href;
}

watch(() => page.url, () => {
    drawerOpen.value = false;
    menuOpen.value = false;
});

async function signOut(): Promise<void> {
    signingOut.value = true;
    try {
        await api.post(`${USER}/auth/logout`);
    } finally {
        window.location.assign('/login');
    }
}

onMounted(() => {
    // Session expired / revoked elsewhere: go to sign-in and come back afterwards.
    onSessionLost(() => {
        const back = window.location.pathname + window.location.search;
        window.location.assign(`/login?redirect=${encodeURIComponent(back)}&expired=1`);
    });
});
</script>

<template>
    <div class="min-h-screen bg-stone-100 text-stone-800">
        <div v-if="drawerOpen" class="fixed inset-0 z-40 bg-stone-900/40 lg:hidden" @click="drawerOpen = false" />
        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-stone-200 bg-white transition-transform lg:translate-x-0"
            :class="drawerOpen ? 'translate-x-0' : '-translate-x-full'"
            aria-label="Portal navigation"
        >
            <div class="flex h-16 items-center justify-between px-5">
                <Link href="/app/dashboard"><BrandMark size="size-8" /></Link>
                <button type="button" class="btn btn-ghost px-1.5 lg:hidden" aria-label="Close menu" @click="drawerOpen = false">
                    <RiCloseLine class="size-5" aria-hidden="true" />
                </button>
            </div>
            <nav class="flex-1 space-y-5 overflow-y-auto px-3 pb-6 pt-2">
                <div v-for="group in groups" :key="group.label">
                    <p class="px-3 pb-1.5 text-[11px] font-semibold uppercase tracking-wider text-stone-400">{{ group.label }}</p>
                    <Link
                        v-for="item in group.items"
                        :key="item.href"
                        :href="item.href"
                        class="flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition"
                        :class="isActive(item.href) ? 'bg-emerald-50 text-emerald-900' : 'text-stone-600 hover:bg-stone-100 hover:text-stone-900'"
                        :aria-current="isActive(item.href) ? 'page' : undefined"
                    >
                        <component :is="item.icon" class="size-[18px] shrink-0" aria-hidden="true" />
                        {{ item.label }}
                    </Link>
                </div>
            </nav>
            <div class="space-y-2 border-t border-stone-100 p-4">
                <Link href="/app/activities/create" class="btn btn-primary w-full">Host an activity</Link>
                <Link href="/app/rides/create" class="btn btn-secondary w-full">Offer a ride</Link>
            </div>
        </aside>

        <div class="lg:pl-64">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-stone-200 bg-white/95 px-4 backdrop-blur sm:px-6">
                <div class="flex items-center gap-2">
                    <button type="button" class="btn btn-ghost px-2 lg:hidden" aria-label="Open menu" @click="drawerOpen = true">
                        <RiMenuLine class="size-6" aria-hidden="true" />
                    </button>
                    <Link href="/app/dashboard" class="lg:hidden"><BrandMark size="size-8" :with-text="false" /></Link>
                </div>

                <div class="flex items-center gap-3">
                    <NotificationCenter />
                    <div class="relative">
                        <button
                            type="button"
                            class="flex items-center gap-2 rounded-full py-1 pl-1 pr-2 hover:bg-stone-100"
                            :aria-expanded="menuOpen"
                            aria-haspopup="menu"
                            @click="menuOpen = !menuOpen"
                        >
                            <Avatar :name="user?.displayName" :src="user?.avatarUrl" size="sm" />
                            <span class="hidden text-sm font-medium text-stone-700 sm:inline">{{ user?.displayName || 'Member' }}</span>
                        </button>
                        <div v-if="menuOpen" class="absolute right-0 z-50 mt-2 w-56 rounded-xl border border-stone-200 bg-white p-1.5 shadow-lg" role="menu">
                            <p class="truncate px-3 py-2 text-xs text-stone-500">Signed in as <span class="font-medium text-stone-700">@{{ user?.username }}</span></p>
                            <Link href="/app/settings/profile" class="block rounded-lg px-3 py-2 text-sm hover:bg-stone-100" role="menuitem">Profile</Link>
                            <Link href="/app/settings/security" class="block rounded-lg px-3 py-2 text-sm hover:bg-stone-100" role="menuitem">Security</Link>
                            <Link href="/app/settings/privacy" class="block rounded-lg px-3 py-2 text-sm hover:bg-stone-100" role="menuitem">Privacy</Link>
                            <Link href="/safety" class="block rounded-lg px-3 py-2 text-sm hover:bg-stone-100" role="menuitem">Safety guide</Link>
                            <button
                                type="button"
                                class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-rose-700 hover:bg-rose-50"
                                role="menuitem"
                                :disabled="signingOut"
                                @click="signOut"
                            >
                                <RiLogoutBoxRLine class="size-4" aria-hidden="true" /> {{ signingOut ? 'Signing out…' : 'Sign out' }}
                            </button>
                        </div>
                    </div>
                </div>
            </header>

            <slot />
        </div>
        <Toaster />
    </div>
</template>
