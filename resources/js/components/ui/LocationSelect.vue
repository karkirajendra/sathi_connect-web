<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { useCatalog } from '../../composables/useCatalog';
import type { Location } from '../../types/domain';

/** Public meeting points / places, grouped by district. v-model is a location id. */
const model = defineModel<number | null>({ default: null });
withDefaults(defineProps<{ id?: string; placeholder?: string; invalid?: boolean; disabled?: boolean; exclude?: number[] }>(), {
    placeholder: 'Choose a place',
    exclude: () => [],
});

const { locations, load } = useCatalog();
onMounted(() => { void load('locations'); });

const groups = computed(() => {
    const map = new Map<string, Location[]>();
    for (const location of locations.value) {
        const list = map.get(location.district) ?? [];
        list.push(location);
        map.set(location.district, list);
    }

    return [...map.entries()].sort(([a], [b]) => a.localeCompare(b));
});

const value = computed({
    get: () => (model.value === null ? '' : String(model.value)),
    set: (raw: string) => { model.value = raw === '' ? null : Number(raw); },
});
</script>

<template>
    <select :id="id" v-model="value" class="input" :class="{ 'input-error': invalid }" :disabled="disabled">
        <option value="">{{ locations.length ? placeholder : 'Loading places…' }}</option>
        <optgroup v-for="[district, items] in groups" :key="district" :label="district">
            <option v-for="location in items" :key="location.id" :value="String(location.id)" :disabled="exclude.includes(location.id)">
                {{ location.name }}
            </option>
        </optgroup>
    </select>
</template>
