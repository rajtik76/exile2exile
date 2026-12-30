import { expect, test } from 'vitest';
import {
    ascendancyGroups,
    ascendancySkillIds,
    ascendancySkillSource,
    hasOwnRow,
    itemSkillIds,
    skillOrigins,
    withAscendancySkills,
    withoutLostSkills,
    withPhaseSkills,
} from '@/lib/ascendancySkills';
import { emptyAllocation, emptySection } from '@/lib/planner';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import { MAX_GEM_GROUPS } from '@/types/planner';
import type { GemGroup, ItemPlan } from '@/types/planner';

const gem = (id: string, types: string[] = [], cannotBeSupported = false) =>
    ({
        type: 'gem',
        id,
        name: id,
        gem: { skillTypes: { types, minionTypes: [], cannotBeSupported } },
    }) as unknown as PlanReference;

const group = (id: string, ...gems: string[]): GemGroup => ({
    id,
    gems: gems.map((name) => ({ type: 'gem', id: name })),
});

const MAP: ReferenceMap = Object.fromEntries(
    [
        gem('Remnants'),
        gem('Exsanguinate'),
        gem('Arc'),
        gem('Command', ['CommandsMinions']),
        gem('Apparition', [], true),
    ].map((reference) => [`gem:${reference.id}`, reference]),
);

const skills = (groups: GemGroup[]) => groups.map(({ gems }) => gems[0].id);

test("the ascendancy's skills join the groups once, after the author's own", () => {
    const groups = [group('a', 'Arc'), group('b', 'Exsanguinate', 'Heft')];
    const next = withAscendancySkills(
        groups,
        ['Remnants', 'Exsanguinate'],
        MAP,
    );

    expect(skills(next)).toEqual(['Arc', 'Exsanguinate', 'Remnants']);
    expect(next.slice(0, 2)).toEqual(groups);
    expect(withAscendancySkills(next, ['Remnants', 'Exsanguinate'], MAP)).toBe(
        next,
    );
});

test('a skill joins once its reference is known, and only one with a row of its own', () => {
    expect(withAscendancySkills([], ['Unknown'], MAP)).toEqual([]);
    expect(withAscendancySkills([], ['Command', 'Apparition'], MAP)).toEqual(
        [],
    );
    expect(hasOwnRow(MAP['gem:Remnants'])).toBe(true);
    // An older era's gem has no types.
    expect(hasOwnRow({ type: 'gem', id: 'Old', name: 'Old' })).toBe(true);
});

test('a full plan takes no more', () => {
    const full = Array.from({ length: MAX_GEM_GROUPS }, (_, index) =>
        group(`g${index}`, `Skill${index}`),
    );

    expect(withAscendancySkills(full, ['Remnants'], MAP)).toBe(full);
});

test('each phase gets its own skills, and one no longer given keeps its supports', () => {
    const plan = {
        sections: {
            one: emptySection(),
            two: {
                ...emptySection(),
                gems: {
                    ...emptySection().gems,
                    groups: [group('b', 'Exsanguinate', 'Heft')],
                },
            },
        },
    };
    const next = withPhaseSkills(plan, { one: ['Remnants'], two: [] }, MAP);

    expect(skills(next.sections.one.gems.groups!)).toEqual(['Remnants']);
    expect(next.sections.two).toBe(plan.sections.two);
    expect(withPhaseSkills(next, { one: ['Remnants'], two: [] }, MAP)).toBe(
        next,
    );
});

test('an added skill is from the passive that grants it', () => {
    const list = [
        { node: 1, ascendancy: 'Blood Mage', gem: 'Exsanguinate' },
        {
            node: 2,
            ascendancy: 'Blood Mage',
            options: [
                { id: 21, gem: 'Remnants' },
                { id: 22, gem: 'Apparition' },
            ],
        },
    ];
    const ascendancy = {
        id: 'Blood Mage',
        internalId: 'Witch2',
        name: 'Blood Mage',
    };
    const allocation = { ...emptyAllocation(), allocated: [2] };
    const sourceOf = (gem: string) =>
        ascendancySkillSource(list, ascendancy, allocation, gem);

    expect(sourceOf('Remnants')).toEqual({ type: 'tree', node: 2 });
    expect(sourceOf('Exsanguinate')).toBeUndefined();
    expect(
        withAscendancySkills([], ['Remnants'], MAP, sourceOf)[0].source,
    ).toEqual({ type: 'tree', node: 2 });
});

