<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import {
    RiCarLine,
    RiChat3Line,
    RiCompass3Line,
    RiEyeOffLine,
    RiFlagLine,
    RiLandscapeLine,
    RiMapPin2Line,
    RiShieldUserLine,
    RiTeamLine,
    RiUserHeartLine,
    RiWalkLine,
} from '@remixicon/vue';
import PublicLayout from '../../layouts/PublicLayout.vue';
import { useCatalog } from '../../composables/useCatalog';
import { api, PUBLIC } from '../../services/api';
import type { Platform, SharedProps } from '../../types/domain';

defineOptions({ layout: PublicLayout });

const page = usePage<SharedProps>();
const signedIn = computed(() => page.props.currentUser !== null);
const platform = ref<Platform | null>(null);
const { categories, load } = useCatalog();

onMounted(async () => {
    void load('categories').catch(() => undefined);
    try {
        platform.value = (await api.get<{ data: Platform }>(`${PUBLIC}/platform`)).data;
    } catch {
        platform.value = null; // counts are decorative; the page works without them
    }
});

const kindIcon = { local: RiWalkLine, trip: RiLandscapeLine, ride: RiCarLine } as const;
const kindLabel = { local: 'Local meetup', trip: 'Trip', ride: 'Shared ride' } as const;

const steps = [
    { icon: RiUserHeartLine, title: 'Create your profile', text: 'Add interests, the general area you are in and when you are free. Discovery is off until you opt in.' },
    { icon: RiCompass3Line, title: 'Find a plan or a Sathi', text: 'Browse walks, hikes, trips and rides. Every suggestion explains why it matched — no black box.' },
    { icon: RiTeamLine, title: 'Request to join', text: 'Hosts accept or decline. Exact plans and the group chat open only to accepted members.' },
    { icon: RiChat3Line, title: 'Plan together', text: 'Coordinate in the group chat, meet at a public place, and leave honest reviews afterwards.' },
];
</script>

