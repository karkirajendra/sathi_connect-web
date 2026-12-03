<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import InfoPage from '../ui/InfoPage.vue';
import RichText from './RichText.vue';
import { cms } from '../../services/cms';
import { formatDate } from '../../utils/format';
import type { CmsPage, SharedProps } from '../../types/domain';

/**
 * Built-in info pages (About, Safety, Privacy, Terms) can be replaced from the
 * admin CMS: if an active CMS page with this slug exists it is shown,
 * otherwise the built-in content in the slot is.
 */
const props = defineProps<{ slug: string }>();
const page = ref<CmsPage | null>(null);

const shared = usePage<SharedProps>();

onMounted(async () => {
    // The server shares which built-in pages are overridden, so the common case makes no request.
    if (!(shared.props.cmsPages ?? []).includes(props.slug)) return;
    try {
        page.value = await cms.page(props.slug);
    } catch {
        page.value = null;
    }
});
</script>

<template>
    <InfoPage v-if="page" :title="page.title" :intro="page.excerpt ?? ''" :updated="page.updated_at ? formatDate(page.updated_at) : undefined">
        <RichText :html="page.body" />
    </InfoPage>
    <slot v-else />
</template>
