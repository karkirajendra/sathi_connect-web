<script setup lang="ts">
import { computed } from 'vue';
import { RiCheckDoubleLine, RiFlagLine, RiTimeLine } from '@remixicon/vue';
import { useActivityLifecycle } from '../../composables/useActivityLifecycle';
import { formatDateTime, relativeTime } from '../../utils/format';
import { AUTO_COMPLETE_AFTER_HOURS, planPhase } from '../../utils/planPhase';

/**
 * What happens after a plan's end time: the host is asked to mark it
 * completed (which opens reviews and closes leftover requests); members see
 * that it has ended and what comes next. Completion stays a host action.
 */
const props = withDefaults(defineProps<{
    plan: { id: number; status: string; starts_at: string; ends_at: string; completed_at?: string | null };
    isHost: boolean;
    isMember: boolean;
    hostName?: string;
    noun?: string;
}>(), { hostName: 'The host', noun: 'plan' });
const emit = defineEmits<{ completed: [] }>();

const phase = computed(() => planPhase(props.plan));
// Mirrors ActivityLifecycleService::AUTO_COMPLETE_AFTER_HOURS.
const autoAt = computed(() => new Date(new Date(props.plan.ends_at).getTime() + AUTO_COMPLETE_AFTER_HOURS * 3_600_000).toISOString());
const lifecycle = useActivityLifecycle(() => emit('completed'));
</script>

<template>
    <div v-if="phase === 'ended' && isHost" class="card card-body border-amber-200 bg-amber-50/70 dark:border-amber-900/50 dark:bg-amber-950/30" role="status">
        <div class="flex flex-wrap items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">
                <RiFlagLine class="size-5" aria-hidden="true" />
            </span>
            <div class="min-w-0 flex-1">
                <p class="font-semibold text-stone-900">This {{ noun }} ended {{ relativeTime(plan.ends_at) }}</p>
                <p class="mt-0.5 text-sm text-stone-600">
                    Mark it as completed so everyone who went can leave reviews. If you don't, it completes automatically on {{ formatDateTime(autoAt) }}.
                </p>
                <p v-if="lifecycle.error.value" class="mt-2 text-sm text-rose-700" role="alert">{{ lifecycle.error.value }}</p>
            </div>
            <button type="button" class="btn btn-primary shrink-0" :disabled="lifecycle.busy.value" @click="lifecycle.complete(plan.id)">
                <RiCheckDoubleLine class="size-4" aria-hidden="true" />
                {{ lifecycle.busy.value ? 'Saving…' : 'Mark as completed' }}
            </button>
        </div>
    </div>

    <div v-else-if="phase === 'ended'" class="card card-body flex items-start gap-3" role="status">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-stone-100 text-stone-600 dark:bg-stone-800 dark:text-stone-300">
            <RiTimeLine class="size-5" aria-hidden="true" />
        </span>
        <div>
            <p class="font-semibold text-stone-900">This {{ noun }} ended on {{ formatDateTime(plan.ends_at) }}</p>
            <p class="mt-0.5 text-sm text-stone-600">
                <template v-if="isMember">{{ hostName }} can mark it as completed, or it completes automatically on {{ formatDateTime(autoAt) }}. Then you can review the people who came.</template>
                <template v-else>It's no longer taking requests.</template>
            </p>
        </div>
    </div>

    <div v-else-if="phase === 'completed' && (isHost || isMember)" class="card card-body flex items-start gap-3 border-sky-200 bg-sky-50/60 dark:border-sky-900/50 dark:bg-sky-950/30" role="status">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200">
            <RiCheckDoubleLine class="size-5" aria-hidden="true" />
        </span>
        <div>
            <p class="font-semibold text-stone-900">Completed{{ plan.completed_at ? ` on ${formatDateTime(plan.completed_at)}` : '' }}</p>
            <p class="mt-0.5 text-sm text-stone-600">Thanks for going. You can share photos and leave reviews for the people who came.</p>
        </div>
    </div>
</template>
