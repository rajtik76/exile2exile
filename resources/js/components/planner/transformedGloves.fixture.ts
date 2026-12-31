import { baseReference } from '@/components/planner/paperdollLayout.fixture';
import type { PlanReference } from '@/lib/planReferences';

const GLOVES = { itemClass: 'Gloves', inventoryType: 'Gloves' };

/** A mod of one roll, as the server resolves it for a unique. */
function speed(text: string, min: number, max: number) {
    return {
        name: null,
        generationType: 'Unique',
        level: 1,
        stats: [text],
        rolls: [{ stat: 'speed', min, max }],
    };
}

const OWN = baseReference('Stitched Gloves', GLOVES).item!;

/** Unique gloves of one mod, with what they turn into on a Martial Artist. */
export const CARESS: PlanReference = {
    type: 'unique',
    id: 'Caress',
    name: 'Caress',
    category: 'Unique Gloves',
    implicits: [],
    baseType: 'Stitched Gloves',
    item: OWN,
    baseItems: {
        'Stitched Gloves': OWN,
        'Fists of Stone': {
            ...OWN,
            name: 'Fists of Stone',
            unmodifiable: true,
            implicits: ['HandWrapsImplicit'],
        },
    },
    uniqueItem: null,
    definition: {
        unique: 'Caress',
        base: 'Stitched Gloves',
        explicits: [{ id: 'Speed' }],
    },
    uniqueMods: {
        Speed: speed('(10-15)% increased Attack Speed', 10, 15),
        HandWrapsSpeed: {
            ...speed('(4-8)% more Attack Speed', 4, 8),
            transformedFrom: 'Speed',
        },
        HandWrapsImplicit: {
            ...speed('Has +3 to Evasion Rating per 2 player levels', 3, 3),
            transformedFrom: null,
        },
    },
};
