<script setup lang="ts">
import { useI18n } from '../../i18n';

/** English / नेपाली toggle. Changes the interface text only, in this browser. */
withDefaults(defineProps<{ compact?: boolean }>(), { compact: false });
const { t, locale, setLocale, LOCALES } = useI18n();
</script>

<template>
    <div class="tabs" role="radiogroup" :aria-label="t('Language')">
        <button
            v-for="option in LOCALES"
            :key="option.value"
            type="button"
            role="radio"
            class="tab flex-1 px-2"
            :class="[{ 'tab-active': locale === option.value }, compact ? 'text-xs' : 'text-sm']"
            :aria-checked="locale === option.value"
            :lang="option.value"
            @click="setLocale(option.value)"
        >{{ option.label }}</button>
    </div>
</template>
