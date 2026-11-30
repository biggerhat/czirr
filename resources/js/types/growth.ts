export type GrowthMetric = 'height' | 'weight' | 'bmi' | 'head';

export type GrowthRef = { pct: number; median: number };

export type GrowthMeasurement = {
    id: number;
    family_member_id: number;
    measured_on: string;
    height_cm: number | null;
    weight_kg: number | null;
    head_cm: number | null;
    bmi: number | null;
    notes: string | null;
    age_months: number | null;
    ref: Partial<Record<GrowthMetric, GrowthRef>>;
};

export type GrowthMember = {
    id: number;
    name: string;
    color: string;
    avatar_url?: string | null;
    birthdate: string | null;
    sex: 'male' | 'female' | null;
};

export type GrowthCurvePoint = {
    age: number;
    p3: number;
    p10: number;
    p25: number;
    p50: number;
    p75: number;
    p90: number;
    p97: number;
};

export type GrowthCurves = Record<GrowthMetric, GrowthCurvePoint[]>;
