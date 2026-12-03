<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { RiCloseLine, RiMenuLine } from '@remixicon/vue';
import BrandMark from '../components/ui/BrandMark.vue';
import Toaster from '../components/ui/Toaster.vue';
import type { SharedProps } from '../types/domain';

const page = usePage<SharedProps>();
const user = computed(() => page.props.currentUser);
const menuOpen = ref(false);

const links = [
    { href: '/about', label: 'About' },
    { href: '/safety', label: 'Safety' },
    { href: '/privacy', label: 'Privacy' },
];

const isActive = (href: string) => page.url === href || page.url.startsWith(`${href}?`);
</script>

<template>
    <div class="flex min-h-screen flex-col bg-stone-50 text-stone-800">
        <header class="sticky top-0 z-40 border-b border-stone-200/80 bg-white/90 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                <Link href="/" aria-label="SathiConnect home"><BrandMark /></Link>

                <nav class="hidden items-center gap-1 md:flex" aria-label="Main">
                    <Link
                        v-for="link in links"
                        :key="link.href"
                        :href="link.href"
                        class="rounded-lg px-3 py-2 text-sm font-medium hover:bg-stone-100"
                        :class="isActive(link.href) ? 'text-emerald-800' : 'text-stone-600'"
                    >{{ link.label }}</Link>
                </nav>

                <div class="hidden items-center gap-2 md:flex">
                    <Link v-if="user" href="/app/dashboard" class="btn btn-primary">Open dashboard</Link>
                    <template v-else>
                        <Link href="/login" class="btn btn-ghost">Log in</Link>
                        <Link href="/register" class="btn btn-primary">Join SathiConnect</Link>
                    </template>
                </div>

                <button type="button" class="btn btn-ghost px-2 md:hidden" :aria-expanded="menuOpen" aria-label="Menu" @click="menuOpen = !menuOpen">
                    <RiCloseLine v-if="menuOpen" class="size-6" aria-hidden="true" />
                    <RiMenuLine v-else class="size-6" aria-hidden="true" />
                </button>
            </div>
            <nav v-if="menuOpen" class="border-t border-stone-200 bg-white px-4 py-3 md:hidden" aria-label="Mobile">
                <Link v-for="link in links" :key="link.href" :href="link.href" class="block rounded-lg px-3 py-2 text-sm font-medium text-stone-700 hover:bg-stone-100">{{ link.label }}</Link>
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
            <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 sm:px-6 md:grid-cols-[1.5fr_1fr_1fr] lg:px-8">
                <div>
                    <BrandMark size="size-8" />
                    <p class="mt-3 max-w-sm text-sm leading-6 text-stone-500">
                        Find companions for walks, hikes, trips and shared rides in Nepal. A student prototype: free to use,
                        no payments, no commercial transport.
                    </p>
                </div>
                <div>
                    <h2 class="text-sm font-semibold text-stone-900">Platform</h2>
                    <ul class="mt-3 space-y-2 text-sm text-stone-600">
                        <li><Link href="/about" class="hover:text-emerald-800">About</Link></li>
                        <li><Link href="/safety" class="hover:text-emerald-800">Safety</Link></li>
                        <li><Link href="/register" class="hover:text-emerald-800">Create an account</Link></li>
                    </ul>
                </div>
                <div>
                    <h2 class="text-sm font-semibold text-stone-900">Legal</h2>
                    <ul class="mt-3 space-y-2 text-sm text-stone-600">
                        <li><Link href="/privacy" class="hover:text-emerald-800">Privacy</Link></li>
                        <li><Link href="/terms" class="hover:text-emerald-800">Terms of use</Link></li>
                    </ul>
                </div>
            </div>
            <p class="border-t border-stone-100 py-4 text-center text-xs text-stone-400">© {{ new Date().getFullYear() }} SathiConnect · BCA project prototype</p>
        </footer>
        <Toaster />
    </div>
</template>
