import { afterEach, describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import Modal from '../../../resources/js/components/ui/Modal.vue';

const tab = (shift = false) => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', shiftKey: shift, bubbles: true, cancelable: true }));

describe('Modal', () => {
    afterEach(() => { document.body.innerHTML = ''; });

    function setup() {
        const opener = document.createElement('button');
        opener.textContent = 'Open';
        document.body.appendChild(opener);
        opener.focus();
        const wrapper = mount(Modal, {
            props: { open: false, title: 'Repeat this plan' },
            slots: { default: '<input id="first" />', footer: '<button id="last">Save</button>' },
            attachTo: document.body,
        });
        return { opener, wrapper };
    }

    it('is a labelled dialog that focuses its first field and returns focus on close', async () => {
        const { opener, wrapper } = setup();
        await wrapper.setProps({ open: true });
        await nextTick();
        const dialog = document.querySelector('[role="dialog"]')!;
        expect(dialog.getAttribute('aria-modal')).toBe('true');
        expect(document.getElementById(dialog.getAttribute('aria-labelledby')!)?.textContent).toBe('Repeat this plan');
        expect(document.activeElement?.id).toBe('first');

        await wrapper.setProps({ open: false });
        await nextTick();
        expect(document.activeElement).toBe(opener);
        wrapper.unmount();
    });

    it('keeps Tab inside the dialog and closes on Escape', async () => {
        const { wrapper } = setup();
        await wrapper.setProps({ open: true });
        await nextTick();

        (document.getElementById('last') as HTMLElement).focus();
        tab();
        expect(document.activeElement?.getAttribute('aria-label')).toBe('Close'); // wraps to the first control
        tab(true);
        expect(document.activeElement?.id).toBe('last'); // and back

        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        expect(wrapper.emitted('close')).toHaveLength(1);
        wrapper.unmount();
    });
});
