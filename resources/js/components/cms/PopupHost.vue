<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import Modal from '../ui/Modal.vue';
import RichText from './RichText.vue';
import SmartLink from './SmartLink.vue';
import { cms } from '../../services/cms';
import type { CmsPopup } from '../../types/domain';

/**
 * Shows at most one admin popup per page load. A dismissed popup stays
 * dismissed on this browser until staff edit it (its key changes).
 */
const STORAGE = 'sathi.popups.dismissed';
const popups = ref<CmsPopup[]>([]);
const dismissed = ref<string[]>([]);

onMounted(async () => {
    try {
        dismissed.value = JSON.parse(window.localStorage.getItem(STORAGE) ?? '[]') as string[];
    } catch {
        dismissed.value = [];
    }
    try {
        popups.value = await cms.popups();
    } catch {
        popups.value = []; // decorative; never block the page
    }
});

const current = computed(() => popups.value.find((p) => !dismissed.value.includes(p.key)) ?? null);

function dismiss(): void {
    if (!current.value) return;
    dismissed.value = [...dismissed.value, current.value.key].slice(-30);
    window.localStorage.setItem(STORAGE, JSON.stringify(dismissed.value));
}
</script>

<template>
    <Modal :open="current !== null" :title="current?.title ?? ''" @close="dismiss">
        <template v-if="current">
            <img v-if="current.image_url" :src="current.image_url" alt="" class="mb-4 max-h-64 w-full rounded-xl object-cover" />
            <RichText v-if="current.body" :html="current.body" />
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" class="btn btn-ghost" data-close @click="dismiss">Close</button>
                <SmartLink v-if="current.button_url && current.button_text" :href="current.button_url" class="btn btn-primary" @click="dismiss">{{ current.button_text }}</SmartLink>
            </div>
        </template>
    </Modal>
</template>
