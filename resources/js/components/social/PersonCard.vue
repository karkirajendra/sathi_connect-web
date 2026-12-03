<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { RiMapPin2Line } from '@remixicon/vue';
import type { Match, PublicProfile } from '../../types/domain';
import { labelize } from '../../utils/format';
import Avatar from '../ui/Avatar.vue';
import MatchPanel from '../ui/MatchPanel.vue';

withDefaults(defineProps<{ person: PublicProfile & { match?: Match }; compact?: boolean }>(), { compact: false });
</script>

<template>
    <article class="card relative flex h-full flex-col transition hover:border-emerald-300 hover:shadow-md" :class="compact ? 'p-4' : 'p-5'">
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
        <p v-if="person.bio" class="line-clamp-2 text-stone-600" :class="compact ? 'mt-2 text-xs' : 'mt-3 text-sm'">{{ person.bio }}</p>
        <div v-if="person.interests?.length" class="flex flex-wrap gap-1.5" :class="compact ? 'mt-2' : 'mt-3'">
            <span v-for="interest in person.interests.slice(0, compact ? 3 : 5)" :key="interest.id" class="chip">{{ interest.name }}</span>
        </div>
        <MatchPanel v-if="person.match" :match="person.match" compact :class="compact ? 'mt-3' : 'mt-4'" />
        <p v-if="person.experience_level && !compact" class="mt-auto pt-4 text-xs text-stone-500">{{ labelize(person.experience_level) }}</p>
    </article>
</template>
