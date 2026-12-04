<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import {
    RiAddLine,
    RiArrowLeftSLine,
    RiArrowRightLine,
    RiArrowRightSLine,
    RiCalendarCheckLine,
    RiChat3Line,
    RiCompass3Line,
    RiDoubleQuotesL,
    RiEyeOffLine,
    RiFlagLine,
    RiGroupLine,
    RiMapPin2Line,
    RiMegaphoneLine,
    RiPushpin2Line,
    RiShieldCheckLine,
    RiShieldUserLine,
    RiStarFill,
    RiTeamLine,
    RiUserHeartLine,
} from '@remixicon/vue';
import CategoryIcon from '../../components/activity/CategoryIcon.vue';
import RichText from '../../components/cms/RichText.vue';
import SmartLink from '../../components/cms/SmartLink.vue';
import PublicLayout from '../../layouts/PublicLayout.vue';
import { useCatalog } from '../../composables/useCatalog';
import { api, PUBLIC } from '../../services/api';
import { cms } from '../../services/cms';
import type { CategoryKind, CmsHome, FaqGroup, GalleryItem, Platform, SharedProps } from '../../types/domain';
import { formatDate } from '../../utils/format';

defineOptions({ layout: PublicLayout });

const page = usePage<SharedProps>();
const signedIn = computed(() => page.props.currentUser !== null);
const site = computed(() => page.props.site);
const platform = ref<Platform | null>(null);
const { categories, load } = useCatalog();
const selectedKind = ref<'all' | CategoryKind>('all');

// Admin-managed feature slides, testimonials and latest posts (CMS); each section hides when empty.
const content = ref<CmsHome | null>(null);
const slide = ref(0);
const paused = ref(false);
let timer: number | undefined;

function go(step: number): void {
    const count = content.value?.sliders.length ?? 0;
    if (count) slide.value = (slide.value + step + count) % count;
}

onMounted(() => {
    void cms.home().then((home) => {
        content.value = home;
        if (home.sliders.length > 1 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            timer = window.setInterval(() => {
                if (!paused.value) go(1);
            }, 7000);
        }
    }).catch(() => undefined);
});
onBeforeUnmount(() => window.clearInterval(timer));

// Notice board (shared prop, cached server-side), FAQ preview and gallery preview.
const notices = computed(() => page.props.footerNotices ?? []);
const faqs = ref<FaqGroup[]>([]);
const gallery = ref<GalleryItem[]>([]);
const faqPreview = computed(() => faqs.value.flatMap((g) => g.items).slice(0, 4));
onMounted(() => {
    void cms.faqs().then((groups) => { faqs.value = groups; }).catch(() => undefined);
    void cms.gallery(1, 6).then((result) => { gallery.value = result.data; }).catch(() => undefined);
});

const latestPosts = computed(() => [...(content.value?.news ?? []), ...(content.value?.blog ?? [])].slice(0, 3));
const filteredCategories = computed(() => selectedKind.value === 'all'
    ? categories.value
    : categories.value.filter((c) => c.kind === selectedKind.value));

onMounted(async () => {
    void load('categories').catch(() => undefined);
    try {
        platform.value = (await api.get<{ data: Platform }>(`${PUBLIC}/platform`)).data;
    } catch {
        platform.value = null;
    }
});

const kindLabel = { local: 'Local meetup', trip: 'Trip', ride: 'Shared ride' } as const;

const platformStats = computed(() => {
    if (!platform.value?.counts) return [];
    const c = platform.value.counts;
    return [
        { icon: RiGroupLine, label: 'Verified members', value: c.members },
        { icon: RiCalendarCheckLine, label: 'Upcoming plans', value: c.upcoming_activities },
        { icon: RiCompass3Line, label: 'Activity types', value: c.categories },
        { icon: RiMapPin2Line, label: 'Public meeting points', value: c.meeting_points },
    ];
});

const steps = [
    { icon: RiUserHeartLine, title: 'Create & verify', text: 'Add your interests, general area and free windows, then complete one-time staff identity verification.' },
    { icon: RiCompass3Line, title: 'Find a plan or a Sathi', text: 'Browse walks, hikes, trips and rides. Every suggestion explains why it matched — no black box.' },
    { icon: RiTeamLine, title: 'Request to join', text: 'Hosts accept or decline. Exact plans and the group chat open only to accepted members.' },
    { icon: RiChat3Line, title: 'Plan together', text: 'Coordinate in real-time group chat, meet at a public place, and leave honest reviews afterwards.' },
];
</script>

