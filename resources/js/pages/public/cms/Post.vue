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
    <div class="mx-auto max-w-5xl px-4 py-8 sm:px-6 lg:px-8 lg:py-12">
        <Link :href="back.href" class="inline-flex items-center gap-2 rounded-full border border-stone-200 bg-white px-3.5 py-2 text-sm font-semibold text-stone-700 shadow-sm transition hover:border-emerald-200 hover:text-emerald-900">
            <RiArrowLeftLine class="size-4" aria-hidden="true" /> {{ back.label }}
        </Link>
        <article v-if="post" class="mt-6 overflow-hidden rounded-3xl border border-stone-200 bg-white shadow-sm">
            <Head :title="post.seo.title">
                <meta v-if="post.seo.description" name="description" :content="post.seo.description" />
            </Head>
            <header class="mx-auto max-w-4xl px-5 pb-8 pt-8 sm:px-8 sm:pt-12 lg:px-12">
                <div class="flex flex-wrap items-center gap-2 text-xs font-semibold text-stone-500">
                    <span>{{ formatDate(post.published_at) }}</span>
                    <span v-if="post.category" class="rounded-full bg-emerald-50 px-2.5 py-1 text-emerald-900">{{ post.category.name }}</span>
                </div>
                <h1 class="mt-4 text-3xl font-bold leading-tight tracking-tight text-stone-950 sm:text-4xl lg:text-5xl">{{ post.title }}</h1>
                <p v-if="post.excerpt" class="mt-5 text-lg leading-8 text-stone-600">{{ post.excerpt }}</p>
            </header>
            <img v-if="post.image_url" :src="post.image_url" alt="" class="max-h-[34rem] w-full bg-stone-100 object-cover" />
            <div class="mx-auto max-w-4xl px-5 py-8 sm:px-8 sm:py-10 lg:px-12">
                <RichText v-if="post.body" :html="post.body" />
                <p v-if="post.external_url" class="mt-8 border-t border-stone-100 pt-6">
                    <a :href="post.external_url" target="_blank" rel="noopener noreferrer" class="btn btn-primary">Read the full story</a>
                </p>
            </div>
        </article>
        <template v-else>
            <Head title="Article" />
            <StateBlock skeleton="article" :rows="6" :loading="loading" :error="notFound ? null : error" :empty="notFound" empty-title="Article not found" empty-text="It may have been unpublished." @retry="reload" />
        </template>
    </div>
</template>
