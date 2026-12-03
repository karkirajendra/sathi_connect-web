<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { RiCheckLine, RiUserAddLine } from '@remixicon/vue';
import { useToast } from '../../composables/useToast';
import { api, errorMessage, getData, USER } from '../../services/api';
import type { UserSummary } from '../../types/domain';
import Avatar from '../ui/Avatar.vue';

/** "People you've met": members from your completed plans you aren't connected with yet. Hidden when empty. */
interface MetPerson { user: UserSummary; shared_plans: number; last_plan: string; last_met_at: string | null }

const people = ref<MetPerson[]>([]);
const sent = ref<Set<number>>(new Set());
const busy = ref<number | null>(null);
const toast = useToast();

onMounted(async () => {
    people.value = await getData<MetPerson[]>(`${USER}/recommendations/met`).catch(() => []);
});

async function connect(person: MetPerson): Promise<void> {
    busy.value = person.user.id;
    try {
        await api.post(`${USER}/connections`, { target_user_id: person.user.id });
        sent.value = new Set([...sent.value, person.user.id]);
        toast.success(`Connection request sent to ${person.user.display_name}.`);
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        busy.value = null;
    }
}
</script>

<template>
    <section v-if="people.length" class="card mt-6" aria-labelledby="people-met-title">
        <div class="border-b border-stone-100 px-5 py-4">
            <h2 id="people-met-title" class="section-title">People you've met</h2>
            <p class="mt-0.5 text-xs text-stone-500">From plans you finished together. Stay in touch for the next one.</p>
        </div>
        <ul class="divide-y divide-stone-100">
            <li v-for="person in people" :key="person.user.id" class="flex items-center gap-3 px-5 py-3">
                <Avatar :name="person.user.display_name" :src="person.user.avatar_url" />
                <div class="min-w-0 flex-1">
                    <Link :href="`/app/people/${person.user.id}`" class="block truncate text-sm font-semibold text-stone-900 hover:text-emerald-800">{{ person.user.display_name }}</Link>
                    <p class="truncate text-xs text-stone-500">
                        {{ person.shared_plans > 1 ? `${person.shared_plans} plans together · last: ` : '' }}{{ person.last_plan }}
                    </p>
                </div>
                <span v-if="sent.has(person.user.id)" class="chip bg-emerald-50 text-emerald-800"><RiCheckLine class="size-3.5" aria-hidden="true" /> Sent</span>
                <button v-else type="button" class="btn btn-secondary btn-sm" :disabled="busy === person.user.id" @click="connect(person)">
                    <RiUserAddLine class="size-4" aria-hidden="true" /> Connect
                </button>
            </li>
        </ul>
    </section>
</template>
