import { afterEach, describe, expect, it, vi } from 'vitest';
import { postData, putData } from '../../resources/js/services/api';

describe('api data helpers', () => {
    afterEach(() => vi.unstubAllGlobals());

    // Regression: a 204 success (e.g. changing the password) used to throw a
    // TypeError, so the page reported an error and members retried with a
    // password that had already been replaced.
    it('treats 204 No Content as success', async () => {
        vi.stubGlobal('fetch', vi.fn(async () => new Response(null, { status: 204 })));
        await expect(putData('/api/v1/user/auth/password', { password: 'x' })).resolves.toBeUndefined();
        await expect(postData('/api/v1/user/blocks', { user_id: 1 })).resolves.toBeUndefined();
    });

    it('still unwraps the {data} envelope', async () => {
        vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ data: { id: 7 } }), { status: 200, headers: { 'Content-Type': 'application/json' } })));
        await expect(putData<{ id: number }>('/api/v1/user/profile', {})).resolves.toEqual({ id: 7 });
    });
});
