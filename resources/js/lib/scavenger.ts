/** Scavenger-hunt bingo: a card of small things to find, the same card for the whole family on a given day. Pure and seedable. */

function hashSeed(text: string): number {
    let h = 2166136261;
    for (let i = 0; i < text.length; i++) {
        h ^= text.charCodeAt(i);
        h = Math.imul(h, 16777619);
    }
    return h >>> 0;
}

function rng(seed: number): () => number {
    let a = seed >>> 0;
    return () => {
        a = (a + 0x6d2b79f5) >>> 0;
        let t = a;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

export interface Hunt {
    id: string;
    label: string;
    blurb: string;
    items: string[];
}

export const HUNTS: Hunt[] = [
    {
        id: 'house',
        label: 'Around the house',
        blurb: 'Hunt for things indoors',
        items: [
            'Something red',
            'Something that starts with B',
            'A book with an animal on it',
            'Something soft',
            'A key',
            'Something round',
            'A photo of someone you love',
            'Something that makes noise',
            'Something made of wood',
            'A sock without its pair',
            'Something that is older than you',
            'Something shiny',
            'A toy you loved when you were little',
            'Something with a button',
            'Something blue',
            'A spoon',
            'Something you can read',
            'Something that smells good',
            'A thing that needs batteries',
            'Something with wheels',
            'A plant',
            'Something that lights up',
            'Something heavy',
            'A thing with a zipper',
            'Something you can fold',
            'A cup with a picture',
            'Something that starts with S',
            'A thing that is yellow',
            'A pillow',
            'Something smaller than your thumb',
            'A thing with stripes',
            'Something that is cold',
            'A coin',
            'A pair of shoes',
            'Something with a face on it',
        ],
    },
    {
        id: 'outside',
        label: 'Outside walk',
        blurb: 'Spot these on a walk',
        items: [
            'A bird',
            'A yellow flower',
            'A pinecone or an acorn',
            'A red car',
            'Someone walking a dog',
            'A squirrel',
            'A mailbox',
            'A smooth stone',
            'A feather',
            'A cloud that looks like something',
            'A puddle',
            'A leaf bigger than your hand',
            'A fence',
            'A bicycle',
            'A stop sign',
            'An ant',
            'A tree with a hole',
            'A butterfly or a bee',
            'A flag',
            'Something that is purple',
            'A shadow shaped like an animal',
            'A house number with a 7',
            'A bench',
            'A stick shaped like a Y',
            'A cat',
            'A bus or a truck',
            'A thing that is orange',
            'A garden',
            'A weed with a flower',
            'A chimney',
            'Moss',
            'A sign with a picture',
            'A dandelion',
            'Someone smiling',
            'A plane in the sky',
        ],
    },
    {
        id: 'car',
        label: 'Road trip',
        blurb: 'Look out the window',
        items: [
            'A license plate from another state',
            'A cow',
            'A bridge',
            'A truck with a trailer',
            'A tunnel',
            'A water tower',
            'A red barn',
            'A horse',
            'A yellow car',
            'A motorcycle',
            'A gas station',
            'A sign with a number 5',
            'A river or a lake',
            'A cloud shaped like an animal',
            'A railroad crossing',
            'A hot air balloon or a plane',
            'A hill with trees',
            'A wind turbine',
            'A fast-food sign you know',
            'A billboard',
            'A dog in a car',
            'A bus',
            'A tractor',
            'A boat',
            'Someone waving',
            'A roundabout',
            'A convertible',
            'A police car',
            'A cemetery or a church',
            'A town name that starts with M',
            'A bird on a wire',
            'A fire truck',
            'A mountain',
            'A field of flowers',
            'A road sign with an animal',
        ],
    },
    {
        id: 'kitchen',
        label: 'Kitchen & dinner',
        blurb: 'Find it in the kitchen',
        items: [
            'Something green you can eat',
            'A fruit',
            'A spice that smells nice',
            'A tool for stirring',
            'Something in a can',
            'A thing that is cold',
            'Something that starts with C',
            'Something you can pour',
            'Something sweet',
            'Something sour',
            'A thing with a lid',
            'A bowl',
            'Something orange you can eat',
            'A thing you can squeeze',
            'A grain such as rice or oats',
            'A thing made of glass',
            'A food that is crunchy',
            'Something from a plant',
            'A thing that has a timer',
            'A cup',
            'A thing with a handle',
            'Something sticky',
            'Something you can slice',
            'A magnet on the fridge',
            'A food that is yellow',
            'Something you can peel',
            'A tea or coffee thing',
            'A thing that is round and flat',
            'Something with seeds',
            'A utensil that is not a fork',
            'A thing that starts with P',
            'A food that grows underground',
            'A snack',
            'A label with a picture',
            'Something that is hot',
        ],
    },
];

export const SIZES = [
    { n: 3, label: '3×3' },
    { n: 4, label: '4×4' },
    { n: 5, label: '5×5' },
] as const;

/** n×n items, the same for everyone for a given day, hunt and size . */
export function card(huntId: string, n: number, dateIso: string): string[] {
    const hunt = HUNTS.find((h) => h.id === huntId) ?? HUNTS[0];
    const random = rng(hashSeed(`${dateIso}:${hunt.id}:${n}`));
    const pool = hunt.items.slice();
    for (let i = pool.length - 1; i > 0; i--) {
        const j = Math.floor(random() * (i + 1));
        [pool[i], pool[j]] = [pool[j], pool[i]];
    }
    return pool.slice(0, n * n);
}

/** The winning lines as lists of indexes: every row, column and both diagonals. */
export function lines(n: number): number[][] {
    const out: number[][] = [];
    for (let r = 0; r < n; r++)
        out.push(Array.from({ length: n }, (_, c) => r * n + c));
    for (let c = 0; c < n; c++)
        out.push(Array.from({ length: n }, (_, r) => r * n + c));
    out.push(Array.from({ length: n }, (_, k) => k * n + k));
    out.push(Array.from({ length: n }, (_, k) => k * n + (n - 1 - k)));
    return out;
}

/** The lines fully ticked. */
export function bingos(n: number, found: boolean[]): number[][] {
    return lines(n).filter((l) => l.every((i) => found[i]));
}
