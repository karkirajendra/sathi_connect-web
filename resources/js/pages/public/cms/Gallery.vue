<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { RiArrowLeftSLine, RiArrowRightSLine, RiCloseLine, RiImage2Line } from '@remixicon/vue';
import Pagination from '../../../components/ui/Pagination.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { errorMessage } from '../../../services/api';
import { cms } from '../../../services/cms';
import type { GalleryItem } from '../../../types/domain';

defineOptions({ layout: PublicLayout });

/** Images staff marked "Show in public gallery" in the admin media library. */
const items = ref<GalleryItem[]>([]);
const page = ref(1);
const lastPage = ref(1);
const total = ref(0);
const loading = ref(true);
const error = ref<string | null>(null);

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const result = await cms.gallery(page.value, 24);
        items.value = result.data;
        lastPage.value = result.meta.last_page;
        total.value = result.meta.total;
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        loading.value = false;
    }
}
onMounted(load);
watch(page, () => { void load(); window.scrollTo({ top: 0, behavior: 'smooth' }); });

// Lightbox: arrow keys move, Escape closes, focus returns to the opened thumbnail.
const open = ref<number | null>(null);
const current = computed(() => (open.value === null ? null : items.value[open.value] ?? null));
const closeButton = ref<HTMLButtonElement | null>(null);
let opener: HTMLElement | null = null;

async function show(index: number, event: Event): Promise<void> {
    opener = event.currentTarget as HTMLElement;
    open.value = index;
    document.body.style.overflow = 'hidden';
    await nextTick();
    closeButton.value?.focus();
}
function close(): void {
    open.value = null;
    document.body.style.overflow = '';
    opener?.focus();
}
function step(delta: number): void {
    if (open.value === null || !items.value.length) return;
    open.value = (open.value + delta + items.value.length) % items.value.length;
}
function onKey(event: KeyboardEvent): void {
    if (open.value === null) return;
    if (event.key === 'Escape') close();
    else if (event.key === 'ArrowRight') step(1);
    else if (event.key === 'ArrowLeft') step(-1);
}
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => { window.removeEventListener('keydown', onKey); document.body.style.overflow = ''; });
</script>

<template>
    <Head title="Gallery" />
    <section class="border-b border-emerald-100 bg-gradient-to-br from-emerald-50 via-white to-white">
        <div class="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-emerald-800">Moments</p>
            <h1 class="mt-3 text-3xl font-bold tracking-tight text-stone-950 sm:text-4xl">Gallery</h1>
            <p class="mt-3 max-w-2xl text-lg text-stone-600">Trails, viewpoints and meetups from around the valley. <Link href="/app/explore" class="link">Find your next plan</Link>.</p>
        </div>
    </section>

    <section class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8 lg:py-14">
        <StateBlock skeleton="cards" :rows="6" :loading="loading" :error="error" :empty="!items.length" empty-title="No photos yet" empty-text="Check back soon — new photos are added by our team." @retry="load">
            <p class="mb-5 text-sm text-stone-500">{{ total }} {{ total === 1 ? 'photo' : 'photos' }}</p>
            <ul class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 lg:grid-cols-4">
                <li v-for="(item, index) in items" :key="item.id">
                    <button
                        type="button"
                        class="group relative block aspect-[4/3] w-full overflow-hidden rounded-2xl bg-stone-200 shadow-sm ring-1 ring-stone-200 transition hover:-translate-y-0.5 hover:shadow-lg focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-emerald-300"
                        :aria-label="`Open photo: ${item.title}`"
                        @click="show(index, $event)"
                    >
                        <img :src="item.url" :alt="item.alt" :width="item.width ?? undefined" :height="item.height ?? undefined" loading="lazy" decoding="async" class="size-full object-cover transition duration-500 group-hover:scale-105" />
                        <span class="pointer-events-none absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/65 to-transparent px-3 pb-2.5 pt-8 text-left text-sm font-medium text-white opacity-0 transition group-hover:opacity-100 group-focus-visible:opacity-100">{{ item.title }}</span>
                    </button>
                </li>
            </ul>
            <Pagination class="mt-8" :page="page" :last-page="lastPage" :total="total" @change="page = $event" />
        </StateBlock>
    </section>

    <Teleport to="body">
        <Transition enter-active-class="transition duration-200" enter-from-class="opacity-0" leave-active-class="transition duration-150" leave-to-class="opacity-0">
            <div v-if="current" class="fixed inset-0 z-[60] flex items-center justify-center bg-stone-950/90 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" :aria-label="current.title" @click.self="close">
                <button ref="closeButton" type="button" class="absolute right-4 top-4 grid size-11 place-items-center rounded-full bg-white/10 text-white transition hover:bg-white/20" aria-label="Close" @click="close">
                    <RiCloseLine class="size-6" aria-hidden="true" />
                </button>
                <button v-if="items.length > 1" type="button" class="absolute left-3 top-1/2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white/10 text-white transition hover:bg-white/20 sm:left-6" aria-label="Previous photo" @click="step(-1)">
                    <RiArrowLeftSLine class="size-7" aria-hidden="true" />
                </button>
                <figure class="max-h-full max-w-5xl">
                    <img :src="current.url" :alt="current.alt" class="max-h-[80vh] w-auto rounded-xl object-contain shadow-2xl" />
                    <figcaption class="mt-3 flex items-center justify-center gap-2 text-sm text-stone-200">
                        <RiImage2Line class="size-4" aria-hidden="true" /> {{ current.title }}
                        <span class="text-stone-500">· {{ (open ?? 0) + 1 }} / {{ items.length }}</span>
                    </figcaption>
                </figure>
                <button v-if="items.length > 1" type="button" class="absolute right-3 top-1/2 grid size-11 -translate-y-1/2 place-items-center rounded-full bg-white/10 text-white transition hover:bg-white/20 sm:right-6" aria-label="Next photo" @click="step(1)">
                    <RiArrowRightSLine class="size-7" aria-hidden="true" />
                </button>
            </div>
        </Transition>
    </Teleport>
</template>
