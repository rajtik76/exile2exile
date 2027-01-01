import { expect, test } from 'vitest';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import type { GemGroup, ItemSlot } from '@/types/planner';
import {
    isOverSocketLimit,
    skillSlotData,
    skillSlotMoveProblem,
    skillSlots,
    socketProblem,
    socketedSwapProblem,
    supportMoveProblem,
    withSkillsSwapped,
    withSocketedSkillSwapped,
    withSupportsSwapped,
} from './skillSlots';
import type { KalguuranLimits, PhaseCharacter } from './skillSlots';

const slot = (id: string): ItemSlot => ({ type: 'gem', id });
const group = (id: string, ...gems: string[]): GemGroup => ({
    id,
    gems: gems.map(slot),
});
const ids = (groups: GemGroup[]) =>
    groups.map(({ gems }) => gems.map((gem) => gem.id));

type Gem = NonNullable<PlanReference['gem']>;

const reference = (id: string, gem: Partial<Gem>): PlanReference => ({
    type: 'gem',
    id,
    name: id,
    gem: { name: id, kind: 'active', ...gem } as Gem,
});

const skill = (id: string, types: string[], gem: Partial<Gem> = {}) =>
    reference(id, {
        type: 'active',
        origins: ['uncut'],
        maxSupportSockets: 5,
        skillTypes: { types, minionTypes: [], cannotBeSupported: false },
        ...gem,
    });

const support = (id: string, requires: string[], gem: Partial<Gem> = {}) =>
    reference(id, {
        kind: 'support',
        type: 'support',
        origins: ['uncut'],
        maxSupportSockets: 0,
        supportRule: {
            requires,
            excludes: [],
            adds: [],
            addsMinion: [],
            gemsOnly: false,
            ignoreMinionTypes: false,
        },
        families: [],
        ...gem,
    });

const MAP: ReferenceMap = Object.fromEntries(
    [
        skill('Slam', ['Attack']),
        skill('Nova', ['Spell']),
        skill('Parry', ['Attack'], { origins: ['itemBase', 'itemMod'] }),
        skill('Throw', ['Attack'], { origins: ['itemBase', 'weapon'] }),
        {
            ...skill('Blasphemy', ['Buff'], { type: 'meta' }),
            // The support it grants its sockets, whose rule says which skills they take.
            scaling: {
                grantedSkills: [
                    {
                        name: null,
                        skillTypes: null,
                        supportRule: {
                            requires: ['Spell'],
                            excludes: [],
                            adds: [],
                            addsMinion: [],
                            gemsOnly: false,
                            ignoreMinionTypes: false,
                        },
                    },
                ],
            } as unknown as PlanReference['scaling'],
        },
        skill('Curse', ['Spell']),
        support('Heft', ['Attack']),
        reference('OldSupport', { kind: 'support' }),
        reference('OldSkill', {}),
        {
            ...skill('OldMeta', ['Buff'], { type: 'meta' }),
            scaling: {
                grantedSkills: [{ name: null }],
            } as unknown as PlanReference['scaling'],
        },
        support('Tempo', ['Attack'], {
            families: [{ id: 'Speed', name: 'Speed' }],
        }),
        support('TempoTwo', ['Attack'], {
            families: [{ id: 'Speed', name: 'Speed' }],
        }),
        support('Echo', ['Spell']),
        support('Lineage', ['Attack', 'Spell'], { lineage: true }),
        support('Runic', ['Attack', 'Spell'], { origins: ['remnant'] }),
        support('RunicTwo', ['Attack', 'Spell'], { origins: ['remnant'] }),
    ].map((entry) => [`gem:${entry.id}`, entry]),
);

function read(groups: GemGroup[]) {
    const data = skillSlotData(groups, MAP, null);

    return { data, slots: skillSlots(groups, data) };
}

test('a group is a skill with its free sockets, one without gems an empty slot', () => {
    const { slots } = read([group('a', 'Slam', 'Heft'), group('b')]);

    expect(slots[0]).toMatchObject({
        gem: 'Slam',
        supports: ['Heft', null, null, null, null],
    });
    expect(slots[1]).toBeNull();
});

test('a skill is granted only where the data leaves no other way to get it', () => {
    const { slots } = read([
        group('a', 'Parry'),
        group('b', 'Slam'),
        group('c', 'Throw'),
    ]);

    expect(slots.map((entry) => entry?.source)).toEqual([
        'item',
        undefined,
        undefined,
    ]);
    // It moves all the same: the order of the skills is the author's.
    expect(skillSlotMoveProblem(slots, 0, 1)).toBeNull();
    expect(skillSlotMoveProblem(slots, 1, 2)).toBeNull();
    // The free slot at the end.
    expect(skillSlotMoveProblem(slots, 1, 3)).toBeNull();
});

