export type MemoryKind = 'quote' | 'memory' | 'milestone';

export type MemoryPerson = {
    id: number;
    name: string;
    color: string;
    avatar_url?: string | null;
};

export type MemoryPhoto = {
    id: number;
    type: string;
    thumb_url: string | null;
    url: string | null;
};

export type MemoryEntry = {
    id: number;
    kind: MemoryKind;
    title: string | null;
    body: string;
    happened_on: string;
    family_member_id: number | null;
    speaker: MemoryPerson | null;
    /** How old the speaker was that day, e.g. "4y 2m". */
    age: string | null;
    /** Ids of the other people who were part of it. */
    people: number[];
    /** Gallery photos/videos attached to the entry (empty without gallery access). */
    photos: MemoryPhoto[];
};

export type MemoryFilters = {
    kind: MemoryKind | null;
    member: number | null;
    year: number | null;
    q: string;
};
