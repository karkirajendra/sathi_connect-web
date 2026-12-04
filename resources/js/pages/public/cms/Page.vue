<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import InfoPage from '../../../components/ui/InfoPage.vue';
import RichText from '../../../components/cms/RichText.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useResource } from '../../../composables/useResource';
import PublicLayout from '../../../layouts/PublicLayout.vue';
import { cms, pathSlug } from '../../../services/cms';
import { formatDate } from '../../../utils/format';

defineOptions({ layout: PublicLayout });

const { data: page, loading, error, notFound, reload } = useResource(() => cms.page(pathSlug()));
</script>

<template>
    <template v-if="page">
        <Head :title="page.seo.title">
            <meta v-if="page.seo.description" name="description" :content="page.seo.description" />
        </Head>
        <InfoPage :title="page.title" :intro="page.excerpt ?? ''" :updated="page.updated_at ? formatDate(page.updated_at) : undefined">
            <RichText :html="page.body" />
        </InfoPage>
    </template>
    <div v-else class="mx-auto max-w-3xl px-4 py-16">
        <Head title="Page" />
        <StateBlock skeleton="article" :rows="6" :loading="loading" :error="notFound ? null : error" :empty="notFound" empty-title="Page not found" empty-text="This page does not exist or is no longer published." @retry="reload" />
    </div>
</template>
