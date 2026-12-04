<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { RiCheckDoubleLine, RiCloseLine, RiNotification3Line } from '@remixicon/vue';
import { notificationService } from '../../services/notificationService';
import type { UserNotification } from '../../types/notification';
import { describeNotification } from '../../utils/notifications';
import { usePush } from '../../composables/usePush';

const root = ref<HTMLElement | null>(null);
const open = ref(false);
const loading = ref(false);
const error = ref('');
const notifications = ref<UserNotification[]>([]);
const unreadCount = ref(0);
const visibleUnread = computed(() => notifications.value.filter((item) => item.read_at === null).length);
let refreshQueued = false;
let refreshTimer: number | undefined;

async function refresh() {
    if (loading.value) {
        refreshQueued = true;
        return;
    }
    loading.value = true;
    error.value = '';
    try {
        const result = await notificationService.list();
        notifications.value = result.data;
        unreadCount.value = Number(result.meta?.unread_count ?? 0);
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Could not load notifications.';
    } finally {
        loading.value = false;
        if (refreshQueued) {
            refreshQueued = false;
            void refresh();
        }
    }
}

const push = usePush({ lazy: true });
const pushHidden = ref(localStorage.getItem('sathi:push-prompt-hidden') === '1');
function hidePushPrompt(): void {
    pushHidden.value = true;
    localStorage.setItem('sathi:push-prompt-hidden', '1');
}

async function toggle() {
    open.value = !open.value;
    if (open.value) {
        if (!push.loaded.value && !pushHidden.value) void push.refresh();
        await refresh();
    }
}

function timeLabel(value: string) {
    return new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }).format(new Date(value));
}

async function markRead(notification: UserNotification) {
    try {
        if (!notification.read_at) {
            await notificationService.markRead(notification.id);
            notification.read_at = new Date().toISOString();
            unreadCount.value = Math.max(0, unreadCount.value - 1);
        }
        open.value = false;
        const target = describeNotification(notification);
        if (target.fullReload) window.location.assign(target.href);
        else router.visit(target.href);
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Could not update this notification.';
    }
}

async function markAllRead() {
    try {
        await notificationService.markAllRead();
        const now = new Date().toISOString();
        notifications.value.forEach((item) => { item.read_at ??= now; });
        unreadCount.value = 0;
    } catch (cause) {
        error.value = cause instanceof Error ? cause.message : 'Could not update notifications.';
    }
}

function onOutsideClick(event: PointerEvent) {
    if (root.value && event.target instanceof Node && !root.value.contains(event.target)) open.value = false;
}

function onRealtimeNotification() {
    void refresh();
}

onMounted(() => {
    void refresh();
    refreshTimer = window.setInterval(() => void refresh(), 45_000);
    document.addEventListener('pointerdown', onOutsideClick);
    window.addEventListener('sathi:notifications-updated', onRealtimeNotification);
});

onBeforeUnmount(() => {
    if (refreshTimer) window.clearInterval(refreshTimer);
    document.removeEventListener('pointerdown', onOutsideClick);
    window.removeEventListener('sathi:notifications-updated', onRealtimeNotification);
});
</script>

<template>
    <div ref="root" class="relative">
        <button
            type="button"
            class="relative grid size-9 place-items-center rounded-full text-stone-500 transition hover:bg-stone-100 hover:text-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-300"
            :aria-expanded="open"
            aria-haspopup="dialog"
            aria-label="Notifications"
            @click="toggle"
        >
            <RiNotification3Line class="size-5" aria-hidden="true" />
            <span v-if="unreadCount > 0" class="absolute right-0 top-0 grid min-h-4 min-w-4 place-items-center rounded-full bg-rose-600 px-1 text-[9px] font-bold leading-none text-white">
                {{ unreadCount > 9 ? '9+' : unreadCount }}
            </span>
        </button>

        <section v-if="open" class="absolute right-0 top-12 z-40 w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-xl" role="dialog" aria-label="Notifications">
            <header class="flex items-center justify-between border-b border-stone-100 px-4 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-stone-900">Notifications</h2>
                    <p class="mt-0.5 text-[11px] text-stone-500">{{ unreadCount }} unread</p>
                </div>
                <div class="flex items-center gap-1">
                    <button
                        v-if="visibleUnread > 0"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg px-2 py-1.5 text-[11px] font-medium text-emerald-800 hover:bg-emerald-50"
                        @click="markAllRead"
                    >
                        <RiCheckDoubleLine class="size-3.5" aria-hidden="true" />
                        Mark all read
                    </button>
                    <button type="button" class="grid size-8 place-items-center rounded-full text-stone-500 hover:bg-stone-100" aria-label="Close notifications" @click="open = false">
                        <RiCloseLine class="size-4" aria-hidden="true" />
                    </button>
                </div>
            </header>

            <div v-if="!pushHidden && push.canEnable.value" class="mx-3 mt-3 flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2.5 text-xs text-emerald-900">
                <span class="min-w-0 flex-1">Get these on this device, even when SathiConnect is closed.</span>
                <button type="button" class="btn btn-primary btn-sm shrink-0" :disabled="push.busy.value" @click="push.enable().catch(() => undefined)">Turn on</button>
                <button type="button" class="grid size-6 shrink-0 place-items-center rounded-full text-emerald-800 hover:bg-emerald-100" aria-label="Don't ask again" @click="hidePushPrompt">
                    <RiCloseLine class="size-3.5" aria-hidden="true" />
                </button>
            </div>
            <p v-if="error" class="mx-3 mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-800" role="alert">{{ error }}</p>
            <div class="max-h-[min(28rem,70vh)] overflow-y-auto p-2">
                <div v-if="loading && !notifications.length" role="status" aria-busy="true">
                    <span class="sr-only">Loading notifications…</span>
                    <div v-for="i in 4" :key="i" class="flex gap-3 px-3 py-3" aria-hidden="true">
                        <div class="skeleton mt-1 size-2 shrink-0 rounded-full" />
                        <div class="min-w-0 flex-1 space-y-2">
                            <div class="skeleton h-3" :style="{ width: `${80 - (i % 3) * 15}%` }" />
                            <div class="skeleton h-2.5 w-1/2" />
                            <div class="skeleton h-2 w-16" />
                        </div>
                    </div>
                </div>
                <p v-else-if="!notifications.length" class="px-4 py-8 text-center text-xs text-stone-500">You’re all caught up.</p>
                <button
                    v-for="notification in notifications"
                    :key="notification.id"
                    type="button"
                    class="flex w-full gap-3 rounded-xl px-3 py-3 text-left transition hover:bg-stone-50"
                    :class="notification.read_at ? 'opacity-70' : 'bg-emerald-50/70'"
                    @click="markRead(notification)"
                >
                    <span class="mt-1 size-2 shrink-0 rounded-full" :class="notification.read_at ? 'bg-transparent' : 'bg-emerald-600'" aria-hidden="true" />
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs font-semibold text-stone-800">{{ describeNotification(notification).title }}</span>
                        <span v-if="describeNotification(notification).detail" class="mt-1 block truncate text-[11px] text-stone-500">{{ describeNotification(notification).detail }}</span>
                        <time class="mt-1.5 block text-[10px] text-stone-500" :datetime="notification.created_at">{{ timeLabel(notification.created_at) }}</time>
                    </span>
                </button>
            </div>
        </section>
    </div>
</template>
