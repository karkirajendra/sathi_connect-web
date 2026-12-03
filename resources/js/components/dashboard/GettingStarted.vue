<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { RiCheckboxCircleFill, RiCheckboxBlankCircleLine, RiCloseLine, RiTimeLine } from '@remixicon/vue';
import type { Dashboard } from '../../types/domain';

/** Getting-started steps for new members; disappears once everything is done or is dismissed. */
const props = defineProps<{ checklist: NonNullable<Dashboard['checklist']> }>();

const DISMISS_KEY = 'sathi:getting-started-dismissed';
const dismissed = ref(localStorage.getItem(DISMISS_KEY) === '1');

const steps = computed(() => {
    const c = props.checklist;
    return [
        { key: 'photo', label: 'Add a profile photo', hint: 'People join plans with faces they can recognise.', done: c.photo, href: '/app/settings/profile' },
        { key: 'about', label: 'Write a short bio and set your area', hint: 'Used for nearby suggestions. Your exact address is never shown.', done: c.about, href: '/app/settings/profile' },
        { key: 'interests', label: 'Pick your interests', hint: 'Better matches for plans and people.', done: c.interests, href: '/app/settings/profile' },
        {
            key: 'identity',
            label: c.identity === 'pending' ? 'Identity documents in review' : 'Verify your identity',
            hint: c.identity === 'pending' ? "We'll notify you when our team approves them." : 'Unlocks hosting, joining, rides and messages.',
            done: c.identity === 'verified',
            waiting: c.identity === 'pending',
            href: '/app/verification',
        },
        { key: 'first_plan', label: 'Join or host your first plan', hint: 'Find a walk, game or trip that suits you.', done: c.first_plan, href: '/app/explore' },
        { key: 'discoverable', label: 'Let other members find you', hint: 'Optional — turn on discovery for Find Sathi suggestions.', done: c.discoverable, href: '/app/settings/privacy' },
    ];
});
const doneCount = computed(() => steps.value.filter((step) => step.done).length);
const visible = computed(() => !dismissed.value && doneCount.value < steps.value.length);
const next = computed(() => steps.value.find((step) => !step.done && !step.waiting));

function dismiss(): void {
    dismissed.value = true;
    localStorage.setItem(DISMISS_KEY, '1');
}
</script>

<template>
    <section v-if="visible" class="card mb-5 overflow-hidden" aria-labelledby="getting-started-title">
        <header class="flex items-start justify-between gap-3 border-b border-stone-100 px-4 py-3.5 sm:px-5">
            <div class="min-w-0">
                <h2 id="getting-started-title" class="section-title">Get set up</h2>
                <p class="mt-0.5 text-xs text-stone-500">{{ doneCount }} of {{ steps.length }} done<template v-if="next"> · next: {{ next.label.toLowerCase() }}</template></p>
            </div>
            <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-stone-500 hover:bg-stone-100 hover:text-stone-700" aria-label="Hide checklist" title="Hide checklist" @click="dismiss">
                <RiCloseLine class="size-4" aria-hidden="true" />
            </button>
        </header>
        <div class="h-1 bg-stone-100" role="progressbar" :aria-valuenow="doneCount" aria-valuemin="0" :aria-valuemax="steps.length" aria-label="Setup progress">
            <div class="h-full bg-emerald-600 transition-[width] duration-500" :style="{ width: `${(doneCount / steps.length) * 100}%` }" />
        </div>
        <ul class="grid gap-px bg-stone-100 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="step in steps" :key="step.key" class="bg-white">
                <Link
                    :href="step.href"
                    class="flex h-full items-start gap-3 px-4 py-3 transition hover:bg-emerald-50/60 sm:px-5"
                    :class="step.done ? 'bg-stone-50' : ''"
                >
                    <RiCheckboxCircleFill v-if="step.done" class="mt-0.5 size-5 shrink-0 text-emerald-600" aria-label="Done" />
                    <RiTimeLine v-else-if="step.waiting" class="mt-0.5 size-5 shrink-0 text-amber-600" aria-label="Waiting" />
                    <RiCheckboxBlankCircleLine v-else class="mt-0.5 size-5 shrink-0 text-stone-300" aria-label="To do" />
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold" :class="step.done ? 'text-stone-600 line-through decoration-stone-400' : 'text-stone-800'">{{ step.label }}</span>
                        <span class="mt-0.5 block text-xs text-stone-500">{{ step.hint }}</span>
                    </span>
                </Link>
            </li>
        </ul>
    </section>
</template>
