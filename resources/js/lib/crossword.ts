/**
 * Mini crossword: a small interlocking grid built on the fly from a bank of kid-friendly words and clues. Pure functions, seedable.
 */

export const BANK: [string, string][] = [
    ['CAT', 'Pet that purrs'],
    ['DOG', "Man's best friend"],
    ['COW', 'Gives us milk'],
    ['PIG', 'Farm animal that oinks'],
    ['HEN', 'Female chicken'],
    ['DUCK', 'Bird that quacks'],
    ['FROG', 'Hops and says ribbit'],
    ['BEAR', 'Big animal that sleeps all winter'],
    ['LION', 'King of the jungle'],
    ['TIGER', 'Big striped cat'],
    ['ZEBRA', 'Striped animal like a horse'],
    ['OWL', 'Bird that hoots at night'],
    ['BEE', 'Insect that makes honey'],
    ['ANT', 'Tiny insect that marches in a line'],
    ['FISH', 'Swims with fins'],
    ['SHARK', 'Ocean hunter with a big fin'],
    ['WHALE', 'Biggest animal in the sea'],
    ['HORSE', 'You can ride this animal'],
    ['SHEEP', 'Gives us wool'],
    ['GOAT', 'Climbs rocks and nibbles anything'],
    ['MOUSE', 'Cheese-loving squeaker'],
    ['SNAKE', 'Slithers and has no legs'],
    ['EAGLE', 'Bird that soars very high'],
    ['PANDA', 'Black and white bamboo eater'],
    ['KOALA', 'Sleepy tree hugger from Australia'],
    ['OTTER', 'Swims on its back'],
    ['RABBIT', 'Hops and loves carrots'],
    ['TURTLE', 'Slow animal with a shell'],
    ['SUN', 'Our nearest star'],
    ['MOON', 'Lights up the night sky'],
    ['STAR', 'Twinkles at night'],
    ['EARTH', 'Our home planet'],
    ['MARS', 'The red planet'],
    ['ROCKET', 'Blasts off into space'],
    ['COMET', 'Icy space ball with a tail'],
    ['PLANET', 'Earth is one'],
    ['CLOUD', 'Fluffy thing in the sky'],
    ['RAIN', 'Water falling from clouds'],
    ['SNOW', 'White flakes in winter'],
    ['WIND', 'Moving air'],
    ['RIVER', 'Flowing water that runs to the sea'],
    ['OCEAN', 'Huge body of salt water'],
    ['BEACH', 'Sandy place by the sea'],
    ['TREE', 'Has a trunk and leaves'],
    ['FLOWER', 'Blooms in spring'],
    ['GRASS', 'Green stuff on a lawn'],
    ['STORM', 'Thunder and lightning'],
    ['RAINBOW', 'Colors in the sky after rain'],
    ['MOUNTAIN', 'Very tall hill'],
    ['ISLAND', 'Land with water all around'],
    ['PIZZA', 'Cheesy slice from Italy'],
    ['PASTA', 'Spaghetti is one kind'],
    ['BREAD', 'Toast starts as this'],
    ['CHEESE', 'Mice love it'],
    ['APPLE', 'Red fruit that keeps the doctor away'],
    ['BANANA', 'Yellow fruit with a peel'],
    ['GRAPE', 'Small fruit that becomes a raisin'],
    ['LEMON', 'Sour yellow fruit'],
    ['COOKIE', 'Sweet baked treat'],
    ['CAKE', 'Birthday dessert'],
    ['SOUP', 'Hot meal in a bowl'],
    ['EGG', 'Breakfast from a hen'],
    ['MILK', 'White drink from cows'],
    ['HONEY', 'Sweet stuff made by bees'],
    ['SALAD', 'Bowl of leafy greens'],
    ['CARROT', 'Orange root vegetable'],
    ['POPCORN', 'Movie snack that pops'],
    ['PEACH', 'Fuzzy orange fruit'],
    ['TACO', 'Folded tortilla with fillings'],
    ['BUTTER', 'Spread it on toast'],
    ['BED', 'Where you sleep'],
    ['DOOR', 'You open it to come in'],
    ['WINDOW', 'Glass you look out of'],
    ['ROOF', 'Top of a house'],
    ['CHAIR', 'You sit on it'],
    ['TABLE', 'Dinner is served on it'],
    ['LAMP', 'Gives light in a room'],
    ['SOFA', 'Comfy seat in the living room'],
    ['KITCHEN', 'Where food is cooked'],
    ['GARDEN', 'Place to grow plants'],
    ['STAIRS', 'Steps between floors'],
    ['CLOCK', 'Tells the time'],
    ['MIRROR', 'Shows your reflection'],
    ['PILLOW', 'Rest your head on it'],
    ['BLANKET', 'Keeps you warm in bed'],
    ['FENCE', 'Marks the edge of a yard'],
    ['BOOK', 'You read it'],
    ['PENCIL', 'Write with it, then erase'],
    ['PAPER', 'You draw on it'],
    ['SCHOOL', 'Where kids learn'],
    ['TEACHER', 'Helps students learn'],
    ['MUSIC', 'Songs and melodies'],
    ['PIANO', 'Instrument with black and white keys'],
    ['DRUM', 'Beat it with sticks'],
    ['PAINT', 'Colorful liquid for art'],
    ['GAME', 'Play it for fun'],
    ['FAMILY', 'Your relatives'],
    ['MOTHER', 'Another word for mom'],
    ['FATHER', 'Another word for dad'],
    ['SISTER', 'Your female sibling'],
    ['BROTHER', 'Your male sibling'],
    ['BABY', 'Very young child'],
    ['PARTY', 'Fun gathering with cake'],
    ['BIKE', 'Two wheels and pedals'],
    ['TRAIN', 'Chugs along tracks'],
    ['PLANE', 'Flies in the sky'],
    ['BOAT', 'Floats on water'],
    ['TRUCK', 'Big vehicle for hauling'],
    ['HAPPY', 'Feeling good'],
    ['SMILE', 'Happy look on your face'],
];

