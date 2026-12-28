/** Word search engine: places words on a grid in straight lines and checks a dragged selection. Pure functions, seedable. */

export type Dir = [number, number];

const ACROSS_DOWN: Dir[] = [
    [0, 1],
    [1, 0],
];
const PLUS_DIAGONAL: Dir[] = [...ACROSS_DOWN, [1, 1], [-1, 1]];
const ALL: Dir[] = [...PLUS_DIAGONAL, [0, -1], [-1, 0], [-1, -1], [1, -1]];

export interface WsLevel {
    id: 'easy' | 'medium' | 'hard';
    label: string;
    blurb: string;
    size: number;
    words: number;
    dirs: Dir[];
}

export const WS_LEVELS: WsLevel[] = [
    {
        id: 'easy',
        label: 'Easy',
        blurb: 'Words run across and down',
        size: 10,
        words: 7,
        dirs: ACROSS_DOWN,
    },
    {
        id: 'medium',
        label: 'Medium',
        blurb: 'Adds diagonals',
        size: 12,
        words: 10,
        dirs: PLUS_DIAGONAL,
    },
    {
        id: 'hard',
        label: 'Hard',
        blurb: 'Words can run backwards too',
        size: 14,
        words: 13,
        dirs: ALL,
    },
];

export interface Theme {
    id: string;
    label: string;
    words: string[];
}

export const THEMES: Theme[] = [
    {
        id: 'animals',
        label: 'Animals',
        words: 'ZEBRA TIGER PANDA KOALA OTTER EAGLE SHARK WHALE HORSE MOUSE SNAKE LLAMA ROBIN FROG LION BEAR DUCK GOAT OWL FOX DEER SEAL PUPPY KITTEN RABBIT TURTLE DOLPHIN GIRAFFE'.split(
            ' ',
        ),
    },
    {
        id: 'space',
        label: 'Space',
        words: 'PLANET ROCKET COMET GALAXY ORBIT MOON STAR SUN MARS VENUS EARTH SATURN COSMOS ALIEN METEOR NEBULA ECLIPSE SATELLITE ASTRONAUT TELESCOPE JUPITER MERCURY'.split(
            ' ',
        ),
    },
    {
        id: 'food',
        label: 'Food',
        words: 'PIZZA PASTA APPLE BREAD CHEESE SALAD BANANA COOKIE CARROT MANGO PEACH LEMON TACO SOUP BERRY PANCAKE NOODLES POPCORN BURGER CEREAL YOGURT MUFFIN'.split(
            ' ',
        ),
    },
    {
        id: 'sports',
        label: 'Sports',
        words: 'SOCCER TENNIS GOLF HOCKEY SWIM BASEBALL RUGBY SKATE BOWLING CYCLING ARCHERY DIVING JUDO ROWING FOOTBALL KARATE SURFING BASKETBALL GYMNASTICS RACING'.split(
            ' ',
        ),
    },
    {
        id: 'nature',
        label: 'Nature',
        words: 'RIVER FOREST MOUNTAIN OCEAN FLOWER CLOUD STORM RAIN SNOW BREEZE VALLEY MEADOW CANYON ISLAND BEACH DESERT WATERFALL RAINBOW THUNDER SUNSHINE'.split(
            ' ',
        ),
    },
    {
        id: 'home',
        label: 'Around the house',
        words: 'KITCHEN GARDEN WINDOW BEDROOM SOFA LAMP TABLE CHAIR DOOR ROOF STAIRS BASEMENT GARAGE PORCH FENCE PILLOW BLANKET CURTAIN MIRROR CLOSET'.split(
            ' ',
        ),
    },
    {
        id: 'family',
        label: 'Family',
        words: 'MOTHER FATHER SISTER BROTHER COUSIN AUNT UNCLE GRANDMA GRANDPA BABY FAMILY PARENT CHILD TWINS HOME LOVE HUGS PICNIC VACATION BIRTHDAY'.split(
            ' ',
        ),
    },
];

