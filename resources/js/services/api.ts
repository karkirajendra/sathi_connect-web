/**
 * Same-origin JSON client for /api/v1/public and /api/v1/user.
 *
 * - Session cookie auth only; nothing is stored in localStorage.
 * - CSRF: Laravel's XSRF-TOKEN cookie is read at request time (it rotates on
 *   login/logout), with the page's meta token as a fallback.
 * - Errors are normalised to ApiError {status, code, message, errors}.
 */

export interface Paginated<T> {
    data: T[];
    meta?: { current_page: number; last_page: number; per_page: number; total: number; [key: string]: unknown };
}

export class ApiError extends Error {
    constructor(
        message: string,
        public readonly status: number,
        public readonly code: string,
        public readonly errors: Record<string, string[]> = {},
    ) {
        super(message);
        this.name = 'ApiError';
    }

    /** First validation message for a field, if any. */
    field(name: string): string | undefined {
        return this.errors[name]?.[0];
    }
}

type Query = Record<string, string | number | boolean | null | undefined | (string | number)[]>;

interface RequestOptions {
    query?: Query;
    body?: unknown;
    signal?: AbortSignal;
}

let sessionLostHandler: ((error: ApiError) => void) | null = null;
let identityRequiredHandler: ((error: ApiError) => void) | null = null;

/** Called for 403 IDENTITY_VERIFICATION_REQUIRED (participation before staff approval). */
export function onIdentityRequired(handler: (error: ApiError) => void): void {
    identityRequiredHandler = handler;
}

/** Called once for 401s outside the auth endpoints (session expired/revoked). */
export function onSessionLost(handler: (error: ApiError) => void): void {
    sessionLostHandler = handler;
}

function xsrfToken(): string | undefined {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    if (match) return decodeURIComponent(match[1]);

    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content;
}

function buildUrl(path: string, query?: Query): string {
    const url = new URL(path, window.location.origin);
    for (const [key, value] of Object.entries(query ?? {})) {
        if (Array.isArray(value)) value.forEach((item) => url.searchParams.append(`${key}[]`, String(item)));
        else if (value !== undefined && value !== null && value !== '') url.searchParams.set(key, String(value));
    }

    return url.pathname + url.search;
}

async function request<T>(method: string, path: string, options: RequestOptions = {}): Promise<T> {
    const headers = new Headers({ Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' });
    let body: BodyInit | undefined;

    if (options.body instanceof FormData) {
        body = options.body;
    } else if (options.body !== undefined) {
        headers.set('Content-Type', 'application/json');
        body = JSON.stringify(options.body);
    }

    if (method !== 'GET') {
        const token = xsrfToken();
        if (token) headers.set(document.cookie.includes('XSRF-TOKEN=') ? 'X-XSRF-TOKEN' : 'X-CSRF-TOKEN', token);
    }

    let response: Response;
    try {
        response = await fetch(buildUrl(path, options.query), {
            method,
            headers,
            body,
            credentials: 'same-origin',
            signal: options.signal,
        });
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') throw error;
        throw new ApiError('Network unavailable. Check your connection and try again.', 0, 'NETWORK_ERROR');
    }

    if (response.status === 204) return undefined as T;

    const payload = (await response.json().catch(() => null)) as
        | { message?: string; code?: string; errors?: Record<string, string[]> }
        | null;

    if (!response.ok) {
        const error = new ApiError(
            payload?.message ?? 'That request could not be completed.',
            response.status,
            payload?.code ?? `HTTP_${response.status}`,
            payload?.errors ?? {},
        );

        if (response.status === 401 && !path.includes('/auth/')) sessionLostHandler?.(error);
        if (response.status === 403 && error.code === 'IDENTITY_VERIFICATION_REQUIRED') identityRequiredHandler?.(error);
        // Staff gave this member a temporary password: everything else waits until they choose their own.
        if (response.status === 403 && error.code === 'PASSWORD_CHANGE_REQUIRED' && window.location.pathname !== '/app/settings/security') {
            window.location.assign('/app/settings/security?password=required');
        }

        throw error;
    }

    return payload as T;
}

export const api = {
    get: <T>(path: string, query?: Query, signal?: AbortSignal) => request<T>('GET', path, { query, signal }),
    post: <T>(path: string, body?: unknown) => request<T>('POST', path, { body }),
    put: <T>(path: string, body?: unknown) => request<T>('PUT', path, { body }),
    patch: <T>(path: string, body?: unknown) => request<T>('PATCH', path, { body }),
    delete: <T>(path: string) => request<T>('DELETE', path),
};

/**
 * `{data: T}` envelope unwrapping helpers. A 204 No Content success has no
 * envelope (the request resolves to undefined), so unwrap with `?.` rather
 * than turning a successful save into a TypeError.
 */
export const getData = async <T>(path: string, query?: Query): Promise<T> => (await api.get<{ data: T } | undefined>(path, query))?.data as T;
export const postData = async <T>(path: string, body?: unknown): Promise<T> => (await api.post<{ data: T } | undefined>(path, body))?.data as T;
export const patchData = async <T>(path: string, body?: unknown): Promise<T> => (await api.patch<{ data: T } | undefined>(path, body))?.data as T;
export const putData = async <T>(path: string, body?: unknown): Promise<T> => (await api.put<{ data: T } | undefined>(path, body))?.data as T;

export const USER = '/api/v1/user';
export const PUBLIC = '/api/v1/public';

export function errorMessage(error: unknown): string {
    if (error instanceof ApiError) return error.message;

    return 'Something went wrong. Please try again.';
}
