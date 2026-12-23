import { reactive } from 'vue';

/**
 * Capture without signal. A few "jot it down" requests (a memory, a visit) are kept on the device
 * when the network is down and sent when it comes back. Only creations are queued — editing and
 * deleting need the server's current state, so they fail loudly as before.
 */
export type QueuedRequest = {
    id: string;
    /** Old entries (before this field existed) were all POSTs. */
    method?: 'POST' | 'PATCH';
    url: string;
    body: unknown;
    label: string;
    at: number;
};

const KEY = 'offline-queue-v1';
const MAX = 50;

/**
 * Method + URL → what the user would call it. Creations are always safe to replay. The two "tick" entries are
 * only queued with an explicit end state in the body (`is_completed` / `completed`), so sending one twice
 * cannot undo it.
 */
const QUEUEABLE: [string, RegExp, string][] = [
    ['POST', /^\/memories$/, 'memory'],
    ['POST', /^\/places\/\d+\/visits$/, 'visit'],
    ['POST', /^\/lists\/\d+\/items$/, 'list item'],
    ['PATCH', /^\/list-items\/\d+\/toggle$/, 'tick'],
    ['POST', /^\/chore-completions\/toggle$/, 'chore'],
    ['POST', /^\/pets\/\d+\/logs$/, 'pet note'],
];

const STATE_KEYS: Record<string, string> = {
    tick: 'is_completed',
    chore: 'completed',
};

function load(): QueuedRequest[] {
    try {
        const raw = JSON.parse(localStorage.getItem(KEY) ?? '[]');

        return Array.isArray(raw) ? raw : [];
    } catch {
        return [];
    }
}

export const queue = reactive<{ items: QueuedRequest[]; syncing: boolean }>({
    items: load(),
    syncing: false,
});

function persist() {
    try {
        localStorage.setItem(KEY, JSON.stringify(queue.items));
    } catch {
        /* storage full or unavailable — the in-memory queue still works this session */
    }
}

export function queueLabel(
    method: string,
    url: string,
    body?: unknown,
): string | null {
    const label =
        QUEUEABLE.find(([m, re]) => m === method && re.test(url))?.[2] ?? null;
    const key = label ? STATE_KEYS[label] : undefined;
    if (key && !(body && typeof body === 'object' && key in body)) return null;

    return label;
}

/** Keep a request for later. Returns false when it can't be queued (unsupported URL, queue full). */
export function enqueue(method: string, url: string, body: unknown): boolean {
    const label = queueLabel(method, url, body);
    if (!label || queue.items.length >= MAX) return false;
    queue.items.push({
        id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
        method: method as 'POST' | 'PATCH',
        url,
        body,
        label,
        at: Date.now(),
    });
    persist();

    return true;
}

function xsrf(): string {
    return decodeURIComponent(
        document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
    );
}

/** Statuses that mean "try again later" rather than "this entry will never be accepted". */
const RETRY = new Set([0, 408, 419, 429, 500, 502, 503, 504]);

export type FlushResult = { sent: number; dropped: number; left: number };

/** Send what is waiting, oldest first; stops at the first failure that deserves a retry. */
export async function flush(): Promise<FlushResult> {
    const result: FlushResult = {
        sent: 0,
        dropped: 0,
        left: queue.items.length,
    };
    if (queue.syncing || !queue.items.length) return result;
    queue.syncing = true;
    try {
        while (queue.items.length) {
            const item = queue.items[0];
            let status = 0;
            try {
                const res = await fetch(item.url, {
                    method: item.method ?? 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-XSRF-TOKEN': xsrf(),
                    },
                    body: JSON.stringify(item.body),
                });
                status = res.status;
            } catch {
                status = 0;
            }

            if (RETRY.has(status) || status >= 500) break;
            queue.items.shift();
            persist();
            if (status >= 200 && status < 300) result.sent++;
            else result.dropped++; // e.g. 422/403/404: it will never be accepted
        }
    } finally {
        queue.syncing = false;
    }
    result.left = queue.items.length;

    return result;
}