/** What is wrong with each gem in a socket, by `<group id>:<socket>`. */
function problems(groups: GemGroup[], limits: KalguuranLimits | null = null) {
    const data = skillSlotData(groups, MAP, limits);
    const slots = skillSlots(groups, data);

    return Object.fromEntries(
        slots.flatMap((entry, skill) =>
            (entry?.supports ?? []).flatMap((gem, index) => {
                const problem =
                    gem && socketProblem(data, slots, { skill, index }, gem);

                return problem
                    ? [[`${groups[skill].id}:${index}`, problem]]
                    : [];
            }),
        ),
    );
}

test('names what is wrong with a support, by the skill, the category and the limits of all skills', () => {
    const groups = [
        group('a', 'Slam', 'Echo', 'Tempo', 'TempoTwo', 'Lineage', 'Runic'),
        group('b', 'Nova', 'Echo', 'Lineage', 'RunicTwo'),
    ];

    expect(problems(groups, [{ level: 1, count: 1 }])).toEqual({
        'a:0': 'unsupported',
        'a:1': 'category',
        'a:2': 'category',
        'a:3': 'lineage',
        'a:4': 'kalguuran',
        'b:1': 'lineage',
        'b:2': 'kalguuran',
    });
    // Before the limits load nothing is over them.
    expect(problems(groups)).not.toHaveProperty('a:4');
});

test('a meta gem takes the skills of its rule, and supports of them', () => {
    expect(problems([group('a', 'Blasphemy', 'Curse', 'Echo')])).toEqual({});
    expect(problems([group('a', 'Blasphemy', 'Echo', 'Slam')])).toEqual({
        'a:0': 'unsupported',
        'a:1': 'unsupported',
    });
    expect(problems([group('a', 'Slam', 'Curse')])).toEqual({
        'a:0': 'not-support',
    });
});

test('nothing is wrong where the data has no rules to tell by', () => {
    // An older era's gems, and a skill the data lacks: any support may go in.
    expect(
        problems([
            group('a', 'Slam', 'OldSupport', 'Gone'),
            group('b', 'OldSkill', 'Heft'),
            group('c', 'OldMeta', 'Heft'),
            group('d', 'Lost', 'Heft'),
        ]),
    ).toEqual({});
});

test("an older era's gem without its item art shows its icon in the socket", () => {
    const map: ReferenceMap = {
        'gem:Old': reference('Old', { kind: 'support', icon: '/old.png' }),
        'gem:New': reference('New', {
            kind: 'support',
            icon: '/i.png',
            itemArt: '/art.png',
        }),
        'gem:Skill': reference('Skill', { icon: '/skill.png' }),
    };
    const { gems } = skillSlotData(
        [group('a', 'Skill', 'New', 'Old')],
        map,
        null,
    );

    expect(gems.Old.itemArt).toBe('/old.png');
    expect(gems.New.itemArt).toBe('/art.png');
    expect(gems.Skill.itemArt).toBe('/skill.png');
});

test('a picked gem is judged before it is in the plan', () => {
    const groups = [group('a', 'Slam', 'Tempo')];
    const data = skillSlotData(
        groups,
        MAP,
        null,
        undefined,
        MAP['gem:TempoTwo'],
    );
    const slots = skillSlots(groups, data);
    const at = (index: number) =>
        socketProblem(data, slots, { skill: 0, index }, 'TempoTwo');

    expect(at(1)).toBe('category');
    // In place of the one it shares the category with.
    expect(at(0)).toBeNull();
});

test('moves a support, changes two over and closes the gap one leaves', () => {
    const groups = [
        group('a', 'Slam', 'Heft', 'Tempo'),
        group('b', 'Parry', 'Lineage'),
    ];
    const swap = (from: [number, number], to: [number, number]) =>
        ids(
            withSupportsSwapped(
                groups,
                { skill: from[0], index: from[1] },
                { skill: to[0], index: to[1] },
            ),
        );

    expect(swap([0, 0], [1, 4])).toEqual([
        ['Slam', 'Tempo'],
        ['Parry', 'Lineage', 'Heft'],
    ]);
    expect(swap([0, 0], [1, 0])).toEqual([
        ['Slam', 'Lineage', 'Tempo'],
        ['Parry', 'Heft'],
    ]);
    expect(swap([0, 0], [0, 4])[0]).toEqual(['Slam', 'Tempo', 'Heft']);
    // Nothing in the socket it starts from.
    expect(swap([0, 3], [1, 0])).toEqual(ids(groups));
});

