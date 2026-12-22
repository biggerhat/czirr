export interface MediaItem {
    id: number;
    type: 'image' | 'video';
    name: string;
    caption: string | null;
    thumb_url: string | null;
    url: string;
    download_url: string;
    mime: string;
    size: number;
    width: number | null;
    height: number | null;
    duration: number | null;
    taken_at: string | null;
    is_favorite: boolean;
    album_id: number | null;
    tags: string[];
    member_ids: number[];
    person_ids: number[];
    pet_ids?: number[];
    uploader: string | null;
    sort_order: number;
    latitude: number | null;
    longitude: number | null;
    event_id: number | null;
    recipe_id: number | null;
    comment_count: number;
    reaction_count: number;
}

export interface Album {
    id: number;
    name: string;
    description: string | null;
    count: number;
    cover_url: string | null;
    restricted: boolean;
    can_manage_privacy: boolean;
    member_ids: number[];
}

export interface GalleryFilters {
    album: string | null;
    type: 'image' | 'video' | null;
    tags: number[];
    tag_mode: 'any' | 'all';
    event: number | null;
    recipe: number | null;
    located: boolean;
    person: number | null;
    guest: number | null;
    pet: number | null;
    favorites: boolean;
    from: string | null;
    to: string | null;
    q: string | null;
    sort: string;
}

export interface GalleryPerson {
    id: number;
    name: string;
    count: number;
}
export interface GalleryPet {
    id: number;
    name: string;
}
export interface GalleryMember {
    id: number;
    name: string;
    color: string | null;
}
export interface GalleryTagInfo {
    id: number;
    name: string;
    count: number;
}

export interface GalleryShareInfo {
    id: number;
    name: string;
    album_id: number | null;
    item_count: number | null;
    expires_at: string | null;
    expired: boolean;
    allow_download: boolean;
    views: number;
}

export interface Reaction {
    emoji: string;
    count: number;
    mine: boolean;
}
export interface Comment {
    id: number;
    body: string;
    author: string;
    mine: boolean;
    can_delete: boolean;
    created_at: string;
}
export interface Linkables {
    events: { id: number; title: string; date: string }[];
    recipes: { id: number; title: string }[];
}
