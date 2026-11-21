import { reactive } from 'vue';
import { api } from '@/lib/api';

export interface UploadJob {
    key: number;
    name: string;
    progress: number;
    status: 'queued' | 'preparing' | 'uploading' | 'done' | 'skipped' | 'error';
    error?: string;
}

interface Target {
    method: string;
    url: string;
    headers: Record<string, string>;
}

const IMAGE = [
    'image/jpeg',
    'image/png',
    'image/gif',
    'image/webp',
    'image/heic',
    'image/heif',
    'image/avif',
];
const VIDEO = ['video/mp4', 'video/quicktime', 'video/webm', 'video/x-m4v'];
const THUMB_EDGE = 480;
const CONCURRENCY = 3;

const guessMime = (file: File): string => {
    if (file.type) return file.type;
    const ext = file.name.split('.').pop()?.toLowerCase();
    return (
        {
            heic: 'image/heic',
            heif: 'image/heif',
            mov: 'video/quicktime',
            m4v: 'video/x-m4v',
        }[ext ?? ''] ?? ''
    );
};

function canvasToBlob(canvas: HTMLCanvasElement): Promise<Blob | null> {
    return new Promise((resolve) =>
        canvas.toBlob((b) => resolve(b), 'image/jpeg', 0.82),
    );
}

function drawThumb(
    source: CanvasImageSource,
    w: number,
    h: number,
): Promise<Blob | null> {
    const scale = Math.min(1, THUMB_EDGE / Math.max(w, h));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(w * scale));
    canvas.height = Math.max(1, Math.round(h * scale));
    canvas
        .getContext('2d')
        ?.drawImage(source, 0, 0, canvas.width, canvas.height);

    return canvasToBlob(canvas);
}

interface Prepared {
    thumb: Blob | null;
    width: number | null;
    height: number | null;
    duration: number | null;
    takenAt: string;
    latitude: number | null;
    longitude: number | null;
    fingerprint: string | null;
}

async function takenAtFor(file: File): Promise<string> {
    try {
        if (/^image\/(jpeg|heic|heif)$/.test(guessMime(file))) {
            const { default: exifr } = await import('exifr');
            const exif = await exifr.parse(file, ['DateTimeOriginal']);
            if (exif?.DateTimeOriginal instanceof Date) {
                return exif.DateTimeOriginal.toISOString();
            }
        }
    } catch {
        /* fall through to the file date */
    }

    return new Date(file.lastModified || Date.now()).toISOString();
}

/** Cheap duplicate check: SHA-256 of the size plus the first and last megabyte. */
async function fingerprintFor(file: File): Promise<string | null> {
    try {
        const MB = 1024 * 1024;
        const head = await file.slice(0, MB).arrayBuffer();
        const tail =
            file.size > MB
                ? await file.slice(-MB).arrayBuffer()
                : new ArrayBuffer(0);
        const size = new TextEncoder().encode(`${file.size}:`);
        const all = new Uint8Array(
            size.length + head.byteLength + tail.byteLength,
        );
        all.set(size, 0);
        all.set(new Uint8Array(head), size.length);
        all.set(new Uint8Array(tail), size.length + head.byteLength);
        const digest = await crypto.subtle.digest('SHA-256', all);

        return Array.from(new Uint8Array(digest))
            .map((b) => b.toString(16).padStart(2, '0'))
            .join('');
    } catch {
        return null; // crypto.subtle needs https; uploads still work without the check
    }
}

async function gpsFor(
    file: File,
): Promise<{ latitude: number | null; longitude: number | null }> {
    try {
        if (/^image\/(jpeg|heic|heif)$/.test(guessMime(file))) {
            const { default: exifr } = await import('exifr');
            const gps = await exifr.gps(file);
            if (
                gps &&
                Number.isFinite(gps.latitude) &&
                Number.isFinite(gps.longitude)
            ) {
                return { latitude: gps.latitude, longitude: gps.longitude };
            }
        }
    } catch {
        /* no location */
    }

    return { latitude: null, longitude: null };
}

async function prepareImage(file: File): Promise<Partial<Prepared>> {
    try {
        const bitmap = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
        const thumb = await drawThumb(bitmap, bitmap.width, bitmap.height);
        const out = { thumb, width: bitmap.width, height: bitmap.height };
        bitmap.close();

        return out;
    } catch {
        return {}; // e.g. HEIC on a browser that can't decode it: stored without a preview
    }
}

function prepareVideo(file: File): Promise<Partial<Prepared>> {
    return new Promise((resolve) => {
        const url = URL.createObjectURL(file);
        const video = document.createElement('video');
        video.muted = true;
        video.playsInline = true;
        video.preload = 'metadata';
        const done = (r: Partial<Prepared>) => {
            URL.revokeObjectURL(url);
            video.removeAttribute('src');
            resolve(r);
        };
        const timeout = setTimeout(() => done({}), 10000);

        video.onerror = () => {
            clearTimeout(timeout);
            done({});
        };
        video.onloadedmetadata = () => {
            const duration = Number.isFinite(video.duration)
                ? Math.round(video.duration)
                : null;
            video.onseeked = async () => {
                clearTimeout(timeout);
                const w = video.videoWidth;
                const h = video.videoHeight;
                done({
                    duration,
                    width: w || null,
                    height: h || null,
                    thumb: w && h ? await drawThumb(video, w, h) : null,
                });
            };
            video.currentTime = Math.min(1, (video.duration || 2) / 2);
        };
        video.src = url;
    });
}

