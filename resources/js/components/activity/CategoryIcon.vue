<script setup lang="ts">
import { computed } from 'vue';
import {
    RiBasketballLine,
    RiBikeLine,
    RiCarLine,
    RiCompass3Line,
    RiCupLine,
    RiLandscapeLine,
    RiRunLine,
    RiSuitcase3Line,
    RiWalkLine,
} from '@remixicon/vue';

/** Icon for an activity category. Categories are admin-managed data, so unknown slugs fall back by kind. */
const props = defineProps<{ slug?: string | null; kind?: string | null }>();

const bySlug: Record<string, unknown> = {
    'morning-walk': RiWalkLine,
    walking: RiWalkLine,
    running: RiRunLine,
    cycling: RiBikeLine,
    sports: RiBasketballLine,
    'coffee-social': RiCupLine,
    hiking: RiLandscapeLine,
    'trip-sharing': RiSuitcase3Line,
    tour: RiSuitcase3Line,
    'planned-carpool': RiCarLine,
};
const byKind: Record<string, unknown> = { local: RiWalkLine, trip: RiLandscapeLine, ride: RiCarLine };

const icon = computed(() => (props.slug && bySlug[props.slug]) || (props.kind && byKind[props.kind]) || RiCompass3Line);
</script>

<template>
    <component :is="icon" aria-hidden="true" />
</template>
