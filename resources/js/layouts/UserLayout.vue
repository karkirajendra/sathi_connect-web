<script setup lang="ts">
import { t } from '../i18n';
// Language switch hidden for now; uncomment with the template usage.
// import LanguageSwitch from '../components/ui/LanguageSwitch.vue';
import StaffViewBanner from '../components/ui/StaffViewBanner.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import {
    RiCalendarCheckLine,
    RiAddLine,
    RiArrowDownSLine,
    RiChat3Line,
    RiCloseLine,
    RiCompass3Line,
    RiDashboard3Line,
    RiFlagLine,
    RiIdCardLine,
    RiInboxLine,
    RiLogoutBoxRLine,
    RiMenuLine,
    RiMoonLine,
    RiMoreLine,
    RiNotification3Line,
    RiSettings3Line,
    RiSmartphoneLine,
    RiSteering2Line,
    RiSunLine,
    RiTeamLine,
    RiUserHeartLine,
} from '@remixicon/vue';
import NotificationCenter from '../components/notifications/NotificationCenter.vue';
import Avatar from '../components/ui/Avatar.vue';
import Modal from '../components/ui/Modal.vue';
import BrandMark from '../components/ui/BrandMark.vue';
import FooterNotices from '../components/cms/FooterNotices.vue';
import PopupHost from '../components/cms/PopupHost.vue';
import SmartLink from '../components/cms/SmartLink.vue';
import Toaster from '../components/ui/Toaster.vue';
import { useIdentity } from '../composables/useIdentity';
import { useTheme, type ThemeChoice } from '../composables/useTheme';
import { useInstallPrompt } from '../composables/useInstallPrompt';
import { api, onIdentityRequired, onSessionLost, USER } from '../services/api';
import type { SharedProps } from '../types/domain';

const page = usePage<SharedProps>();

// Member footer: CMS notices + footer/legal menus (built-in links when a menu is empty).
const footerMenu = computed(() => (page.props.menus?.footer?.length ? page.props.menus.footer : [
    { label: 'FAQs', href: '/faqs', new_tab: false },
    { label: 'Safety guide', href: '/safety', new_tab: false },
    { label: 'Blog', href: '/blog', new_tab: false },
    { label: 'Gallery', href: '/gallery', new_tab: false },
    { label: 'Contact', href: '/contact', new_tab: false },
]));
const legalMenu = computed(() => (page.props.menus?.footer_legal?.length ? page.props.menus.footer_legal : [
    { label: 'Privacy', href: '/privacy', new_tab: false },
    { label: 'Terms', href: '/terms', new_tab: false },
]));
const copyright = computed(() => page.props.site?.copyright_text || `© ${new Date().getFullYear()} ${page.props.site?.site_name ?? 'SathiConnect'}`);
const user = computed(() => page.props.currentUser);
const drawerOpen = ref(false);
const desktopNavCollapsed = ref(false);
const navPreferenceSet = ref(false);
const menuOpen = ref(false);
const signingOut = ref(false);
const identityPrompt = ref(false);
const theme = useTheme();
const darkNow = theme.dark;
const setTheme = (next: ThemeChoice) => theme.set(next);
const installer = useInstallPrompt();
const iosInstallHelp = ref(false);
async function installApp(): Promise<void> {
    menuOpen.value = false;
    await installer.install();
}
const themeOptions: { value: ThemeChoice; label: string }[] = [
    { value: 'light', label: 'Light' },
    { value: 'dark', label: 'Dark' },
    { value: 'system', label: 'System' },
];
const { verified: identityVerified, pending: identityPending, ready: identityStatusReady, refresh: refreshIdentityStatus } = useIdentity();

watch(identityVerified, (verified) => {
    if (verified) identityPrompt.value = false;
});

