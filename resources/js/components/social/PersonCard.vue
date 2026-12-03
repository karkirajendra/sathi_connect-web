<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { RiMapPin2Line } from '@remixicon/vue';
import type { Match, PublicProfile } from '../../types/domain';
import { labelize } from '../../utils/format';
import Avatar from '../ui/Avatar.vue';
import MatchPanel from '../ui/MatchPanel.vue';

defineProps<{ person: PublicProfile & { match?: Match } }>();
</script>

<template>
    <article class="card relative flex h-full flex-col p-5 transition hover:border-emerald-300 hover:shadow-md">
        <div class="flex items-center gap-3">
            <Avatar :name="person.display_name" :src="person.avatar_url" size="lg" />
            <div class="min-w-0">
                <h3 class="truncate font-semibold text-stone-900">
                    <Link :href="`/app/people/${person.id}`" class="after:absolute after:inset-0 hover:text-emerald-800">{{ person.display_name }}</Link>
                </h3>
                <p class="truncate text-xs text-stone-500">@{{ person.username }}</p>
                <p v-if="person.area" class="mt-0.5 flex items-center gap-1 text-xs text-stone-500">
                    <RiMapPin2Line class="size-3.5" aria-hidden="true" /> {{ person.area.name }}
                </p>
            </div>
        </div>
        <p v-if="person.bio" class="mt-3 line-clamp-2 text-sm text-stone-600">{{ person.bio }}</p>
        <div v-if="person.interests?.length" class="mt-3 flex flex-wrap gap-1.5">
            <span v-for="interest in person.interests.slice(0, 5)" :key="interest.id" class="chip">{{ interest.name }}</span>
        </div>
        <MatchPanel v-if="person.match" :match="person.match" compact class="mt-4" />
        <p v-if="person.experience_level" class="mt-auto pt-4 text-xs text-stone-500">{{ labelize(person.experience_level) }}</p>
    </article>
</template>