test('asks for both supports whether they go where the other was', () => {
    const { data, slots } = read([
        group('a', 'Slam', 'Heft'),
        group('b', 'Nova', 'Lineage', 'Echo'),
    ]);
    const problem = (index: number) =>
        supportMoveProblem(
            data,
            slots,
            { skill: 1, index },
            { skill: 0, index: 0 },
        );

    expect(problem(0)).toBe('unsupported');
    expect(problem(1)).toBe('unsupported');
    expect(
        supportMoveProblem(
            data,
            slots,
            { skill: 1, index: 0 },
            { skill: 0, index: 1 },
        ),
    ).toBeNull();
});

test('a skill takes its supports along, to the free slot last', () => {
    const groups = [
        group('a', 'Slam', 'Heft'),
        group('b', 'Nova', 'Echo'),
        group('c', 'Parry'),
    ];

    expect(ids(withSkillsSwapped(groups, 0, 1))).toEqual([
        ['Nova', 'Echo'],
        ['Slam', 'Heft'],
        ['Parry'],
    ]);
    expect(ids(withSkillsSwapped(groups, 0, 3))).toEqual([
        ['Nova', 'Echo'],
        ['Parry'],
        ['Slam', 'Heft'],
    ]);
});

test('a skill goes into a meta gem with its supports, those without room named', () => {
    const groups = [
        group('a', 'Nova', 'Echo', 'Lineage'),
        group('b', 'Blasphemy'),
        group('c', 'Slam', 'Heft'),
    ];
    const { data, slots } = read(groups);
    const into = { skill: 1, index: 0 };

    expect(socketedSwapProblem(data, slots, into, 0)).toBeNull();
    // Not a skill its rule takes.
    expect(socketedSwapProblem(data, slots, into, 2)).toBe('unsupported');

    const all = withSocketedSkillSwapped(groups, data, into, 0);
    expect(ids(all.groups)).toEqual([
        ['Blasphemy', 'Nova', 'Echo', 'Lineage'],
        ['Slam', 'Heft'],
    ]);
    expect(all.groups.map(({ id }) => id)).toEqual(['b', 'c']);
    expect(all.unsocketed).toEqual([]);

    const full = [
        group('a', 'Nova', 'Echo', 'Lineage'),
        group('b', 'Blasphemy', 'Curse', 'Runic', 'RunicTwo', 'Curse'),
    ];
    const some = withSocketedSkillSwapped(
        full,
        read(full).data,
        { skill: 1, index: 4 },
        0,
    );
    expect(some.unsocketed).toEqual(['Echo', 'Lineage']);
    expect(ids(some.groups)).toEqual([
        ['Blasphemy', 'Curse', 'Runic', 'RunicTwo', 'Curse', 'Nova'],
    ]);
});

test('a skill that comes out of a meta gem has nothing of the one before it', () => {
    const groups: GemGroup[] = [
        { ...group('a', 'Nova'), weaponSets: [2], mainSkill: 2, main: true },
        { ...group('b', 'Blasphemy', 'Curse'), weaponSets: [1], mainSkill: 2 },
    ];
    const { groups: next } = withSocketedSkillSwapped(
        groups,
        read(groups).data,
        { skill: 1, index: 0 },
        0,
    );

    expect(ids(next)).toEqual([['Curse'], ['Blasphemy', 'Nova']]);
    expect(next[0].weaponSets).toBeUndefined();
    expect(next[0].main).toBe(true);
    expect(next[1].weaponSets).toEqual([1]);
    expect(next.map(({ mainSkill }) => mainSkill)).toEqual([
        undefined,
        undefined,
    ]);
});

test('a gem moved into a meta gem or out of one keeps its level and quality', () => {
    const nova = { ...slot('Nova'), level: 18, quality: 20 };
    const curse = { ...slot('Curse'), level: 7 };
    const groups = [
        { id: 'a', gems: [nova] },
        { id: 'b', gems: [slot('Blasphemy'), curse] },
    ];
    const { data, slots } = read(groups);

    expect(slots[0]).toMatchObject({ gem: 'Nova', level: 18, quality: 20 });
    expect(
        withSocketedSkillSwapped(groups, data, { skill: 1, index: 0 }, 0)
            .groups,
    ).toEqual([
        { id: 'a', gems: [curse] },
        { id: 'b', gems: [slot('Blasphemy'), nova] },
    ]);
});