// `locked`: hidden until staff approve the member's identity documents (the pages redirect too).
const allPrimaryItems = [
    { href: '/app/dashboard', label: 'Dashboard', icon: RiDashboard3Line },
    { href: '/app/explore', label: 'Explore plans', icon: RiCompass3Line },
    { href: '/app/find-sathi', label: 'Find Sathi', icon: RiUserHeartLine, locked: true },
    { href: '/app/my-activities', label: 'My activities', icon: RiCalendarCheckLine, locked: true },
    { href: '/app/my-rides', label: 'My rides', icon: RiSteering2Line, locked: true },
    { href: '/app/messages', label: 'Messages', icon: RiChat3Line, locked: true },
    { href: '/app/verification', label: 'Verify identity', icon: RiIdCardLine, onlyLocked: true },
];
const allMoreItems = [
    { href: '/app/requests', label: 'Requests', icon: RiInboxLine, locked: true },
    { href: '/app/connections', label: 'Connections', icon: RiTeamLine, locked: true },
    { href: '/app/notifications', label: 'Notifications', icon: RiNotification3Line },
    { href: '/app/verification', label: 'Verification', icon: RiIdCardLine, hideWhenLocked: true },
    { href: '/app/reports', label: 'My reports', icon: RiFlagLine },
    { href: '/app/settings/profile', label: 'Settings', icon: RiSettings3Line },
];
type NavItem = (typeof allPrimaryItems)[number] & { hideWhenLocked?: boolean; onlyLocked?: boolean };
const visible = (items: NavItem[]) => items.filter((item) => (identityVerified.value ? !item.onlyLocked : !item.locked && !item.hideWhenLocked));
const primaryItems = computed(() => visible(allPrimaryItems));
const moreItems = computed(() => visible(allMoreItems));
const moreOpen = ref(false);

function syncNavigationToViewport(): void {
    if (!navPreferenceSet.value) desktopNavCollapsed.value = window.innerWidth < 1280;
}

function toggleDesktopNavigation(): void {
    navPreferenceSet.value = true;
    desktopNavCollapsed.value = !desktopNavCollapsed.value;
    if (desktopNavCollapsed.value) moreOpen.value = false;
}

const path = computed(() => page.url.split('?')[0]);
const currentSection = computed(() => {
    const item = [...primaryItems.value, ...moreItems.value].find((candidate) => isActive(candidate.href));
    if (item) return item.label;

    if (path.value === '/app/rides') return 'Find a ride';
    if (path.value === '/app/activities/create' || path.value === '/app/rides/create') return 'Create';
    if (path.value.startsWith('/app/activities')) return 'Activity details';
    if (path.value.startsWith('/app/rides')) return 'Ride details';

    return 'Your space';
});
const headerShortcuts = computed(() => (identityVerified.value ? [
    { href: '/app/explore', label: 'Explore' },
    { href: '/app/my-activities', label: 'My plans' },
    { href: '/app/messages', label: 'Messages' },
] : [
    { href: '/app/explore', label: 'Explore' },
    { href: '/app/verification', label: 'Verify identity' },
]));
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
    moreOpen.value = moreItems.value.some((item) => isActive(item.href));
}, { immediate: true });

async function signOut(): Promise<void> {
    signingOut.value = true;
    try {
        await api.post(`${USER}/auth/logout`);
    } finally {
        window.location.assign('/login');
    }
}