export interface Entry {
    number: number;
    dir: 'across' | 'down';
    row: number;
    col: number;
    answer: string;
    clue: string;
}

export interface Crossword {
    rows: number;
    cols: number;
    /** the letter in each cell, or '' for a black square */
    cells: string[];
    entries: Entry[];
    /** clue numbers to show in a cell (0 = none) */
    numbers: number[];
}

export const CW_LEVELS = [
    { id: 'small', label: 'Small', words: 6 },
    { id: 'medium', label: 'Medium', words: 9 },
    { id: 'large', label: 'Large', words: 12 },
] as const;

type Placement = {
    word: string;
    clue: string;
    row: number;
    col: number;
    dir: 'across' | 'down';
};

const SIZE = 15;

function shuffle<T>(items: T[], random: () => number): T[] {
    const a = items.slice();
    for (let i = a.length - 1; i > 0; i--) {
        const j = Math.floor(random() * (i + 1));
        [a[i], a[j]] = [a[j], a[i]];
    }
    return a;
}

function fits(
    grid: string[],
    word: string,
    row: number,
    col: number,
    dir: 'across' | 'down',
): boolean {
    const dr = dir === 'down' ? 1 : 0;
    const dc = dir === 'across' ? 1 : 0;
    const at = (r: number, c: number) =>
        r < 0 || c < 0 || r >= SIZE || c >= SIZE ? null : grid[r * SIZE + c];
    if (
        row + dr * (word.length - 1) >= SIZE ||
        col + dc * (word.length - 1) >= SIZE
    )
        return false;
    // the squares just before and after must be empty
    if (at(row - dr, col - dc)) return false;
    if (at(row + dr * word.length, col + dc * word.length)) return false;
    let crossings = 0;
    for (let k = 0; k < word.length; k++) {
        const r = row + dr * k;
        const c = col + dc * k;
        const cur = at(r, c);
        if (cur) {
            if (cur !== word[k]) return false;
            crossings++;
        } else {
            // a fresh letter must not touch a neighbour sideways (that would spell a stray word)
            if (at(r + dc, c + dr) || at(r - dc, c - dr)) return false;
        }
    }
    // a word may only overlap by crossing: never lie along an existing word
    return crossings < word.length;
}

function place(grid: string[], p: Placement) {
    const dr = p.dir === 'down' ? 1 : 0;
    const dc = p.dir === 'across' ? 1 : 0;
    for (let k = 0; k < p.word.length; k++)
        grid[(p.row + dr * k) * SIZE + p.col + dc * k] = p.word[k];
}

