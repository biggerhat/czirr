import { toast } from '@/composables/useToast';
import { enqueue } from '@/lib/offlineQueue';

type ApiOptions = {
    /** Shown as a toast when the request succeeds ("Deleted", "Saved"). */
    toast?: string;
    /** Suppress the automatic failure toast (when the caller shows its own message). */
    quiet?: boolean;
};

const FAILURE_MESSAGES: Record<number, string> = {
    0: "Couldn't reach the server. Check your connection and try again.",
    403: "You don't have permission to do that.",
    419: 'Your session expired — refresh the page and try again.',
    429: 'Slow down a little — too many requests. Try again in a moment.',
};

export async function api<T = unknown>(
    method: 'POST' | 'PUT' | 'PATCH' | 'DELETE',
    url: string,
    body?: unknown,
    options: ApiOptions = {},
): Promise<{
    ok: boolean;
    status: number;
    data: T | null;
    message?: string;
    /** True when there was no connection and the request was kept on this device to send later. */
    queued?: boolean;
}> {
    let res: Response;
    try {
        res = await fetch(url, {
            method,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(
                    document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
                ),
            },
            body: body === undefined ? undefined : JSON.stringify(body),
        });
    } catch {
        // No connection: a few "jot it down" creations wait on the device and sync later.
        if (enqueue(method, url, body)) {
            toast.info(
                "No signal — saved on this device. It will send when you're back online.",
            );

            return { ok: true, status: 202, data: null, queued: true };
        }
        if (!options.quiet) toast.error(FAILURE_MESSAGES[0]);

        return {
            ok: false,
            status: 0,
            data: null,
            message: FAILURE_MESSAGES[0],
        };
    }

    const data = res.status === 204 ? null : await res.json().catch(() => null);

    if (res.ok) {
        if (options.toast) toast.success(options.toast);
    } else if (!options.quiet) {
        // Validation errors (422) are shown inline by the form; everything else the user
        // can't otherwise see, so say so.
        const generic =
            res.status >= 500
                ? 'Something went wrong on our end. Please try again.'
                : null;
        const message = FAILURE_MESSAGES[res.status] ?? generic;
        if (message) toast.error(message);
    }

    return {
        ok: res.ok,
        status: res.status,
        data: res.ok ? (data as T) : null,
        message: res.ok ? undefined : data?.message,
    };
}
