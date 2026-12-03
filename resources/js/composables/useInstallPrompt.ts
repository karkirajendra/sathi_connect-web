import { ref } from 'vue';

/*
 * "Install SathiConnect" — Chrome / Edge / Android fire `beforeinstallprompt`
 * when the site is installable; we keep the event and show our own button.
 * iPhone Safari has no prompt API, so there we show "Share → Add to Home Screen".
 */
interface InstallPromptEvent extends Event {
    prompt(): Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

const deferred = ref<InstallPromptEvent | null>(null);
const installed = ref(typeof window !== 'undefined' && window.matchMedia('(display-mode: standalone)').matches);
const isIos = typeof navigator !== 'undefined' && /iphone|ipad|ipod/i.test(navigator.userAgent);

if (typeof window !== 'undefined') {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferred.value = event as InstallPromptEvent;
    });
    window.addEventListener('appinstalled', () => {
        installed.value = true;
        deferred.value = null;
    });
}

export function useInstallPrompt() {
    return {
        canInstall: deferred,
        installed,
        iosHint: !installed.value && isIos,
        async install(): Promise<boolean> {
            const event = deferred.value;
            if (!event) return false;
            await event.prompt();
            const { outcome } = await event.userChoice;
            deferred.value = null;
            return outcome === 'accepted';
        },
    };
}
