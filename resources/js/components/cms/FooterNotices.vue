<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { RiArrowRightLine, RiPushpin2Line } from '@remixicon/vue';
import type { SharedProps } from '../../types/domain';
import { formatDate } from '../../utils/format';

/** Latest CMS notices (shared Inertia prop, cached server-side; audience-aware). */
withDefaults(defineProps<{ tone?: 'dark' | 'light' }>(), { tone: 'dark' });
const page = usePage<SharedProps>();
const notices = computed(() => page.props.footerNotices ?? []);
</script>

<template>
    <div v-if="notices.length">
        <h2 class="text-xs font-bold uppercase tracking-[0.16em]" :class="tone === 'dark' ? 'text-emerald-200' : 'text-stone-500'">Latest notices</h2>
        <ul class="mt-4 space-y-3 text-sm">
            <li v-for="notice in notices" :key="notice.slug">
                <Link
                    :href="`/notices/${notice.slug}`"
                    class="group flex items-start gap-2 transition"
                    :class="tone === 'dark' ? 'text-emerald-50/80 hover:text-amber-300' : 'text-stone-600 hover:text-emerald-800'"
                >
                    <RiPushpin2Line v-if="notice.is_pinned" class="mt-0.5 size-4 shrink-0" :class="tone === 'dark' ? 'text-amber-300' : 'text-amber-600'" aria-label="Pinned" />
                    <span class="min-w-0">
                        <span class="line-clamp-2 font-medium leading-snug">{{ notice.title }}</span>
                        <span v-if="notice.published_at" class="mt-0.5 block text-xs" :class="tone === 'dark' ? 'text-emerald-200/60' : 'text-stone-400'">{{ formatDate(notice.published_at) }}</span>
                    </span>
                </Link>
            </li>
        </ul>
        <Link href="/notices" class="mt-4 inline-flex items-center gap-1 text-xs font-semibold transition" :class="tone === 'dark' ? 'text-amber-300 hover:text-amber-200' : 'text-emerald-800 hover:text-emerald-900'">
            All notices <RiArrowRightLine class="size-3.5" aria-hidden="true" />
        </Link>
    </div>
</template>
