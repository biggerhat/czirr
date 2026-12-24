import {
    Cloud,
    CloudDrizzle,
    CloudFog,
    CloudLightning,
    CloudRain,
    CloudSun,
    Snowflake,
    Sun,
} from '@lucide/vue';
import type { Component } from 'vue';

export type WeatherDay = {
    date: string;
    label: string;
    icon: string;
    high: number;
    low: number;
    rain: number;
};

export type Sky = {
    sun: {
        rise: string | null;
        set: string | null;
        day: string | null;
        note: string | null;
    } | null;
    moon: {
        name: string;
        illumination: number;
        next_full: string;
        next_new: string;
    };
    tides: {
        station: string;
        unit: string;
        events: { type: 'High' | 'Low'; time: string; height: string }[];
    } | null;
};

export type Forecast = {
    location: string;
    unit: 'f' | 'c';
    current: { temp: number; label: string; icon: string };
    days: WeatherDay[];
    sky?: Sky | null;
};

const ICONS: Record<string, Component> = {
    sun: Sun,
    'cloud-sun': CloudSun,
    cloud: Cloud,
    'cloud-fog': CloudFog,
    'cloud-drizzle': CloudDrizzle,
    'cloud-rain': CloudRain,
    snowflake: Snowflake,
    'cloud-lightning': CloudLightning,
};

export function weatherIcon(name: string): Component {
    return ICONS[name] ?? Cloud;
}

/** "Sat" for a forecast date (a plain Y-m-d in the place's own calendar). */
export function dayName(date: string, index: number): string {
    if (index === 0) return 'Today';
    return new Date(`${date}T12:00:00`).toLocaleDateString(undefined, {
        weekday: 'short',
    });
}

/** A short caution for outdoor plans, or null when the day looks fine. */
export function outdoorNote(day: WeatherDay): string | null {
    if (day.rain >= 50) return `${day.rain}% chance of rain`;
    if (/thunder|snow|freezing/i.test(day.label)) return day.label;
    return null;
}
