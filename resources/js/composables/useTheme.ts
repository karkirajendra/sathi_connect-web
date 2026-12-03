import { ref } from 'vue';

export type ThemeChoice = 'light' | 'dark' | 'system';

/*
 * Member-portal colour theme. The choice is kept in this browser only
 * (localStorage; nothing is sent to the server). "system" follows the
 * device setting. The public website always stays light, so the class is
 * applied only while the portal layout is mounted. app.blade.php applies it
 * before first paint to avoid a white flash.
 */
const KEY = 'sathi:theme';
const choice = ref<ThemeChoice>(read());
/** Whether the portal is currently dark (reactive; follows the device in "system"). */
const dark = ref(false);
const media = typeof window !== 'undefined' ? window.matchMedia('(prefers-color-scheme: dark)') : null;
let active = false;

function read(): ThemeChoice {
    try {
        const stored = localStorage.getItem(KEY);
        return stored === 'light' || stored === 'dark' ? stored : 'system';
    } catch {
        return 'system';
    }
}

function isDark(): boolean {
    return choice.value === 'dark' || (choice.value === 'system' && Boolean(media?.matches));
}

function apply(): void {
    dark.value = isDark();
    document.documentElement.classList.toggle('dark', active && dark.value);
}

media?.addEventListener('change', apply);

export function useTheme() {
    return {
        choice,
        dark,
        set(next: ThemeChoice): void {
            choice.value = next;
            try {
                if (next === 'system') localStorage.removeItem(KEY);
                else localStorage.setItem(KEY, next);
            } catch { /* private mode: still applies for this visit */ }
            apply();
        },
        /** Portal layout mounted / unmounted. */
        activate(on: boolean): void {
            active = on;
            apply();
        },
    };
}
