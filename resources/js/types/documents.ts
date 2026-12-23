export type DocumentCategory =
    | 'identity'
    | 'insurance'
    | 'medical'
    | 'school'
    | 'travel'
    | 'vehicle'
    | 'home'
    | 'other';

export interface FamilyDocument {
    id: number;
    title: string;
    category: DocumentCategory;
    family_member_id: number | null;
    vehicle_id: number | null;
    expires_on: string | null;
    notes: string | null;
    original_name: string | null;
    mime: string | null;
    size: number | null;
    has_file: boolean;
}

export interface DocumentVehicle {
    id: number;
    name: string;
}

export interface DocumentActivity {
    id: number;
    who: string;
    action: 'opened' | 'added' | 'replaced' | 'edited' | 'deleted';
    title: string;
    at: string;
}

export interface DocumentMember {
    id: number;
    name: string;
    nickname?: string | null;
    color?: string | null;
    avatar_url?: string | null;
}
