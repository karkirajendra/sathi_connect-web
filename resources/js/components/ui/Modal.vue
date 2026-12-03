<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { RiCloseLine } from '@remixicon/vue';

const props = withDefaults(defineProps<{ open: boolean; title: string; size?: 'md' | 'lg' }>(), { size: 'md' });
const emit = defineEmits<{ close: [] }>();
const panel = ref<HTMLElement | null>(null);

function onKey(event: KeyboardEvent): void {
    if (event.key === 'Escape') emit('close');
}

watch(() => props.open, async (open) => {
    if (open) {
        document.addEventListener('keydown', onKey);
        await nextTick();
        panel.value?.querySelector<HTMLElement>('input, textarea, select, button:not([data-close])')?.focus();
    } else {
        document.removeEventListener('keydown', onKey);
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
                :aria-label="title"
            >
                <header class="flex items-center justify-between border-b border-stone-100 px-5 py-4">
                    <h2 class="text-base font-semibold text-stone-900">{{ title }}</h2>
                    <button type="button" data-close class="grid size-8 place-items-center rounded-full text-stone-500 hover:bg-stone-100" aria-label="Close" @click="emit('close')">
                        <RiCloseLine class="size-5" aria-hidden="true" />
                    </button>
                </header>
                <div class="px-5 py-5">
                    <slot />
                </div>
                <footer v-if="$slots.footer" class="flex flex-wrap justify-end gap-2 border-t border-stone-100 px-5 py-4">
                    <slot name="footer" />
                </footer>
            </div>
        </div>
    </Teleport>
</template>
