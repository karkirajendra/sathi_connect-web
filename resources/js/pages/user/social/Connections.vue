<script setup lang="ts">
import { RiTeamLine } from '@remixicon/vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import Avatar from '../../../components/ui/Avatar.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import Pagination from '../../../components/ui/Pagination.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useResource } from '../../../composables/useResource';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, errorMessage, USER, type Paginated } from '../../../services/api';
import type { Connection } from '../../../types/domain';
import { relativeTime } from '../../../utils/format';

defineOptions({ layout: UserLayout });

type Tab = 'accepted' | 'incoming' | 'outgoing';
const tab = ref<Tab>('accepted');
const page = ref(1);
const working = ref<number | null>(null);
const toast = useToast();

const list = useResource(() => api.get<Paginated<Connection>>(`${USER}/connections`, {
    status: tab.value === 'accepted' ? 'accepted' : 'pending',
    direction: tab.value === 'accepted' ? undefined : tab.value,
    page: page.value,
}));

watch(tab, () => { page.value = 1; void list.reload(); });
watch(page, () => { void list.reload(); });

async function act(connection: Connection, action: 'accept' | 'reject' | 'cancel' | 'disconnect'): Promise<void> {
    working.value = connection.id;
    try {
        await api.post(`${USER}/connections/${connection.id}/${action}`);
        toast.success({ accept: 'Connected.', reject: 'Request declined.', cancel: 'Request withdrawn.', disconnect: 'Disconnected.' }[action]);
        await list.reload();
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        working.value = null;
    }
}
</script>

<template>
    <Head title="Connections" />
    <main class="page">
        <PageHeader title="Connections" subtitle="People you're connected with can message you directly.">
            <template #actions>
                <Link href="/app/find-sathi" class="btn btn-primary">Find Sathi</Link>
            </template>
        </PageHeader>

        <div class="tabs mb-5 w-fit">
            <button type="button" class="tab" :class="{ 'tab-active': tab === 'accepted' }" @click="tab = 'accepted'">Connected</button>
            <button type="button" class="tab" :class="{ 'tab-active': tab === 'incoming' }" @click="tab = 'incoming'">Requests received</button>
            <button type="button" class="tab" :class="{ 'tab-active': tab === 'outgoing' }" @click="tab = 'outgoing'">Requests sent</button>
        </div>

        <StateBlock :empty-icon="RiTeamLine" action-label="Find Sathi" action-href="/app/find-sathi"
            :loading="list.loading.value"
            :error="list.error.value"
            :empty="!list.data.value?.data.length"
            :empty-title="{ accepted: 'No connections yet', incoming: 'No pending requests', outgoing: 'No requests sent' }[tab]"
            empty-text="Find people with shared interests in Find Sathi."
            @retry="list.reload"
        >
            <ul class="card divide-y divide-stone-100">
                <li v-for="connection in list.data.value?.data" :key="connection.id" class="flex flex-wrap items-center gap-4 p-4">
                    <Avatar :name="connection.user?.display_name" :src="connection.user?.avatar_url" />
                    <div class="min-w-0 flex-1">
                        <Link v-if="connection.user" :href="`/app/people/${connection.user.id}`" class="font-medium text-stone-900 hover:text-emerald-800">{{ connection.user.display_name }}</Link>
                        <span v-else class="font-medium text-stone-500">Unavailable member</span>
                        <p class="text-xs text-stone-500">
                            <template v-if="connection.user">@{{ connection.user.username }} · </template>
                            {{ tab === 'accepted' ? 'connected' : 'requested' }} {{ relativeTime(connection.responded_at ?? connection.updated_at) }}
                        </p>
                    </div>
                    <div class="flex gap-2">
                        <template v-if="tab === 'incoming'">
                            <button type="button" class="btn btn-secondary btn-sm" :disabled="working === connection.id" @click="act(connection, 'reject')">Decline</button>
                            <button type="button" class="btn btn-primary btn-sm" :disabled="working === connection.id" @click="act(connection, 'accept')">Accept</button>
                        </template>
                        <button v-else-if="tab === 'outgoing'" type="button" class="btn btn-secondary btn-sm" :disabled="working === connection.id" @click="act(connection, 'cancel')">Withdraw</button>
                        <template v-else>
                            <Link href="/app/messages" class="btn btn-secondary btn-sm">Message</Link>
                            <button type="button" class="btn btn-ghost btn-sm text-rose-700" :disabled="working === connection.id" @click="act(connection, 'disconnect')">Disconnect</button>
                        </template>
                    </div>
                </li>
            </ul>
            <Pagination :page="page" :last-page="list.data.value?.meta?.last_page ?? 1" @change="page = $event" />
        </StateBlock>
    </main>
</template>
