<script setup lang="ts">
import { computed } from 'vue';

/** Multi-select chips over a catalog; v-model is the selected ids. */
const model = defineModel<number[]>({ default: () => [] });
const props = withDefaults(defineProps<{ options: { id: number; name: string }[]; max?: number; label: string }>(), { max: 20 });

const selected = computed(() => new Set(model.value));

function toggle(id: number): void {
    if (selected.value.has(id)) {
        model.value = model.value.filter((value) => value !== id);
    } else if (model.value.length < props.max) {
        model.value = [...model.value, id];
    }
}
</script>

<template>
    <fieldset>
        <legend class="sr-only">{{ label }}</legend>
        <div class="flex flex-wrap gap-2">
            <button
                v-for="option in options"
                :key="option.id"
                type="button"
                class="chip chip-selectable"
                :class="{ 'chip-selected': selected.has(option.id) }"
                :aria-pressed="selected.has(option.id)"
                :disabled="!selected.has(option.id) && model.length >= max"
                @click="toggle(option.id)"
            >{{ option.name }}</button>
        </div>
        <p class="hint">{{ model.length }} of {{ max }} selected</p>
    </fieldset>
</template>
