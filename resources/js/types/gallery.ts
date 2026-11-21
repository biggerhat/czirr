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
    uploader: string | null;
    sort_order: number;
}

export interface Album {
    id: number;
    name: string;
    description: string | null;
    count: number;
    cover_url: string | null;
}

export interface GalleryFilters {
    album: string | null;
    type: 'image' | 'video' | null;
    tag: number | null;
    person: number | null;
    favorites: boolean;
    from: string | null;
    to: string | null;
    q: string | null;
    sort: string;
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
