<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import { RiLock2Line, RiMailLine, RiMoonClearLine, RiComputerLine, RiDeleteBinLine, RiNotification3Line, RiNotificationOffLine, RiSendPlaneLine, RiSmartphoneLine } from '@remixicon/vue';
import SettingsNav from '../../../components/profile/SettingsNav.vue';
import AlertBox from '../../../components/ui/AlertBox.vue';
import PageHeader from '../../../components/ui/PageHeader.vue';
import { usePush } from '../../../composables/usePush';
import { useToast } from '../../../composables/useToast';
import UserLayout from '../../../layouts/UserLayout.vue';
import { api, errorMessage, getData, USER } from '../../../services/api';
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

// What to get, and where: per category Off / In-app / In-app + phone, plus quiet hours for the phone.
type Channel = 'off' | 'app' | 'push';
interface Category { key: string; label: string; hint: string }
interface Prefs { channels: Record<string, Channel>; quiet_start: string | null; quiet_end: string | null; weekly_digest: boolean; categories: Category[]; timezone: string }
const prefs = ref<Prefs | null>(null);
const prefsError = ref<string | null>(null);
const quietOn = ref(false);
const quiet = ref({ start: '22:00', end: '07:00' });
const savingPrefs = ref(false);
const channelOptions: { value: Channel; label: string }[] = [
    { value: 'off', label: 'Off' },
    { value: 'app', label: 'In-app' },
    { value: 'push', label: 'In-app + phone' },
];

onMounted(async () => {
    try {
        prefs.value = await getData<Prefs>(`${USER}/notification-preferences`);
        quietOn.value = Boolean(prefs.value.quiet_start && prefs.value.quiet_end);
        if (quietOn.value) quiet.value = { start: prefs.value.quiet_start!, end: prefs.value.quiet_end! };
    } catch (caught) {
        prefsError.value = errorMessage(caught);
    }
});

async function savePrefs(message = 'Saved.'): Promise<void> {
    if (!prefs.value) return;
    savingPrefs.value = true;
    try {
        const saved = await api.put<{ data: Prefs }>(`${USER}/notification-preferences`, {
            channels: prefs.value.channels,
            quiet_start: quietOn.value ? quiet.value.start : null,
            quiet_end: quietOn.value ? quiet.value.end : null,
            weekly_digest: prefs.value.weekly_digest,
        });
        prefs.value = saved.data;
        toast.success(message);
    } catch (caught) {
        toast.error(errorMessage(caught));
    } finally {
        savingPrefs.value = false;
    }
}

function setChannel(key: string, value: Channel): void {
    if (!prefs.value || prefs.value.channels[key] === value) return;
    prefs.value.channels[key] = value;
    void savePrefs();
}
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

        <section class="card mb-6" aria-labelledby="what-title">
            <div class="border-b border-stone-100 px-5 py-4">
                <h2 id="what-title" class="section-title">What you get notified about</h2>
                <p class="muted mt-1">"In-app" shows it under the bell. "In-app + phone" also sends it to the browsers and phones above.</p>
            </div>
            <div v-if="!prefs && !prefsError" class="space-y-3 p-5" aria-hidden="true"><div v-for="i in 4" :key="i" class="skeleton h-10 w-full rounded-xl" /></div>
            <p v-else-if="prefsError" class="p-5 text-sm text-rose-700">{{ prefsError }}</p>
            <ul v-else class="divide-y divide-stone-100">
                <li v-for="c in prefs!.categories" :key="c.key" class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium text-stone-900">{{ c.label }}</p>
                        <p class="text-xs leading-5 text-stone-500">{{ c.hint }}</p>
                    </div>
                    <div class="tabs w-fit shrink-0" role="radiogroup" :aria-label="c.label">
                        <button v-for="o in channelOptions" :key="o.value" type="button" role="radio" class="tab text-xs"
                            :class="{ 'tab-active': prefs!.channels[c.key] === o.value }" :aria-checked="prefs!.channels[c.key] === o.value"
                            :disabled="savingPrefs" @click="setChannel(c.key, o.value)">{{ o.label }}</button>
                    </div>
                </li>
                <li class="flex items-start gap-3 bg-stone-50/60 px-5 py-4">
                    <RiLock2Line class="mt-0.5 size-4 shrink-0 text-stone-500" aria-hidden="true" />
                    <p class="text-xs leading-5 text-stone-500"><span class="font-medium text-stone-700">Always on:</span> cancelled plans, being removed from a plan, identity and report decisions. These matter too much to miss.</p>
                </li>
            </ul>
        </section>

        <section v-if="prefs" class="card card-body mb-6" aria-labelledby="quiet-title">
            <div class="flex items-start gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-indigo-50 text-indigo-700"><RiMoonClearLine class="size-5" aria-hidden="true" /></span>
                <div class="min-w-0 flex-1">
                    <h2 id="quiet-title" class="section-title">Quiet hours</h2>
                    <p class="muted mt-1">No phone notifications during these hours ({{ prefs.timezone.replace('_', ' ') }} time). Everything still appears under the bell.</p>
                    <label class="mt-4 inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-stone-700">
                        <input v-model="quietOn" type="checkbox" class="checkbox" @change="savePrefs(quietOn ? 'Quiet hours on.' : 'Quiet hours off.')" /> Pause phone notifications at night
                    </label>
                    <div v-if="quietOn" class="mt-3 flex flex-wrap items-end gap-3">
                        <label class="text-xs font-medium text-stone-600">From<input v-model="quiet.start" type="time" class="input mt-1 w-32" @change="savePrefs('Quiet hours saved.')" /></label>
                        <label class="text-xs font-medium text-stone-600">Until<input v-model="quiet.end" type="time" class="input mt-1 w-32" @change="savePrefs('Quiet hours saved.')" /></label>
                    </div>
                </div>
            </div>
        </section>

        <section v-if="prefs" class="card card-body mb-6" aria-labelledby="digest-title">
            <div class="flex items-start gap-4">
                <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-amber-50 text-amber-700"><RiMailLine class="size-5" aria-hidden="true" /></span>
                <div class="min-w-0 flex-1">
                    <h2 id="digest-title" class="section-title">Weekly email</h2>
                    <p class="muted mt-1">One email on Sunday morning: your plans and rides for the week, requests waiting for you, and a few plans you might like. Nothing is sent in a week with nothing to tell.</p>
                    <label class="mt-4 inline-flex cursor-pointer items-center gap-2 text-sm font-medium text-stone-700">
                        <input v-model="prefs.weekly_digest" type="checkbox" class="checkbox" :disabled="savingPrefs" @change="savePrefs(prefs.weekly_digest ? 'Weekly email on.' : 'Weekly email off.')" /> Send me the weekly email
                    </label>
                </div>
            </div>
        </section>

        <section v-if="push.devices.value.length" class="card mb-6">
            <h2 class="section-title border-b border-stone-100 px-5 py-4">Devices with notifications on</h2>
            <ul class="divide-y divide-stone-100">
                <li v-for="device in push.devices.value" :key="device.id" class="flex items-center gap-3 px-5 py-3.5">
                    <component :is="isPhone(device.label) ? RiSmartphoneLine : RiComputerLine" class="size-5 shrink-0 text-stone-500" aria-hidden="true" />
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
