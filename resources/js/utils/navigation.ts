/**
 * Post-login destination from `?redirect=`. Only same-site paths are allowed
 * (no scheme, no protocol-relative `//host`, no backslashes) so the parameter
 * can never become an open redirect.
 */
export function safeRedirect(fallback = '/app/dashboard'): string {
    const raw = new URLSearchParams(window.location.search).get('redirect');
    if (!raw || !raw.startsWith('/') || raw.startsWith('//') || raw.includes('\\')) return fallback;

    try {
        const url = new URL(raw, window.location.origin);
        if (url.origin !== window.location.origin) return fallback;
        if (url.pathname === '/login' || url.pathname === '/register' || url.pathname.startsWith('/mfa')) return fallback;

        return url.pathname + url.search + url.hash;
    } catch {
        return fallback;
    }
}

export function queryParam(name: string): string | null {
    return new URLSearchParams(window.location.search).get(name);
}

/** Full navigation: used after auth changes so the page, CSRF token and shared props are fresh. */
export function hardVisit(path: string): void {
    window.location.assign(path);
}
