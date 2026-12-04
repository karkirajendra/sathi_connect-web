import { readonly, ref } from 'vue';
import ne from './ne';

/*
 * Interface language: English or Nepali. English text is the key (gettext
 * style), so any phrase without a Nepali entry simply stays in English — a
 * screen is never blank or broken by a missing translation. What members write
 * (plan titles, messages) is never translated; only the interface is.
 * The choice is kept in this browser only.
 */
export type Locale = 'en' | 'ne';
export const LOCALES: { value: Locale; label: string }[] = [
    { value: 'en', label: 'English' },
    { value: 'ne', label: 'नेपाली' },
];

const STORAGE_KEY = 'sathi:locale';
const dictionaries: Record<Locale, Record<string, string>> = { en: {}, ne };

/**
 * The Nepali/English switch is hidden for now (commented out in PublicLayout
 * and UserLayout), so everyone sees English, even if they picked Nepali
 * earlier. Set to true and uncomment the switch to bring it back.
 */
export const LANGUAGE_SWITCH_ENABLED = false;

function initial(): Locale {
    if (!LANGUAGE_SWITCH_ENABLED) return 'en';
    try {
        return localStorage.getItem(STORAGE_KEY) === 'ne' ? 'ne' : 'en';
    } catch {
        return 'en';
    }
}

const current = ref<Locale>(typeof window === 'undefined' ? 'en' : initial());
if (typeof document !== 'undefined') document.documentElement.lang = current.value;

export const locale = readonly(current);

export function setLocale(value: Locale): void {
    current.value = value;
    document.documentElement.lang = value;
    try { localStorage.setItem(STORAGE_KEY, value); } catch { /* private mode: keep it for this visit */ }
}

/** Translate an English interface phrase; `{name}` placeholders are filled from `params`. */
export function t(text: string, params?: Record<string, string | number>): string {
    const out = dictionaries[current.value][text] ?? text;
    return params ? out.replace(/\{(\w+)\}/g, (m, k: string) => (k in params ? String(params[k]) : m)) : out;
}

export function useI18n() {
    return { t, locale, setLocale, LOCALES };
}
