/**
 * The settings Cold case can be played in: rooms, furniture names, the cast and the victim. All of it is our own invention.
 * The engine only knows the six furniture ids; a theme decides what each one is called (plant/shelf/table fill a square,
 * chair/rug/bed can be occupied). Object labels must read well after "a"/"an".
 */
export type ThemeId =
    'manor' | 'station' | 'liner' | 'studio' | 'lodge' | 'office';

export interface Theme {
    id: ThemeId;
    label: string;
    intro: string;
    victim: string;
    rooms: string[];
    objects: Record<
        'plant' | 'shelf' | 'table' | 'chair' | 'rug' | 'bed',
        string
    >;
    /** [name, job]; names need at least eight different first letters */
    cast: [string, string][];
    /** what a window is called here */
    window: string;
    /**
     * The setting's own thing statements can mention. `edge` sits on outer walls, `spot` marks floor squares, `area` turns whole
     * rooms (named from `outdoor`) into it. `yes` and `no` finish "I was …".
     */
    feature: {
        place: 'edge' | 'spot' | 'area';
        label: string;
        yes: string;
        no: string;
        outdoor?: string[];
    };
    /** how the floors are tinted */
    hue: number;
}

export const THEMES: Theme[] = [
    {
        id: 'manor',
        label: 'Blackmoor Manor',
        intro: 'Lord Ashby never made it to dessert.',
        victim: 'Lord Ashby',
        rooms: [
            'Library',
            'Ballroom',
            'Cellar',
            'Kitchen',
            'Study',
            'Parlour',
            'Gallery',
            'Nursery',
            'Chapel',
        ],
        objects: {
            plant: 'fern',
            shelf: 'bookcase',
            table: 'table',
            chair: 'armchair',
            rug: 'rug',
            bed: 'chaise',
        },
        cast: [
            ['Agnes', 'Housekeeper'],
            ['Barnaby', 'Butler'],
            ['Cordelia', 'Heiress'],
            ['Dr. Finch', 'Physician'],
            ['Edmund', 'Nephew'],
            ['Florence', 'Governess'],
            ['Gideon', 'Gamekeeper'],
            ['Harriet', 'Widow'],
            ['Ivo', 'Painter'],
            ['Judge Crane', 'Old friend'],
            ['Lottie', 'Maid'],
            ['Major Pike', 'Soldier'],
        ],
        window: 'window',
        feature: {
            place: 'edge',
            label: 'fireplace',
            yes: 'warming myself at a fireplace',
            no: 'nowhere near a fireplace',
        },
        hue: 20,
    },
    {
        id: 'station',
        label: 'Orbital Station',
        intro: 'Commander Vale stopped answering at 03:00 station time.',
        victim: 'Commander Vale',
        rooms: [
            'Bridge',
            'Airlock',
            'Med Bay',
            'Galley',
            'Reactor',
            'Quarters',
            'Hydroponics',
            'Lab',
            'Cargo',
        ],
        objects: {
            plant: 'grow pod',
            shelf: 'server rack',
            table: 'console',
            chair: 'jump seat',
            rug: 'floor hatch',
            bed: 'bunk',
        },
        cast: [
            ['Anika', 'Pilot'],
            ['Boone', 'Engineer'],
            ['Chen', 'Medic'],
            ['Dmitri', 'Miner'],
            ['Echo', 'Android'],
            ['Farah', 'Botanist'],
            ['Grit', 'Security'],
            ['Hale', 'Scientist'],
            ['Imani', 'Comms'],
            ['Jax', 'Stowaway'],
            ['Kepler', 'Navigator'],
            ['Mox', 'Cook'],
        ],
        window: 'viewport',
        feature: {
            place: 'edge',
            label: 'airlock hatch',
            yes: 'at an airlock hatch',
            no: 'not at any airlock hatch',
        },
        hue: 215,
    },
    {
        id: 'liner',
        label: 'The Night Liner',
        intro: 'Somewhere past midnight, the Countess went quiet for good.',
        victim: 'The Countess',
        rooms: [
            'Saloon',
            'Library',
            'Casino',
            'Galley',
            'Cabins',
            'Wheelhouse',
            'Lounge',
            'Hold',
            'Spa',
        ],
        objects: {
            plant: 'potted palm',
            shelf: 'luggage rack',
            table: 'card table',
            chair: 'deck chair',
            rug: 'runner',
            bed: 'berth',
        },
        cast: [
            ['Antoine', 'Chef'],
            ['Bea', 'Singer'],
            ['Captain Roe', 'Captain'],
            ['Desmond', 'Card shark'],
            ['Estelle', 'Actress'],
            ['Felix', 'Steward'],
            ['Greta', 'Banker'],
            ['Hugo', 'Author'],
            ['Ines', 'Dancer'],
            ['Jules', 'Pianist'],
            ['Marlowe', 'Detective'],
            ['Vera', 'Jeweller'],
        ],
        window: 'porthole',
        feature: {
            place: 'area',
            label: 'open deck',
            yes: 'out in the open air',
            no: 'indoors',
            outdoor: ['Sun Deck', 'Promenade', 'Bow'],
        },
        hue: 185,
    },
    {
        id: 'studio',
        label: 'Backlot 9',
        intro: 'The director yelled cut. Then someone else did something worse.',
        victim: 'The Director',
        rooms: [
            'Sound Stage',
            'Wardrobe',
            'Makeup',
            'Edit Suite',
            'Prop Store',
            'Green Room',
            'Office',
            'Set',
            'Canteen',
        ],
        objects: {
            plant: 'fake tree',
            shelf: 'prop shelf',
            table: 'camera rig',
            chair: 'folding chair',
            rug: 'red carpet',
            bed: 'daybed',
        },
        cast: [
            ['Ace', 'Stunt double'],
            ['Bianca', 'Lead actor'],
            ['Cyrus', 'Producer'],
            ['Dot', 'Costumer'],
            ['Eli', 'Writer'],
            ['Frankie', 'Gaffer'],
            ['Gloria', 'Agent'],
            ['Hank', 'Grip'],
            ['Iris', 'Editor'],
            ['Kofi', 'Composer'],
            ['Nova', 'Extra'],
            ['Sal', 'Caterer'],
        ],
        window: 'window',
        feature: {
            place: 'spot',
            label: 'spotlight',
            yes: 'standing in a spotlight',
            no: 'out of the spotlights',
        },
        hue: 320,
    },
    {
        id: 'lodge',
        label: 'Frostpeak Lodge',
        intro: 'The road is snowed in, and the lodge owner is stone cold.',
        victim: 'Old Morrow',
        rooms: [
            'Bar',
            'Fireside',
            'Boot Room',
            'Kitchen',
            'Sauna',
            'Bunk Room',
            'Cellar',
            'Ski Shed',
            'Loft',
        ],
        objects: {
            plant: 'pine',
            shelf: 'ski rack',
            table: 'barrel',
            chair: 'stool',
            rug: 'bear rug',
            bed: 'cot',
        },
        cast: [
            ['Alma', 'Bartender'],
            ['Bjorn', 'Guide'],
            ['Carmen', 'Climber'],
            ['Dale', 'Trapper'],
            ['Elsa', 'Ski coach'],
            ['Finn', 'Plough driver'],
            ['Gwen', 'Tourist'],
            ['Holt', 'Ranger'],
            ['Ida', 'Cook'],
            ['Knox', 'Drifter'],
            ['Petra', 'Photographer'],
            ['Rune', 'Heir'],
        ],
        window: 'window',
        feature: {
            place: 'area',
            label: 'snow',
            yes: 'outside in the snow',
            no: 'indoors',
            outdoor: ['Woodpile', 'Ski Run', 'Driveway'],
        },
        hue: 150,
    },
    {
        id: 'office',
        label: 'Fourth Floor',
        intro: 'Someone in Accounts finally had enough of the boss.',
        victim: 'The Boss',
        rooms: [
            'Cubicles',
            'Boardroom',
            'Break Room',
            'Server Room',
            'Reception',
            'Mail Room',
            'Archive',
            'Corner Office',
            'Copy Room',
        ],
        objects: {
            plant: 'ficus',
            shelf: 'filing cabinet',
            table: 'desk',
            chair: 'swivel chair',
            rug: 'mat',
            bed: 'sofa',
        },
        cast: [
            ['Amir', 'Intern'],
            ['Brenda', 'HR'],
            ['Curtis', 'Sales'],
            ['Deb', 'Payroll'],
            ['Evan', 'IT'],
            ['Fiona', 'Legal'],
            ['Glen', 'Janitor'],
            ['Hana', 'Design'],
            ['Irwin', 'Accounts'],
            ['Jo', 'Temp'],
            ['Lars', 'Manager'],
            ['Priya', 'Analyst'],
        ],
        window: 'window',
        feature: {
            place: 'spot',
            label: 'camera view',
            yes: 'seen by a security camera',
            no: 'off camera',
        },
        hue: 45,
    },
];

export function themeById(id: string): Theme {
    return THEMES.find((t) => t.id === id) ?? THEMES[0];
}
