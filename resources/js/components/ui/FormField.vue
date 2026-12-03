<script setup lang="ts">
defineProps<{ label?: string; for?: string; error?: string | null; hint?: string; optional?: boolean }>();
</script>

<template>
    <div>
        <label v-if="label" :for="$props.for" class="label">
            {{ label }}
            <span v-if="optional" class="font-normal text-stone-400">(optional)</span>
        </label>
        <slot />
        <p v-if="error" class="field-error" role="alert">{{ error }}</p>
        <p v-else-if="hint" class="hint">{{ hint }}</p>
    </div>
</template>
