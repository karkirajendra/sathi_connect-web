import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

// The component talks to the API through this module only.
const getData = vi.fn();
const post = vi.fn();
const patch = vi.fn();
vi.mock('../../../resources/js/services/api', () => ({
    USER: '/api/v1/user',
    getData: (...a: unknown[]) => getData(...a),
    api: { post: (...a: unknown[]) => post(...a), patch: (...a: unknown[]) => patch(...a) },
    errorMessage: (e: unknown) => String(e),
}));

import PlanPolls from '../../../resources/js/components/activity/PlanPolls.vue';

const poll = (over: Record<string, unknown> = {}) => ({
    id: 3, question: 'Which date works?', multiple: true, closed: false, can_close: true, voters: 1, created_at: null,
    options: [
        { id: 10, label: 'Sat', starts_at: '2026-12-12T00:15:00Z', votes: 1, voters: ['Asha T.'], mine: true },
        { id: 11, label: 'Sun', starts_at: '2026-12-13T00:15:00Z', votes: 0, voters: [], mine: false },
    ],
    ...over,
});

const mountPolls = (props: Record<string, unknown> = {}) => mount(PlanPolls, {
    props: { activityId: 5, canCreate: true, isHost: false, durationMinutes: 360, canReschedule: true, ...props },
    global: { stubs: { Modal: true } },
});

describe('PlanPolls', () => {
    beforeEach(() => { getData.mockReset(); post.mockReset(); patch.mockReset(); });

    it('adds to my choices on a multi-choice poll', async () => {
        getData.mockResolvedValue([poll()]);
        post.mockResolvedValue({ data: [poll()] });
        const wrapper = mountPolls();
        await flushPromises();

        await wrapper.findAll('[role="checkbox"]')[1].trigger('click');
        expect(post).toHaveBeenCalledWith('/api/v1/user/activities/5/polls/3/vote', { option_ids: [10, 11] });
    });

    it('replaces my choice on a single-choice poll, and un-votes on a second click', async () => {
        getData.mockResolvedValue([poll({ multiple: false })]);
        post.mockResolvedValue({ data: [poll({ multiple: false })] });
        const wrapper = mountPolls();
        await flushPromises();

        const radios = wrapper.findAll('[role="radio"]');
        await radios[1].trigger('click');
        expect(post).toHaveBeenLastCalledWith('/api/v1/user/activities/5/polls/3/vote', { option_ids: [11] });
        await flushPromises();
        await wrapper.findAll('[role="radio"]')[0].trigger('click');
        expect(post).toHaveBeenLastCalledWith('/api/v1/user/activities/5/polls/3/vote', { option_ids: [] });
    });

    it('does not vote on a closed poll', async () => {
        getData.mockResolvedValue([poll({ closed: true })]);
        const wrapper = mountPolls();
        await flushPromises();
        await wrapper.findAll('[role="checkbox"]')[1].trigger('click');
        expect(post).not.toHaveBeenCalled();
    });

    it('lets the host move the plan to the leading date, keeping its length', async () => {
        getData.mockResolvedValue([poll()]);
        patch.mockResolvedValue({});
        const wrapper = mountPolls({ isHost: true });
        await flushPromises();

        const use = wrapper.findAll('button').find((b) => b.text().includes('Use this date'));
        expect(use).toBeDefined();
        await use!.trigger('click');
        await flushPromises();
        expect(patch).toHaveBeenCalledWith('/api/v1/user/activities/5', { starts_at: '2026-12-12T00:15:00.000Z', ends_at: '2026-12-12T06:15:00.000Z' });
        expect(wrapper.emitted('rescheduled')).toHaveLength(1);
    });

    it('hides the "use this date" link from members and the card when nothing can be asked', async () => {
        getData.mockResolvedValue([poll()]);
        const member = mountPolls();
        await flushPromises();
        expect(member.text()).not.toContain('Use this date');

        getData.mockResolvedValue([]);
        const ended = mountPolls({ canCreate: false });
        await flushPromises();
        expect(ended.find('section').exists()).toBe(false);
    });
});