/** Build a crossword with up to `count` words (all of them crossing at least one other). */
export function generate(
    count: number,
    random: () => number = Math.random,
): Crossword {
    let best: Placement[] = [];
    for (let attempt = 0; attempt < 40; attempt++) {
        const pool = shuffle(BANK, random).filter(
            ([w]) => w.length >= 3 && w.length <= 8,
        );
        const grid: string[] = new Array(SIZE * SIZE).fill('');
        const placed: Placement[] = [];
        const first = pool.shift()!;
        const start = {
            word: first[0],
            clue: first[1],
            row: Math.floor(SIZE / 2),
            col: Math.floor((SIZE - first[0].length) / 2),
            dir: 'across' as const,
        };
        place(grid, start);
        placed.push(start);
        for (const [word, clue] of pool) {
            if (placed.length >= count) break;
            if (placed.some((p) => p.word === word)) continue;
            let spot: Placement | null = null;
            for (const dir of shuffle<'across' | 'down'>(
                ['across', 'down'],
                random,
            )) {
                for (const p of shuffle(placed, random)) {
                    if (p.dir === dir) continue;
                    for (let i = 0; i < p.word.length && !spot; i++) {
                        for (let j = 0; j < word.length && !spot; j++) {
                            if (p.word[i] !== word[j]) continue;
                            const row =
                                p.dir === 'across' ? p.row - j : p.row + i;
                            const col =
                                p.dir === 'across' ? p.col + i : p.col - j;
                            if (row < 0 || col < 0) continue;
                            if (fits(grid, word, row, col, dir))
                                spot = { word, clue, row, col, dir };
                        }
                    }
                    if (spot) break;
                }
                if (spot) break;
            }
            if (spot) {
                place(grid, spot);
                placed.push(spot);
            }
        }
        if (placed.length > best.length) best = placed;
        if (best.length >= count) break;
    }
    return layout(best);
}

/** Trim to the used area and number the clues the usual way (reading order of word starts). */
export function layout(placed: Placement[]): Crossword {
    const cellsOf = (p: Placement) =>
        [...p.word].map(
            (_, k) =>
                [
                    p.row + (p.dir === 'down' ? k : 0),
                    p.col + (p.dir === 'across' ? k : 0),
                ] as const,
        );
    const all = placed.flatMap(cellsOf);
    const minR = Math.min(...all.map(([r]) => r));
    const maxR = Math.max(...all.map(([r]) => r));
    const minC = Math.min(...all.map(([, c]) => c));
    const maxC = Math.max(...all.map(([, c]) => c));
    const rows = maxR - minR + 1;
    const cols = maxC - minC + 1;
    const cells: string[] = new Array(rows * cols).fill('');
    for (const p of placed) {
        cellsOf(p).forEach(
            ([r, c], k) => (cells[(r - minR) * cols + (c - minC)] = p.word[k]),
        );
    }
    const starts = placed
        .map((p) => ({ ...p, row: p.row - minR, col: p.col - minC }))
        .sort(
            (a, b) =>
                a.row - b.row || a.col - b.col || (a.dir === 'across' ? -1 : 1),
        );
    const numbers: number[] = new Array(rows * cols).fill(0);
    const numberAt = new Map<string, number>();
    let n = 0;
    for (const s of starts) {
        const key = `${s.row},${s.col}`;
        if (!numberAt.has(key)) numberAt.set(key, ++n);
        numbers[s.row * cols + s.col] = numberAt.get(key)!;
    }
    const entries: Entry[] = starts.map((s) => ({
        number: numberAt.get(`${s.row},${s.col}`)!,
        dir: s.dir,
        row: s.row,
        col: s.col,
        answer: s.word,
        clue: s.clue,
    }));
    return { rows, cols, cells, entries, numbers };
}

/** The cell indexes an entry covers. */
export function entryCells(cw: Crossword, e: Entry): number[] {
    return [...e.answer].map(
        (_, k) =>
            (e.row + (e.dir === 'down' ? k : 0)) * cw.cols +
            e.col +
            (e.dir === 'across' ? k : 0),
    );
}
