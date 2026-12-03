<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { RiFlagLine, RiMapPin2Line, RiProhibitedLine, RiStarFill, RiUserAddLine } from '@remixicon/vue';
import ReportDialog from '../../../components/safety/ReportDialog.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import Avatar from '../../../components/ui/Avatar.vue';
import ConfirmDialog from '../../../components/ui/ConfirmDialog.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useResource } from '../../../composables/useResource';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, errorMessage, getData, USER, type Paginated } from '../../../services/api';
import type { PublicProfile, Review, SharedProps } from '../../../types/domain';
import { formatDate, labelize } from '../../../utils/format';

defineOptions({ layout: UserLayout });

const props = defineProps<{ id: number }>();
const page = usePage<SharedProps>();
const isSelf = computed(() => page.props.currentUser?.id === props.id);
const toast = useToast();

const { data: person, loading, error, notFound, reload } = useResource(() => getData<PublicProfile>(`${USER}/people/${props.id}`));
const reviews = useResource(() => api.get<Paginated<Review>>(`${USER}/people/${props.id}/reviews`));
const average = computed(() => {
    const list = reviews.data.value?.data ?? [];
    return list.length ? (list.reduce((sum, r) => sum + r.rating, 0) / list.length).toFixed(1) : null;
});

const connection = computed(() => person.value?.connection ?? null);
const busy = ref(false);

async function act(path: string, body: unknown, message: string): Promise<boolean> {
    busy.value = true;
    try {
        await api.post(path, body);
        toast.success(message);
        await reload();
        return true;
    } catch (caught) {
        toast.error(errorMessage(caught));
        return false;
    } finally {
        busy.value = false;
    }
}

const connect = () => act(`${USER}/connections`, { target_user_id: props.id }, 'Connection request sent.');
const respond = (action: 'accept' | 'reject' | 'cancel' | 'disconnect') => connection.value && act(
    `${USER}/connections/${connection.value.id}/${action}`,
    undefined,
    { accept: 'Connected — you can now message each other.', reject: 'Request declined.', cancel: 'Request withdrawn.', disconnect: 'Disconnected.' }[action],
);

const blockOpen = ref(false);
async function block(): Promise<void> {
    busy.value = true;
    try {
        await api.post(`${USER}/blocks`, { target_user_id: props.id });
        blockOpen.value = false;
        toast.info('Blocked. You will no longer see each other.');
        window.location.assign('/app/find-sathi');
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        busy.value = false;
    }
}

const disconnectOpen = ref(false);
const reportOpen = ref(false);
</script>

