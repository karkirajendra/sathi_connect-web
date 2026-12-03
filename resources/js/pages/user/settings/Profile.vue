<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import PreferencesForm from '../../../components/profile/PreferencesForm.vue';
import ProfileDetailsForm from '../../../components/profile/ProfileDetailsForm.vue';
import SettingsNav from '../../../components/profile/SettingsNav.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import Avatar from '../../../components/ui/Avatar.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useResource } from '../../../composables/useResource';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import { useIdentity } from '../../../composables/useIdentity';
import { api, errorMessage, getData, USER } from '../../../services/api';
import type { OwnProfile } from '../../../types/domain';

defineOptions({ layout: UserLayout });

const { verified } = useIdentity();

const toast = useToast();
const { data: profile, loading, error, reload } = useResource(() => getData<OwnProfile>(`${USER}/profile`));

const fileInput = ref<HTMLInputElement | null>(null);
const avatarBusy = ref(false);
const avatarError = ref<string | null>(null);

async function uploadAvatar(event: Event): Promise<void> {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) return;
    avatarError.value = null;
    if (file.size > 2 * 1024 * 1024) {
        avatarError.value = 'The photo must be 2 MB or smaller.';
        return;
    }
    avatarBusy.value = true;
    try {
        const body = new FormData();
        body.append('avatar', file);
        profile.value = (await api.post<{ data: OwnProfile }>(`${USER}/profile/avatar`, body)).data;
        toast.success('Photo updated.');
    } catch (caught) {
        avatarError.value = errorMessage(caught);
    } finally {
        avatarBusy.value = false;
        if (fileInput.value) fileInput.value.value = '';
    }
}

async function removeAvatar(): Promise<void> {
    avatarBusy.value = true;
    try {
        profile.value = (await api.delete<{ data: OwnProfile }>(`${USER}/profile/avatar`)).data;
        toast.info('Photo removed.');
    } catch (caught) {
        avatarError.value = errorMessage(caught);
    } finally {
        avatarBusy.value = false;
    }
}

function saved(next: OwnProfile): void {
    profile.value = next;
    toast.success('Profile saved.');
}
</script>

<template>
    <Head title="Profile settings" />
    <main class="page-narrow">
        <PageHeader title="Settings" />
        <SettingsNav />
        <StateBlock skeleton="form" :rows="6" :loading="loading" :error="error" @retry="reload">
            <template v-if="profile">
                <section class="card card-body mb-6">
                    <h2 class="section-title mb-4">Photo</h2>
                    <div class="flex flex-wrap items-center gap-5">
                        <Avatar :name="`${profile.first_name} ${profile.last_name}`" :src="profile.avatar_url" size="xl" />
                        <div class="space-y-2">
                            <div class="flex flex-wrap gap-2">
                                <label class="btn btn-secondary btn-sm cursor-pointer" :class="{ 'pointer-events-none opacity-60': avatarBusy }">
                                    {{ avatarBusy ? 'Uploading…' : 'Upload photo' }}
                                    <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="uploadAvatar" />
                                </label>
                                <button v-if="profile.avatar_url" type="button" class="btn btn-ghost btn-sm text-rose-700" :disabled="avatarBusy" @click="removeAvatar">Remove</button>
                            </div>
                            <p class="hint">JPEG, PNG or WebP, up to 2 MB. We crop it to a square and strip photo metadata.</p>
                        </div>
                    </div>
                    <AlertBox v-if="avatarError" tone="error" class="mt-4">{{ avatarError }}</AlertBox>
                </section>

                <section class="card card-body mb-6">
                    <div class="mb-4 flex items-center justify-between">
                        <h2 class="section-title">Profile</h2>
                        <Link v-if="verified" :href="`/app/people/${profile.id}`" class="link text-sm">See how others see you</Link>
                    </div>
                    <ProfileDetailsForm :profile="profile" with-identity @saved="saved" />
                </section>

                <section class="card card-body">
                    <PreferencesForm :profile="profile" @saved="saved" />
                </section>
            </template>
        </StateBlock>
    </main>
</template>
