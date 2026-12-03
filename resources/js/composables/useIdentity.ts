import { usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { getData, USER } from '../services/api';
import type { IdentityState, SharedProps } from '../types/domain';

/*
 * One shared copy of "has staff approved this member's identity documents?".
 * Seeded from the shared Inertia props, then confirmed from the API (props can
 * be stale when approval happened in another tab). Until a member is verified,
 * hosting, joining, rides, Find Sathi, connections and messages are hidden;
 * the server enforces the same rule (`page:identity`, `user.identity`).
 */
const verified = ref(false);
const pending = ref(false);
const ready = ref(false);
let seeded = false;
let request: Promise<boolean> | null = null;

function seed(): void {
    if (seeded) return;
    seeded = true;
    const user = usePage<SharedProps>().props.currentUser;
    verified.value = user?.identityVerified ?? false;
    pending.value = user?.identityPending ?? false;
    ready.value = Boolean(user); // props are good enough to render; refresh() corrects them
}

function refresh(force = false): Promise<boolean> {
    if (request && !force) return request;
    request = getData<IdentityState>(`${USER}/identity-verification`).then((status) => {
        verified.value = status.verified;
        pending.value = !status.verified && status.latest?.status === 'pending';
        return status.verified;
    }).catch(() => verified.value).finally(() => {
        ready.value = true;
    });
    return request;
}

export function useIdentity() {
    seed();
    return { verified, pending, ready, refresh };
}
