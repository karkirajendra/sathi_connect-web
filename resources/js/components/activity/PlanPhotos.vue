<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RiDeleteBinLine, RiImageAddLine, RiImageLine } from '@remixicon/vue';
import Modal from '../ui/Modal.vue';
import { useToast } from '../../composables/useToast';
import { api, errorMessage, getData, USER } from '../../services/api';
import { relativeTime } from '../../utils/format';

/**
 * Photos from a plan, shared by the people who went. Private to active
 * members: images are streamed by the server only to them (never a public URL).
 * Location data is stripped on upload.
 */
interface Photo {
    id: number; caption: string | null; width: number; height: number; thumb_url: string; url: string;
    by: { id: number; display_name: string; avatar_url: string | null }; can_delete: boolean; created_at: string | null;
}

const props = defineProps<{ activityId: number; canUpload: boolean }>();
const toast = useToast();
const photos = ref<Photo[] | null>(null);
const loadError = ref<string | null>(null);
const uploading = ref(0);
const input = ref<HTMLInputElement | null>(null);
const viewing = ref<Photo | null>(null);
const base = computed(() => `${USER}/activities/${props.activityId}/photos`);

onMounted(async () => {
    try {
        photos.value = await getData<Photo[]>(base.value);
    } catch (caught) {
        loadError.value = errorMessage(caught);
    }
});

async function upload(event: Event): Promise<void> {
    const files = Array.from((event.target as HTMLInputElement).files ?? []).slice(0, 10);
    if (input.value) input.value.value = '';
    for (const file of files) {
        uploading.value++;
        try {
            const body = new FormData();
            body.append('photo', file);
            const res = await api.post<{ data: Photo }>(base.value, body);
            photos.value = [...(photos.value ?? []), res.data];
        } catch (caught) {
            toast.error(`${file.name}: ${errorMessage(caught)}`);
        } finally {
            uploading.value--;
        }
    }
}

async function remove(photo: Photo): Promise<void> {
    try {
        await api.delete(`${base.value}/${photo.id}`);
        photos.value = (photos.value ?? []).filter((p) => p.id !== photo.id);
        viewing.value = null;
        toast.info('Photo removed.');
    } catch (caught) {
        toast.error(errorMessage(caught));
    }
}
</script>

<template>
    <section class="card card-body" aria-labelledby="photos-title">
        <div class="flex items-center justify-between gap-3">
            <h2 id="photos-title" class="section-title flex items-center gap-2"><RiImageLine class="size-5 text-emerald-700" aria-hidden="true" /> Photos</h2>
            <template v-if="canUpload">
                <input ref="input" type="file" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" id="photo-upload" @change="upload" />
                <label for="photo-upload" class="btn btn-secondary btn-sm cursor-pointer" :aria-disabled="uploading > 0">
                    <RiImageAddLine class="size-4" aria-hidden="true" /> {{ uploading ? `Uploading ${uploading}…` : 'Add photos' }}
                </label>
            </template>
        </div>
        <p class="muted mt-1">Only people who went can see these. Location data is removed from every photo.</p>

        <p v-if="loadError" class="mt-3 text-sm text-rose-700">{{ loadError }}</p>
        <div v-else-if="!photos" class="mt-3 grid grid-cols-3 gap-2" aria-hidden="true"><div v-for="i in 3" :key="i" class="skeleton aspect-square rounded-xl" /></div>
        <p v-else-if="!photos.length && !uploading" class="mt-3 text-sm text-stone-500">No photos yet.{{ canUpload ? ' Be the first to share one.' : '' }}</p>
        <ul v-else class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-4" aria-live="polite">
            <li v-for="p in photos" :key="p.id">
                <button type="button" class="block aspect-square w-full overflow-hidden rounded-xl bg-stone-100 focus-visible:ring-2 focus-visible:ring-emerald-600"
                    :aria-label="`Open photo by ${p.by.display_name}`" @click="viewing = p">
                    <img :src="p.thumb_url" :alt="p.caption ?? `Photo by ${p.by.display_name}`" loading="lazy" class="size-full object-cover" />
                </button>
            </li>
            <li v-for="i in uploading" :key="`u${i}`" class="skeleton aspect-square rounded-xl" aria-hidden="true" />
        </ul>

        <Modal :open="viewing !== null" :title="viewing ? `Photo by ${viewing.by.display_name}` : 'Photo'" size="lg" @close="viewing = null">
            <template v-if="viewing">
                <img :src="viewing.url" :alt="viewing.caption ?? `Photo by ${viewing.by.display_name}`" class="mx-auto max-h-[70vh] w-auto rounded-xl" />
                <p class="mt-2 text-xs text-stone-500">Shared {{ relativeTime(viewing.created_at) }}</p>
            </template>
            <template #footer>
                <button v-if="viewing?.can_delete" type="button" class="btn btn-danger-outline mr-auto" @click="remove(viewing!)">
                    <RiDeleteBinLine class="size-4" aria-hidden="true" /> Remove
                </button>
                <button type="button" class="btn btn-secondary" @click="viewing = null">Close</button>
            </template>
        </Modal>
    </section>
</template>
