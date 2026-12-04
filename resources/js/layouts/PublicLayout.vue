<script setup lang="ts">
import { t } from '../i18n';
// Language switch hidden for now; uncomment with the template usage.
// import LanguageSwitch from '../components/ui/LanguageSwitch.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import {
    RiCloseLine, RiCustomerService2Line, RiFacebookCircleFill, RiInstagramLine, RiLinkedinBoxFill, RiMailLine,
    RiMapPinLine, RiMegaphoneLine, RiMenuLine, RiPhoneLine, RiShieldCheckLine, RiTiktokFill, RiTwitterXFill,
    RiWhatsappLine, RiYoutubeFill,
} from '@remixicon/vue';
import FooterNotices from '../components/cms/FooterNotices.vue';
import PopupHost from '../components/cms/PopupHost.vue';
import SmartLink from '../components/cms/SmartLink.vue';
import BrandMark from '../components/ui/BrandMark.vue';
import Toaster from '../components/ui/Toaster.vue';
import type { SharedProps } from '../types/domain';

const page = usePage<SharedProps>();
const user = computed(() => page.props.currentUser);
const menuOpen = ref(false);

watch(() => page.url, () => {
    menuOpen.value = false;
});

// Menus are managed in the admin CMS; built-in links are the fallback when a menu is empty.
const fallback = {
    header: [
        { href: '/about', label: 'About' },
        { href: '/safety', label: 'Safety' },
        { href: '/faqs', label: 'FAQs' },
        { href: '/notices', label: 'Notices' },
        { href: '/contact', label: 'Contact' },
    ],
    footer: [
        { href: '/about', label: 'About' },
        { href: '/safety', label: 'Safety' },
        { href: '/faqs', label: 'FAQs' },
        { href: '/blog', label: 'Blog' },
        { href: '/gallery', label: 'Gallery' },
        { href: '/notices', label: 'Notices' },
        { href: '/contact', label: 'Contact' },
    ],
    footer_legal: [
        { href: '/privacy', label: 'Privacy' },
        { href: '/terms', label: 'Terms of use' },
    ],
};
const menu = (key: keyof typeof fallback) => computed(() => {
    const items = page.props.menus?.[key] ?? [];
    return items.length ? items : fallback[key].map((l) => ({ ...l, new_tab: false }));
});
const links = menu('header');
const footerLinks = menu('footer');
const legalLinks = menu('footer_legal');

const site = computed(() => page.props.site);
const socialIcons = { facebook: RiFacebookCircleFill, instagram: RiInstagramLine, tiktok: RiTiktokFill, youtube: RiYoutubeFill, x: RiTwitterXFill, linkedin: RiLinkedinBoxFill } as const;
const socialLinks = computed(() => Object.entries(site.value?.social ?? {})
    .filter(([key, value]) => key in socialIcons && typeof value === 'string' && value.startsWith('https://'))
    .map(([key, value]) => ({ key, href: value as string, icon: socialIcons[key as keyof typeof socialIcons] })));
const whatsapp = computed(() => site.value?.social.whatsapp?.replace(/\D/g, '') || null);
const hasContactDetails = computed(() => !!(site.value?.contact.email || site.value?.contact.phone || site.value?.contact.support_phone || site.value?.contact.address));

// Cookie notice: remembered per browser; only shown when enabled in site settings.
const cookieAccepted = ref(true);
onMounted(() => { cookieAccepted.value = window.localStorage.getItem('sathi.cookie-notice') === '1'; });
function acceptCookies(): void {
    window.localStorage.setItem('sathi.cookie-notice', '1');
    cookieAccepted.value = true;
}

const isActive = (href: string) => page.url === href || page.url.startsWith(`${href}?`);
</script>

