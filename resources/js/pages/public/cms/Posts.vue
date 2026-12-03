<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import { RiArticleLine, RiExternalLinkLine, RiSearchLine } from '@remixicon/vue';
import Pagination from '../../../components/ui/Pagination.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { api, errorMessage, type Paginated } from '../../../services/api';
import { cms } from '../../../services/cms';
import type { CmsPostSummary, PostType } from '../../../types/domain';
import { formatDate } from '../../../utils/format';
import { queryParam } from '../../../utils/navigation';

defineOptions({ layout: PublicLayout });

/** Blog (/blog) and News & updates (/news) share this listing. */
const type: PostType = window.location.pathname.startsWith('/news') ? 'news' : 'blog';
const heading = type === 'news' ? 'News & updates' : 'Blog';
const intro = type === 'news' ? 'Announcements and updates from the SathiConnect team.' : 'Trail ideas, safety tips and community stories.';

const categories = ref<{ name: string; slug: string }[]>([]);
const category = ref(queryParam('category') ?? '');
const q = ref('');
const page = ref(1);
const result = ref<Paginated<CmsPostSummary> | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        result.value = await api.get<Paginated<CmsPostSummary>>(`${cms.path}/posts/${type}`, {
            category: category.value || undefined,
            q: q.value.trim().length >= 2 ? q.value.trim() : undefined,
            page: page.value,
        });
    } catch (caught) {
        error.value = errorMessage(caught);
    } finally {
        loading.value = false;
    }
}

const href = (post: CmsPostSummary) => `/${type}/${post.slug}`;
const posts = computed(() => result.value?.data ?? []);

watch(category, () => { page.value = 1; void load(); });
watch(page, () => { void load(); window.scrollTo({ top: 0 }); });
onMounted(async () => {
    void load();
    if (type === 'blog') categories.value = await cms.blogCategories().catch(() => []);
});
</script>

<template>
    <Head :title="heading" />
    <section class="border-b border-stone-200 bg-white">
        <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:px-8">
            <h1 class="text-3xl font-bold tracking-tight text-stone-900">{{ heading }}</h1>
            <p class="mt-2 text-lg text-stone-600">{{ intro }}</p>
            <form class="mt-6 flex flex-wrap gap-3" @submit.prevent="page = 1; load()">
                <div class="relative min-w-60 flex-1">
                    <RiSearchLine class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-stone-400" aria-hidden="true" />
                    <input v-model="q" class="input pl-10" :placeholder="`Search ${heading.toLowerCase()}`" aria-label="Search" />
                </div>
                <select v-if="categories.length" v-model="category" class="input w-auto" aria-label="Category">
                    <option value="">All topics</option>
                    <option v-for="c in categories" :key="c.slug" :value="c.slug">{{ c.name }}</option>
                </select>
                <button type="submit" class="btn btn-primary">Search</button>
            </form>
        </div>
    </section>

    <main class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:px-8">
        <StateBlock :loading="loading" :error="error" :empty="!posts.length" :empty-title="`No ${heading.toLowerCase()} yet`" empty-text="Check back soon." @retry="load">
            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                <article v-for="post in posts" :key="post.id" class="card flex flex-col overflow-hidden">
                    <img v-if="post.image_url" :src="post.image_url" alt="" class="aspect-[16/9] w-full object-cover" loading="lazy" />
                    <div v-else class="grid aspect-[16/9] place-items-center bg-emerald-50 text-emerald-700"><RiArticleLine class="size-10" aria-hidden="true" /></div>
                    <div class="card-body flex flex-1 flex-col">
                        <p class="text-xs text-stone-500">
                            {{ formatDate(post.published_at) }}<template v-if="post.category"> · {{ post.category.name }}</template>
                        </p>
                        <h2 class="mt-1.5 font-semibold leading-snug text-stone-900">
                            <a v-if="post.external_url && type === 'news'" :href="post.external_url" target="_blank" rel="noopener noreferrer" class="hover:text-emerald-800">
                                {{ post.title }} <RiExternalLinkLine class="inline size-3.5" aria-label="opens in a new tab" />
                            </a>
                            <Link v-else :href="href(post)" class="hover:text-emerald-800">{{ post.title }}</Link>
                        </h2>
                        <p v-if="post.excerpt" class="mt-2 line-clamp-3 text-sm leading-6 text-stone-600">{{ post.excerpt }}</p>
                    </div>
                </article>
            </div>
            <Pagination :page="page" :last-page="result?.meta?.last_page ?? 1" :total="result?.meta?.total" @change="page = $event" />
        </StateBlock>
    </main>
</template>
