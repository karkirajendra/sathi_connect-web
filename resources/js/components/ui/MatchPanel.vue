<script setup lang="ts">
import { RiSparkling2Line } from '@remixicon/vue';
import type { Match } from '../../types/domain';

/** A5 explanation. Scores are preference matches only — never safety or trust. */
withDefaults(defineProps<{ match: Match; compact?: boolean }>(), { compact: false });
</script>

<template>
    <div class="rounded-xl bg-emerald-50/70 px-3 py-2.5 text-xs text-emerald-900 ring-1 ring-emerald-100">
        <p class="flex items-center gap-1.5 font-semibold">
            <RiSparkling2Line class="size-3.5" aria-hidden="true" />
            {{ Math.round(match.score) }}% {{ match.label }}
            <span v-if="match.limited_data" class="font-normal text-emerald-700">· limited data</span>
        </p>
        <ul v-if="match.reasons.length" class="mt-1 space-y-0.5 text-emerald-800" :class="{ 'line-clamp-2': compact }">
            <li v-for="reason in match.reasons" :key="reason">{{ reason }}</li>
        </ul>
    </div>
</template>