<template>
    <div class="flex min-h-screen flex-col bg-stone-50 text-stone-800 antialiased">
        <a href="#main-content" class="sr-only z-[100] rounded-xl bg-emerald-800 px-4 py-2.5 text-sm font-semibold text-white shadow-lg focus:not-sr-only focus:fixed focus:left-3 focus:top-3">{{ t('Skip to content') }}</a>
        <div v-if="site?.announcement" class="bg-gradient-to-r from-emerald-950 via-teal-950 to-emerald-950 px-4 py-2.5 text-center text-sm font-medium text-emerald-50" role="status">
            <RiMegaphoneLine class="mr-1.5 inline size-4 align-[-3px] text-amber-300" aria-hidden="true" />{{ site.announcement }}
        </div>
        <header class="sticky top-0 z-40 border-b border-stone-200/75 bg-white/90 shadow-[0_6px_24px_-20px_rgba(15,23,42,0.4)] backdrop-blur-xl">
            <div class="mx-auto flex h-[4.5rem] max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <Link href="/" class="shrink-0" :aria-label="`${site?.site_name ?? 'SathiConnect'} home`"><BrandMark size="size-10" /></Link>

                <nav class="hidden items-center gap-1 rounded-2xl border border-stone-200/70 bg-stone-50/90 p-1 md:flex" aria-label="Main">
                    <SmartLink
                        v-for="link in links"
                        :key="link.href + link.label"
                        :href="link.href"
                        :new-tab="link.new_tab"
                        class="rounded-xl px-3.5 py-2 text-sm font-semibold transition-all"
                        :class="isActive(link.href) ? 'bg-white text-emerald-900 shadow-sm ring-1 ring-stone-200/80' : 'text-stone-600 hover:bg-white/80 hover:text-emerald-900'"
                    >{{ t(link.label) }}</SmartLink>
                </nav>

                <div class="hidden items-center gap-2.5 md:flex">
                    <!-- Language switch hidden for now (Nepali/English); uncomment to bring it back. -->
                    <!-- <LanguageSwitch compact class="w-36" /> -->
                    <Link v-if="user" href="/app/dashboard" class="btn btn-primary">{{ t('Open dashboard') }}</Link>
                    <template v-else>
                        <Link href="/login" class="btn btn-ghost">{{ t('Log in') }}</Link>
                        <Link v-if="site?.registration_open !== false" href="/register" class="btn btn-primary">Join {{ site?.site_name ?? 'SathiConnect' }}</Link>
                    </template>
                </div>

                <button type="button" class="btn btn-ghost px-2 md:hidden" :aria-expanded="menuOpen" aria-label="Menu" @click="menuOpen = !menuOpen">
                    <RiCloseLine v-if="menuOpen" class="size-6" aria-hidden="true" />
                    <RiMenuLine v-else class="size-6" aria-hidden="true" />
                </button>
            </div>
            <nav v-if="menuOpen" class="border-t border-stone-200 bg-white px-4 py-4 shadow-lg md:hidden" aria-label="Mobile">
                <div class="mx-auto max-w-7xl space-y-1">
                    <SmartLink
                        v-for="link in links"
                        :key="link.href + link.label"
                        :href="link.href"
                        :new-tab="link.new_tab"
                        class="block rounded-xl px-3.5 py-3 text-sm font-semibold transition"
                        :class="isActive(link.href) ? 'bg-emerald-50 text-emerald-900' : 'text-stone-700 hover:bg-emerald-50 hover:text-emerald-900'"
                        @click="menuOpen = false"
                    >{{ t(link.label) }}</SmartLink>
                    <!-- <LanguageSwitch compact class="mt-2" /> -->
                </div>
                <div class="mx-auto mt-3 flex max-w-7xl gap-2 border-t border-stone-100 pt-4">
                    <Link v-if="user" href="/app/dashboard" class="btn btn-primary flex-1" @click="menuOpen = false">{{ t('Open dashboard') }}</Link>
                    <template v-else>
                        <Link href="/login" class="btn btn-secondary flex-1" @click="menuOpen = false">{{ t('Log in') }}</Link>
                        <Link v-if="site?.registration_open !== false" href="/register" class="btn btn-primary flex-1" @click="menuOpen = false">{{ t('Join') }}</Link>
                    </template>
                </div>
            </nav>
        </header>

        <main id="main-content" class="flex-1 focus:outline-none" tabindex="-1">
            <slot />
        </main>

        <footer class="mt-16 border-t border-emerald-900 bg-gradient-to-br from-emerald-950 via-emerald-950 to-teal-950 text-emerald-50">
            <div
                class="mx-auto grid max-w-7xl gap-x-8 gap-y-10 px-4 py-14 sm:grid-cols-2 sm:px-6 lg:px-8 lg:py-16"
                :class="hasContactDetails ? 'lg:grid-cols-[1.4fr_1.1fr_0.7fr_1.1fr_1.1fr]' : 'lg:grid-cols-[1.5fr_1.2fr_0.8fr_1.3fr]'"
            >
                <div class="sm:col-span-2 lg:col-span-1">
                    <BrandMark size="size-9" footer light />
                    <p class="mt-4 max-w-sm text-sm leading-7 text-emerald-100/75">
                        {{ site?.description || 'Find companions for walks, hikes, trips and shared rides in Nepal. Free to use, no payments, no commercial transport.' }}
                    </p>
                    <div class="mt-4 inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/[0.06] px-3 py-1.5 text-xs text-emerald-100/85">
                        <RiShieldCheckLine class="size-3.5 text-amber-300" aria-hidden="true" />
                        <span>18+ identity-verified community</span>
                    </div>
                    <div v-if="socialLinks.length || whatsapp" class="mt-5 flex flex-wrap gap-2">
                        <a v-for="link in socialLinks" :key="link.key" :href="link.href" target="_blank" rel="noopener noreferrer" class="grid size-10 place-items-center rounded-full bg-white/10 text-emerald-50 ring-1 ring-white/10 transition hover:bg-amber-300 hover:text-emerald-950" :aria-label="link.key">
                            <component :is="link.icon" class="size-5" aria-hidden="true" />
                        </a>
                        <a v-if="whatsapp" :href="`https://wa.me/${whatsapp}`" target="_blank" rel="noopener noreferrer" class="grid size-10 place-items-center rounded-full bg-white/10 text-emerald-50 ring-1 ring-white/10 transition hover:bg-amber-300 hover:text-emerald-950" aria-label="WhatsApp">
                            <RiWhatsappLine class="size-5" aria-hidden="true" />
                        </a>
                    </div>
                </div>
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-[0.16em] text-emerald-200">{{ t('Explore') }}</h2>
                    <ul class="mt-4 grid gap-x-6 gap-y-3 text-sm text-emerald-50/75" :class="footerLinks.length > 5 ? 'grid-cols-2' : ''">
                        <li v-for="link in footerLinks" :key="link.href + link.label"><SmartLink :href="link.href" :new-tab="link.new_tab" class="transition hover:text-amber-300">{{ t(link.label) }}</SmartLink></li>
                        <li v-if="!user && site?.registration_open !== false"><Link href="/register" class="transition hover:text-amber-300">{{ t('Create an account') }}</Link></li>
                    </ul>
                </div>
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-[0.16em] text-emerald-200">{{ t('Trust & safety') }}</h2>
                    <ul class="mt-4 space-y-3 text-sm text-emerald-50/75">
                        <li v-for="link in legalLinks" :key="link.href + link.label"><SmartLink :href="link.href" :new-tab="link.new_tab" class="transition hover:text-amber-300">{{ t(link.label) }}</SmartLink></li>
                    </ul>
                </div>
                <FooterNotices />
                <div v-if="hasContactDetails">
                    <h2 class="text-xs font-bold uppercase tracking-[0.16em] text-emerald-200">{{ t('Get in touch') }}</h2>
                    <ul class="mt-4 space-y-3 text-sm leading-6 text-emerald-50/75">
                        <li v-if="site?.contact.email" class="flex items-start gap-2.5"><RiMailLine class="mt-1 size-4 shrink-0 text-amber-300" aria-hidden="true" /><a :href="`mailto:${site.contact.email}`" class="transition hover:text-amber-300">{{ site.contact.email }}</a></li>
                        <li v-if="site?.contact.phone" class="flex items-start gap-2.5"><RiPhoneLine class="mt-1 size-4 shrink-0 text-amber-300" aria-hidden="true" /><a :href="`tel:${site.contact.phone.replace(/\s/g, '')}`" class="transition hover:text-amber-300">{{ site.contact.phone }}</a></li>
                        <li v-if="site?.contact.support_phone" class="flex items-start gap-2.5"><RiCustomerService2Line class="mt-1 size-4 shrink-0 text-amber-300" aria-hidden="true" /><a :href="`tel:${site.contact.support_phone.replace(/\s/g, '')}`" class="transition hover:text-amber-300">{{ site.contact.support_phone }} <span class="text-xs text-emerald-200/70">(Support)</span></a></li>
                        <li v-if="site?.contact.address" class="flex items-start gap-2.5"><RiMapPinLine class="mt-1 size-4 shrink-0 text-amber-300" aria-hidden="true" />{{ site.contact.address }}</li>
                    </ul>
                </div>
            </div>
            <div class="border-t border-white/10">
                <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-2 px-4 py-5 text-xs text-emerald-100/55 sm:flex-row sm:px-6 lg:px-8">
                    <p>{{ site?.copyright_text || `© ${new Date().getFullYear()} ${site?.site_name ?? 'SathiConnect'}` }}</p>
                    <p>Free to use · No payments · Public meeting points only</p>
                </div>
            </div>
        </footer>
        <div
            v-if="site?.cookie_notice.enabled && !cookieAccepted"
            class="fixed inset-x-3 bottom-3 z-50 mx-auto flex max-w-3xl flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-200 bg-white/95 p-4 text-sm shadow-xl backdrop-blur"
            role="dialog"
            aria-label="Cookie notice"
        >
            <p class="flex-1 text-stone-600">{{ site.cookie_notice.text || 'We use only essential cookies to keep you signed in and protect forms.' }}</p>
            <button type="button" class="btn btn-primary btn-sm" @click="acceptCookies">OK</button>
        </div>
        <PopupHost />
        <Toaster />
    </div>
</template>
