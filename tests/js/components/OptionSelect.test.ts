import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import OptionSelect from '../../../resources/js/components/ui/OptionSelect.vue';

const options = [{ value: 'soon', label: 'Soonest first' }, { value: 'near', label: 'Nearest first' }];

describe('OptionSelect', () => {
    it("announces its purpose and the visible choice (WCAG 2.5.3 'label in name')", async () => {
        const wrapper = mount(OptionSelect, { props: { options, ariaLabel: 'Sort by', placeholder: 'Sort by', modelValue: 'near' } });
        const trigger = wrapper.get('button');
        expect(trigger.attributes('aria-label')).toBe('Sort by: Nearest first');
        expect(trigger.text()).toContain('Nearest first');
        expect(trigger.attributes('aria-haspopup')).toBe('listbox');
        expect(trigger.attributes('aria-expanded')).toBe('false');
    });

    it('opens a listbox and selects with the mouse', async () => {
        const wrapper = mount(OptionSelect, { props: { options, ariaLabel: 'Sort by', modelValue: '' }, attachTo: document.body });
        await wrapper.get('button').trigger('click');
        expect(wrapper.get('button').attributes('aria-expanded')).toBe('true');
        const items = wrapper.findAll('[role="listbox"] button');
        expect(items).toHaveLength(2);
        await items[1].trigger('click');
        expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['near']);
        wrapper.unmount();
    });
});
