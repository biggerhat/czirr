/** Shrink a phone photo (often 4–8 MB) to a sensible JPEG before uploading. Falls back to the original file. */
export async function downscale(
    file: File,
    maxEdge = 1600,
    quality = 0.85,
): Promise<Blob> {
    try {
        const bitmap = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
        const scale = Math.min(
            1,
            maxEdge / Math.max(bitmap.width, bitmap.height),
        );
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        canvas
            .getContext('2d')
            ?.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();
        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, 'image/jpeg', quality),
        );

        return blob && blob.size < file.size ? blob : file;
    } catch {
        return file;
    }
}

/** POST a photo as multipart (the shared `api()` helper only does JSON). */
export async function uploadPhoto<T = { proof_url?: string }>(
    url: string,
    file: File,
): Promise<{
    ok: boolean;
    status: number;
    data: T | null;
}> {
    const body = new FormData();
    body.append('photo', await downscale(file), 'photo.jpg');
    const res = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(
                document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
            ),
        },
        body,
    });

    return {
        ok: res.ok,
        status: res.status,
        data: await res.json().catch(() => null),
    };
}

/** Centre-crop to a square and shrink (profile photos: small files, no odd aspect ratios). */
export async function squareCrop(
    file: File,
    size = 320,
    quality = 0.88,
): Promise<Blob> {
    try {
        const bitmap = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
        const side = Math.min(bitmap.width, bitmap.height);
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = Math.min(size, side);
        canvas
            .getContext('2d')
            ?.drawImage(
                bitmap,
                (bitmap.width - side) / 2,
                (bitmap.height - side) / 2,
                side,
                side,
                0,
                0,
                canvas.width,
                canvas.height,
            );
        bitmap.close();
        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, 'image/jpeg', quality),
        );

        return blob ?? file;
    } catch {
        return file;
    }
}

/** Upload a profile photo (cropped square first). */
export async function uploadAvatar(url: string, file: File) {
    const body = new FormData();
    body.append('photo', await squareCrop(file), 'avatar.jpg');
    const res = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(
                document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
            ),
        },
        body,
    });

    return {
        ok: res.ok,
        status: res.status,
        data: (await res.json().catch(() => null)) as {
            avatar_url?: string;
        } | null,
    };
}