<template>
    <Head title="Find companions for walks, trips and rides" />

    <!-- Hero -->
    <section class="relative overflow-hidden bg-gradient-to-br from-emerald-950 via-emerald-900 to-teal-800 text-white">
        <div class="mx-auto grid max-w-6xl gap-10 px-4 py-16 sm:px-6 md:grid-cols-[1.2fr_1fr] md:py-24 lg:px-8">
            <div>
                <p class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-emerald-100 ring-1 ring-white/20">
                    <RiMapPin2Line class="size-3.5" aria-hidden="true" /> Made for Nepal · Kathmandu Valley and beyond
                </p>
                <h1 class="mt-5 text-4xl font-bold leading-tight tracking-tight sm:text-5xl">
                    Find your <span class="text-amber-300">Sathi</span> for the next walk, trek or ride.
                </h1>
                <p class="mt-5 max-w-xl text-lg leading-8 text-emerald-50/90">
                    SathiConnect helps adults meet people with shared interests for local activities, trips and free carpools —
                    with clear matching reasons, host approval and privacy by default.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <Link v-if="signedIn" href="/app/dashboard" class="btn bg-amber-400 px-6 py-3 text-base text-stone-900 hover:bg-amber-300">Go to your dashboard</Link>
                    <template v-else>
                        <Link href="/register" class="btn bg-amber-400 px-6 py-3 text-base text-stone-900 hover:bg-amber-300">Create a free account</Link>
                        <Link href="/login" class="btn px-6 py-3 text-base text-white ring-1 ring-white/40 hover:bg-white/10">Log in</Link>
                    </template>
                </div>
                <p class="mt-4 text-xs text-emerald-100/70">18+ only · No payments · Not a commercial transport service</p>
            </div>

            <div class="grid grid-cols-2 content-center gap-3">
                <div v-for="stat in [
                    { label: 'Members', value: platform?.counts.members },
                    { label: 'Upcoming activities', value: platform?.counts.upcoming_activities },
                    { label: 'Activity types', value: platform?.counts.categories },
                    { label: 'Public meeting points', value: platform?.counts.meeting_points },
                ]" :key="stat.label" class="rounded-2xl bg-white/10 p-5 ring-1 ring-white/15 backdrop-blur">
                    <p class="text-3xl font-bold">{{ stat.value ?? '—' }}</p>
                    <p class="mt-1 text-sm text-emerald-100/80">{{ stat.label }}</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Categories -->
    <section class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
        <h2 class="text-2xl font-semibold tracking-tight text-stone-900">What you can do</h2>
        <p class="mt-2 max-w-2xl text-stone-600">Examples of the kinds of plans members create. Real plans and people are visible only after you sign in.</p>
        <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="category in categories" :key="category.id" class="card card-body">
                <component :is="kindIcon[category.kind]" class="size-7 text-emerald-700" aria-hidden="true" />
                <h3 class="mt-3 font-semibold text-stone-900">{{ category.name }}</h3>
                <p class="mt-1 text-sm text-stone-500">{{ kindLabel[category.kind] }}</p>
            </div>
            <template v-if="!categories.length">
                <div v-for="n in 4" :key="n" class="card card-body h-32 animate-pulse bg-stone-100" />
            </template>
        </div>
    </section>

    <!-- How it works -->
    <section class="border-y border-stone-200 bg-white">
        <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
            <h2 class="text-2xl font-semibold tracking-tight text-stone-900">How it works</h2>
            <ol class="mt-8 grid gap-6 md:grid-cols-4">
                <li v-for="(step, index) in steps" :key="step.title">
                    <span class="grid size-11 place-items-center rounded-xl bg-emerald-50 text-emerald-800">
                        <component :is="step.icon" class="size-5" aria-hidden="true" />
                    </span>
                    <h3 class="mt-4 font-semibold text-stone-900"><span class="text-stone-400">{{ index + 1 }}.</span> {{ step.title }}</h3>
                    <p class="mt-1.5 text-sm leading-6 text-stone-600">{{ step.text }}</p>
                </li>
            </ol>
        </div>
    </section>

    <!-- Safety & privacy -->
    <section class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:px-8">
        <div class="grid gap-6 md:grid-cols-3">
            <div class="card card-body">
                <RiEyeOffLine class="size-6 text-emerald-700" aria-hidden="true" />
                <h3 class="mt-3 font-semibold">Private by default</h3>
                <p class="mt-1.5 text-sm leading-6 text-stone-600">People can find you only if you turn discovery on. We show a general area, never your exact location, and never track you live.</p>
            </div>
            <div class="card card-body">
                <RiShieldUserLine class="size-6 text-emerald-700" aria-hidden="true" />
                <h3 class="mt-3 font-semibold">You decide who joins</h3>
                <p class="mt-1.5 text-sm leading-6 text-stone-600">Hosts approve every request. Block anyone at any time — blocked people disappear from each other's results.</p>
            </div>
            <div class="card card-body">
                <RiFlagLine class="size-6 text-emerald-700" aria-hidden="true" />
                <h3 class="mt-3 font-semibold">Report problems</h3>
                <p class="mt-1.5 text-sm leading-6 text-stone-600">Report people, activities or messages. Trained moderators review every case. We cannot guarantee anyone's safety — <Link href="/safety" class="link">read the safety guide</Link>.</p>
            </div>
        </div>
        <p v-if="platform?.notice" class="mt-8 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">{{ platform.notice }}</p>
    </section>

    <!-- CTA -->
    <section v-if="!signedIn" class="mx-auto max-w-6xl px-4 pb-20 sm:px-6 lg:px-8">
        <div class="flex flex-col items-start justify-between gap-6 rounded-3xl bg-stone-900 px-8 py-10 text-white md:flex-row md:items-center">
            <div>
                <h2 class="text-2xl font-semibold">Ready for your next plan?</h2>
                <p class="mt-2 text-stone-300">It takes two minutes to create an account.</p>
            </div>
            <Link href="/register" class="btn bg-amber-400 px-6 py-3 text-stone-900 hover:bg-amber-300">Join SathiConnect</Link>
        </div>
    </section>
</template>
