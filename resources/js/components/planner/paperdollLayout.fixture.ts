import type { DollArt, DollLayout } from '@poe2-toolkit/paperdoll-scene';
import { UNKNOWN_ITEM } from '@/lib/itemTooltip';
import type { PlanReference, ReferenceItemBase } from '@/lib/planReferences';

/** A piece of art named by what it is. */
function art(name: string): DollArt {
    return { image: `${name}.dds`, image4k: `${name}4k.dds` };
}

/** A slot of the panel, one cell (78) per `cells`. */
function slot(
    id: string,
    inventoryType: string,
    x: number,
    y: number,
    cells: [number, number],
    extra: Partial<DollLayout['slots'][number]> = {},
): DollLayout['slots'][number] {
    return {
        id,
        inventoryType,
        x,
        y,
        width: cells[0] * 78,
        height: cells[1] * 78,
        ...extra,
    };
}

/** The weapon set tabs of the panel of two or of three sets (those sit further apart). */
function tabs(sets: 2 | 3): DollLayout['weaponSetTabs'] {
    return ([1, 2, 3] as const)
        .filter((set) => set <= sets)
        .map((set) => ({
            set,
            sets,
            side: 'weapon' as const,
            x: (sets === 3 ? 100 : 130) + set * 60,
            y: 48,
            width: 56,
            height: 48,
            active: art(`Swap${set}Active`),
            inactive: art(`Swap${set}Inactive`),
        }));
}

/**
 * A small equipment panel in paperdoll-extractor's shape: the slots the planner tests
 * use, at made-up places, the weapon set tabs of two and of three sets.
 */
export const PAPERDOLL_LAYOUT: DollLayout = {
    width: 980,
    height: 764,
    view: { x: 0, y: 30, width: 980, height: 734 },
    cell: 78,
    background: art('Panel'),
    slots: [
        slot('Weapon1', 'Weapon', 130, 70, [2, 4], { weaponSet: 1 }),
        slot('Offhand1', 'Offhand', 690, 70, [2, 4], { weaponSet: 1 }),
        slot('Weapon2', 'Weapon', 130, 70, [2, 4], { weaponSet: 2 }),
        slot('Offhand2', 'Offhand', 690, 70, [2, 4], { weaponSet: 2 }),
        slot('Weapon3', 'Weapon', 130, 70, [2, 4], {
            weaponSet: 3,
            unlockable: true,
        }),
        slot('Offhand3', 'Offhand', 690, 70, [2, 4], {
            weaponSet: 3,
            unlockable: true,
        }),
        slot('Helm1', 'Helm', 408, 62, [2, 2]),
        slot('BodyArmour1', 'BodyArmour', 408, 238, [2, 3]),
        slot('Belt1', 'Belt', 408, 490, [2, 1]),
        slot('Ring1', 'Ring', 330, 380, [1, 1]),
        slot('Ring3', 'Ring', 294, 218, [1, 1], { unlockable: true }),
        slot('Charm1', 'Flask', 367, 621, [1, 1], {
            itemClasses: ['UtilityFlask'],
            locked: art('CharmBlocker'),
        }),
    ],
    pieces: [],
    weaponSetTabs: [...tabs(2), ...tabs(3)],
    otherSetSlots: [],
    sockets: {
        ring: 'SocketEmpty',
        width: 62,
        height: 62,
        pitch: 78,
        offset: { x: -2, y: -5 },
    },
};

/** A base reference as the server resolves one, with what item-core and the doll read of it. */
export function baseReference(
    name: string,
    base: Partial<ReferenceItemBase> &
        Pick<ReferenceItemBase, 'itemClass' | 'inventoryType'>,
    id = name,
): PlanReference {
    return {
        type: 'base',
        id,
        name,
        icon: `/icons/poe2/${name}.png`,
        item: {
            ...UNKNOWN_ITEM,
            name,
            classFlags: [],
            twoHanded: false,
            width: 2,
            height: 2,
            maxSockets: 1,
            maxQuality: 20,
            socketCap: 3,
            qualityCap: 30,
            socketsAs: null,
            rarities: ['normal', 'magic', 'rare', 'unique'],
            implicits: [],
            ...base,
        },
    };
}
