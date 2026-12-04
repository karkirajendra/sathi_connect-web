<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { RiZoomInLine, RiZoomOutLine } from '@remixicon/vue';
import Modal from '../ui/Modal.vue';

/**
 * Lets the member choose which square part of their photo becomes the
 * profile picture (drag to move, slider or arrow keys to zoom/move), instead
 * of the server blindly keeping the centre. Emits a 512×512 JPEG; the server
 * still re-encodes it and strips metadata.
 */
const props = defineProps<{ file: File | null; busy?: boolean }>();
const emit = defineEmits<{ cancel: []; done: [blob: Blob] }>();

const VIEW = 288; // on-screen crop square, px
const OUT = 512;

const src = ref<string | null>(null);
const img = ref<HTMLImageElement | null>(null);
const natural = ref({ w: 0, h: 0 });
const zoom = ref(1); // 1 = image just covers the square
const pos = ref({ x: 0, y: 0 }); // top-left of the image inside the square, px
const error = ref<string | null>(null);

const base = computed(() => (natural.value.w ? VIEW / Math.min(natural.value.w, natural.value.h) : 1));
const scale = computed(() => base.value * zoom.value);
const shown = computed(() => ({ w: natural.value.w * scale.value, h: natural.value.h * scale.value }));

function clamp(p: { x: number; y: number }): { x: number; y: number } {
    return {
        x: Math.min(0, Math.max(VIEW - shown.value.w, p.x)),
        y: Math.min(0, Math.max(VIEW - shown.value.h, p.y)),
    };
}

watch(() => props.file, (file) => {
    if (src.value) URL.revokeObjectURL(src.value);
    src.value = file ? URL.createObjectURL(file) : null;
    natural.value = { w: 0, h: 0 };
    error.value = null;
}, { immediate: true });
onBeforeUnmount(() => { if (src.value) URL.revokeObjectURL(src.value); });

function onLoad(): void {
    const el = img.value!;
    natural.value = { w: el.naturalWidth, h: el.naturalHeight };
    zoom.value = 1;
    // Start centred horizontally and nearer the top for tall photos, where faces usually are.
    pos.value = clamp({ x: (VIEW - shown.value.w) / 2, y: shown.value.h > VIEW ? -(shown.value.h - VIEW) * 0.2 : 0 });
}
function onError(): void {
    error.value = 'This photo could not be opened. Try a JPEG, PNG or WebP file.';
}

// Zoom around the centre of the square.
watch(zoom, (now, before) => {
    const ratio = now / before;
    const c = VIEW / 2;
    pos.value = clamp({ x: c - (c - pos.value.x) * ratio, y: c - (c - pos.value.y) * ratio });
});

let drag: { id: number; x: number; y: number; start: { x: number; y: number } } | null = null;
function down(e: PointerEvent): void {
    (e.currentTarget as HTMLElement).setPointerCapture(e.pointerId);
    drag = { id: e.pointerId, x: e.clientX, y: e.clientY, start: { ...pos.value } };
}
function move(e: PointerEvent): void {
    if (!drag || drag.id !== e.pointerId) return;
    pos.value = clamp({ x: drag.start.x + e.clientX - drag.x, y: drag.start.y + e.clientY - drag.y });
}
function up(): void { drag = null; }
function wheel(e: WheelEvent): void {
    zoom.value = Math.min(4, Math.max(1, +(zoom.value - e.deltaY * 0.002).toFixed(3)));
}
function key(e: KeyboardEvent): void {
    const step = e.shiftKey ? 30 : 10;
    const moves: Record<string, [number, number]> = { ArrowLeft: [step, 0], ArrowRight: [-step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] };
    if (moves[e.key]) {
        e.preventDefault();
        pos.value = clamp({ x: pos.value.x + moves[e.key][0], y: pos.value.y + moves[e.key][1] });
    } else if (e.key === '+' || e.key === '=') zoom.value = Math.min(4, zoom.value + 0.1);
    else if (e.key === '-') zoom.value = Math.max(1, zoom.value - 0.1);
}

function save(): void {
    const el = img.value;
    if (!el || !natural.value.w) return;
    const canvas = document.createElement('canvas');
    canvas.width = OUT;
    canvas.height = OUT;
    const ctx = canvas.getContext('2d')!;
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, OUT, OUT);
    const side = VIEW / scale.value; // size of the chosen square in original pixels
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(el, -pos.value.x / scale.value, -pos.value.y / scale.value, side, side, 0, 0, OUT, OUT);
    canvas.toBlob((blob) => {
        if (blob) emit('done', blob);
        else error.value = 'Could not prepare the photo. Please try another one.';
    }, 'image/jpeg', 0.9);
}
</script>

<template>
    <Modal :open="file !== null" title="Position your photo" @close="emit('cancel')">
        <p class="muted mb-3">Drag to move, zoom to fit. The circle is what others see.</p>
        <p v-if="error" class="mb-3 text-sm text-rose-700" role="alert">{{ error }}</p>
        <div
            class="relative mx-auto cursor-grab touch-none select-none overflow-hidden rounded-2xl active:cursor-grabbing bg-stone-900 outline-none focus-visible:ring-2 focus-visible:ring-emerald-600"
            :style="{ width: `${VIEW}px`, height: `${VIEW}px` }"
            tabindex="0" role="application" aria-label="Photo position. Use arrow keys to move, plus and minus to zoom."
            @pointerdown="down" @pointermove="move" @pointerup="up" @pointercancel="up" @wheel.prevent="wheel" @keydown="key"
        >
            <img
                v-if="src" ref="img" :src="src" alt="" draggable="false" class="absolute left-0 top-0 max-w-none"
                :style="{ width: `${shown.w}px`, height: `${shown.h}px`, transform: `translate(${pos.x}px, ${pos.y}px)` }"
                @load="onLoad" @error="onError"
            />
            <!-- dim everything outside the circle -->
            <div class="pointer-events-none absolute inset-0 rounded-full" style="box-shadow: 0 0 0 999px rgb(0 0 0 / 0.55)" aria-hidden="true" />
            <div class="pointer-events-none absolute inset-0 rounded-full ring-2 ring-white/80" aria-hidden="true" />
        </div>
        <label class="mx-auto mt-4 flex max-w-xs items-center gap-3 text-stone-600">
            <RiZoomOutLine class="size-4 shrink-0" aria-hidden="true" />
            <span class="sr-only">Zoom</span>
            <input v-model.number="zoom" type="range" min="1" max="4" step="0.01" class="w-full accent-emerald-700" />
            <RiZoomInLine class="size-4 shrink-0" aria-hidden="true" />
        </label>
        <template #footer>
            <button type="button" class="btn btn-secondary" :disabled="busy" @click="emit('cancel')">Cancel</button>
            <button type="button" class="btn btn-primary" :disabled="busy || !natural.w" @click="save">{{ busy ? 'Saving…' : 'Save photo' }}</button>
        </template>
    </Modal>
</template>
