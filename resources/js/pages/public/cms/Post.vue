<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { RiArrowLeftLine } from '@remixicon/vue';
import RichText from '../../../components/cms/RichText.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useResource } from '../../../composables/useResource';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { cms, pathSlug } from '../../../services/cms';
import type { PostType } from '../../../types/domain';
import { formatDate } from '../../../utils/format';

defineOptions({ layout: PublicLayout });

const type: PostType = window.location.pathname.startsWith('/news') ? 'news' : 'blog';
const back = type === 'news' ? { href: '/news', label: 'News & updates' } : { href: '/blog', label: 'Blog' };
const { data: post, loading, error, notFound, reload } = useResource(() => cms.post(type, pathSlug()));
</script>

<template>
    <main class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
        <Link :href="back.href" class="inline-flex items-center gap-1 text-sm font-medium text-emerald-800 hover:underline">
            <RiArrowLeftLine class="size-4" aria-hidden="true" /> {{ back.label }}
        </Link>
        <article v-if="post" class="mt-4">
            <Head :title="post.seo.title">
                <meta v-if="post.seo.description" name="description" :content="post.seo.description" />
            </Head>
            <p class="text-sm text-stone-500">
                {{ formatDate(post.published_at) }}<template v-if="post.author_name"> · {{ post.author_name }}</template><template v-if="post.category"> · {{ post.category.name }}</template>
            </p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight text-stone-900">{{ post.title }}</h1>
            <p v-if="post.excerpt" class="mt-3 text-lg leading-8 text-stone-600">{{ post.excerpt }}</p>
            <img v-if="post.image_url" :src="post.image_url" alt="" class="mt-6 w-full rounded-2xl object-cover" />
            <RichText v-if="post.body" :html="post.body" class="mt-8" />
            <p v-if="post.external_url" class="mt-6">
                <a :href="post.external_url" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">Read the full story</a>
            </p>
        </article>
        <template v-else>
            <Head title="Article" />
            <StateBlock :loading="loading" :error="notFound ? null : error" :empty="notFound" empty-title="Article not found" empty-text="It may have been unpublished." @retry="reload" />
        </template>
    </main>
</template>
