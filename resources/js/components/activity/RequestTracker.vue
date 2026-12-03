<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { RiCheckLine, RiTimeLine, RiUserAddLine } from '@remixicon/vue';

/** "Where is my request?" — shown to a member while their join / seat request is pending. */
defineProps<{ decider: 'host' | 'driver'; justSent?: boolean; busy?: boolean }>();
defineEmits<{ withdraw: [] }>();
</script>

<template>
    <div class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4" :class="justSent ? 'animate-[pulse_1.2s_ease-in-out_2]' : ''" role="status">
        <p class="text-sm font-semibold text-stone-900">{{ justSent ? 'Request sent!' : 'Request pending' }}</p>
        <ol class="mt-3 space-y-3">
            <li class="flex items-start gap-3">
                <span class="grid size-6 shrink-0 place-items-center rounded-full bg-emerald-700 text-white"><RiCheckLine class="size-3.5" aria-hidden="true" /></span>
                <span class="text-sm text-stone-700">Sent to the {{ decider }}</span>
            </li>
            <li class="flex items-start gap-3">
                <span class="grid size-6 shrink-0 place-items-center rounded-full bg-amber-400 text-stone-950"><RiTimeLine class="size-3.5" aria-hidden="true" /></span>
                <span class="text-sm text-stone-700">
                    <span class="font-medium text-stone-900">The {{ decider }} is reviewing it</span>
                    <span class="block text-xs text-stone-500">You'll get a notification as soon as they decide.</span>
                </span>
            </li>
            <li class="flex items-start gap-3 opacity-60">
                <span class="grid size-6 shrink-0 place-items-center rounded-full border border-stone-300 bg-white text-stone-400"><RiUserAddLine class="size-3.5" aria-hidden="true" /></span>
                <span class="text-sm text-stone-700">
                    You're in
                    <span class="block text-xs text-stone-500">The group chat opens for you once you're accepted.</span>
                </span>
            </li>
        </ol>
        <div class="mt-4 flex flex-wrap gap-2">
            <Link href="/app/requests?direction=outgoing" class="btn btn-secondary btn-sm flex-1">All my requests</Link>
            <button type="button" class="btn btn-ghost btn-sm flex-1" :disabled="busy" @click="$emit('withdraw')">Withdraw</button>
        </div>
    </div>
</template>