<template>
    <Head :title="person?.display_name ?? 'Profile'" />
    <main class="page-narrow">
        <StateBlock
            :loading="loading"
            :error="notFound ? 'This profile is not available. People appear only if they turned on discovery or are connected with you.' : error"
            @retry="reload"
        >
            <template v-if="person">
                <section class="card card-body">
                    <div class="flex flex-wrap items-start gap-5">
                        <Avatar :name="person.display_name" :src="person.avatar_url" size="xl" />
                        <div class="min-w-0 flex-1">
                            <h1 class="text-2xl font-semibold tracking-tight text-stone-900">{{ person.display_name }}</h1>
                            <p class="text-sm text-stone-500">@{{ person.username }}<template v-if="person.member_since"> · member since {{ person.member_since }}</template></p>
                            <div class="mt-2 flex flex-wrap items-center gap-3 text-sm text-stone-600">
                                <span v-if="person.area" class="inline-flex items-center gap-1"><RiMapPin2Line class="size-4" aria-hidden="true" /> {{ person.area.name }}, {{ person.area.district }}</span>
                                <span v-if="person.experience_level">{{ labelize(person.experience_level) }}</span>
                                <span v-if="average" class="inline-flex items-center gap-1"><RiStarFill class="size-4 text-amber-500" aria-hidden="true" /> {{ average }} ({{ reviews.data.value?.data.length }})</span>
                            </div>
                        </div>
                    </div>

                    <p v-if="person.bio" class="mt-5 whitespace-pre-line text-sm leading-7 text-stone-700">{{ person.bio }}</p>

                    <div v-if="person.interests?.length" class="mt-5">
                        <h2 class="text-xs font-semibold uppercase tracking-wide text-stone-400">Interests</h2>
                        <div class="mt-2 flex flex-wrap gap-1.5"><span v-for="i in person.interests" :key="i.id" class="chip">{{ i.name }}</span></div>
                    </div>
                    <div v-if="person.categories?.length" class="mt-4">
                        <h2 class="text-xs font-semibold uppercase tracking-wide text-stone-400">Enjoys</h2>
                        <div class="mt-2 flex flex-wrap gap-1.5"><span v-for="c in person.categories" :key="c.id" class="chip">{{ c.name }}</span></div>
                    </div>

                    <div v-if="!isSelf" class="mt-6 flex flex-wrap gap-2 border-t border-stone-100 pt-5">
                        <button v-if="!connection || ['rejected', 'cancelled', 'disconnected'].includes(connection.status)" type="button" class="btn btn-primary" :disabled="busy" @click="connect">
                            <RiUserAddLine class="size-4" aria-hidden="true" /> Connect
                        </button>
                        <template v-else-if="connection.status === 'pending' && connection.direction === 'incoming'">
                            <button type="button" class="btn btn-primary" :disabled="busy" @click="respond('accept')">Accept request</button>
                            <button type="button" class="btn btn-secondary" :disabled="busy" @click="respond('reject')">Decline</button>
                        </template>
                        <button v-else-if="connection.status === 'pending'" type="button" class="btn btn-secondary" :disabled="busy" @click="respond('cancel')">Withdraw request</button>
                        <template v-else-if="connection.status === 'accepted'">
                            <Link href="/app/messages" class="btn btn-primary">Message</Link>
                            <button type="button" class="btn btn-secondary" :disabled="busy" @click="disconnectOpen = true">Disconnect</button>
                        </template>
                        <span class="flex-1" />
                        <button type="button" class="btn btn-ghost text-rose-700" @click="reportOpen = true"><RiFlagLine class="size-4" aria-hidden="true" /> Report</button>
                        <button type="button" class="btn btn-ghost text-rose-700" @click="blockOpen = true"><RiProhibitedLine class="size-4" aria-hidden="true" /> Block</button>
                    </div>
                    <AlertBox v-else tone="info" class="mt-6">This is how other members see your profile. <Link href="/app/settings/profile" class="link">Edit profile</Link></AlertBox>
                </section>

                <section class="card card-body mt-6">
                    <h2 class="section-title">Reviews</h2>
                    <StateBlock :loading="reviews.loading.value" :error="reviews.error.value" :empty="!reviews.data.value?.data.length" empty-title="No reviews yet" empty-text="Reviews appear after completed activities." @retry="reviews.reload">
                        <ul class="mt-3 divide-y divide-stone-100">
                            <li v-for="review in reviews.data.value?.data" :key="review.id" class="py-3">
                                <div class="flex items-center gap-2">
                                    <span class="flex text-amber-500" :aria-label="`${review.rating} out of 5`">
                                        <RiStarFill v-for="n in review.rating" :key="n" class="size-4" aria-hidden="true" />
                                    </span>
                                    <span class="text-sm font-medium text-stone-800">{{ review.reviewer?.display_name }}</span>
                                    <span class="text-xs text-stone-400">{{ formatDate(review.created_at) }}</span>
                                </div>
                                <p v-if="review.activity" class="text-xs text-stone-500">{{ review.activity.title }}</p>
                                <p v-if="review.comment" class="mt-1 text-sm text-stone-700">{{ review.comment }}</p>
                            </li>
                        </ul>
                    </StateBlock>
                </section>

                <ConfirmDialog
                    :open="blockOpen"
                    :title="`Block ${person.display_name}?`"
                    message="You'll stop seeing each other in search, suggestions and activities. Any connection ends and your direct chat closes. They are not told. You can unblock later in Privacy settings."
                    confirm-label="Block"
                    tone="danger"
                    :busy="busy"
                    @close="blockOpen = false"
                    @confirm="block"
                />
                <ConfirmDialog
                    :open="disconnectOpen"
                    :title="`Disconnect from ${person.display_name}?`"
                    message="Your direct chat closes. You can send a new connection request later."
                    confirm-label="Disconnect"
                    tone="danger"
                    :busy="busy"
                    @close="disconnectOpen = false"
                    @confirm="async () => { if (await respond('disconnect')) disconnectOpen = false; }"
                />
                <ReportDialog :open="reportOpen" :target="{ type: 'user', id: person.id, label: person.display_name }" @close="reportOpen = false" />
            </template>
        </StateBlock>
    </main>
</template>
