/** The colour an ascendancy's name is set in, by that name; the others keep the ember. */
const TINTS: Readonly<Record<string, string>> = {
    'Blood Mage': '#ec5a4f',
    Infernalist: '#ff8a3c',
    Lich: '#8fa4ff',
    'Abyssal Lich': '#8fd43f',
    Stormweaver: '#a98bff',
    Chronomancer: '#7fa6ff',
    'Disciple of Varashta': '#5fc3bd',
};

export function ascendancyTint(name: string | null): string | undefined {
    return name === null ? undefined : TINTS[name];
}

const CLASS_RINGS: Readonly<Record<string, string>> = {
    Witch: '#6c61e5',
    Ranger: '#aee561',
    Duelist: '#e59861',
    Shadow: '#61c4e5',
    Warrior: '#e56c61',
    Sorceress: '#e56c61',
    Huntress: '#61aee5',
    Mercenary: '#e5ae61',
    Monk: '#6182e5',
    Druid: '#61e582',
};

const ASCENDANCY_RINGS: Readonly<Record<string, string>> = {
    ...TINTS,
    Deadeye: '#6198e5',
    Pathfinder: '#7f9fd0',
    'Master at Arms': '#7fb573',
    Knight: '#e8c766',
    Assassin: '#5a86d8',
    Infiltrator: '#e5ae61',
    Titan: '#e59861',
    Warbringer: '#e58261',
    'Smith of Kitava': '#ff5f45',
    Amazon: '#c8b068',
    'Spirit Walker': '#e561da',
    Ritualist: '#a06ce8',
    Tactician: '#e5ae61',
    Witchhunter: '#61c4e5',
    'Gemling Legionnaire': '#c9a06a',
    'Martial Artist': '#61aee5',
    Invoker: '#c79ad0',
    'Acolyte of Chayula': '#e56198',
    Oracle: '#6182e5',
    Shaman: '#ff7a3c',
};

/** Of a class or an ascendancy the table does not know yet. */
const PLAIN_RING = '#b1a497';

/** The colours of a medallion's ring, by the names: its class' half and its ascendancy's. */
export function ringTints(
    className: string,
    ascendancy: string | null,
): { class: string; ascendancy: string } {
    const own = CLASS_RINGS[className] ?? PLAIN_RING;

    return {
        class: own,
        ascendancy:
            ascendancy === null
                ? own
                : (ASCENDANCY_RINGS[ascendancy] ?? PLAIN_RING),
    };
}
