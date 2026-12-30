/**
 * Our own little drawings for Cold case, on a 24×24 grid. Each is a list of [path, fill] shapes drawn with a thin dark outline,
 * so they read on light and dark floors. One set of six pieces of furniture per setting, plus each setting's own feature.
 */
import type { ThemeId } from './caperThemes.ts';

export type Shape = [d: string, fill: string];
type Piece = 'plant' | 'shelf' | 'table' | 'chair' | 'rug' | 'bed' | 'feature';

const box = (x: number, y: number, w: number, h: number) =>
    `M${x} ${y}h${w}v${h}h${-w}z`;
const disc = (cx: number, cy: number, r: number) =>
    `M${cx - r} ${cy}a${r} ${r} 0 1 0 ${2 * r} 0a${r} ${r} 0 1 0 ${-2 * r} 0z`;

const WOOD = '#a9713d';
const DARK = '#57534e';
const STEEL = '#94a3b8';
const RED = '#b91c1c';
const GREEN = '#3f8f4e';
const GOLD = '#e0a92e';
const BLUE = '#3b82c4';
const CREAM = '#eadfc6';
const PINK = '#c0508a';
const SKY = '#7dd3fc';

export const ART: Record<ThemeId, Record<Piece, Shape[]>> = {
    manor: {
        plant: [
            [
                'M12 15C6 14 3 10 4 6c4 0 7 4 8 9zM12 15c6-1 9-5 8-9-4 0-7 4-8 9z',
                GREEN,
            ],
            ['M12 15C9 10 9 6 12 2c3 4 3 8 0 13z', GREEN],
            ['M7 15h10l-2 7H9z', '#c2653d'],
        ],
        shelf: [
            [box(3, 2, 18, 20), WOOD],
            [box(5, 4, 3, 7), RED],
            [box(8, 5, 3, 6), BLUE],
            [box(12, 4, 3, 7), GREEN],
            [box(6, 14, 3, 6), GOLD],
            [box(10, 13, 3, 7), PINK],
            [box(15, 14, 4, 6), CREAM],
        ],
        table: [
            [disc(12, 8, 7), WOOD],
            [box(11, 14, 2, 6), WOOD],
            [box(7, 20, 10, 2), WOOD],
            [box(11, 4, 2, 5), CREAM],
        ],
        chair: [
            ['M6 3h12v11H6z', RED],
            [box(3, 11, 4, 8), RED],
            [box(17, 11, 4, 8), RED],
            [box(7, 13, 10, 6), '#dc4b3f'],
            [box(5, 19, 2, 3), WOOD],
            [box(17, 19, 2, 3), WOOD],
        ],
        rug: [
            [box(3, 5, 18, 14), RED],
            [box(5, 7, 14, 10), GOLD],
            ['M12 8l5 4-5 4-5-4z', RED],
        ],
        bed: [
            ['M3 6c4 0 4 6 6 8h12v4H3z', PINK],
            [box(4, 18, 2, 3), WOOD],
            [box(18, 18, 2, 3), WOOD],
        ],
        feature: [
            [box(3, 4, 18, 3), WOOD],
            [box(5, 7, 14, 15), DARK],
            [
                'M12 10c4 4 5 7 3 10H9c-2-3-1-5 1-7 0 2 1 3 2 3 1-2 1-4 0-6z',
                '#f97316',
            ],
        ],
    },
    station: {
        plant: [
            [disc(12, 10, 8), SKY],
            [
                'M12 16c-1-5-4-6-6-6 1 4 3 6 6 6zM12 16c1-6 4-8 6-8-1 5-3 8-6 8z',
                GREEN,
            ],
            [box(6, 16, 12, 5), STEEL],
        ],
        shelf: [
            [box(5, 2, 14, 20), DARK],
            [box(7, 4, 10, 4), STEEL],
            [box(7, 10, 10, 4), STEEL],
            [box(7, 16, 10, 4), STEEL],
            [disc(15, 6, 1), '#22c55e'],
            [disc(15, 12, 1), '#ef4444'],
            [disc(15, 18, 1), '#22c55e'],
        ],
        table: [
            ['M3 12l3-8h12l3 8z', DARK],
            ['M7 6h10l1.500 4h-13z', SKY],
            [box(3, 12, 18, 4), STEEL],
            [box(8, 16, 8, 6), DARK],
        ],
        chair: [
            ['M7 3h10l-1 11H8z', BLUE],
            [box(6, 14, 12, 4), BLUE],
            [box(11, 18, 2, 3), STEEL],
            [box(7, 20, 10, 2), STEEL],
        ],
        rug: [
            [box(3, 3, 18, 18), STEEL],
            ['M3 9l6-6h5L3 14zM10 21l11-11v5l-6 6z', GOLD],
            [disc(12, 12, 3), DARK],
        ],
        bed: [
            [box(2, 8, 20, 10), DARK],
            [box(4, 10, 16, 6), BLUE],
            [box(5, 11, 4, 4), CREAM],
            [box(3, 18, 2, 3), STEEL],
            [box(19, 18, 2, 3), STEEL],
        ],
        feature: [
            [disc(12, 12, 10), GOLD],
            [disc(12, 12, 7), DARK],
            [disc(12, 12, 3), STEEL],
            [box(11, 5, 2, 14), STEEL],
            [box(5, 11, 14, 2), STEEL],
        ],
    },
    liner: {
        plant: [
            [
                'M12 9C8 4 4 5 3 8c4-1 7 0 9 1zM12 9c4-5 8-4 9-1-4-1-7 0-9 1zM12 9C9 6 10 3 13 2c1 2 1 5-1 7z',
                GREEN,
            ],
            [box(11, 9, 2, 7), WOOD],
            ['M7 16h10l-2 6H9z', GOLD],
        ],
        shelf: [
            [box(3, 3, 18, 2), STEEL],
            [box(3, 12, 18, 2), STEEL],
            [box(3, 3, 2, 19), STEEL],
            [box(19, 3, 2, 19), STEEL],
            [box(7, 6, 10, 6), WOOD],
            [box(6, 15, 7, 7), RED],
            [box(14, 17, 4, 5), BLUE],
        ],
        table: [
            [disc(12, 11, 9), GREEN],
            [box(7, 7, 5, 7), CREAM],
            ['M13 9l5 1-1 7-5-1z', CREAM],
            [disc(15, 13, 1), RED],
            [box(11, 20, 2, 2), WOOD],
        ],
        chair: [
            ['M5 3l3-1 7 13h6v3H13z', CREAM],
            ['M7 7l3-1 3 6-3 1z', BLUE],
            ['M6 22l7-8 2 1-7 7zM18 22l-6-8 2-1 6 9z', WOOD],
        ],
        rug: [
            [box(6, 2, 12, 20), RED],
            [box(8, 2, 1.5, 20), GOLD],
            [box(14.5, 2, 1.5, 20), GOLD],
        ],
        bed: [
            [box(2, 4, 3, 18), WOOD],
            [box(5, 12, 17, 6), CREAM],
            [box(10, 12, 12, 6), BLUE],
            [box(6, 9, 5, 3), CREAM],
            [box(19, 18, 3, 4), WOOD],
        ],
        feature: [
            [disc(12, 12, 10), CREAM],
            [
                'M12 2a10 10 0 0 1 7 3l-4 4a5 5 0 0 0-3-1zM22 12a10 10 0 0 1-3 7l-4-4a5 5 0 0 0 1-3zM12 22a10 10 0 0 1-7-3l4-4a5 5 0 0 0 3 1zM2 12a10 10 0 0 1 3-7l4 4a5 5 0 0 0-1 3z',
                RED,
            ],
            [disc(12, 12, 4), SKY],
        ],
    },
    studio: {
        plant: [
            ['M12 2l6 8h-3l5 7H4l5-7H6z', GREEN],
            [box(11, 17, 2, 3), WOOD],
            [box(7, 20, 10, 2), DARK],
        ],
        shelf: [
            [box(3, 3, 18, 19), STEEL],
            [box(3, 12, 18, 2), DARK],
            [disc(8, 8, 3), CREAM],
            ['M14 11l3-8 3 8z', PINK],
            [box(5, 16, 6, 6), WOOD],
            ['M14 22c0-8 6-8 6 0z', GOLD],
        ],
        table: [
            [disc(8, 6, 3.5), DARK],
            [disc(15, 6, 3.5), DARK],
            [box(5, 9, 13, 7), STEEL],
            ['M18 11l4-2v7l-4-2z', DARK],
            ['M11 16l-5 6h2l4-5 4 5h2l-5-6z', WOOD],
        ],
        chair: [
            [box(6, 3, 12, 6), RED],
            ['M7 9l10 13h-3L5 11zM17 9L7 22h3l9-11z', WOOD],
            [box(5, 12, 14, 3), RED],
        ],
        rug: [
            ['M8 2h8l5 20H3z', RED],
            ['M9.500 2h1L8 22H6zM13.500 2h1l3.500 20h-2z', GOLD],
        ],
        bed: [
            ['M2 9h4v6h15v4H2z', GOLD],
            [box(6, 11, 15, 4), PINK],
            [box(3, 19, 2, 3), DARK],
            [box(18, 19, 2, 3), DARK],
        ],
        feature: [
            ['M9 2h6l6 17H3z', '#fde68a'],
            ['M3 19a9 3 0 1 0 18 0a9 3 0 1 0-18 0z', GOLD],
            [box(9, 1, 6, 3), DARK],
        ],
    },
    lodge: {
        plant: [
            ['M12 1l5 7h-3l5 6h-4l5 5H4l5-5H5l5-6H7z', '#2f6f4f'],
            [box(10.5, 19, 3, 3), WOOD],
        ],
        shelf: [
            [box(3, 18, 18, 3), WOOD],
            ['M6 3l2-2 1 2v18H6zM11 3l2-2 1 2v18h-3z', RED],
            ['M16 3l2-2 1 2v18h-3z', BLUE],
            [box(3, 8, 18, 2), WOOD],
        ],
        table: [
            ['M6 3h12c3 6 3 12 0 18H6C3 15 3 9 6 3z', WOOD],
            [box(5, 7, 14, 2), DARK],
            [box(5, 15, 14, 2), DARK],
        ],
        chair: [
            ['M5 7a7 3 0 1 0 14 0a7 3 0 1 0-14 0z', RED],
            ['M7 9l-3 13h2.500L9 10zM17 9l3 13h-2.500L15 10z', WOOD],
            [box(11, 10, 2, 11), WOOD],
            [box(7, 16, 10, 1.5), WOOD],
        ],
        rug: [
            [
                'M9 6c-4-3-7 0-4 4-3 2-3 5 0 6-2 4 2 6 5 3h4c3 3 7 1 5-3 3-1 3-4 0-6 3-4 0-7-4-4z',
                '#8a5a33',
            ],
            [disc(12, 5, 3.5), '#8a5a33'],
            [disc(12, 6, 1), DARK],
        ],
        bed: [
            [box(2, 10, 20, 7), GREEN],
            [box(3, 8, 6, 4), CREAM],
            ['M3 17l5 5H6l-5-5zM21 17l-5 5h2l5-5z', STEEL],
        ],
        feature: [
            [
                'M11 2h2v20h-2zM3.300 7.900l1-1.800 16.400 10-1 1.800zM19.700 6.100l1 1.800-16.400 10-1-1.800z',
                SKY,
            ],
        ],
    },
    office: {
        plant: [
            [disc(8, 9, 5), GREEN],
            [disc(16, 9, 5), GREEN],
            [disc(12, 6, 5), '#54a862'],
            [box(11, 11, 2, 5), WOOD],
            ['M7 16h10l-1.500 6h-7z', CREAM],
        ],
        shelf: [
            [box(5, 2, 14, 20), STEEL],
            [box(7, 4, 10, 5), CREAM],
            [box(7, 10, 10, 5), CREAM],
            [box(7, 16, 10, 5), CREAM],
            [box(10, 6, 4, 1.5), DARK],
            [box(10, 12, 4, 1.5), DARK],
            [box(10, 18, 4, 1.5), DARK],
        ],
        table: [
            [box(2, 12, 20, 3), WOOD],
            [box(3, 15, 2, 7), WOOD],
            [box(15, 15, 6, 7), WOOD],
            [box(7, 4, 9, 6), DARK],
            [box(8, 5, 7, 4), SKY],
            [box(10.5, 10, 2, 2), DARK],
        ],
        chair: [
            ['M8 2h8v10H8z', DARK],
            [box(5, 12, 14, 3), DARK],
            [box(11, 15, 2, 4), STEEL],
            ['M5 21l6-3h2l6 3v1.500l-7-2.500-7 2.500z', STEEL],
            [disc(5, 22, 1.2), DARK],
            [disc(19, 22, 1.2), DARK],
        ],
        rug: [
            [box(3, 6, 18, 12), DARK],
            [box(5, 8, 14, 8), STEEL],
            ['M7 10h10v1H7zM7 13h10v1H7z', DARK],
        ],
        bed: [
            [box(4, 6, 16, 8), BLUE],
            [box(2, 11, 4, 8), '#2563a0'],
            [box(18, 11, 4, 8), '#2563a0'],
            [box(6, 13, 12, 5), BLUE],
            [box(4, 19, 2, 2), DARK],
            [box(18, 19, 2, 2), DARK],
        ],
        feature: [
            [box(3, 3, 4, 8), DARK],
            ['M7 5l13 3-2 7-11-4z', CREAM],
            [disc(17, 11, 2), RED],
        ],
    },
};
