import type { Units } from '@/lib/growth';
import { kgToLb, lbToKg } from '@/lib/growth';

export const SPECIES_LABEL: Record<string, string> = {
    dog: 'Dog',
    cat: 'Cat',
    rabbit: 'Rabbit',
    bird: 'Bird',
    fish: 'Fish',
    reptile: 'Reptile',
    small_mammal: 'Small mammal',
    horse: 'Horse',
    other: 'Other',
};

export const RECORD_LABEL: Record<string, string> = {
    vaccination: 'Vaccination',
    vet_visit: 'Vet visit',
    procedure: 'Procedure',
    preventive: 'Flea / tick / worm',
    grooming: 'Grooming',
    boarding: 'Boarding / sitter',
    training: 'Training',
    supplies: 'Food & supplies',
    insurance: 'Insurance',
    other: 'Other',
};

export const LOG_LABEL: Record<string, string> = {
    feeding: 'Fed',
    water: 'Fresh water',
    treat: 'Treat',
    walk: 'Walk',
    potty: 'Potty break',
    play: 'Playtime',
    groom: 'Brushed / groomed',
    bath: 'Bath',
    litter: 'Litter cleaned',
    other: 'Other',
};

/** "3 yr 2 mo", "7 mo", "5 wk" — null when we don't know the birthday. */
export function petAge(
    birthdate: string | null,
    today = new Date(),
): string | null {
    if (!birthdate) return null;
    const b = new Date(`${birthdate}T00:00:00`);
    let months =
        (today.getFullYear() - b.getFullYear()) * 12 +
        (today.getMonth() - b.getMonth());
    if (today.getDate() < b.getDate()) months--;
    if (months < 0) return null;
    if (months < 2) {
        const weeks = Math.max(
            1,
            Math.floor((today.getTime() - b.getTime()) / (7 * 864e5)),
        );

        return `${weeks} wk`;
    }
    if (months < 24) return `${months} mo`;
    const y = Math.floor(months / 12);
    const m = months % 12;

    return m ? `${y} yr ${m} mo` : `${y} yr`;
}

export const money = (cents: number) =>
    (cents / 100).toLocaleString(undefined, {
        style: 'currency',
        currency: 'USD',
    });

export const shortDate = (iso: string) =>
    new Date(`${iso}T00:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });

export const clock = (t: string) => {
    const [h, m] = t.split(':').map(Number);

    return new Date(2000, 0, 1, h, m).toLocaleTimeString([], {
        hour: 'numeric',
        minute: '2-digit',
    });
};

export const timeAgo = (iso: string) => {
    const mins = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
    if (mins < 1) return 'just now';
    if (mins < 60) return `${mins} min ago`;
    if (mins < 1440) return `${Math.round(mins / 60)} h ago`;

    return `${Math.round(mins / 1440)} d ago`;
};

export const daysUntil = (iso: string, today: string) =>
    Math.round(
        (new Date(`${iso}T00:00:00`).getTime() -
            new Date(`${today}T00:00:00`).getTime()) /
            864e5,
    );

/** Pet weights are stored in kg; show lb or kg to match the Growth page's per-device choice. */
export function weightUnits(): Units {
    return localStorage.getItem('growth-units') === 'metric'
        ? 'metric'
        : 'imperial';
}
export const showWeight = (kg: number, u: Units) =>
    u === 'metric' ? kg : kgToLb(kg);
export const weightToKg = (v: number, u: Units) =>
    u === 'metric' ? v : lbToKg(v);
export const weightLabel = (u: Units) => (u === 'metric' ? 'kg' : 'lb');
