<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { RiFlagLine, RiMapPin2Line, RiProhibitedLine, RiStarFill, RiStarLine, RiUserAddLine } from '@remixicon/vue';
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
    <main class="page mx-auto max-w-6xl">
        <StateBlock skeleton="detail"
            :loading="loading"
            :error="notFound ? 'This profile is not available. People appear only if they turned on discovery or are connected with you.' : error"
            @retry="reload"
        >
            <template v-if="person">
              <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1.25fr)_minmax(18rem,0.75fr)]">
                <section class="card overflow-hidden">
                    <div class="relative h-28 overflow-hidden bg-gradient-to-r from-emerald-900 via-emerald-800 to-teal-700 sm:h-36">
                        <div class="absolute -right-8 -top-24 size-64 rounded-full border border-white/15 bg-white/5" />
                        <div class="absolute -right-2 -top-20 size-48 rounded-full border border-white/10" />
                        <div class="absolute left-5 top-4 inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-emerald-50 backdrop-blur sm:left-8">
                            <span class="size-1.5 rounded-full bg-amber-300" /> SathiConnect community
                        </div>
                    </div>
                    <div class="px-5 pb-6 sm:px-8 sm:pb-8">
                    <div class="relative z-10 mt-3 flex flex-wrap items-end gap-4 sm:gap-5">
                        <Avatar :name="person.display_name" :src="person.avatar_url" size="xl" class="-mt-14 rounded-3xl shadow-xl ring-4 ring-white sm:-mt-16 dark:ring-stone-900" />
                        <div class="min-w-0 flex-1 pb-1">
                            <h1 class="text-2xl font-bold tracking-tight text-stone-900 sm:text-3xl">{{ person.display_name }}</h1>
                            <p class="mt-1 text-sm font-medium text-stone-500">@{{ person.username }}</p>
                        </div>
                        <div v-if="average" class="mb-1 inline-flex items-center gap-2 rounded-xl bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-950 ring-1 ring-amber-200/80">
                            <RiStarFill class="size-4 text-amber-500" aria-hidden="true" /> {{ average }} <span class="text-xs font-medium text-amber-800">({{ reviews.data.value?.data.length }} reviews)</span>
                        </div>
                    </div>

                    <div class="mt-5 flex flex-wrap gap-2">
                        <span v-if="person.area" class="inline-flex items-center gap-1.5 rounded-full bg-stone-100 px-3 py-1.5 text-xs font-medium text-stone-700"><RiMapPin2Line class="size-3.5 text-emerald-700" aria-hidden="true" /> {{ person.area.name }}, {{ person.area.district }}</span>
                        <span v-if="person.experience_level" class="rounded-full bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-900">{{ labelize(person.experience_level) }} experience</span>
                        <span v-if="person.member_since" class="rounded-full bg-stone-100 px-3 py-1.5 text-xs font-medium text-stone-600">Member since {{ person.member_since }}</span>
                    </div>

                    <p v-if="person.bio" class="mt-6 whitespace-pre-line border-t border-stone-100 pt-5 text-sm leading-7 text-stone-700">{{ person.bio }}</p>

                    <div v-if="person.interests?.length" class="mt-6">
                        <h2 class="text-[11px] font-bold uppercase tracking-[0.15em] text-stone-500">Interests</h2>
                        <div class="mt-3 flex flex-wrap gap-2"><span v-for="i in person.interests" :key="i.id" class="chip rounded-full border border-emerald-100 bg-emerald-50/70 px-3 py-1.5 text-emerald-900">{{ i.name }}</span></div>
                    </div>
                    <div v-if="person.categories?.length" class="mt-5">
                        <h2 class="text-[11px] font-bold uppercase tracking-[0.15em] text-stone-500">Enjoys</h2>
                        <div class="mt-3 flex flex-wrap gap-2"><span v-for="c in person.categories" :key="c.id" class="chip rounded-full border border-stone-200 bg-white px-3 py-1.5">{{ c.name }}</span></div>
                    </div>

                    <div v-if="!isSelf" class="mt-7 flex flex-wrap items-center gap-2 border-t border-stone-100 pt-5">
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
                    </div>
                </section>

                <section class="card card-body lg:sticky lg:top-24">
                    <div class="flex items-start justify-between gap-4">
                        <div><p class="text-[11px] font-bold uppercase tracking-[0.15em] text-emerald-700">Community feedback</p><h2 class="mt-1 text-lg font-bold tracking-tight text-stone-900">Reviews</h2></div>
                        <div v-if="average" class="text-right"><p class="text-3xl font-bold tracking-tight text-stone-900">{{ average }}</p><p class="text-xs text-stone-500">out of 5</p></div>
                    </div>
                    <div v-if="average" class="mt-3 flex items-center gap-1" :aria-label="`${average} average rating`">
                        <RiStarFill v-for="n in 5" :key="n" class="size-4" :class="n <= Math.round(Number(average)) ? 'text-amber-500' : 'text-stone-200'" aria-hidden="true" />
                        <span class="ml-1 text-xs font-medium text-stone-500">{{ reviews.data.value?.data.length }} ratings</span>
                    </div>
                    <StateBlock :rows="2" :empty-icon="RiStarLine" :loading="reviews.loading.value" :error="reviews.error.value" :empty="!reviews.data.value?.data.length" empty-title="No reviews yet" empty-text="Reviews appear after completed activities." @retry="reviews.reload">
                        <ul class="mt-4 divide-y divide-stone-100">
                            <li v-for="review in reviews.data.value?.data" :key="review.id" class="py-4 first:pt-0 last:pb-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="flex text-amber-500" :aria-label="`${review.rating} out of 5`">
                                        <RiStarFill v-for="n in review.rating" :key="n" class="size-4" aria-hidden="true" />
                                    </span>
                                    <span class="text-sm font-semibold text-stone-800">{{ review.reviewer?.display_name }}</span>
                                    <span class="ml-auto text-xs text-stone-500">{{ formatDate(review.created_at) }}</span>
                                </div>
                                <p v-if="review.activity" class="mt-1 text-xs font-medium text-stone-500">{{ review.activity.title }}</p>
                                <p v-if="review.comment" class="mt-2 text-sm leading-6 text-stone-700">{{ review.comment }}</p>
                            </li>
                        </ul>
                    </StateBlock>
                </section>
              </div>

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
