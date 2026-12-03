<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { RiArrowDownSLine, RiSearchLine } from '@remixicon/vue';
import RichText from '../../../components/cms/RichText.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useResource } from '../../../composables/useResource';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { cms } from '../../../services/cms';

defineOptions({ layout: PublicLayout });

const { data: groups, loading, error, reload } = useResource(() => cms.faqs());
const q = ref('');
const selectedCategory = ref<string>('all');

const categoryNames = computed(() => (groups.value ?? []).map((g) => g.category).filter((c): c is string => !!c));

const filteredGroups = computed(() => {
    const query = q.value.trim().toLowerCase();
    return (groups.value ?? [])
        .filter((g) => selectedCategory.value === 'all' || g.category === selectedCategory.value)
        .map((g) => ({
            ...g,
            items: query
                ? g.items.filter((item) => item.question.toLowerCase().includes(query) || item.answer.toLowerCase().includes(query))
                : g.items,
        }))
        .filter((g) => g.items.length > 0);
});
</script>

<template>
    <Head title="Frequently asked questions" />
    <section class="border-b border-emerald-100 bg-gradient-to-br from-emerald-50 via-white to-white">
        <div class="mx-auto max-w-4xl px-4 py-14 sm:px-6 lg:px-8">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-800">Help &amp; answers</p>
            <h1 class="mt-3 text-3xl font-bold tracking-tight text-stone-950 sm:text-4xl">Frequently asked questions</h1>
            <p class="mt-3 text-lg text-stone-600">Can't find an answer? <Link href="/contact" class="link">Contact us</Link>.</p>

            <div v-if="groups?.length" class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center">
                <div class="relative flex-1">
                    <RiSearchLine class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-stone-400" aria-hidden="true" />
                    <input v-model="q" type="search" class="input pl-10" placeholder="Search questions…" aria-label="Search FAQs" />
                </div>
                <div v-if="categoryNames.length > 1" class="tabs">
                    <button type="button" class="tab cursor-pointer" :class="{ 'tab-active': selectedCategory === 'all' }" @click="selectedCategory = 'all'">All</button>
                    <button
                        v-for="name in categoryNames"
                        :key="name"
                        type="button"
                        class="tab cursor-pointer"
                        :class="{ 'tab-active': selectedCategory === name }"
                        @click="selectedCategory = name"
                    >{{ name }}</button>
                </div>
            </div>
        </div>
    </section>

    <main class="mx-auto max-w-4xl px-4 py-10 sm:px-6 lg:px-8">
        <StateBlock
            :loading="loading"
            :error="error"
            :empty="!filteredGroups.length"
            :empty-title="q ? 'No matching questions' : 'No questions yet'"
            :empty-text="q ? 'Try a different keyword or clear the search.' : undefined"
            @retry="reload"
        >
            <section v-for="(group, gi) in filteredGroups" :key="gi" class="mb-10">
                <h2 v-if="group.category" class="mb-3 text-xs font-bold uppercase tracking-[0.16em] text-emerald-800">{{ group.category }}</h2>
                <div class="card divide-y divide-stone-200/80 overflow-hidden">
                    <details v-for="item in group.items" :key="item.id" class="group px-5 py-4 transition hover:bg-stone-50/70 sm:px-6">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold text-stone-900">
                            <span>{{ item.question }}</span>
                            <RiArrowDownSLine class="size-5 shrink-0 text-stone-400 transition duration-200 group-open:rotate-180 group-open:text-emerald-700" aria-hidden="true" />
                        </summary>
                        <RichText :html="item.answer" class="mt-3 border-t border-stone-100 pt-3 text-sm" />
                    </details>
                </div>
            </section>
        </StateBlock>
    </main>
</template>
