<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { RiCloseLine } from '@remixicon/vue';
import { t } from '../../i18n';

const props = withDefaults(defineProps<{ open: boolean; title: string; size?: 'md' | 'lg' }>(), { size: 'md' });
const emit = defineEmits<{ close: [] }>();
const panel = ref<HTMLElement | null>(null);
const titleId = useId();
// Where focus was before the dialog opened; it goes back there on close.
let returnFocus: HTMLElement | null = null;

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

function onKey(event: KeyboardEvent): void {
    if (event.key === 'Escape') { emit('close'); return; }
    // Keep Tab inside the dialog while it is open.
    if (event.key !== 'Tab' || !panel.value) return;
    const items = [...panel.value.querySelectorAll<HTMLElement>(FOCUSABLE)].filter((el) => el.offsetParent !== null || el === document.activeElement);
    if (!items.length) return;
    const first = items[0];
    const last = items[items.length - 1];
    if (event.shiftKey && (document.activeElement === first || !panel.value.contains(document.activeElement))) { event.preventDefault(); last.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
}

watch(() => props.open, async (open) => {
    if (open) {
        returnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        document.addEventListener('keydown', onKey);
        await nextTick();
        (panel.value?.querySelector<HTMLElement>('input, textarea, select, button:not([data-close])') ?? panel.value)?.focus();
    } else {
        document.removeEventListener('keydown', onKey);
        if (returnFocus?.isConnected) returnFocus.focus();
        returnFocus = null;
    }
});

onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="fixed inset-0 z-50 flex items-end justify-center bg-stone-900/40 p-0 sm:items-center sm:p-4" @click.self="emit('close')">
            <div
                ref="panel"
                class="max-h-[92dvh] w-full overflow-y-auto rounded-t-2xl bg-white shadow-xl sm:rounded-2xl"
                :class="size === 'lg' ? 'sm:max-w-2xl' : 'sm:max-w-md'"
                role="dialog"
                aria-modal="true"
                tabindex="-1"
                :aria-labelledby="titleId"
            >
                <div class="flex items-center justify-between border-b border-stone-100 px-5 py-4">
                    <h2 :id="titleId" class="text-base font-semibold text-stone-900">{{ title }}</h2>
                    <button type="button" data-close class="grid size-8 place-items-center rounded-full text-stone-500 hover:bg-stone-100" :aria-label="t('Close')" @click="emit('close')">
                        <RiCloseLine class="size-5" aria-hidden="true" />
                    </button>
                </div>
                <div class="px-5 py-5">
                    <slot />
                </div>
                <div v-if="$slots.footer" class="flex flex-wrap justify-end gap-2 border-t border-stone-100 px-5 py-4">
                    <slot name="footer" />
                </div>
            </div>
        </div>
    </Teleport>
</template>
