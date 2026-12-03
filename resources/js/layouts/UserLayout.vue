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
    RiIdCardLine,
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
import Modal from '../components/ui/Modal.vue';
import BrandMark from '../components/ui/BrandMark.vue';
import PopupHost from '../components/cms/PopupHost.vue';
import Toaster from '../components/ui/Toaster.vue';
import { api, getData, onIdentityRequired, onSessionLost, USER } from '../services/api';
import type { IdentityState, SharedProps } from '../types/domain';

const page = usePage<SharedProps>();
const user = computed(() => page.props.currentUser);
const drawerOpen = ref(false);
const menuOpen = ref(false);
const signingOut = ref(false);
const identityPrompt = ref(false);
const identityVerified = ref(user.value?.identityVerified ?? false);
const identityPending = ref(user.value?.identityPending ?? false);
const identityStatusReady = ref(Boolean(user.value?.identityVerified));
let identityStatusRequest: Promise<boolean> | null = null;

function refreshIdentityStatus(force = false): Promise<boolean> {
    if (identityStatusRequest && !force) return identityStatusRequest;
    if (force) identityStatusRequest = null;

    identityStatusRequest = getData<IdentityState>(`${USER}/identity-verification`).then((status) => {
        identityVerified.value = status.verified;
        identityPending.value = !status.verified && status.latest?.status === 'pending';
        return status.verified;
    }).catch(() => identityVerified.value).finally(() => {
        identityStatusReady.value = true;
    });

    return identityStatusRequest;
}

watch(identityVerified, (verified) => {
    if (verified) identityPrompt.value = false;
});

const groups = [
    {
        label: 'Discover',
        items: [
            { href: '/app/dashboard', label: 'Dashboard', icon: RiDashboard3Line },
            { href: '/app/explore', label: 'Activities & trips', icon: RiCompass3Line },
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
            { href: '/app/verification', label: 'Verification', icon: RiIdCardLine },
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
    // Shared Inertia props can be stale when verification was approved in another session.
    void refreshIdentityStatus();

    // Participation attempted before staff approved the member's identity documents.
    onIdentityRequired(() => {
        void refreshIdentityStatus(true).then((verified) => {
            if (!verified) identityPrompt.value = true;
        });
    });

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
                        <span
                            v-if="item.href === '/app/verification' && identityStatusReady"
                            class="ml-auto rounded-full px-2 py-0.5 text-[10px] font-semibold"
                            :class="identityVerified ? 'bg-emerald-100 text-emerald-800' : identityPending ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-700'"
                        >{{ identityVerified ? 'Verified' : identityPending ? 'In review' : 'Required' }}</span>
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
                        <div v-if="menuOpen" class="dropdown-panel absolute right-0 z-50 mt-2 w-56" role="menu">
                            <p class="truncate px-3 py-2 text-xs text-stone-500">Signed in as <span class="font-medium text-stone-700">@{{ user?.username }}</span></p>
                            <Link href="/app/settings/profile" class="dropdown-item" role="menuitem">Profile</Link>
                            <Link href="/app/settings/security" class="dropdown-item" role="menuitem">Security</Link>
                            <Link href="/app/settings/privacy" class="dropdown-item" role="menuitem">Privacy</Link>
                            <Link href="/safety" class="dropdown-item" role="menuitem">Safety guide</Link>
                            <button
                                type="button"
                                class="dropdown-item dropdown-item-danger"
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

            <div
                v-if="identityStatusReady && user && !identityVerified && !path.startsWith('/app/verification')"
                class="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-2.5 text-sm sm:px-6"
                :class="identityPending ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-emerald-200 bg-emerald-50 text-emerald-900'"
                role="status"
            >
                <span class="flex items-center gap-2">
                    <RiIdCardLine class="size-4 shrink-0" aria-hidden="true" />
                    <template v-if="identityPending">Your documents are being reviewed. You can browse; hosting, joining, rides and messages unlock after approval.</template>
                    <template v-else>Verify your identity to host, join, share rides and message people.</template>
                </span>
                <Link v-if="!identityPending" href="/app/verification" class="btn btn-primary btn-sm">Verify now</Link>
            </div>

            <slot />
        </div>
        <Modal :open="identityStatusReady && identityPrompt && !identityVerified" title="Verify your identity first" @close="identityPrompt = false">
            <p class="text-sm text-stone-600">
                <template v-if="identityPending">Your documents are waiting for review by our team. You'll get an email and a notification as soon as they're approved.</template>
                <template v-else>To keep members safe, hosting, joining plans, sharing rides, connecting and messaging are available after our team checks your identity documents.</template>
            </p>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="identityPrompt = false">Not now</button>
                <Link v-if="!identityPending" href="/app/verification" class="btn btn-primary" @click="identityPrompt = false">Go to verification</Link>
            </template>
        </Modal>
        <PopupHost />
        <Toaster />
    </div>
</template>
