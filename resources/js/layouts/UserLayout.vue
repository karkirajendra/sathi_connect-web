<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { RiChat3Line, RiUserLine } from '@remixicon/vue';
import NotificationCenter from '../components/notifications/NotificationCenter.vue';

const page = usePage();
const user = computed(() => page.props.currentUser as { displayName?: string } | null | undefined);
</script>

<template>
    <div class="min-h-screen bg-stone-100 text-stone-800">
        <header class="border-b border-stone-200 bg-white">
            <div class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6 lg:px-8">
                <Link href="/chat" class="flex items-center gap-2.5 font-semibold tracking-tight text-emerald-900">
                    <span class="grid size-9 place-items-center rounded-xl bg-emerald-800 text-sm font-bold text-white">S</span>
                    <span>SathiConnect</span>
                </Link>
                <nav aria-label="User navigation" class="flex items-center gap-5 text-sm">
                    <Link href="/chat" class="inline-flex items-center gap-2 font-medium text-emerald-800">
                        <RiChat3Line class="size-4" aria-hidden="true" />
                        <span>Messages</span>
                    </Link>
                    <span class="hidden items-center gap-2 text-stone-600 sm:inline-flex">
                        <RiUserLine class="size-4" aria-hidden="true" />
                        {{ user?.displayName || 'Member' }}
                    </span>
                    <NotificationCenter />
                </nav>
            </div>
        </header>
        <slot />
    </div>
</template>
