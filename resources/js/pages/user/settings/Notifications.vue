<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import { RiComputerLine, RiDeleteBinLine, RiNotification3Line, RiNotificationOffLine, RiSendPlaneLine, RiSmartphoneLine } from '@remixicon/vue';
import SettingsNav from '../../../components/profile/SettingsNav.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import { usePush } from '../../../composables/usePush';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import { errorMessage } from '../../../services/api';
import { relativeTime } from '../../../utils/format';

defineOptions({ layout: UserLayout });

const push = usePush();
const toast = useToast();
const testing = ref(false);

async function turnOn(): Promise<void> {
    try {
        await push.enable();
        if (push.state.value === 'on') toast.success('Notifications are on for this browser.');
    } catch (caught) {
        toast.error(errorMessage(caught));
    }
}

async function turnOff(): Promise<void> {
    try {
        await push.disable();
        toast.info('Notifications are off for this browser.');
    } catch (caught) {
        toast.error(errorMessage(caught));
    }
}

async function test(): Promise<void> {
    testing.value = true;
    try {
        const sent = await push.sendTest();
        toast.success(sent ? `Test sent to ${sent} ${sent === 1 ? 'device' : 'devices'}.` : 'No device received it — try turning notifications on again.');
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        testing.value = false;
    }
}

async function remove(id: number): Promise<void> {
    try {
        await push.removeDevice(id);
        toast.info('Device removed.');
    } catch (caught) {
        toast.error(errorMessage(caught));
    }
}

const isPhone = (label: string) => /Android|iOS/.test(label);
</script>

<template>
    <Head title="Notifications" />
    <main class="page-narrow">
        <PageHeader title="Settings" />
        <SettingsNav />

        <section class="card card-body mb-6">
            <div class="flex items-start gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-emerald-50 text-emerald-800">
                    <RiNotification3Line class="size-5" aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <h2 class="section-title">Browser notifications</h2>
                    <p class="muted mt-1">Get a notice on this device for join requests, replies, new messages and plan changes — even when SathiConnect is closed. Notices never include message text.</p>
                </div>
            </div>

            <div class="mt-5">
                <div v-if="!push.loaded.value" class="skeleton h-10 w-48 rounded-xl" aria-hidden="true" />
                <AlertBox v-else-if="push.state.value === 'unsupported'" tone="info">This browser doesn't support notifications. On iPhone, add SathiConnect to your Home Screen first (Share → Add to Home Screen), then open it from there.</AlertBox>
                <AlertBox v-else-if="push.state.value === 'insecure'" tone="info">Notifications need a secure (https) connection. They will work on the live site.</AlertBox>
                <AlertBox v-else-if="push.state.value === 'server-off'" tone="info">Browser notifications aren't available right now. You'll still see everything under the bell icon.</AlertBox>
                <AlertBox v-else-if="push.state.value === 'denied'" tone="warning">Notifications are blocked for this site. Allow them in your browser's site settings (the lock icon next to the address), then come back here.</AlertBox>
                <div v-else class="flex flex-wrap items-center gap-2">
                    <template v-if="push.state.value === 'on'">
                        <span class="chip bg-emerald-50 text-emerald-800"><span class="size-1.5 rounded-full bg-emerald-600" /> On for this browser</span>
                        <button type="button" class="btn btn-secondary btn-sm" :disabled="testing" @click="test">
                            <RiSendPlaneLine class="size-4" aria-hidden="true" /> {{ testing ? 'Sending…' : 'Send a test' }}
                        </button>
                        <button type="button" class="btn btn-ghost btn-sm" :disabled="push.busy.value" @click="turnOff">
                            <RiNotificationOffLine class="size-4" aria-hidden="true" /> Turn off
                        </button>
                    </template>
                    <button v-else type="button" class="btn btn-primary" :disabled="push.busy.value" @click="turnOn">
                        <RiNotification3Line class="size-4" aria-hidden="true" /> {{ push.busy.value ? 'Turning on…' : 'Turn on for this browser' }}
                    </button>
                </div>
            </div>
        </section>

        <section v-if="push.devices.value.length" class="card mb-6">
            <h2 class="section-title border-b border-stone-100 px-5 py-4">Devices with notifications on</h2>
            <ul class="divide-y divide-stone-100">
                <li v-for="device in push.devices.value" :key="device.id" class="flex items-center gap-3 px-5 py-3.5">
                    <component :is="isPhone(device.label) ? RiSmartphoneLine : RiComputerLine" class="size-5 shrink-0 text-stone-400" aria-hidden="true" />
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium text-stone-900">{{ device.label }}</p>
                        <p class="text-xs text-stone-500">Added {{ relativeTime(device.created_at) }}<template v-if="device.last_used_at"> · last notice {{ relativeTime(device.last_used_at) }}</template></p>
                    </div>
                    <button type="button" class="btn btn-ghost btn-sm text-rose-700" :aria-label="`Remove ${device.label}`" @click="remove(device.id)">
                        <RiDeleteBinLine class="size-4" aria-hidden="true" />
                    </button>
                </li>
            </ul>
        </section>
    </main>
</template>
