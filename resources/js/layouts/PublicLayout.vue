<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import {
    RiCloseLine, RiFacebookCircleFill, RiInstagramLine, RiLinkedinBoxFill, RiMailLine, RiMapPinLine, RiMegaphoneLine,
    RiMenuLine, RiPhoneLine, RiTiktokFill, RiTwitterXFill, RiWhatsappLine, RiYoutubeFill,
} from '@remixicon/vue';
import PopupHost from '../components/cms/PopupHost.vue';
import SmartLink from '../components/cms/SmartLink.vue';
import BrandMark from '../components/ui/BrandMark.vue';
import Toaster from '../components/ui/Toaster.vue';
import type { SharedProps } from '../types/domain';

const page = usePage<SharedProps>();
const user = computed(() => page.props.currentUser);
const menuOpen = ref(false);

// Menus are managed in the admin CMS; built-in links are the fallback when a menu is empty.
const fallback = {
    header: [{ href: '/about', label: 'About' }, { href: '/safety', label: 'Safety' }, { href: '/faqs', label: 'FAQs' }],
    footer: [{ href: '/about', label: 'About' }, { href: '/safety', label: 'Safety' }, { href: '/contact', label: 'Contact' }],
    footer_legal: [{ href: '/privacy', label: 'Privacy' }, { href: '/terms', label: 'Terms of use' }],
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
    <div class="flex min-h-screen flex-col bg-stone-50 text-stone-800">
        <div v-if="site?.announcement" class="bg-emerald-800 px-4 py-2 text-center text-sm text-emerald-50" role="status">
            <RiMegaphoneLine class="mr-1.5 inline size-4 align-[-3px]" aria-hidden="true" />{{ site.announcement }}
        </div>
        <header class="sticky top-0 z-40 border-b border-stone-200/80 bg-white/90 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <Link href="/" :aria-label="`${site?.site_name ?? 'SathiConnect'} home`"><BrandMark /></Link>

                <nav class="hidden items-center gap-1 md:flex" aria-label="Main">
                    <SmartLink
                        v-for="link in links"
                        :key="link.href + link.label"
                        :href="link.href"
                        :new-tab="link.new_tab"
                        class="rounded-lg px-3 py-2 text-sm font-medium hover:bg-stone-100"
                        :class="isActive(link.href) ? 'text-emerald-800' : 'text-stone-600'"
                    >{{ link.label }}</SmartLink>
                </nav>

                <div class="hidden items-center gap-2 md:flex">
                    <Link v-if="user" href="/app/dashboard" class="btn btn-primary">Open dashboard</Link>
                    <template v-else>
                        <Link href="/login" class="btn btn-ghost">Log in</Link>
                        <Link v-if="site?.registration_open !== false" href="/register" class="btn btn-primary">Join {{ site?.site_name ?? 'SathiConnect' }}</Link>
                    </template>
                </div>

                <button type="button" class="btn btn-ghost px-2 md:hidden" :aria-expanded="menuOpen" aria-label="Menu" @click="menuOpen = !menuOpen">
                    <RiCloseLine v-if="menuOpen" class="size-6" aria-hidden="true" />
                    <RiMenuLine v-else class="size-6" aria-hidden="true" />
                </button>
            </div>
            <nav v-if="menuOpen" class="border-t border-stone-200 bg-white px-4 py-3 md:hidden" aria-label="Mobile">
                <SmartLink v-for="link in links" :key="link.href + link.label" :href="link.href" :new-tab="link.new_tab" class="block rounded-lg px-3 py-2 text-sm font-medium text-stone-700 hover:bg-stone-100">{{ link.label }}</SmartLink>
                <div class="mt-2 flex gap-2 border-t border-stone-100 pt-3">
                    <Link v-if="user" href="/app/dashboard" class="btn btn-primary flex-1">Open dashboard</Link>
                    <template v-else>
                        <Link href="/login" class="btn btn-secondary flex-1">Log in</Link>
                        <Link href="/register" class="btn btn-primary flex-1">Join</Link>
                    </template>
                </div>
            </nav>
        </header>

        <main class="flex-1">
            <slot />
        </main>

        <footer class="border-t border-stone-200 bg-white">
            <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 sm:px-6 md:grid-cols-[1.5fr_1fr_1fr_1.2fr] lg:px-8">
                <div>
                    <BrandMark size="size-8" footer />
                    <p class="mt-3 max-w-sm text-sm leading-6 text-stone-500">
                        {{ site?.description || 'Find companions for walks, hikes, trips and shared rides in Nepal. Free to use, no payments, no commercial transport.' }}
                    </p>
                    <div v-if="socialLinks.length || whatsapp" class="mt-4 flex gap-2">
                        <a v-for="link in socialLinks" :key="link.key" :href="link.href" target="_blank" rel="noopener noreferrer" class="grid size-9 place-items-center rounded-full bg-stone-100 text-stone-600 hover:bg-emerald-50 hover:text-emerald-800" :aria-label="link.key">
                            <component :is="link.icon" class="size-5" aria-hidden="true" />
                        </a>
                        <a v-if="whatsapp" :href="`https://wa.me/${whatsapp}`" target="_blank" rel="noopener noreferrer" class="grid size-9 place-items-center rounded-full bg-stone-100 text-stone-600 hover:bg-emerald-50 hover:text-emerald-800" aria-label="WhatsApp">
                            <RiWhatsappLine class="size-5" aria-hidden="true" />
                        </a>
                    </div>
                </div>
                <div>
                    <h2 class="text-sm font-semibold text-stone-900">Platform</h2>
                    <ul class="mt-3 space-y-2 text-sm text-stone-600">
                        <li v-for="link in footerLinks" :key="link.href + link.label"><SmartLink :href="link.href" :new-tab="link.new_tab" class="hover:text-emerald-800">{{ link.label }}</SmartLink></li>
                        <li v-if="!user && site?.registration_open !== false"><Link href="/register" class="hover:text-emerald-800">Create an account</Link></li>
                    </ul>
                </div>
                <div>
                    <h2 class="text-sm font-semibold text-stone-900">Legal</h2>
                    <ul class="mt-3 space-y-2 text-sm text-stone-600">
                        <li v-for="link in legalLinks" :key="link.href + link.label"><SmartLink :href="link.href" :new-tab="link.new_tab" class="hover:text-emerald-800">{{ link.label }}</SmartLink></li>
                    </ul>
                </div>
                <div v-if="site?.contact.email || site?.contact.phone || site?.contact.address">
                    <h2 class="text-sm font-semibold text-stone-900">Contact</h2>
                    <ul class="mt-3 space-y-2 text-sm text-stone-600">
                        <li v-if="site.contact.email" class="flex items-start gap-2"><RiMailLine class="mt-0.5 size-4 shrink-0" aria-hidden="true" /><a :href="`mailto:${site.contact.email}`" class="hover:text-emerald-800">{{ site.contact.email }}</a></li>
                        <li v-if="site.contact.phone" class="flex items-start gap-2"><RiPhoneLine class="mt-0.5 size-4 shrink-0" aria-hidden="true" /><a :href="`tel:${site.contact.phone.replace(/\s/g, '')}`" class="hover:text-emerald-800">{{ site.contact.phone }}</a></li>
                        <li v-if="site.contact.address" class="flex items-start gap-2"><RiMapPinLine class="mt-0.5 size-4 shrink-0" aria-hidden="true" />{{ site.contact.address }}</li>
                    </ul>
                </div>
            </div>
            <p class="border-t border-stone-100 py-4 text-center text-xs text-stone-400">{{ site?.copyright_text || `© ${new Date().getFullYear()} ${site?.site_name ?? 'SathiConnect'}` }}</p>
        </footer>
        <div
            v-if="site?.cookie_notice.enabled && !cookieAccepted"
            class="fixed inset-x-3 bottom-3 z-50 mx-auto flex max-w-3xl flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-200 bg-white p-4 text-sm shadow-lg"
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
