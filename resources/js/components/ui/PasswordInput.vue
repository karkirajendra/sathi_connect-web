<script setup lang="ts">
import { ref } from 'vue';
import { RiEyeLine, RiEyeOffLine } from '@remixicon/vue';

const model = defineModel<string>({ default: '' });
withDefaults(defineProps<{ id: string; autocomplete?: string; invalid?: boolean; required?: boolean }>(), {
    autocomplete: 'current-password',
    required: true,
});
const visible = ref(false);
</script>

<template>
    <div class="relative">
        <input
            :id="id"
            v-model="model"
            :type="visible ? 'text' : 'password'"
            class="input pr-11"
            :class="{ 'input-error': invalid }"
            :autocomplete="autocomplete"
            :required="required"
            maxlength="72"
        />
        <button
            type="button"
            class="absolute inset-y-0 right-0 grid w-11 place-items-center text-stone-500 hover:text-stone-800"
            :aria-label="visible ? 'Hide password' : 'Show password'"
            @click="visible = !visible"
        >
            <RiEyeOffLine v-if="visible" class="size-4" aria-hidden="true" />
            <RiEyeLine v-else class="size-4" aria-hidden="true" />
        </button>
    </div>
</template>
