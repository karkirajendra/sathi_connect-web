<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { RiArrowDownSLine } from '@remixicon/vue';
import RichText from '../../../components/cms/RichText.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useResource } from '../../../composables/useResource';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { cms } from '../../../services/cms';

defineOptions({ layout: PublicLayout });

const { data: groups, loading, error, reload } = useResource(() => cms.faqs());
</script>

<template>
    <Head title="Frequently asked questions" />
    <section class="border-b border-stone-200 bg-white">
        <div class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
            <h1 class="text-3xl font-bold tracking-tight text-stone-900">Frequently asked questions</h1>
            <p class="mt-3 text-lg text-stone-600">Can't find an answer? <Link href="/contact" class="link">Contact us</Link>.</p>
        </div>
    </section>
    <main class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
        <StateBlock :loading="loading" :error="error" :empty="!groups?.length" empty-title="No questions yet" @retry="reload">
            <section v-for="(group, gi) in groups" :key="gi" class="mb-10">
                <h2 v-if="group.category" class="mb-3 text-lg font-semibold text-stone-900">{{ group.category }}</h2>
                <div class="divide-y divide-stone-200 rounded-2xl border border-stone-200 bg-white">
                    <details v-for="item in group.items" :key="item.id" class="group px-5 py-4">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-medium text-stone-900">
                            {{ item.question }}
                            <RiArrowDownSLine class="size-5 shrink-0 text-stone-400 transition group-open:rotate-180" aria-hidden="true" />
                        </summary>
                        <RichText :html="item.answer" class="mt-3 text-sm" />
                    </details>
                </div>
            </section>
        </StateBlock>
    </main>
</template>
