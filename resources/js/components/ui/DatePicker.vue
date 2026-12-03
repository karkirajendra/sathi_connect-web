<script setup lang="ts">
import flatpickr from 'flatpickr';
import type { Instance } from 'flatpickr/dist/types/instance';
import 'flatpickr/dist/flatpickr.css';
import { RiCalendarLine, RiCloseLine, RiTimeLine } from '@remixicon/vue';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

/**
 * Portal date/time picker (same flatpickr engine as the admin AppDatePicker).
 * v-model formats match the native inputs it replaces, so form code and the
 * API helpers stay unchanged:
 *   date      'YYYY-MM-DD'
 *   datetime  'YYYY-MM-DDTHH:mm' (browser local time; convert with localInputToIso)
 *   time      'HH:mm'
 */
const props = withDefaults(defineProps<{
    modelValue: string | null | undefined;
    mode?: 'date' | 'datetime' | 'time';
    id?: string;
    min?: string | null;
    max?: string | null;
    placeholder?: string;
    disabled?: boolean;
    invalid?: boolean;
    clearable?: boolean;
    ariaLabel?: string;
}>(), { mode: 'date', clearable: true });

const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const input = ref<HTMLInputElement | null>(null);
let picker: Instance | null = null;

const formats = {
    date: { dateFormat: 'Y-m-d', altFormat: 'D, M j, Y' },
    datetime: { dateFormat: 'Y-m-d\\TH:i', altFormat: 'D, M j, Y · h:i K' },
    time: { dateFormat: 'H:i', altFormat: 'h:i K' },
} as const;

function boundary(value: string | null | undefined): string | undefined {
    if (!value) return undefined;
    // flatpickr parses its own dateFormat; a bare date is fine for datetime bounds too.
    return props.mode === 'datetime' && !value.includes('T') ? `${value}T00:00` : value;
}

onMounted(() => {
    if (!input.value) return;
    picker = flatpickr(input.value, {
        ...formats[props.mode],
        altInput: true,
        altInputClass: `input pr-16${props.invalid ? ' input-error' : ''}`,
        enableTime: props.mode !== 'date',
        noCalendar: props.mode === 'time',
        time_24hr: false,
        minuteIncrement: 5,
        allowInput: false,
        disableMobile: true,
        defaultDate: props.modelValue || undefined,
        minDate: boundary(props.min),
        maxDate: boundary(props.max),
        onChange: (_dates, value) => emit('update:modelValue', value),
        onReady: (_d, _s, instance) => {
            const alt = instance.altInput;
            if (!alt) return;
            if (props.id) alt.id = props.id;
            alt.placeholder = props.placeholder ?? (props.mode === 'time' ? 'Select time' : 'Select date');
            if (props.ariaLabel) alt.setAttribute('aria-label', props.ariaLabel);
            alt.disabled = props.disabled;
        },
    }) as Instance;
});

watch(() => props.modelValue, (value) => {
    if (!picker) return;
    const current = picker.input.value;
    if ((value ?? '') !== current) picker.setDate(value || '', false);
});
watch(() => props.min, (value) => picker?.set('minDate', boundary(value)));
watch(() => props.max, (value) => picker?.set('maxDate', boundary(value)));
watch(() => props.disabled, (value) => { if (picker?.altInput) picker.altInput.disabled = value; });
watch(() => props.invalid, (value) => picker?.altInput?.classList.toggle('input-error', value));

function clear(): void {
    picker?.clear();
    emit('update:modelValue', '');
}

onBeforeUnmount(() => {
    picker?.destroy();
    picker = null;
});
</script>

<template>
    <div class="relative">
        <input ref="input" type="text" class="hidden" tabindex="-1" aria-hidden="true" />
        <button
            v-if="clearable && modelValue && !disabled"
            type="button"
            class="absolute right-9 top-1/2 -translate-y-1/2 rounded p-0.5 text-stone-500 hover:text-stone-700"
            aria-label="Clear"
            @click="clear"
        >
            <RiCloseLine class="size-4" aria-hidden="true" />
        </button>
        <component
            :is="mode === 'time' ? RiTimeLine : RiCalendarLine"
            class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-stone-500"
            aria-hidden="true"
        />
    </div>
</template>
