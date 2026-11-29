import type { GrowthMeasurement, GrowthMetric } from '@/types/growth';

export type Units = 'imperial' | 'metric';

const CM_PER_IN = 2.54;
const LB_PER_KG = 2.2046226218;

export const cmToIn = (cm: number) => cm / CM_PER_IN;
export const inToCm = (i: number) => i * CM_PER_IN;
export const kgToLb = (kg: number) => kg * LB_PER_KG;
export const lbToKg = (lb: number) => lb / LB_PER_KG;

const round = (n: number, d = 1) => Math.round(n * 10 ** d) / 10 ** d;

/** Convert a stored metric value to what the viewer sees. BMI is unit-free. */
export function toDisplay(metric: GrowthMetric, v: number, u: Units): number {
    if (metric === 'bmi' || u === 'metric') return v;

    return metric === 'weight' ? kgToLb(v) : cmToIn(v);
}

/** …and back again, for the form. */
export function fromDisplay(metric: GrowthMetric, v: number, u: Units): number {
    if (metric === 'bmi' || u === 'metric') return v;

    return metric === 'weight' ? lbToKg(v) : inToCm(v);
}

export function unitLabel(metric: GrowthMetric, u: Units): string {
    if (metric === 'bmi') return 'kg/m²';
    if (metric === 'weight') return u === 'imperial' ? 'lb' : 'kg';

    return u === 'imperial' ? 'in' : 'cm';
}

export function formatValue(
    metric: GrowthMetric,
    v: number | null | undefined,
    u: Units,
): string {
    if (v === null || v === undefined) return '—';

    return `${round(toDisplay(metric, v, u), metric === 'weight' && u === 'metric' ? 2 : 1)} ${unitLabel(metric, u)}`;
}

export function ordinal(n: number): string {
    const whole = Math.round(n);
    const mod100 = whole % 100;
    if (mod100 >= 11 && mod100 <= 13) return `${whole}th`;

    return `${whole}${['th', 'st', 'nd', 'rd'][whole % 10 > 3 ? 0 : whole % 10]}`;
}

export function formatAge(months: number | null): string {
    if (months === null) return '';
    const total = Math.max(0, Math.round(months));
    if (total < 24) return `${total} mo`;
    const years = Math.floor(total / 12);
    const rest = total % 12;

    return rest && years < 10 ? `${years} y ${rest} mo` : `${years} y`;
}

export function formatDate(iso: string): string {
    return new Date(`${iso}T00:00:00`).toLocaleDateString(undefined, {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

export function valueOf(
    m: GrowthMeasurement,
    metric: GrowthMetric,
): number | null {
    return {
        height: m.height_cm,
        weight: m.weight_kg,
        bmi: m.bmi,
        head: m.head_cm,
    }[metric];
}

export const METRIC_LABEL: Record<GrowthMetric, string> = {
    height: 'Height',
    weight: 'Weight',
    bmi: 'BMI',
    head: 'Head size',
};