async function prepare(file: File): Promise<Prepared> {
    const isVideo = VIDEO.includes(guessMime(file));
    const [meta, takenAt, gps, fingerprint] = await Promise.all([
        isVideo ? prepareVideo(file) : prepareImage(file),
        takenAtFor(file),
        gpsFor(file),
        fingerprintFor(file),
    ]);

    return {
        thumb: meta.thumb ?? null,
        width: meta.width ?? null,
        height: meta.height ?? null,
        duration: meta.duration ?? null,
        takenAt,
        ...gps,
        fingerprint,
    };
}

function put(
    target: Target,
    body: Blob,
    onProgress?: (fraction: number) => void,
): Promise<void> {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open(target.method, target.url);
        for (const [k, v] of Object.entries(target.headers)) {
            if (k.toLowerCase() !== 'host') xhr.setRequestHeader(k, v);
        }
        // Same-origin (local disk) uploads go through Laravel and need the CSRF header;
        // cross-origin presigned URLs must not get extra headers.
        if (new URL(target.url, location.href).origin === location.origin) {
            xhr.setRequestHeader(
                'X-XSRF-TOKEN',
                decodeURIComponent(
                    document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
                ),
            );
            xhr.setRequestHeader('Accept', 'application/json');
        }
        xhr.upload.onprogress = (e) =>
            e.lengthComputable && onProgress?.(e.loaded / e.total);
        xhr.onload = () =>
            xhr.status >= 200 && xhr.status < 300
                ? resolve()
                : reject(new Error(`Upload failed (${xhr.status})`));
        xhr.onerror = () =>
            reject(
                new Error(
                    'Upload failed. Check your connection (and the bucket CORS settings).',
                ),
            );
        xhr.send(body);
    });
}

/**
 * Uploads photos/videos straight to the gallery bucket: register -> PUT file (+ thumbnail
 * made in the browser) -> confirm. Three files at a time, with per-file progress.
 */
export function useGalleryUpload(options: {
    albumId: () => number | null;
    maxBytes: number;
    onItemDone?: () => void;
    onFinished?: () => void;
}) {
    const jobs = reactive<UploadJob[]>([]);
    const queue: { job: UploadJob; file: File }[] = [];
    let running = 0;
    let key = 0;

    async function run(job: UploadJob, file: File) {
        try {
            const mime = guessMime(file);
            if (![...IMAGE, ...VIDEO].includes(mime)) {
                throw new Error('Not a supported photo or video type.');
            }
            if (file.size > options.maxBytes) {
                throw new Error('That file is too large.');
            }

            job.status = 'preparing';
            const meta = await prepare(file);

            const init = await api<{
                id: number;
                original: Target;
                thumb: Target | null;
            }>('POST', '/gallery/uploads', {
                name: file.name,
                mime,
                size: file.size,
                width: meta.width,
                height: meta.height,
                duration: meta.duration,
                taken_at: meta.takenAt,
                album_id: options.albumId(),
                has_thumb: meta.thumb !== null,
                latitude: meta.latitude,
                longitude: meta.longitude,
                fingerprint: meta.fingerprint,
            });
            if (init.status === 409) {
                job.status = 'skipped';
                job.error = 'Already in the gallery.';

                return;
            }
            if (!init.ok || !init.data) {
                throw new Error(init.message ?? 'Could not start the upload.');
            }

            job.status = 'uploading';
            const { id, original, thumb } = init.data;
            await put(
                original,
                file,
                (f) => (job.progress = Math.round(f * 95)),
            );
            if (thumb && meta.thumb) await put(thumb, meta.thumb);

            const done = await api('POST', `/gallery/uploads/${id}/complete`);
            if (!done.ok) {
                throw new Error(done.message ?? 'Could not finish the upload.');
            }
            job.progress = 100;
            job.status = 'done';
            options.onItemDone?.();
        } catch (e) {
            job.status = 'error';
            job.error = e instanceof Error ? e.message : 'Upload failed.';
        }
    }

    function pump() {
        while (running < CONCURRENCY && queue.length) {
            const next = queue.shift()!;
            running++;
            run(next.job, next.file).finally(() => {
                running--;
                if (!queue.length && running === 0) options.onFinished?.();
                else pump();
            });
        }
    }

    function add(files: FileList | File[]) {
        for (const file of Array.from(files)) {
            const job = reactive<UploadJob>({
                key: key++,
                name: file.name,
                progress: 0,
                status: 'queued',
            });
            jobs.push(job);
            queue.push({ job, file });
        }
        pump();
    }

    function clearFinished() {
        for (let i = jobs.length - 1; i >= 0; i--) {
            if (jobs[i].status === 'done' || jobs[i].status === 'skipped')
                jobs.splice(i, 1);
        }
    }

    return { jobs, add, clearFinished };
}
