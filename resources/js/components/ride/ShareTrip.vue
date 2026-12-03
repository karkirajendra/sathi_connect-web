<script setup lang="ts">
import { ref } from 'vue';
import { RiFileCopyLine, RiShareForwardLine } from '@remixicon/vue';
import { useToast } from '../../composables/useToast';
import { api, errorMessage, USER } from '../../services/api';

/**
 * "Share my trip" with a trusted contact: a private link (no login needed)
 * showing the ride, driver, car, route and trip updates. Sharing again makes
 * a new link and turns the old one off; it expires after the trip.
 */
const props = defineProps<{ rideId: number; title: string }>();
const toast = useToast();
const url = ref<string | null>(null);
const busy = ref(false);

async function share(): Promise<void> {
    busy.value = true;
    try {
        url.value = (await api.post<{ data: { url: string } }>(`${USER}/rides/${props.rideId}/share`)).data.url;
        if (navigator.share) {
            await navigator.share({ title: 'My trip on SathiConnect', text: `Follow my ride: ${props.title}`, url: url.value }).catch(() => undefined);
        } else {
            await copy();
        }
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        busy.value = false;
    }
}

async function copy(): Promise<void> {
    if (!url.value) return;
    try {
        await navigator.clipboard.writeText(url.value);
        toast.success('Link copied. Send it to someone you trust.');
    } catch {
        toast.info('Copy the link below and send it to someone you trust.');
    }
}

async function stop(): Promise<void> {
    busy.value = true;
    try {
        await api.delete(`${USER}/rides/${props.rideId}/share`);
        url.value = null;
        toast.info('Sharing stopped. The link no longer works.');
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="space-y-2">
        <button type="button" class="btn btn-secondary w-full" :disabled="busy" @click="share">
            <RiShareForwardLine class="size-4" aria-hidden="true" /> Share my trip
        </button>
        <div v-if="url" class="rounded-xl border border-stone-200 bg-stone-50 p-2.5">
            <label class="sr-only" for="trip-share-url">Trip link</label>
            <div class="flex gap-1.5">
                <input id="trip-share-url" :value="url" readonly class="input h-8 min-w-0 flex-1 py-1 text-xs" @focus="($event.target as HTMLInputElement).select()" />
                <button type="button" class="btn btn-ghost btn-sm px-2" aria-label="Copy link" @click="copy"><RiFileCopyLine class="size-4" aria-hidden="true" /></button>
            </div>
            <p class="mt-1.5 text-[11px] leading-4 text-stone-500">Anyone with this link sees the driver, car, route and trip updates until 6 hours after arrival. <button type="button" class="link" :disabled="busy" @click="stop">Stop sharing</button></p>
        </div>
    </div>
</template>
