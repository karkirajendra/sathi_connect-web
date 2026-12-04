<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { RiEyeLine, RiLogoutBoxRLine } from '@remixicon/vue';
import { api, USER } from '../../services/api';
import type { SharedProps } from '../../types/domain';

/**
 * Shown on every member page while staff view the portal as this member.
 * The view is read-only and private messages stay hidden (enforced by the API).
 */
const page = usePage<SharedProps>();
const state = computed(() => page.props.impersonation ?? null);
const now = ref(Date.now());
let timer: number | undefined;
onMounted(() => { timer = window.setInterval(() => { now.value = Date.now(); }, 15_000); });
onBeforeUnmount(() => window.clearInterval(timer));

const minutesLeft = computed(() => state.value ? Math.max(0, Math.ceil((new Date(state.value.expiresAt).getTime() - now.value) / 60_000)) : 0);
const leaving = ref(false);

async function exit(): Promise<void> {
    leaving.value = true;
    await api.post(`${USER}/impersonation/exit`).catch(() => undefined);
    window.close();
    window.location.assign('/login');
}
</script>

<template>
    <div v-if="state" class="sticky top-0 z-[60] flex flex-wrap items-center justify-between gap-3 bg-amber-400 px-4 py-2 text-sm text-stone-950 shadow sm:px-6" role="status">
        <p class="flex items-center gap-2 font-medium">
            <RiEyeLine class="size-4 shrink-0" aria-hidden="true" />
            <span>
                <strong>Staff view</strong> by {{ state.adminName }} as @{{ page.props.currentUser?.username }} · read-only, private messages hidden ·
                ends in {{ minutesLeft }} min
            </span>
        </p>
        <button type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-stone-950 px-3 py-1.5 text-xs font-semibold text-amber-300 hover:bg-stone-800" :disabled="leaving" @click="exit">
            <RiLogoutBoxRLine class="size-4" aria-hidden="true" /> {{ leaving ? 'Leaving…' : 'Exit staff view' }}
        </button>
    </div>
</template>