onMounted(() => {
    theme.activate(true);
    syncNavigationToViewport();
    window.addEventListener('resize', syncNavigationToViewport, { passive: true });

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

onUnmounted(() => {
    window.removeEventListener('resize', syncNavigationToViewport);
    theme.activate(false); // public pages stay light
});
</script>

<template>
    <div class="min-h-screen bg-stone-100 text-stone-800">
        <a href="#main-content" class="sr-only z-[100] rounded-xl bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white shadow-lg focus:not-sr-only focus:fixed focus:left-3 focus:top-3">{{ t('Skip to content') }}</a>
        <div v-if="drawerOpen" class="fixed inset-0 z-40 bg-stone-900/40 lg:hidden" @click="drawerOpen = false" />
        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-emerald-950/10 bg-gradient-to-b from-white via-white to-emerald-50/50 shadow-xl shadow-stone-900/5 transition-[width,transform] duration-200 lg:translate-x-0 lg:shadow-none"
            :class="[drawerOpen ? 'translate-x-0' : '-translate-x-full', desktopNavCollapsed ? 'lg:w-[4.75rem]' : 'lg:w-64']"
            aria-label="Portal navigation"
        >
            <div class="flex h-[4.5rem] items-center justify-between border-b border-stone-100 px-5">
                    <Link href="/app/dashboard"><BrandMark size="size-8" :with-text="!desktopNavCollapsed || drawerOpen" /></Link>
                <button type="button" class="btn btn-ghost px-1.5 lg:hidden" :aria-label="t('Close menu')" @click="drawerOpen = false">
                    <RiCloseLine class="size-5" aria-hidden="true" />
                </button>
            </div>
            <nav class="flex-1 overflow-y-auto px-3 pb-6 pt-4" :aria-label="t('Main navigation')">
                <p v-if="!desktopNavCollapsed || drawerOpen" class="px-3 pb-2 text-[10px] font-bold uppercase tracking-[0.16em] text-stone-500">{{ t('Your space') }}</p>
                <Link
                    v-for="item in primaryItems"
                    :key="item.href"
                    :href="item.href"
                    prefetch
                    class="group mb-1 flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition duration-150 lg:justify-start"
                    :class="[
                        desktopNavCollapsed ? 'lg:justify-center lg:px-0' : '',
                        isActive(item.href) ? 'bg-emerald-50 text-emerald-900 ring-1 ring-emerald-100' : 'text-stone-600 hover:bg-white hover:text-emerald-900',
                    ]"
                    :title="desktopNavCollapsed ? item.label : undefined"
                    :aria-label="desktopNavCollapsed ? item.label : undefined"
                    :aria-current="isActive(item.href) ? 'page' : undefined"
                >
                    <component :is="item.icon" class="size-[18px] shrink-0" aria-hidden="true" />
                    <span :class="desktopNavCollapsed ? 'lg:sr-only' : ''">{{ t(item.label) }}</span>
                </Link>
                <div class="my-3 border-t border-stone-100" />
                <button
                    type="button"
                    class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium text-stone-600 transition hover:bg-white hover:text-emerald-900"
                    :class="desktopNavCollapsed ? 'lg:justify-center lg:px-0' : ''"
                    :title="desktopNavCollapsed ? 'More navigation' : undefined"
                    aria-label="More navigation"
                    :aria-expanded="moreOpen"
                    aria-controls="portal-more-navigation"
                    @click="moreOpen = !moreOpen"
                >
                    <RiMoreLine class="size-[18px] shrink-0" aria-hidden="true" />
                    <span :class="desktopNavCollapsed ? 'lg:sr-only' : ''">{{ t('More') }}</span>
                    <RiArrowDownSLine v-if="!desktopNavCollapsed || drawerOpen" class="ml-auto size-4 transition-transform" :class="moreOpen ? 'rotate-180' : ''" aria-hidden="true" />
                </button>
                <div v-if="moreOpen" id="portal-more-navigation" class="mt-1 space-y-1 border-l border-stone-200 pl-3 ml-5" :class="desktopNavCollapsed && !drawerOpen ? 'lg:ml-0 lg:border-l-0 lg:pl-0' : ''">
                    <Link
                        v-for="item in moreItems"
                        :key="item.href"
                        :href="item.href"
                        prefetch
                        class="group flex items-center gap-3 rounded-lg px-3 py-2 text-[13px] font-medium transition"
                        :class="[
                            desktopNavCollapsed ? 'lg:justify-center lg:px-0' : '',
                            isActive(item.href) ? 'bg-emerald-50 text-emerald-900' : 'text-stone-600 hover:bg-white hover:text-emerald-900',
                        ]"
                        :title="desktopNavCollapsed ? item.label : undefined"
                        :aria-current="isActive(item.href) ? 'page' : undefined"
                    >
                        <component :is="item.icon" class="size-4 shrink-0" aria-hidden="true" />
                        <span :class="desktopNavCollapsed ? 'lg:sr-only' : ''">{{ t(item.label) }}</span>
                        <span
                            v-if="item.href === '/app/verification' && identityStatusReady"
                            class="ml-auto rounded-full px-2 py-0.5 text-[10px] font-semibold lg:ml-0"
                            :class="[
                                desktopNavCollapsed ? 'lg:hidden' : '',
                                identityVerified ? 'bg-emerald-100 text-emerald-800' : identityPending ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-700',
                            ]"
                        >{{ identityVerified ? 'Verified' : identityPending ? 'In review' : 'Required' }}</span>
                    </Link>
                </div>
            </nav>
            <div v-if="identityVerified" class="space-y-2 border-t border-stone-200/80 bg-white/70 p-4">
                <Link href="/app/activities/create" class="btn btn-primary w-full" :class="desktopNavCollapsed ? 'lg:px-0' : ''" :title="desktopNavCollapsed ? t('Host an activity') : undefined" :aria-label="desktopNavCollapsed ? t('Host an activity') : undefined"><RiAddLine class="size-5 shrink-0" aria-hidden="true" /><span :class="desktopNavCollapsed ? 'lg:sr-only' : ''">{{ t('Host an activity') }}</span></Link>
                <Link href="/app/rides/create" class="btn btn-secondary w-full" :class="desktopNavCollapsed ? 'lg:px-0' : ''" :title="desktopNavCollapsed ? t('Offer a ride') : undefined" :aria-label="desktopNavCollapsed ? t('Offer a ride') : undefined"><RiSteering2Line class="size-5 shrink-0" aria-hidden="true" /><span :class="desktopNavCollapsed ? 'lg:sr-only' : ''">{{ t('Offer a ride') }}</span></Link>
            </div>
        </aside>

        <div class="flex min-h-screen flex-col transition-[padding] duration-200" :class="desktopNavCollapsed ? 'lg:pl-[4.75rem]' : 'lg:pl-64'">
            <StaffViewBanner />
            <header class="sticky top-0 z-30 flex h-[4.5rem] items-center justify-between gap-3 border-b border-stone-200/80 bg-white/90 px-4 shadow-[0_8px_24px_-24px_rgba(15,23,42,0.45)] backdrop-blur-xl sm:px-6">
                <div class="flex min-w-0 items-center gap-3 sm:gap-5">
                    <button type="button" class="btn btn-ghost px-2 lg:hidden" :aria-label="t('Open menu')" @click="drawerOpen = true">
                        <RiMenuLine class="size-6" aria-hidden="true" />
                    </button>
                    <Link href="/app/dashboard" class="lg:hidden"><BrandMark size="size-8" :with-text="false" /></Link>
                    <div class="min-w-0">
                        <p class="hidden text-[9px] font-bold uppercase tracking-[0.16em] text-emerald-700 sm:block">{{ t('Member portal') }}</p>
                        <p class="truncate text-sm font-semibold text-stone-800 sm:text-base">{{ t(currentSection) }}</p>
                    </div>
                    <button
                        type="button"
                        class="btn btn-ghost hidden px-2 lg:inline-flex"
                        :aria-label="desktopNavCollapsed ? t('Expand sidebar') : t('Collapse sidebar')"
                        :title="desktopNavCollapsed ? t('Expand sidebar') : t('Collapse sidebar')"
                        @click="toggleDesktopNavigation"
                    >
                        <RiMenuLine class="size-5" aria-hidden="true" />
                    </button>
                    <nav class="hidden items-center gap-1 border-l border-stone-200 pl-4 xl:flex" :aria-label="t('Quick links')">
                        <Link
                            v-for="shortcut in headerShortcuts"
                            :key="shortcut.href"
                            :href="shortcut.href"
                            prefetch
                            class="rounded-lg px-3 py-2 text-xs font-semibold transition"
                            :class="path === shortcut.href ? 'bg-emerald-50 text-emerald-900' : 'text-stone-500 hover:bg-stone-100 hover:text-stone-800'"
                        >{{ t(shortcut.label) }}</Link>
                    </nav>
                </div>

                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        class="grid size-9 place-items-center rounded-full text-stone-500 transition hover:bg-stone-100 hover:text-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-300"
                        :aria-label="darkNow ? 'Switch to light theme' : 'Switch to dark theme'"
                        :title="darkNow ? 'Light theme' : 'Dark theme'"
                        @click="setTheme(darkNow ? 'light' : 'dark')"
                    >
                        <RiSunLine v-if="darkNow" class="size-5" aria-hidden="true" />
                        <RiMoonLine v-else class="size-5" aria-hidden="true" />
                    </button>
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
                            <span class="hidden text-sm font-medium text-stone-700 sm:inline">{{ user?.displayName || t('Member') }}</span>
                        </button>
                        <div v-if="menuOpen" class="dropdown-panel absolute right-0 z-50 mt-2 w-56" role="menu">
                            <p class="truncate px-3 py-2 text-xs text-stone-500">{{ t('Signed in as') }} <span class="font-medium text-stone-700">@{{ user?.username }}</span></p>
                            <Link href="/app/settings/profile" class="dropdown-item" role="menuitem">{{ t('Profile') }}</Link>
                            <Link href="/app/settings/security" class="dropdown-item" role="menuitem">{{ t('Security') }}</Link>
                            <Link href="/app/settings/privacy" class="dropdown-item" role="menuitem">{{ t('Privacy') }}</Link>
                            <Link href="/safety" class="dropdown-item" role="menuitem">{{ t('Safety guide') }}</Link>
                            <button v-if="installer.canInstall.value && !installer.installed.value" type="button" class="dropdown-item" role="menuitem" @click="installApp">
                                <RiSmartphoneLine class="size-4" aria-hidden="true" /> {{ t('Install app') }}
                            </button>
                            <button v-else-if="installer.iosHint" type="button" class="dropdown-item" role="menuitem" @click="iosInstallHelp = !iosInstallHelp">
                                <RiSmartphoneLine class="size-4" aria-hidden="true" /> {{ t('Add to Home Screen') }}
                            </button>
                            <p v-if="iosInstallHelp" class="mx-2 mb-1 rounded-lg bg-emerald-50 px-3 py-2 text-xs text-emerald-900">In Safari, tap <strong>Share</strong> then <strong>Add to Home Screen</strong>.</p>
                            <div class="mx-1 my-1.5 border-t border-stone-100 pt-2">
                                <p class="px-2 pb-1.5 text-[11px] font-semibold uppercase tracking-wide text-stone-500">{{ t('Theme') }}</p>
                                <div class="tabs" role="radiogroup" :aria-label="t('Theme')">
                                    <button
                                        v-for="option in themeOptions"
                                        :key="option.value"
                                        type="button"
                                        role="radio"
                                        class="tab flex-1 px-2 text-xs"
                                        :class="{ 'tab-active': theme.choice.value === option.value }"
                                        :aria-checked="theme.choice.value === option.value"
                                        @click="setTheme(option.value)"
                                    >{{ t(option.label) }}</button>
                                </div>
                                <!-- Language switch hidden for now (Nepali/English); uncomment to bring it back. -->
                                <!--
                                <p class="px-2 pb-1.5 pt-3 text-[11px] font-semibold uppercase tracking-wide text-stone-500">{{ t('Language') }}</p>
                                <LanguageSwitch compact />
                                -->
                            </div>
                            <button
                                type="button"
                                class="dropdown-item dropdown-item-danger"
                                role="menuitem"
                                :disabled="signingOut"
                                @click="signOut"
                            >
                                <RiLogoutBoxRLine class="size-4" aria-hidden="true" /> {{ signingOut ? t('Signing out…') : t('Sign out') }}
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
                    <template v-if="identityPending">{{ t('Your documents are being reviewed. You can browse; hosting, joining, rides and messages unlock after approval.') }}</template>
                    <template v-else>{{ t('Verify your identity to host, join, share rides and message people.') }}</template>
                </span>
                <Link v-if="!identityPending" href="/app/verification" class="btn btn-primary btn-sm">{{ t('Verify now') }}</Link>
            </div>

            <div id="main-content" class="user-portal-content flex-1 focus:outline-none" tabindex="-1"><slot /></div>

            <footer v-if="!path.startsWith('/app/messages')" class="mt-auto border-t border-stone-200 bg-white/70">
                <div class="mx-auto grid max-w-7xl gap-8 px-4 py-8 sm:grid-cols-2 sm:px-6 lg:grid-cols-[1.4fr_1fr_1fr] lg:px-8">
                    <FooterNotices tone="light" />
                    <nav :aria-label="t('Help and information')">
                        <h2 class="text-xs font-bold uppercase tracking-[0.16em] text-stone-500">{{ t('Help & info') }}</h2>
                        <ul class="mt-4 grid grid-cols-2 gap-x-4 gap-y-2.5 text-sm">
                            <li v-for="link in footerMenu" :key="link.href + link.label">
                                <SmartLink :href="link.href" :new-tab="link.new_tab" class="text-stone-600 transition hover:text-emerald-800">{{ t(link.label) }}</SmartLink>
                            </li>
                        </ul>
                    </nav>
                    <div>
                        <h2 class="text-xs font-bold uppercase tracking-[0.16em] text-stone-500">{{ t('Stay safe') }}</h2>
                        <p class="mt-4 text-sm leading-6 text-stone-600">{{ t('Meet at public places, keep plans in the group chat, and report anything that feels wrong.') }}</p>
                        <Link href="/safety" class="mt-2 inline-block text-sm font-semibold text-emerald-800 hover:text-emerald-900">{{ t('Read the safety guide') }}</Link>
                    </div>
                </div>
                <div class="border-t border-stone-100">
                    <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-2 px-4 py-4 text-xs text-stone-500 sm:flex-row sm:px-6 lg:px-8">
                        <p>{{ copyright }}</p>
                        <ul class="flex gap-4">
                            <li v-for="link in legalMenu" :key="link.href + link.label"><SmartLink :href="link.href" :new-tab="link.new_tab" class="transition hover:text-emerald-800">{{ t(link.label) }}</SmartLink></li>
                        </ul>
                    </div>
                </div>
            </footer>
        </div>
        <Modal :open="identityStatusReady && identityPrompt && !identityVerified" :title="t('Verify your identity first')" @close="identityPrompt = false">
            <p class="text-sm text-stone-600">
                <template v-if="identityPending">Your documents are waiting for review by our team. You'll get an email and a notification as soon as they're approved.</template>
                <template v-else>To keep members safe, hosting, joining plans, sharing rides, connecting and messaging are available after our team checks your identity documents.</template>
            </p>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="identityPrompt = false">{{ t('Not now') }}</button>
                <Link v-if="!identityPending" href="/app/verification" class="btn btn-primary" @click="identityPrompt = false">{{ t('Go to verification') }}</Link>
            </template>
        </Modal>
        <PopupHost />
        <Toaster />
    </div>
</template>
