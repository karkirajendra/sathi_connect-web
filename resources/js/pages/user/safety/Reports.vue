<script setup lang="ts">
import { RiFlagLine } from '@remixicon/vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import StatusBadge from '../../../components/ui/StatusBadge.vue';
import { useResource } from '../../../composables/useResource';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, USER, type Paginated } from '../../../services/api';
import type { OwnReport } from '../../../types/domain';
import { formatDate, labelize } from '../../../utils/format';

defineOptions({ layout: UserLayout });

const page = ref(1);
const list = useResource(() => api.get<Paginated<OwnReport>>(`${USER}/reports`, { page: page.value }));
watch(page, () => { void list.reload(); });
</script>

<template>
    <Head title="My reports" />
    <main class="page-narrow">
        <PageHeader title="My reports" subtitle="Reports you've made and where they are. Only you can see this list." />
        <AlertBox tone="info" class="mb-5">
            To report someone, open their profile, an activity or a message and choose <strong>Report</strong>.
            In an emergency call Police 100. <Link href="/safety" class="link">Safety guide</Link>
        </AlertBox>
        <StateBlock :empty-icon="RiFlagLine" :loading="list.loading.value" :error="list.error.value" :empty="!list.data.value?.data.length" empty-title="No reports" empty-text="Reports you send appear here with their status." @retry="list.reload">
            <ul class="card divide-y divide-stone-100">
                <li v-for="report in list.data.value?.data" :key="report.id" class="flex flex-wrap items-start justify-between gap-3 p-4">
                    <div>
                        <p class="font-medium text-stone-900">{{ labelize(report.reason_code) }}</p>
                        <p class="text-xs text-stone-500">About a {{ report.target_type }} · sent {{ formatDate(report.created_at) }}<template v-if="report.resolved_at"> · closed {{ formatDate(report.resolved_at) }}</template></p>
                        <p v-if="report.outcome" class="mt-1.5 text-sm text-stone-700">{{ report.outcome }}</p>
                    </div>
                    <StatusBadge :status="report.status" :label="report.status === 'investigating' ? 'Under review' : undefined" />
                </li>
            </ul>
            <Pagination :page="page" :last-page="list.data.value?.meta?.last_page ?? 1" @change="page = $event" />
        </StateBlock>
    </main>
</template>
