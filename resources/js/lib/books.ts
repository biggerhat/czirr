/** Shapes shared by the bookshelf page and its dialogs. */
export type ShelfStatus = 'reading' | 'want' | 'finished';

export const STATUS_LABELS: Record<ShelfStatus, string> = {
    reading: 'Reading',
    want: 'Want to read',
    finished: 'Finished',
};

export type ShelfMember = {
    id: number;
    name: string;
    color: string | null;
    avatar_url: string | null;
};

export type ShelfBook = {
    id: number;
    title: string;
    author: string | null;
    year: number | null;
    cover_id: number | null;
    /** There is a copy in the house. */
    owned: boolean;
};

export type OwnedFilter = 'all' | 'home' | 'get';

export const OWNED_FILTERS: Record<OwnedFilter, string> = {
    all: 'All',
    home: 'At home',
    get: 'Need to get',
};

export const matchesOwned = (book: ShelfBook, filter: OwnedFilter) =>
    filter === 'all' || book.owned === (filter === 'home');

export type ShelfEntry = {
    id: number;
    book_id: number;
    family_member_id: number;
    recommended_by: number | null;
    status: ShelfStatus;
    rating: number | null;
    review: string | null;
    finished_on: string | null;
};

export type FoundBook = {
    title: string;
    author: string | null;
    year: number | null;
    cover_id: number | null;
    isbn: string | null;
};
