import axios, { AxiosError } from 'axios';

/** Axios instance for the Laravel API. Auth is the Sanctum session cookie; no tokens live in JS. */
export const api = axios.create({
    baseURL: '/api',
    withCredentials: true,
    withXSRFToken: true,
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
});

export async function ensureCsrfCookie() {
    await axios.get('/sanctum/csrf-cookie', { withCredentials: true });
}

api.interceptors.response.use(
    (r) => r,
    (error: AxiosError) => {
        if (error.response?.status === 401 && !error.config?.url?.includes('auth/me')) {
            window.dispatchEvent(new CustomEvent('auth:expired'));
        }
        return Promise.reject(error);
    },
);

export type ValidationErrors = Record<string, string[]>;

export function errorMessage(error: unknown, fallback = 'Something went wrong.'): string {
    if (error instanceof AxiosError) {
        const data = error.response?.data as { message?: string } | undefined;
        if (error.response?.status === 419) return 'Your session expired. Please reload the page.';
        return data?.message ?? error.message ?? fallback;
    }
    return fallback;
}

export function validationErrors(error: unknown): ValidationErrors {
    if (error instanceof AxiosError && error.response?.status === 422) {
        return (error.response.data as { errors?: ValidationErrors }).errors ?? {};
    }
    return {};
}

/** Trigger a file download from an authenticated GET endpoint. */
export async function download(url: string, params: Record<string, unknown> = {}) {
    const res = await api.get(url, { params, responseType: 'blob' });
    const disposition = String(res.headers['content-disposition'] ?? '');
    const match = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition);
    const name = match ? decodeURIComponent(match[1]) : 'download';
    const href = URL.createObjectURL(res.data as Blob);
    const a = document.createElement('a');
    a.href = href;
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(href), 1000);
}

/** Drop empty values so they are not sent as query params. */
export function clean<T extends Record<string, unknown>>(params: T): Partial<T> {
    return Object.fromEntries(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined)) as Partial<T>;
}