test('the ascendancy holds the first group of each of its skills', () => {
    const groups = [
        group('a', 'Arc'),
        group('b', 'Remnants'),
        group('c', 'Remnants'),
    ];

    expect([...ascendancyGroups(groups, ['Remnants', 'Gone'], MAP)]).toEqual([
        1,
    ]);
});

test("reads an equipped base's skill and a unique's", () => {
    const slot = (type: 'base' | 'unique', id: string) =>
        ({ base: { type, id } }) as ItemPlan;
    const map = {
        'base:Wand': { item: { grantedSkills: [{ gem: 'Exsanguinate' }] } },
        'unique:Ring': {
            uniqueMods: { mod: { grantedSkills: [{ gem: 'Remnants' }] } },
        },
    } as unknown as ReferenceMap;

    expect(
        itemSkillIds(
            {
                weapon1: slot('base', 'Wand'),
                ring1: slot('unique', 'Ring'),
                belt: slot('base', 'Unknown'),
            },
            map,
        ),
    ).toEqual(new Set(['Exsanguinate', 'Remnants']));
});

test("a phase has its ascendancy's skills by its passives, none before the list loads", () => {
    const list = [
        {
            node: 1,
            ascendancy: 'Blood Mage',
            gem: 'Remnants',
        },
        { node: 2, ascendancy: 'Blood Mage', gem: 'Exsanguinate' },
        {
            node: 3,
            ascendancy: 'Blood Mage',
            options: [
                { id: 31, gem: 'Arc' },
                { id: 32, gem: 'Command' },
            ],
        },
    ];
    const bloodMage = {
        id: 'Blood Mage',
        internalId: 'Witch2',
        name: 'Blood Mage',
    };
    const of = (allocated: number[], variantChoices = {}) =>
        ascendancySkillIds(list, bloodMage, {
            ...emptySection().tree.allocation!,
            allocated,
            variantChoices,
        });

    expect(of([])).toEqual([]);
    expect(of([1])).toEqual(['Remnants']);
    expect(of([2, 3])).toEqual(['Exsanguinate', 'Arc']);
    expect(of([3], { 3: 32 })).toEqual(['Command']);
    expect(ascendancySkillIds(list, bloodMage, undefined)).toEqual([]);
    expect(ascendancySkillIds(null, bloodMage, undefined)).toEqual([]);
    expect(ascendancySkillIds(list, null, undefined)).toEqual([]);
});

test('a skill no longer given goes, one with supports stays', () => {
    const groups = [
        group('a', 'Arc'),
        group('b', 'Remnants'),
        group('c', 'Exsanguinate', 'Heft'),
    ];
    const both = ['Remnants', 'Exsanguinate'];

    expect(skills(withoutLostSkills(groups, both, []))).toEqual([
        'Arc',
        'Exsanguinate',
    ]);
    expect(withoutLostSkills(groups, both, ['Remnants'])).toBe(groups);
    // Never the ascendancy's: the author's own.
    expect(withoutLostSkills(groups, [], [])).toBe(groups);
});

test("a lost skill stays while it holds the author's level or quality", () => {
    const bare = group('a', 'Remnants');
    const own: GemGroup = {
        id: 'b',
        gems: [{ type: 'gem', id: 'Remnants', level: 18 }],
    };

    expect(withoutLostSkills([bare], ['Remnants'], [])).toEqual([]);
    expect(withoutLostSkills([own], ['Remnants'], [])).toEqual([own]);

    const ofOneSet = { ...bare, weaponSets: [1] };

    expect(withoutLostSkills([ofOneSet], ['Remnants'], [])).toEqual([ofOneSet]);
});

test('tells what gives a skill by its source, else by the ascendancy', () => {
    const slots = {
        weapon1: { name: 'Doom Needle', base: { type: 'base', id: 'Wand' } },
        ring1: { name: '', base: { type: 'unique', id: 'Ring' } },
    } as unknown as Record<string, ItemPlan>;
    const map = {
        'unique:Ring': { name: 'Ring of Life' },
    } as unknown as ReferenceMap;
    const from = (slot: string): GemGroup => ({
        ...group(slot, 'Screams'),
        source: { type: 'item', slot },
    });
    const groups = [
        from('weapon1'),
        from('ring1'),
        from('helmet'),
        group('a', 'Exsanguinate'),
        group('b', 'Arc'),
    ];

    expect([
        ...skillOrigins(
            groups,
            { name: 'Blood Mage', groups: new Set([3]) },
            slots,
            map,
        ),
    ]).toEqual([
        [0, 'Doom Needle'],
        [1, 'Ring of Life'],
        [3, 'Blood Mage'],
    ]);
});
