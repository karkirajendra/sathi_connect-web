<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { RiArrowDownSLine, RiCalendarEventLine, RiDownload2Line, RiGoogleLine, RiNavigationLine } from '@remixicon/vue';
import { directionsUrl, downloadIcs, googleCalendarUrl, type CalendarEvent } from '../../utils/calendar';

/** "Add to calendar" (Google / .ics for Apple & Outlook) and "Get directions" for a plan or ride. */
const props = defineProps<{
    event: CalendarEvent;
    place: { name: string; latitude: number; longitude: number };
    showCalendar?: boolean;
}>();

const open = ref(false);
const root = ref<HTMLElement | null>(null);
const onOutside = (e: PointerEvent) => { if (root.value && e.target instanceof Node && !root.value.contains(e.target)) open.value = false; };
const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape') open.value = false; };
onMounted(() => { document.addEventListener('pointerdown', onOutside); document.addEventListener('keydown', onKey); });
onBeforeUnmount(() => { document.removeEventListener('pointerdown', onOutside); document.removeEventListener('keydown', onKey); });

function ics(): void {
    downloadIcs(props.event);
    open.value = false;
}
</script>

<template>
    <div ref="root" class="grid gap-2" :class="showCalendar ? 'grid-cols-2' : 'grid-cols-1'">
        <div v-if="showCalendar" class="relative">
            <button type="button" class="btn btn-secondary btn-sm w-full" :aria-expanded="open" aria-haspopup="menu" @click="open = !open">
                <RiCalendarEventLine class="size-4" aria-hidden="true" /> Calendar
                <RiArrowDownSLine class="size-4 transition-transform" :class="open ? 'rotate-180' : ''" aria-hidden="true" />
            </button>
            <div v-if="open" class="dropdown-panel absolute left-0 z-30 mt-1.5 w-56" role="menu">
                <a :href="googleCalendarUrl(event)" target="_blank" rel="noopener noreferrer" class="dropdown-item" role="menuitem" @click="open = false">
                    <RiGoogleLine class="size-4" aria-hidden="true" /> Google Calendar
                </a>
                <button type="button" class="dropdown-item" role="menuitem" @click="ics">
                    <RiDownload2Line class="size-4" aria-hidden="true" /> Apple / Outlook (.ics)
                </button>
            </div>
        </div>
        <a
            :href="directionsUrl(place.latitude, place.longitude)"
            target="_blank"
            rel="noopener noreferrer"
            class="btn btn-secondary btn-sm w-full"
            :title="`Directions to ${place.name}`"
        >
            <RiNavigationLine class="size-4" aria-hidden="true" /> Directions
        </a>
    </div>
</template>
