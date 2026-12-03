<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import PageHeader from '../../components/ui/PageHeader.vue';
import Pagination from '../../components/ui/Pagination.vue';
import StateBlock from '../../components/ui/StateBlock.vue';
import { useResource } from '../../composables/useResource';
import { useToast } from '../../composables/useToast';
import UserLayout from '../../layouts/UserLayout.vue';
import { api, errorMessage, USER } from '../../services/api';
import type { NotificationResponse, UserNotification } from '../../types/notification';
import { labelize, relativeTime } from '../../utils/format';

defineOptions({ layout: UserLayout });

const page = ref(1);
const toast = useToast();
const list = useResource(() => api.get<NotificationResponse>(`${USER}/notifications`, { page: page.value, per_page: 20 }));
watch(page, () => { void list.reload(); });

const activityText: Record<string, string> = {
    request_received: 'New request to join',
    request_accepted: 'Your request was accepted',
    request_rejected: 'Your request was declined',
    member_removed: 'You were removed from',
    member_left: 'A member left',
    cancelled: 'Cancelled:',
    cancelled_by_moderator: 'Cancelled by a moderator:',
    completed: 'Completed:',
};

function describe(n: UserNotification): { title: string; detail: string; href: string | null } {
    const d = n.data;
    const [group, event = ''] = n.type.split('.');
    if (n.type === 'message.created') return { title: 'New message', detail: 'Open the conversation to read it.', href: `/app/messages?conversation=${d.conversation_id}` };
    if (group === 'activity') {
        const title = `${activityText[event] ?? labelize(event)} ${d.activity_title ?? ''}`.trim();
        return { title, detail: typeof d.reason === 'string' ? d.reason : '', href: `/app/activities/${d.activity_id}` };
    }
    if (group === 'connection') {
        const actor = (d.actor as { id?: number; username?: string } | undefined);
        const title = event === 'requested' ? `@${actor?.username} wants to connect` : event === 'accepted' ? `@${actor?.username} accepted your request` : `Connection ${labelize(event).toLowerCase()}`;
        return { title, detail: '', href: event === 'requested' ? '/app/connections' : actor?.id ? `/app/people/${actor.id}` : '/app/connections' };
    }
    if (n.type === 'identity.approved') return { title: 'Your identity is verified', detail: 'You can now host, join plans, share rides and message people.', href: '/app/verification' };
    if (n.type === 'identity.rejected') return { title: "Your verification wasn't approved", detail: typeof d.reason === 'string' ? d.reason : 'Open to see why and submit again.', href: '/app/verification' };
    if (group === 'report') return { title: `Your report is ${labelize(event).toLowerCase()}`, detail: 'Thank you for helping keep SathiConnect safe.', href: '/app/reports' };

    return { title: labelize(n.type), detail: '', href: null };
}

async function open(n: UserNotification): Promise<void> {
    if (!n.read_at) {
        await api.post(`${USER}/notifications/${n.id}/read`).catch(() => undefined);
        n.read_at = new Date().toISOString();
    }
    const target = describe(n).href;
    if (target) router.visit(target);
}

async function readAll(): Promise<void> {
    try {
        await api.post(`${USER}/notifications/read-all`);
        await list.reload();
    } catch (caught) {
        toast.error(errorMessage(caught));
    }
}
</script>

<template>
    <Head title="Notifications" />
    <main class="page-narrow">
        <PageHeader title="Notifications" :subtitle="list.data.value ? `${list.data.value.meta.unread_count} unread` : undefined">
            <template #actions>
                <button type="button" class="btn btn-secondary btn-sm" :disabled="!list.data.value?.meta.unread_count" @click="readAll">Mark all as read</button>
            </template>
        </PageHeader>
        <StateBlock :loading="list.loading.value" :error="list.error.value" :empty="!list.data.value?.data.length" empty-title="You're all caught up" @retry="list.reload">
            <ul class="card divide-y divide-stone-100">
                <li v-for="n in list.data.value?.data" :key="n.id">
                    <button type="button" class="flex w-full items-start gap-3 px-4 py-3.5 text-left hover:bg-stone-50" @click="open(n)">
                        <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="n.read_at ? 'bg-transparent' : 'bg-emerald-600'" :aria-label="n.read_at ? undefined : 'Unread'" />
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm" :class="n.read_at ? 'text-stone-700' : 'font-semibold text-stone-900'">{{ describe(n).title }}</span>
                            <span v-if="describe(n).detail" class="block text-sm text-stone-500">{{ describe(n).detail }}</span>
                            <span class="block text-xs text-stone-400">{{ relativeTime(n.created_at) }}</span>
                        </span>
                    </button>
                </li>
            </ul>
            <Pagination :page="page" :last-page="list.data.value?.meta.last_page ?? 1" @change="page = $event" />
        </StateBlock>
    </main>
</template>