<template>
    <Head title="Find companions for walks, trips and rides" />

    <!-- Hero -->
    <section class="relative isolate overflow-hidden bg-gradient-to-br from-emerald-950 via-emerald-900 to-teal-800 text-white">
        <div class="pointer-events-none absolute -right-40 -top-40 size-[34rem] rounded-full border border-white/10 bg-emerald-300/10 blur-3xl" />
        <div class="pointer-events-none absolute -bottom-56 left-1/3 size-[30rem] rounded-full bg-teal-300/10 blur-3xl" />
        <div class="relative mx-auto grid max-w-7xl items-center gap-12 px-4 py-16 sm:px-6 md:grid-cols-[1.15fr_0.85fr] md:py-24 lg:gap-16 lg:px-8 lg:py-28">
            <div>
                <p class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/[0.08] px-3.5 py-1.5 text-xs font-semibold tracking-wide text-emerald-100 shadow-sm backdrop-blur">
                    <RiMapPin2Line class="size-3.5 text-amber-300" aria-hidden="true" />
                    {{ platform?.region ? `Made for Nepal · ${platform.region} and beyond` : 'Made for Nepal · Kathmandu Valley and beyond' }}
                </p>
                <h1 class="mt-6 max-w-3xl text-4xl font-bold leading-[1.08] tracking-tight sm:text-5xl lg:text-6xl">
                    Find your <span class="text-amber-300">Sathi</span> for the next walk, trek or ride.
                </h1>
                <p class="mt-6 max-w-2xl text-base leading-7 text-emerald-50/85 sm:text-lg sm:leading-8">
                    {{ site?.tagline || 'SathiConnect helps adults meet people with shared interests for local activities, trips and free carpools — with clear matching reasons, identity verification and privacy by default.' }}
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <Link v-if="signedIn" href="/app/dashboard" class="btn rounded-2xl bg-amber-400 px-6 py-3 text-base text-stone-900 shadow-lg shadow-black/10 hover:-translate-y-0.5 hover:bg-amber-300">
                        Go to your dashboard
                        <RiArrowRightLine class="size-4" aria-hidden="true" />
                    </Link>
                    <template v-else>
                        <Link v-if="site?.registration_open !== false" href="/register" class="btn rounded-2xl bg-amber-400 px-6 py-3 text-base text-stone-900 shadow-lg shadow-black/10 hover:-translate-y-0.5 hover:bg-amber-300">
                            Create a free account
                            <RiArrowRightLine class="size-4" aria-hidden="true" />
                        </Link>
                        <Link href="/app/explore" class="btn rounded-2xl border border-white/25 bg-white/[0.06] px-6 py-3 text-base text-white backdrop-blur transition hover:bg-white/15">
                            Explore activities
                        </Link>
                        <Link href="/login" class="btn px-4 py-3 text-sm text-white/85 hover:text-white">Log in</Link>
                    </template>
                </div>
                <div class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs font-medium text-emerald-100/80">
                    <span class="inline-flex items-center gap-2"><span class="size-1.5 rounded-full bg-amber-300" /> 18+ &amp; ID-verified</span>
                    <span class="inline-flex items-center gap-2"><span class="size-1.5 rounded-full bg-amber-300" /> No payments or fares</span>
                    <span class="inline-flex items-center gap-2"><span class="size-1.5 rounded-full bg-amber-300" /> Privacy by default</span>
                </div>
            </div>

            <div class="relative mx-auto w-full max-w-lg">
                <div class="absolute -inset-4 rounded-[2.5rem] border border-white/10 bg-white/[0.035]" />
                <div class="relative overflow-hidden rounded-[2rem] border border-white/15 bg-white/[0.08] p-3 shadow-2xl shadow-emerald-950/30 backdrop-blur-md sm:p-4">
                    <div class="relative min-h-[20rem] overflow-hidden rounded-[1.5rem] bg-gradient-to-br from-teal-700 via-emerald-800 to-emerald-950 sm:min-h-[24rem]">
                        <div class="absolute inset-0 opacity-40" style="background-image: linear-gradient(135deg, transparent 48%, rgba(255,255,255,.12) 49%, rgba(255,255,255,.12) 50%, transparent 51%), linear-gradient(35deg, transparent 48%, rgba(255,255,255,.08) 49%, rgba(255,255,255,.08) 50%, transparent 51%); background-size: 112px 112px, 84px 84px;" />
                        <svg class="absolute inset-0 size-full" viewBox="0 0 480 400" fill="none" aria-hidden="true">
                            <path d="M-20 325C55 295 69 231 145 248C220 265 219 134 286 151C351 169 371 90 504 58" stroke="#d1fae5" stroke-opacity=".36" stroke-width="2" stroke-dasharray="7 9" />
                            <path d="M-8 94C74 134 99 89 165 119C222 145 256 218 321 213C382 207 412 264 487 287" stroke="#ccfbf1" stroke-opacity=".2" stroke-width="1.5" />
                            <circle cx="145" cy="248" r="18" fill="#fbbf24" fill-opacity=".16" /><circle cx="145" cy="248" r="6" fill="#fcd34d" />
                            <circle cx="286" cy="151" r="20" fill="#d1fae5" fill-opacity=".16" /><circle cx="286" cy="151" r="6" fill="#ecfdf5" />
                            <circle cx="374" cy="109" r="15" fill="#d1fae5" fill-opacity=".13" /><circle cx="374" cy="109" r="4.5" fill="#a7f3d0" />
                        </svg>
                        <div class="absolute left-4 right-4 top-4 flex items-center justify-between gap-3 sm:left-5 sm:right-5 sm:top-5">
                            <span class="rounded-full border border-white/15 bg-emerald-950/35 px-3 py-1.5 text-[10px] font-bold uppercase tracking-[0.15em] text-emerald-50 backdrop-blur">Explore at your pace</span>
                            <span class="grid size-9 place-items-center rounded-full border border-white/15 bg-white/10 text-amber-200 backdrop-blur"><RiCompass3Line class="size-4" aria-hidden="true" /></span>
                        </div>
                        <div class="absolute left-4 top-[42%] rounded-2xl border border-white/15 bg-emerald-950/45 px-3.5 py-2.5 shadow-lg backdrop-blur sm:left-5">
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-emerald-100/70">Choose a plan</p>
                            <p class="mt-0.5 text-sm font-semibold text-white">Walks · trips · shared rides</p>
                        </div>
                        <div class="absolute bottom-4 left-4 right-4 rounded-2xl border border-white/15 bg-white/[0.95] p-4 text-stone-900 shadow-xl shadow-emerald-950/20 sm:bottom-5 sm:left-5 sm:right-5 sm:p-5">
                            <div class="flex items-start gap-3">
                                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-emerald-100 text-emerald-800"><RiMapPin2Line class="size-5" aria-hidden="true" /></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-bold tracking-tight">Meet somewhere public</p>
                                    <p class="mt-1 text-xs leading-5 text-stone-600">Plans use shared meeting points. Your live location is never tracked.</p>
                                </div>
                                <RiShieldUserLine class="mt-1 size-5 shrink-0 text-emerald-700" aria-hidden="true" />
                            </div>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-2 px-1 pb-1 pt-4 text-center sm:gap-3 sm:px-2">
                        <div><p class="text-xs font-bold text-white">Verified</p><p class="mt-1 text-[10px] text-emerald-100/65">staff-checked IDs</p></div>
                        <div class="border-x border-white/10"><p class="text-xs font-bold text-white">Free</p><p class="mt-1 text-[10px] text-emerald-100/65">no fares or fees</p></div>
                        <div><p class="text-xs font-bold text-white">Private</p><p class="mt-1 text-[10px] text-emerald-100/65">opt-in discovery</p></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Live platform snapshot -->
    <section v-if="platformStats.length" class="relative z-10 mx-auto -mt-8 max-w-6xl px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-2 gap-3 rounded-3xl border border-stone-200/90 bg-white p-4 shadow-xl shadow-stone-900/5 sm:grid-cols-4 sm:gap-4 sm:p-6">
            <div v-for="stat in platformStats" :key="stat.label" class="flex items-center gap-3.5 rounded-2xl bg-stone-50/80 p-3.5">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-emerald-100/80 text-emerald-800">
                    <component :is="stat.icon" class="size-5" aria-hidden="true" />
                </span>
                <div>
                    <p class="text-xl font-bold tracking-tight text-stone-950 tabular-nums sm:text-2xl">{{ stat.value.toLocaleString() }}</p>
                    <p class="text-xs font-medium text-stone-500">{{ stat.label }}</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Notice board (CMS notices) -->
    <section v-if="notices.length" class="mx-auto max-w-6xl px-4 pt-10 sm:px-6 lg:px-8" aria-labelledby="home-notices">
        <div class="flex flex-col gap-3 rounded-2xl border border-amber-200/70 bg-gradient-to-r from-amber-50 via-white to-white p-4 sm:flex-row sm:items-center sm:gap-5 sm:p-5">
            <h2 id="home-notices" class="flex shrink-0 items-center gap-2 text-sm font-bold text-amber-900">
                <span class="grid size-9 place-items-center rounded-xl bg-amber-100 text-amber-700"><RiMegaphoneLine class="size-5" aria-hidden="true" /></span>
                Notice board
            </h2>
            <ul class="grid min-w-0 flex-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="notice in notices" :key="notice.slug" class="min-w-0">
                    <Link :href="`/notices/${notice.slug}`" class="group flex items-center gap-2 rounded-xl px-3 py-2 text-sm transition hover:bg-amber-100/60">
                        <RiPushpin2Line v-if="notice.is_pinned" class="size-4 shrink-0 text-amber-600" aria-label="Pinned" />
                        <span class="truncate font-medium text-stone-800 group-hover:text-emerald-900">{{ notice.title }}</span>
                    </Link>
                </li>
            </ul>
            <Link href="/notices" class="shrink-0 text-sm font-semibold text-emerald-800 hover:text-emerald-900">View all</Link>
        </div>
    </section>

    <!-- Featured (CMS sliders) -->
    <section
        v-if="content?.sliders.length"
        class="mx-auto max-w-6xl px-4 pt-12 sm:px-6 lg:px-8"
        aria-roledescription="carousel"
        aria-label="Featured"
        @mouseenter="paused = true"
        @mouseleave="paused = false"
    >
        <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-emerald-950 via-stone-900 to-teal-950 text-white shadow-lg">
            <template v-for="(item, index) in content.sliders" :key="item.id">
                <div v-show="index === slide" class="relative grid min-h-72 items-end" role="group" aria-roledescription="slide" :aria-label="`${index + 1} of ${content.sliders.length}`">
                    <img v-if="item.image_url" :src="item.image_url" alt="" class="absolute inset-0 size-full object-cover opacity-55" />
                    <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/30 to-transparent" />
                    <div class="relative p-8 sm:p-10">
                        <h2 class="text-2xl font-bold sm:text-3xl">{{ item.title }}</h2>
                        <p v-if="item.subtitle" class="mt-2 max-w-2xl text-stone-100">{{ item.subtitle }}</p>
                        <SmartLink v-if="item.button_url && item.button_text" :href="item.button_url" :new-tab="item.new_tab" class="btn mt-5 bg-amber-400 text-stone-900 hover:bg-amber-300">{{ item.button_text }}</SmartLink>
                    </div>
                </div>
            </template>
            <div v-if="content.sliders.length > 1" class="absolute right-4 top-4 flex items-center gap-2">
                <button type="button" class="grid size-9 place-items-center rounded-full bg-black/45 backdrop-blur transition hover:bg-black/70" aria-label="Previous slide" @click="go(-1)"><RiArrowLeftSLine class="size-5" aria-hidden="true" /></button>
                <button type="button" class="grid size-9 place-items-center rounded-full bg-black/45 backdrop-blur transition hover:bg-black/70" aria-label="Next slide" @click="go(1)"><RiArrowRightSLine class="size-5" aria-hidden="true" /></button>
            </div>
            <div v-if="content.sliders.length > 1" class="absolute bottom-4 right-6 flex gap-1.5">
                <button
                    v-for="(item, index) in content.sliders"
                    :key="item.id"
                    type="button"
                    class="h-2 rounded-full transition-all"
                    :class="index === slide ? 'w-6 bg-amber-400' : 'w-2 bg-white/45 hover:bg-white/75'"
                    :aria-label="`Go to slide ${index + 1}`"
                    @click="slide = index"
                />
            </div>
        </div>
    </section>

    <!-- Categories -->
    <section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8 lg:py-22">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-800">Activities &amp; carpools</p>
                <h2 class="mt-2 text-2xl font-bold tracking-tight text-stone-950 sm:text-3xl">What you can do</h2>
                <p class="mt-2 max-w-2xl text-stone-600">Explore walks, trips and shared rides. Plan details open once you sign in.</p>
            </div>
            <div v-if="categories.length" class="tabs" role="group" aria-label="Filter by activity mode">
                <button type="button" class="tab cursor-pointer" :class="{ 'tab-active': selectedKind === 'all' }" :aria-pressed="selectedKind === 'all'" @click="selectedKind = 'all'">All</button>
                <button type="button" class="tab cursor-pointer" :class="{ 'tab-active': selectedKind === 'local' }" :aria-pressed="selectedKind === 'local'" @click="selectedKind = 'local'">Local meetups</button>
                <button type="button" class="tab cursor-pointer" :class="{ 'tab-active': selectedKind === 'trip' }" :aria-pressed="selectedKind === 'trip'" @click="selectedKind = 'trip'">Trips</button>
                <button type="button" class="tab cursor-pointer" :class="{ 'tab-active': selectedKind === 'ride' }" :aria-pressed="selectedKind === 'ride'" @click="selectedKind = 'ride'">Shared rides</button>
            </div>
        </div>

        <div class="mt-8 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
            <Link
                v-for="category in filteredCategories"
                :key="category.id"
                :href="category.kind === 'ride' ? '/app/rides' : `/app/explore?category=${encodeURIComponent(category.slug)}`"
                class="card card-body group flex flex-col justify-between transition duration-200 hover:-translate-y-1 hover:border-emerald-300 hover:shadow-lg"
            >
                <div>
                    <div class="flex items-start justify-between">
                        <span class="grid size-10 place-items-center rounded-2xl bg-emerald-50 text-emerald-700 transition group-hover:bg-emerald-700 group-hover:text-white sm:size-12">
                            <CategoryIcon :slug="category.slug" :kind="category.kind" class="size-5 sm:size-6" />
                        </span>
                        <span class="chip hidden sm:inline-flex">{{ kindLabel[category.kind] }}</span>
                    </div>
                    <h3 class="mt-4 font-bold text-stone-900">{{ category.name }}</h3>
                </div>
                <p class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-emerald-800 opacity-80 transition group-hover:translate-x-0.5 group-hover:opacity-100">
                    Browse {{ category.kind === 'ride' ? 'rides' : 'plans' }}
                    <RiArrowRightLine class="size-3.5" aria-hidden="true" />
                </p>
            </Link>
            <template v-if="!categories.length">
                <div v-for="n in 4" :key="n" class="card card-body h-36 space-y-3" aria-hidden="true">
                    <div class="skeleton size-10 rounded-xl" />
                    <div class="skeleton h-4 w-2/3" />
                    <div class="skeleton h-3 w-1/3" />
                </div>
            </template>
        </div>
    </section>

    <!-- How it works -->
    <section class="border-y border-stone-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8 lg:py-22">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-800">Simple &amp; transparent</p>
            <h2 class="mt-2 text-2xl font-bold tracking-tight text-stone-950 sm:text-3xl">How it works</h2>
            <ol class="mt-10 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                <li v-for="(step, index) in steps" :key="step.title" class="relative rounded-2xl border border-stone-200/90 bg-stone-50/70 p-6 transition hover:border-emerald-200 hover:bg-emerald-50/30">
                    <div class="flex items-center justify-between">
                        <span class="grid size-12 place-items-center rounded-2xl bg-emerald-100 text-emerald-900">
                            <component :is="step.icon" class="size-5" aria-hidden="true" />
                        </span>
                        <span class="text-xs font-bold uppercase tracking-widest text-stone-500">Step 0{{ index + 1 }}</span>
                    </div>
                    <h3 class="mt-5 text-base font-bold text-stone-900">{{ step.title }}</h3>
                    <p class="mt-2 text-sm leading-6 text-stone-600">{{ step.text }}</p>
                </li>
            </ol>
        </div>
    </section>

    <!-- Safety & privacy -->
    <section class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8 lg:py-22">
        <div class="max-w-2xl">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-800">Built for peace of mind</p>
            <h2 class="mt-2 text-2xl font-bold tracking-tight text-stone-950 sm:text-3xl">Safety and privacy by design</h2>
        </div>
        <div class="mt-8 grid gap-6 md:grid-cols-3">
            <div class="card card-body">
                <span class="grid size-11 place-items-center rounded-xl bg-emerald-50 text-emerald-700"><RiEyeOffLine class="size-5" aria-hidden="true" /></span>
                <h3 class="mt-4 font-bold text-stone-900">Private by default</h3>
                <p class="mt-2 text-sm leading-6 text-stone-600">Discovery is off until you opt in. We show only a general area — never your exact coordinates or live background tracking.</p>
            </div>
            <div class="card card-body">
                <span class="grid size-11 place-items-center rounded-xl bg-emerald-50 text-emerald-700"><RiShieldCheckLine class="size-5" aria-hidden="true" /></span>
                <h3 class="mt-4 font-bold text-stone-900">Verified &amp; host-approved</h3>
                <p class="mt-2 text-sm leading-6 text-stone-600">Members complete staff identity verification before interacting, hosts approve every join request, and blocking hides users immediately.</p>
            </div>
            <div class="card card-body">
                <span class="grid size-11 place-items-center rounded-xl bg-emerald-50 text-emerald-700"><RiFlagLine class="size-5" aria-hidden="true" /></span>
                <h3 class="mt-4 font-bold text-stone-900">Report problems</h3>
                <p class="mt-2 text-sm leading-6 text-stone-600">Report people, activities or received messages. Trained moderators review every case. <Link href="/safety" class="link">Read the safety guide</Link>.</p>
            </div>
        </div>
        <p v-if="platform?.notice" class="mt-8 rounded-2xl bg-amber-50 px-5 py-3.5 text-sm text-amber-950 ring-1 ring-amber-200/80">{{ platform.notice }}</p>
    </section>

    <!-- Testimonials (CMS) -->
    <section v-if="content?.testimonials.length" class="border-y border-stone-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8 lg:py-22">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-800">Community voices</p>
            <h2 class="mt-2 text-2xl font-bold tracking-tight text-stone-950 sm:text-3xl">What members say</h2>
            <div class="mt-8 grid gap-6 md:grid-cols-3">
                <figure v-for="t in content.testimonials" :key="t.id" class="card card-body flex flex-col justify-between bg-stone-50/60">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <RiDoubleQuotesL class="size-6 text-emerald-600/70" aria-hidden="true" />
                            <div v-if="t.rating" class="flex gap-0.5 text-amber-500" role="img" :aria-label="`${t.rating} out of 5 stars`">
                                <RiStarFill v-for="n in t.rating" :key="n" class="size-4" aria-hidden="true" />
                            </div>
                        </div>
                        <blockquote class="mt-4 text-sm leading-7 text-stone-700">“{{ t.quote }}”</blockquote>
                    </div>
                    <figcaption class="mt-6 flex items-center gap-3 border-t border-stone-200/80 pt-4">
                        <img v-if="t.image_url" :src="t.image_url" :alt="t.name" class="size-10 rounded-full object-cover" loading="lazy" />
                        <span v-else class="grid size-10 place-items-center rounded-full bg-emerald-100 text-sm font-bold text-emerald-900">{{ t.name.slice(0, 1) }}</span>
                        <div>
                            <p class="text-sm font-bold text-stone-900">{{ t.name }}</p>
                            <p v-if="t.role" class="text-xs text-stone-500">{{ t.role }}</p>
                        </div>
                    </figcaption>
                </figure>
            </div>
        </div>
    </section>

    <!-- Latest news & blog (CMS) -->
    <section v-if="latestPosts.length" class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8 lg:py-22">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-800">Stories &amp; updates</p>
                <h2 class="mt-2 text-2xl font-bold tracking-tight text-stone-950 sm:text-3xl">Latest from SathiConnect</h2>
            </div>
            <div class="flex gap-4 text-sm"><Link href="/news" class="link">All news</Link><Link href="/blog" class="link">All blog posts</Link></div>
        </div>
        <div class="mt-8 grid gap-6 md:grid-cols-3">
            <Link v-for="post in latestPosts" :key="post.id" :href="`/${post.type}/${post.slug}`" class="card group overflow-hidden transition duration-200 hover:-translate-y-0.5 hover:border-emerald-300 hover:shadow-lg">
                <img v-if="post.image_url" :src="post.image_url" alt="" class="aspect-[16/9] w-full object-cover transition duration-300 group-hover:scale-[1.02]" loading="lazy" />
                <div class="card-body">
                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-800">{{ post.type === 'news' ? 'News' : 'Blog' }} · <span class="text-stone-500">{{ formatDate(post.published_at) }}</span></p>
                    <h3 class="mt-1.5 font-bold text-stone-900 group-hover:text-emerald-900">{{ post.title }}</h3>
                    <p v-if="post.excerpt" class="mt-1.5 line-clamp-2 text-sm text-stone-600">{{ post.excerpt }}</p>
                </div>
            </Link>
        </div>
    </section>

    <!-- Gallery preview (media library images marked for the gallery) -->
    <section v-if="gallery.length" class="border-y border-stone-200 bg-white">
        <div class="mx-auto max-w-7xl px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-800">Gallery</p>
                    <h2 class="mt-2 text-2xl font-bold tracking-tight text-stone-950 sm:text-3xl">Out on the trails</h2>
                </div>
                <Link href="/gallery" class="link text-sm">See the full gallery</Link>
            </div>
            <div class="mt-8 grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3">
                <Link
                    v-for="item in gallery"
                    :key="item.id"
                    href="/gallery"
                    class="group relative overflow-hidden rounded-2xl bg-stone-200 ring-1 ring-stone-200 transition hover:-translate-y-0.5 hover:shadow-lg"
                >
                    <img :src="item.url" :alt="item.alt" loading="lazy" decoding="async" class="aspect-[4/3] size-full object-cover transition duration-500 group-hover:scale-105" />
                    <span class="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/60 to-transparent px-3 pb-2 pt-6 text-sm font-medium text-white opacity-0 transition group-hover:opacity-100">{{ item.title }}</span>
                </Link>
            </div>
        </div>
    </section>

    <!-- FAQ preview (CMS FAQs) -->
    <section v-if="faqPreview.length" class="mx-auto max-w-4xl px-4 py-16 sm:px-6 lg:px-8 lg:py-20">
        <div class="text-center">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-800">Questions</p>
            <h2 class="mt-2 text-2xl font-bold tracking-tight text-stone-950 sm:text-3xl">Good to know</h2>
        </div>
        <div class="mt-8 divide-y divide-stone-200 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm">
            <details v-for="item in faqPreview" :key="item.id" class="group">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4 text-left font-semibold text-stone-900 transition hover:bg-stone-50 [&::-webkit-details-marker]:hidden">
                    {{ item.question }}
                    <RiAddLine class="size-5 shrink-0 text-emerald-700 transition-transform duration-200 group-open:rotate-45" aria-hidden="true" />
                </summary>
                <RichText :html="item.answer" class="px-5 pb-5 text-sm text-stone-600" />
            </details>
        </div>
        <p class="mt-5 text-center text-sm"><Link href="/faqs" class="link">All questions and answers</Link></p>
    </section>

    <!-- CTA -->
    <section v-if="!signedIn && site?.registration_open !== false" class="mx-auto max-w-7xl px-4 pb-12 pt-4 sm:px-6 lg:px-8">
        <div class="flex flex-col items-start justify-between gap-6 rounded-[2rem] bg-gradient-to-br from-stone-900 via-emerald-950 to-teal-950 px-6 py-10 text-white shadow-xl shadow-emerald-950/15 sm:px-10 sm:py-12 md:flex-row md:items-center">
            <div>
                <h2 class="text-2xl font-bold sm:text-3xl">Ready for your next plan?</h2>
                <p class="mt-2 text-emerald-100/80">It takes two minutes to create an account and join the community.</p>
            </div>
            <Link href="/register" class="btn rounded-2xl bg-amber-400 px-6 py-3 text-base text-stone-900 shadow-lg hover:bg-amber-300">
                Join {{ site?.site_name ?? 'SathiConnect' }}
                <RiArrowRightLine class="size-4" aria-hidden="true" />
            </Link>
        </div>
    </section>
</template>