test('the same skill in the slot and in the meta gem changes over by its place', () => {
    const inside = { ...slot('Curse'), level: 7 };
    const outside = { ...slot('Curse'), level: 20 };
    const groups = [
        { id: 'a', gems: [slot('Blasphemy'), inside] },
        { id: 'b', gems: [outside] },
    ];

    expect(
        withSocketedSkillSwapped(
            groups,
            read(groups).data,
            { skill: 0, index: 0 },
            1,
        ).groups,
    ).toEqual([
        { id: 'a', gems: [slot('Blasphemy'), outside] },
        { id: 'b', gems: [inside] },
    ]);
});

test('a skill comes out of a meta gem alone, to a free slot or in place of another', () => {
    const groups = [
        group('a', 'Blasphemy', 'Curse', 'Echo'),
        group('b', 'Nova'),
    ];
    const { data } = read(groups);
    const from = { skill: 0, index: 0 };

    expect(ids(withSocketedSkillSwapped(groups, data, from, 2).groups)).toEqual(
        [['Blasphemy', 'Echo'], ['Nova'], ['Curse']],
    );
    expect(ids(withSocketedSkillSwapped(groups, data, from, 1).groups)).toEqual(
        [['Blasphemy', 'Nova', 'Echo'], ['Curse']],
    );
});

/** The curve of a gem with no attributes, as gem-extractor writes it. */
const CURVE = [
    1, 3, 6, 10, 14, 18, 22, 26, 31, 36, 41, 46, 52, 58, 64, 66, 72, 78, 84, 90,
];

const granted = (id: string, origins: Gem['origins']): PlanReference => ({
    ...skill(id, ['Attack'], {
        origins,
        ascendancies: [{ id: 'Witch2', name: 'Blood Mage' }],
    }),
    requirement: {
        levels: Object.fromEntries(
            CURVE.map((requiredLevel, index) => [
                index + 1,
                { requiredLevel, str: 0, dex: 0, int: 0 },
            ]),
        ),
    },
});

const GRANTED_MAP: ReferenceMap = {
    ...MAP,
    'gem:Exsanguinate': granted('Exsanguinate', ['passive', 'itemBase']),
    'gem:Dominate': granted('Dominate', ['passive']),
};

function phase(groups: GemGroup[], character: Partial<PhaseCharacter> = {}) {
    const data = skillSlotData(groups, GRANTED_MAP, null, {
        level: null,
        ascendancy: 'Witch2',
        ascendancySkills: [],
        itemSkills: new Set(),
        grantedSkillSockets: [
            { level: 1, count: 2 },
            { level: 10, count: 3 },
            { level: 15, count: 4 },
            { level: 20, count: 5 },
        ],
        ...character,
    });

    return { data, slots: skillSlots(groups, data) };
}

test("a skill an item grants too is the ascendancy's where the build has it", () => {
    const groups = [group('a', 'Exsanguinate')];
    const source = (ascendancy: string | null) =>
        phase(groups, { ascendancy }).slots[0]?.source;

    expect(source('Witch2')).toBe('passive');
    expect(source('Witch1')).toBeUndefined();
    expect(source(null)).toBeUndefined();
});

test.each([
    [1, 1],
    [64, 15],
    [90, 20],
    [null, 20],
])(
    "at level %s an ascendancy's skill without a level of its own is of level %i",
    (level, expected) => {
        const requiredLevels = { 1: 1, 15: 64, 20: 90, 21: 90 };
        const map = {
            ...GRANTED_MAP,
            'gem:Exsanguinate': {
                ...GRANTED_MAP['gem:Exsanguinate'],
                requirement: {
                    levels: Object.fromEntries(
                        Object.entries(requiredLevels).map(
                            ([gemLevel, requiredLevel]) => [
                                gemLevel,
                                { requiredLevel, str: 0, dex: 0, int: 0 },
                            ],
                        ),
                    ),
                },
            },
        } as ReferenceMap;
        const { valuesOf } = skillSlotData(
            [group('a', 'Exsanguinate', 'Slam')],
            map,
            null,
            {
                level,
                ascendancy: 'Witch2',
                ascendancySkills: [],
                itemSkills: new Set(),
                grantedSkillSockets: null,
            },
        );

        expect(valuesOf(slot('Exsanguinate')).level).toBe(expected);
        expect(valuesOf({ ...slot('Exsanguinate'), level: 7 }).level).toBe(7);
        expect(valuesOf(slot('Slam')).level).toBeUndefined();
    },
);

test("a skill an equipped item gives is the ascendancy's only by its passive", () => {
    const groups = [group('a', 'Exsanguinate')];
    const itemSkills = new Set(['Exsanguinate']);
    const wand = phase(groups, { level: 30, itemSkills }).slots[0];
    const passive = phase(groups, {
        level: 30,
        itemSkills,
        ascendancySkills: ['Exsanguinate'],
    }).slots[0];

    expect(wand?.source).toBeUndefined();
    expect(wand?.supports).toHaveLength(5);
    expect(passive?.source).toBe('passive');
    expect(passive?.supports).toHaveLength(2);
});

