import {
    Castle,
    Footprints,
    House,
    MapPin,
    Trees,
    Utensils,
    Waves,
} from '@lucide/vue';
import type { Component } from 'vue';
import type { PlaceCategory, PlaceDistance } from '@/types/places';

export const CATEGORY_META: Record<
    PlaceCategory,
    { label: string; icon: Component }
> = {
    park: { label: 'Park', icon: Trees },
    playground: { label: 'Playground', icon: Castle },
    trail: { label: 'Trail', icon: Footprints },
    water: { label: 'Water', icon: Waves },
    restaurant: { label: 'Food', icon: Utensils },
    family: { label: 'Friends & family', icon: House },
    other: { label: 'Other', icon: MapPin },
};

/** A maps search for the address (or the name when there is none). Opens in the device's maps app. */
export function mapsUrl(name: string, address: string | null): string {
    const query = address?.trim() ? address : name;

    return `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(query)}`;
}

/** "example.com" for a stored link, falling back to the raw text. */
export function hostOf(url: string): string {
    try {
        return new URL(url).hostname.replace(/^www\./, '');
    } catch {
        return url;
    }
}

export function formatDay(iso: string): string {
    return new Date(`${iso}T00:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

/** Upload one file as multipart (the shared `api()` helper only speaks JSON). */
export async function uploadFile(
    url: string,
    field: string,
    file: File,
): Promise<{ ok: boolean; message?: string }> {
    const fd = new FormData();
    fd.append(field, file);
    try {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(
                    document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '',
                ),
            },
            body: fd,
        });
        if (res.ok) return { ok: true };
        const data = await res.json().catch(() => null);

        return {
            ok: false,
            message:
                data?.message ??
                (res.status === 422 ? 'That file can’t be used.' : undefined),
        };
    } catch {
        return { ok: false, message: 'Network problem — try again.' };
    }
}

/** "2.4 mi from home · about 8 min drive (rough)". Straight line, so always an estimate. */
export function formatDistance(d: PlaceDistance): string {
    if (d.walkable) return 'Less than half a mile from home';

    const time =
        d.minutes >= 90
            ? `${Math.round((d.minutes / 60) * 2) / 2} hr`
            : `${d.minutes} min`;

    return `${d.miles} mi from home · about ${time} drive (rough)`;
}
