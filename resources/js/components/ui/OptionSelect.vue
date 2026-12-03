<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId } from 'vue';

export interface SelectOption {
    value: string;
    label: string;
    detail?: string;
    disabled?: boolean;
}

const props = withDefaults(defineProps<{
    id?: string;
    options: SelectOption[];
    placeholder?: string;
    ariaLabel?: string;
    disabled?: boolean;
    invalid?: boolean;
}>(), { placeholder: 'Choose an option' });
const model = defineModel<string>({ default: '' });

const root = ref<HTMLDivElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const optionRefs = ref<(HTMLButtonElement | null)[]>([]);
const open = ref(false);
const listId = `option-select-${useId()}`;
const selected = computed(() => props.options.find((option) => option.value === model.value));

function focusOption(index: number): void {
    const count = props.options.length;
    if (!count) return;
    const step = index >= 0 ? 1 : -1;
    let candidate = (index + count) % count;
    for (let i = 0; i < count; i += 1) {
        if (!props.options[candidate]?.disabled) {
            optionRefs.value[candidate]?.focus();
            return;
        }
        candidate = (candidate + step + count) % count;
    }
}

async function show(direction = 1): Promise<void> {
    if (props.disabled) return;
    open.value = true;
    await nextTick();
    const selectedIndex = props.options.findIndex((option) => option.value === model.value && !option.disabled);
    focusOption(selectedIndex >= 0 ? selectedIndex : direction > 0 ? 0 : props.options.length - 1);
}

function hide(restoreFocus = false): void {
    open.value = false;
    if (restoreFocus) void nextTick(() => trigger.value?.focus());
}

function choose(option: SelectOption): void {
    if (option.disabled) return;
    model.value = option.value;
    hide(true);
}

function onTriggerKeydown(event: KeyboardEvent): void {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        void show(event.key === 'ArrowDown' ? 1 : -1);
    }
}

function onOptionsKeydown(event: KeyboardEvent): void {
    const current = optionRefs.value.findIndex((element) => element === document.activeElement);
    if (event.key === 'Escape') {
        event.preventDefault();
        hide(true);
    } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        const step = event.key === 'ArrowDown' ? 1 : -1;
        focusOption(current + step);
    } else if (event.key === 'Home' || event.key === 'End') {
        event.preventDefault();
        focusOption(event.key === 'Home' ? 0 : props.options.length - 1);
    } else if (event.key === 'Tab') {
        hide();
    }
}

function onOutsidePointer(event: PointerEvent): void {
    if (open.value && !root.value?.contains(event.target as Node)) hide();
}

onMounted(() => document.addEventListener('pointerdown', onOutsidePointer));
onBeforeUnmount(() => document.removeEventListener('pointerdown', onOutsidePointer));
</script>

<template>
    <div ref="root" class="relative min-w-0">
        <button
            :id="id"
            ref="trigger"
            type="button"
            class="input flex items-center justify-between gap-3 text-left"
            :class="{ 'input-error': invalid, 'cursor-not-allowed opacity-60': disabled }"
            :disabled="disabled"
            :aria-label="ariaLabel ? `${ariaLabel}: ${selected?.label ?? placeholder ?? ''}` : undefined"
            :aria-haspopup="'listbox'"
            :aria-expanded="open"
            :aria-controls="listId"
            @click="open ? hide() : show()"
            @keydown="onTriggerKeydown"
        >
            <span class="truncate" :class="selected ? 'text-stone-900' : 'text-stone-500'">{{ selected?.label ?? placeholder }}</span>
            <svg class="size-4 shrink-0 text-stone-500 transition-transform" :class="{ 'rotate-180 text-emerald-700': open }" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="m5 7.5 5 5 5-5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </button>

        <div
            v-if="open"
            :id="listId"
            class="absolute inset-x-0 top-full z-50 mt-2 max-h-72 min-w-full overflow-y-auto rounded-2xl border border-stone-200 bg-white p-1.5 shadow-xl shadow-stone-900/10 ring-1 ring-stone-900/5"
            role="listbox"
            :aria-label="ariaLabel ?? placeholder"
            @keydown="onOptionsKeydown"
        >
            <button
                v-for="(option, index) in options"
                :key="option.value"
                :ref="(element) => { optionRefs[index] = element as HTMLButtonElement | null }"
                type="button"
                class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-emerald-600"
                :class="[
                    model === option.value ? 'bg-emerald-50 text-emerald-900' : 'text-stone-700 hover:bg-stone-50',
                    option.disabled ? 'cursor-not-allowed opacity-40' : 'cursor-pointer',
                ]"
                role="option"
                :aria-selected="model === option.value"
                :disabled="option.disabled"
                tabindex="-1"
                @click="choose(option)"
            >
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-medium">{{ option.label }}</span>
                    <span v-if="option.detail" class="mt-0.5 block truncate text-xs text-stone-500">{{ option.detail }}</span>
                </span>
                <svg v-if="model === option.value" class="size-4 shrink-0 text-emerald-700" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                    <path d="m4.5 10 3.5 3.5 7.5-7.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </button>
            <p v-if="!options.length" class="px-3 py-4 text-center text-sm text-stone-500">No options available</p>
        </div>
    </div>
</template>