test.each([
    [null, 5],
    [1, 2],
    [33, 2],
    [35, 2],
    [36, 3],
    [64, 4],
    [90, 5],
    [100, 5],
])("at level %s an ascendancy's skill has %i sockets", (level, sockets) => {
    const { slots } = phase(
        [
            group('a', 'Exsanguinate'),
            group('b', 'Dominate'),
            group('c', 'Slam'),
            group('d', 'Parry'),
        ],
        { level },
    );

    expect(slots.map((entry) => entry?.supports.length)).toEqual([
        sockets,
        sockets,
        5,
        5,
    ]);
});

test('the level limits no skill an item grants, nor any before the data loads', () => {
    const groups = [group('a', 'Exsanguinate')];

    expect(
        phase(groups, { level: 30, ascendancy: 'Witch1' }).slots[0]?.supports,
    ).toHaveLength(5);
    expect(
        phase(groups, { level: 30, grantedSkillSockets: null }).slots[0]
            ?.supports,
    ).toHaveLength(5);
});

test('supports over the level stay in their sockets, marked', () => {
    const groups = [group('a', 'Exsanguinate', 'Heft', 'Tempo', 'Runic')];
    const { data, slots } = phase(groups, { level: 30 });

    expect(slots[0]?.supports).toEqual(['Heft', 'Tempo', 'Runic']);
    expect(
        [0, 1, 2].map((index) =>
            isOverSocketLimit(data, 'Exsanguinate', index),
        ),
    ).toEqual([false, false, true]);
    expect(isOverSocketLimit(data, 'Slam', 9)).toBe(false);
});

test('a skill put in a meta gem over its level keeps every support the meta gem can take', () => {
    const map: ReferenceMap = {
        ...GRANTED_MAP,
        'gem:Form': {
            ...granted('Form', ['passive']),
            gem: { ...MAP['gem:Blasphemy'].gem!, origins: ['passive'] },
            scaling: MAP['gem:Blasphemy'].scaling,
        },
    };
    const groups = [
        group('a', 'Form'),
        group('b', 'Nova', 'Echo', 'Lineage', 'Runic'),
    ];
    const data = skillSlotData(groups, map, null, {
        level: 30,
        ascendancy: null,
        ascendancySkills: [],
        itemSkills: new Set(),
        grantedSkillSockets: [{ level: 1, count: 2 }],
    });

    expect(skillSlots(groups, data)[0]?.supports).toHaveLength(2);

    const { groups: next, unsocketed } = withSocketedSkillSwapped(
        groups,
        data,
        { skill: 0, index: 0 },
        1,
    );

    expect(unsocketed).toEqual([]);
    expect(ids(next)).toEqual([['Form', 'Nova', 'Echo', 'Lineage', 'Runic']]);
});

test("the levels the character adds stay apart from the gem's own", () => {
    const map: ReferenceMap = {
        'gem:Nova': {
            ...MAP['gem:Nova'],
            gem: { ...MAP['gem:Nova'].gem, tags: ['Spell'] } as Gem,
            scaling: {
                levels: [{ level: 20 }, { level: 23 }],
            } as unknown as PlanReference['scaling'],
        },
    };
    const groups = [{ id: 'a', gems: [{ ...slot('Nova'), level: 20 }] }];
    const character: PhaseCharacter = {
        level: null,
        ascendancy: null,
        ascendancySkills: [],
        itemSkills: new Set(),
        grantedSkillSockets: null,
        levelBonuses: [{ levels: 3, of: 'Spell' }],
    };
    const data = skillSlotData(groups, map, null, character);

    expect(skillSlots(groups, data)[0]).toMatchObject({
        level: 20,
        levelFromGlobalModifiers: 3,
    });
    expect(data.valuesOf(groups[0].gems[0])).toEqual({
        level: 20,
        levelFromGlobalModifiers: 3,
    });
    expect(
        skillSlots(groups, skillSlotData(groups, map, null))[0],
    ).not.toHaveProperty('levelFromGlobalModifiers');
});

test('a gem of one fixed level says so to the window, which then shows none', () => {
    const limits = { minLevel: 20, maxLevel: 20 };
    const map: ReferenceMap = {
        'gem:Pinnacle': skill('Pinnacle', ['Spell'], limits),
    };
    const { gems } = skillSlotData([group('a', 'Pinnacle')], map, null);

    expect(gems.Pinnacle).toMatchObject(limits);
});
