import { afterEach, describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import { setLocale, t } from '../../resources/js/i18n';
import ne from '../../resources/js/i18n/ne';
import LanguageSwitch from '../../resources/js/components/ui/LanguageSwitch.vue';

describe('interface language', () => {
    afterEach(() => setLocale('en'));

    it('is English by default and translates to Nepali when chosen', () => {
        expect(t('Messages')).toBe('Messages');
        setLocale('ne');
        expect(t('Messages')).toBe('सन्देशहरू');
        expect(document.documentElement.lang).toBe('ne');
        expect(localStorage.getItem('sathi:locale')).toBe('ne');
    });

    it('falls back to English for phrases without a translation', () => {
        setLocale('ne');
        expect(t('Some brand new phrase')).toBe('Some brand new phrase');
    });

    it('fills placeholders', () => {
        expect(t('Hello {name}', { name: 'Asha' })).toBe('Hello Asha');
    });

    it('has no empty or untrimmed Nepali entries', () => {
        for (const [en, np] of Object.entries(ne)) {
            expect(np.trim(), en).not.toBe('');
            expect(np, en).toBe(np.trim());
        }
    });

    it('switches with an accessible radio group', async () => {
        const wrapper = mount(LanguageSwitch);
        const radios = wrapper.findAll('[role="radio"]');
        expect(radios.map((r) => r.attributes('aria-checked'))).toEqual(['true', 'false']);
        expect(radios[1].attributes('lang')).toBe('ne');
        await radios[1].trigger('click');
        expect(wrapper.findAll('[role="radio"]').map((r) => r.attributes('aria-checked'))).toEqual(['false', 'true']);
        expect(wrapper.get('[role="radiogroup"]').attributes('aria-label')).toBe('भाषा');
    });
});
