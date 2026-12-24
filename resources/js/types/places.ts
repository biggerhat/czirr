export type PlaceCategory =
    | 'park'
    | 'playground'
    | 'trail'
    | 'water'
    | 'restaurant'
    | 'family'
    | 'other';

export type PlaceStatus = 'want' | 'been';

export type PlaceDistance = {
    miles: number;
    minutes: number;
    walkable: boolean;
};

export type PlaceSummary = {
    id: number;
    name: string;
    category: PlaceCategory;
    status: PlaceStatus;
    is_favorite: boolean;
    rating: number | null;
    address: string | null;
    lat: number | null;
    lon: number | null;
    distance: PlaceDistance | null;
    best_for: string | null;
    amenities: string[];
    cover_url: string | null;
    photo_count: number;
    visit_count: number;
    last_visited: string | null;
};

export type PlaceDetail = {
    id: number;
    name: string;
    category: PlaceCategory;
    status: PlaceStatus;
    is_favorite: boolean;
    rating: number | null;
    address: string | null;
    lat: number | null;
    lon: number | null;
    distance: PlaceDistance | null;
    best_for: string | null;
    amenities: string[];
    notes: string | null;
    cover_photo_id: number | null;
};

export type PlacePhoto = { id: number; url: string };
export type PlaceLink = { id: number; label: string; url: string };
export type PlaceVisit = {
    id: number;
    visited_on: string;
    note: string | null;
};

export type PlaceCan = { create: boolean; edit: boolean; delete: boolean };