export interface Placed {
    word: string;
    /** flat cell indexes in reading order of the word */
    cells: number[];
}

export interface WordSearch {
    size: number;
    letters: string[];
    placed: Placed[];
}

/** Letters only, upper case (so "Ice-cream" becomes ICECREAM). */
export function clean(word: string): string {
    return word.toUpperCase().replace(/[^A-Z]/g, '');
}

function shuffle<T>(items: T[], random: () => number): T[] {
    const a = items.slice();
    for (let i = a.length - 1; i > 0; i--) {
        const j = Math.floor(random() * (i + 1));
        [a[i], a[j]] = [a[j], a[i]];
    }
    return a;
}

/** Place as many of `words` as fit (longest first), then fill the rest with random letters. */
export function build(
    words: string[],
    size: number,
    dirs: Dir[],
    random: () => number = Math.random,
): WordSearch {
    const letters: string[] = new Array(size * size).fill('');
    const placed: Placed[] = [];
    const sorted = [...new Set(words.map(clean))]
        .filter((w) => w.length >= 2 && w.length <= size)
        .sort((a, b) => b.length - a.length);
    for (const word of sorted) {
        let done = false;
        for (let attempt = 0; attempt < 120 && !done; attempt++) {
            const [dr, dc] = dirs[Math.floor(random() * dirs.length)];
            const r0 = Math.floor(random() * size);
            const c0 = Math.floor(random() * size);
            const rEnd = r0 + dr * (word.length - 1);
            const cEnd = c0 + dc * (word.length - 1);
            if (rEnd < 0 || rEnd >= size || cEnd < 0 || cEnd >= size) continue;
            const cells: number[] = [];
            let fits = true;
            for (let k = 0; k < word.length && fits; k++) {
                const idx = (r0 + dr * k) * size + (c0 + dc * k);
                if (letters[idx] && letters[idx] !== word[k]) fits = false;
                cells.push(idx);
            }
            if (!fits) continue;
            cells.forEach((idx, k) => (letters[idx] = word[k]));
            placed.push({ word, cells });
            done = true;
        }
    }
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    for (let i = 0; i < letters.length; i++) {
        if (!letters[i]) {
            letters[i] = alphabet[Math.floor(random() * 26)];
        }
    }
    return { size, letters, placed };
}

/** Pick `count` words from a pool that fit the grid. */
export function pickWords(
    pool: string[],
    count: number,
    size: number,
    random: () => number = Math.random,
): string[] {
    const usable = [...new Set(pool.map(clean))].filter(
        (w) => w.length >= 3 && w.length <= size,
    );
    return shuffle(usable, random).slice(0, count);
}

/** The cells on a straight line (across, down or diagonal) from a to b, or null when they are not in line. */
export function lineBetween(
    size: number,
    a: number,
    b: number,
): number[] | null {
    const r1 = Math.floor(a / size);
    const c1 = a % size;
    const r2 = Math.floor(b / size);
    const c2 = b % size;
    const dr = r2 - r1;
    const dc = c2 - c1;
    if (dr !== 0 && dc !== 0 && Math.abs(dr) !== Math.abs(dc)) return null;
    const steps = Math.max(Math.abs(dr), Math.abs(dc));
    const out: number[] = [];
    for (let k = 0; k <= steps; k++) {
        out.push((r1 + Math.sign(dr) * k) * size + (c1 + Math.sign(dc) * k));
    }
    return out;
}

/** The placed word this selection spells (forwards or backwards), if any. */
export function matchSelection(
    puzzle: WordSearch,
    selection: number[],
): Placed | null {
    const key = selection.join(',');
    const rev = [...selection].reverse().join(',');
    return (
        puzzle.placed.find((p) => {
            const k = p.cells.join(',');
            return k === key || k === rev;
        }) ?? null
    );
}
