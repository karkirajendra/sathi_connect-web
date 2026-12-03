<script setup lang="ts">
import { RiShieldUserLine } from '@remixicon/vue';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import PrivacyForm from '../../../components/profile/PrivacyForm.vue';
import ReauthDialog from '../../../components/profile/ReauthDialog.vue';
import SettingsNav from '../../../components/profile/SettingsNav.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import FormField from '../../../components/ui/FormField.vue';
import Modal from '../../../components/ui/Modal.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import PasswordInput from '../../../components/ui/PasswordInput.vue';
import StateBlock from '../../../components/ui/StateBlock.vue';
import { useSubmit } from '../../../composables/useForm';
import { useResource } from '../../../composables/useResource';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, ApiError, errorMessage, getData, USER } from '../../../services/api';
import type { BlockedUser, MfaStatus, OwnProfile } from '../../../types/domain';
import { formatDate } from '../../../utils/format';

defineOptions({ layout: UserLayout });

const toast = useToast();
const profile = useResource(() => getData<OwnProfile>(`${USER}/profile`));
const blocks = useResource(() => getData<BlockedUser[]>(`${USER}/blocks`));
const mfa = useResource(() => getData<MfaStatus>(`${USER}/auth/mfa/status`));

const unblocking = ref<number | null>(null);
async function unblock(user: BlockedUser): Promise<void> {
    unblocking.value = user.user_id;
    try {
        await api.delete(`${USER}/blocks/${user.user_id}`);
        toast.info(`Unblocked ${user.display_name ?? 'member'}. Any previous connection is not restored.`);
        await blocks.reload();
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        unblocking.value = null;
    }
}

// Close account
const closeOpen = ref(false);
const reauthOpen = ref(false);
const close = ref({ password: '', confirmation: '' });
const closeSubmit = useSubmit();

async function closeAccount(): Promise<void> {
    await closeSubmit.run(async () => {
        try {
            await api.post(`${USER}/profile/close-account`, close.value);
        } catch (caught) {
            if (caught instanceof ApiError && caught.code === 'REAUTH_REQUIRED') {
                reauthOpen.value = true;
                return;
            }
            throw caught;
        }
        window.location.assign('/?closed=1');
    });
}
</script>

<template>
    <Head title="Privacy" />
    <main class="page-narrow">
        <PageHeader title="Settings" />
        <SettingsNav />

        <section class="card card-body mb-6">
            <h2 class="section-title mb-4">Visibility</h2>
            <StateBlock skeleton="form" :rows="2" :loading="profile.loading.value" :error="profile.error.value" @retry="profile.reload">
                <PrivacyForm v-if="profile.data.value" :profile="profile.data.value" @saved="(p) => { profile.data.value = p; toast.success('Privacy settings saved.'); }" />
            </StateBlock>
        </section>

        <section class="card card-body mb-6">
            <h2 class="section-title">Blocked people</h2>
            <p class="muted mt-1 mb-3">Blocked people can't see you, message you or join your plans, and you won't see theirs.</p>
            <StateBlock :rows="2" :empty-icon="RiShieldUserLine" empty-text="People you block can't see you in suggestions or message you." :loading="blocks.loading.value" :error="blocks.error.value" :empty="!blocks.data.value?.length" empty-title="You haven't blocked anyone" @retry="blocks.reload">
                <ul class="divide-y divide-stone-100">
                    <li v-for="user in blocks.data.value" :key="user.user_id" class="flex items-center justify-between gap-3 py-3">
                        <div>
                            <p class="text-sm font-medium text-stone-900">{{ user.display_name ?? 'Closed account' }}</p>
                            <p class="text-xs text-stone-500"><template v-if="user.username">@{{ user.username }} · </template>blocked {{ formatDate(user.blocked_at) }}</p>
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="unblocking === user.user_id" @click="unblock(user)">Unblock</button>
                    </li>
                </ul>
            </StateBlock>
        </section>

        <section class="card card-body border-rose-200">
            <h2 class="section-title text-rose-800">Close account</h2>
            <p class="muted mt-1">Signs you out everywhere, withdraws you from upcoming plans, ends connections and deactivates your profile. This can't be undone.</p>
            <button type="button" class="btn btn-danger-outline mt-4" @click="closeOpen = true; closeSubmit.clear(); close = { password: '', confirmation: '' }">Close my account</button>
        </section>

        <Modal :open="closeOpen" title="Close your account?" @close="closeOpen = false">
            <form id="close-form" class="space-y-4" @submit.prevent="closeAccount">
                <AlertBox tone="warning">Activities you host are cancelled and your seats are released. Safety records (reports) are kept.</AlertBox>
                <FormField label="Password" for="close-pw" :error="closeSubmit.fieldErrors.password">
                    <PasswordInput id="close-pw" v-model="close.password" />
                </FormField>
                <FormField label="Type CLOSE to confirm" for="close-confirm" :error="closeSubmit.fieldErrors.confirmation">
                    <input id="close-confirm" v-model="close.confirmation" class="input font-mono" autocomplete="off" />
                </FormField>
                <AlertBox v-if="closeSubmit.error.value" tone="error">{{ closeSubmit.error.value }}</AlertBox>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="closeOpen = false">Keep my account</button>
                <button type="submit" form="close-form" class="btn btn-danger" :disabled="closeSubmit.busy.value || close.confirmation !== 'CLOSE' || !close.password">Close account</button>
            </template>
        </Modal>
        <ReauthDialog
            :open="reauthOpen"
            :mfa-enabled="mfa.data.value?.enabled ?? false"
            action="close your account"
            @close="reauthOpen = false"
            @confirmed="reauthOpen = false; closeAccount()"
        />
    </main>
</template>
