import { computed, ref } from 'vue';
import { api, getData, USER } from '../services/api';

/*
 * Browser push for this device. The member turns it on per browser; the
 * server only stores the browser's subscription (see PushSubscriptionController).
 * Needs HTTPS (or localhost), a service worker and the Notification API.
 */
export interface PushDevice { id: number; label: string; created_at: string | null; last_used_at: string | null }
interface PushConfig { enabled: boolean; public_key: string | null; devices: PushDevice[] }

type PushState = 'unsupported' | 'insecure' | 'server-off' | 'denied' | 'off' | 'on';

const state = ref<PushState>('off');
const devices = ref<PushDevice[]>([]);
const busy = ref(false);
const loaded = ref(false);
let publicKey: string | null = null;

const supported = (): boolean => typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

function keyToBytes(base64url: string): Uint8Array<ArrayBuffer> {
    const padded = (base64url + '='.repeat((4 - (base64url.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(padded);
    const bytes = new Uint8Array(new ArrayBuffer(raw.length));
    for (let i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i);
    return bytes;
}

async function registration(): Promise<ServiceWorkerRegistration> {
    // Production registers /sw.js on load; in development register it on demand.
    return (await navigator.serviceWorker.getRegistration('/')) ?? navigator.serviceWorker.register('/sw.js', { scope: '/' });
}

async function refresh(): Promise<void> {
    if (!supported()) { state.value = 'unsupported'; loaded.value = true; return; }
    if (!window.isSecureContext) { state.value = 'insecure'; loaded.value = true; return; }
    try {
        const config = await getData<PushConfig>(`${USER}/push`);
        publicKey = config.public_key;
        devices.value = config.devices;
        if (!config.enabled || !publicKey) state.value = 'server-off';
        else if (Notification.permission === 'denied') state.value = 'denied';
        else {
            const existing = await (await navigator.serviceWorker.getRegistration('/'))?.pushManager.getSubscription();
            state.value = existing && Notification.permission === 'granted' ? 'on' : 'off';
        }
    } catch {
        state.value = 'server-off';
    } finally {
        loaded.value = true;
    }
}

async function enable(): Promise<void> {
    if (!publicKey || busy.value) return;
    busy.value = true;
    try {
        const permission = await Notification.requestPermission();
        if (permission !== 'granted') { state.value = permission === 'denied' ? 'denied' : 'off'; return; }
        const reg = await registration();
        await navigator.serviceWorker.ready;
        const subscription = (await reg.pushManager.getSubscription())
            ?? await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyToBytes(publicKey) });
        const json = subscription.toJSON();
        await api.post(`${USER}/push/subscriptions`, { endpoint: json.endpoint, keys: json.keys, content_encoding: 'aes128gcm' });
        state.value = 'on';
        await refresh();
    } finally {
        busy.value = false;
    }
}

async function disable(): Promise<void> {
    if (busy.value) return;
    busy.value = true;
    try {
        const subscription = await (await navigator.serviceWorker.getRegistration('/'))?.pushManager.getSubscription();
        if (subscription) {
            await api.post(`${USER}/push/subscriptions/remove`, { endpoint: subscription.endpoint }).catch(() => undefined);
            await subscription.unsubscribe();
        }
        state.value = 'off';
        await refresh();
    } finally {
        busy.value = false;
    }
}

async function removeDevice(id: number): Promise<void> {
    await api.delete(`${USER}/push/devices/${id}`);
    await refresh();
}

async function sendTest(): Promise<number> {
    const result = await api.post<{ data: { sent: number } }>(`${USER}/push/test`);
    return result.data.sent;
}

/** `lazy`: don't ask the server until `refresh()` is called (e.g. the bell dropdown opens). */
export function usePush(options: { lazy?: boolean } = {}) {
    if (!loaded.value && !options.lazy) void refresh();
    return {
        state,
        devices,
        busy,
        loaded,
        canEnable: computed(() => state.value === 'off'),
        refresh,
        enable,
        disable,
        removeDevice,
        sendTest,
    };
}
