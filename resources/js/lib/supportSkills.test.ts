import { expect, test } from 'vitest';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import type { GemGroup, ItemSlot } from '@/types/planner';
import {
    ineffectiveSupportKeys,
    panelSkills,
    socketedSupports,
    supportBracketsFor,
    supportPanelFor,
} from './supportSkills';

const slot = (id: string): ItemSlot => ({ type: 'gem', id });

const types = (...list: string[]) => ({
    types: list,
    minionTypes: [],
    cannotBeSupported: false,
});

const rule = (requires: string[]) => ({
    requires,
    excludes: [],
    adds: [],
    addsMinion: [],
    gemsOnly: false,
    ignoreMinionTypes: false,
});

function gemReference(
    id: string,
    gem: Partial<NonNullable<PlanReference['gem']>>,
    grantedSkills: {
        name: string | null;
        skillTypes: ReturnType<typeof types>;
    }[] = [],
): PlanReference {
    return {
        type: 'gem',
        id,
        name: id,
        icon: `/icons/${id}.png`,
        gem: {
            name: id,
            kind: 'active',
            tags: [],
            description: null,
            icon: `/icons/${id}.png`,
            ...gem,
        },
        scaling: { grantedSkills } as unknown as PlanReference['scaling'],
    } as PlanReference;
}

// Potent Exposure needs a Hit; Freezing Mark has none of its own, Charged Mark's
// triggered skill (no name) does.
const MAP: ReferenceMap = {
    'gem:FreezingMark': gemReference('FreezingMark', {
        skillTypes: types('Mark', 'Cold'),
    }),
    'gem:ChargedMark': gemReference(
        'ChargedMark',
        { kind: 'support', supportRule: rule(['Mark']) },
        [{ name: null, skillTypes: types('Spell', 'Hit', 'Triggered') }],
    ),
    'gem:Spark': gemReference('Spark', { skillTypes: types('Spell', 'Hit') }),
    'gem:PotentExposure': gemReference('PotentExposure', {
        kind: 'support',
        supportRule: rule(['Hit']),
    }),
};

const GROUPS: GemGroup[] = [
    { id: 'g-1', gems: [slot('FreezingMark'), slot('ChargedMark')] },
    { id: 'g-2', gems: [slot('Unknown')] },
    { id: 'g-3', gems: [slot('Spark')] },
];

test('reads each group skill with the skills and rules its supports add', function () {
    const skills = panelSkills(GROUPS, MAP);

    expect(skills.map((skill) => skill.name)).toEqual([
        'FreezingMark',
        'Spark',
    ]);
    expect(skills[0]).toMatchObject({
        icon: '/icons/FreezingMark.png',
        skillTypes: types('Mark', 'Cold'),
        grantedSkills: [
            { name: null, skillTypes: types('Spell', 'Hit', 'Triggered') },
        ],
        supports: [rule(['Mark'])],
    });
});

test('splits the skills by what the support supports, through a granted skill too', function () {
    const panel = supportPanelFor(
        MAP['gem:PotentExposure'],
        panelSkills(GROUPS, MAP),
    );

    expect(
        panel?.supportable.map((row) => [row.name, row.grantedSkills]),
    ).toEqual([
        ['FreezingMark', [null]],
        ['Spark', []],
    ]);
    expect(panel?.unsupportable).toEqual([]);
});

test('draws no boxes for a skill gem, a support without a rule or without skills', function () {
    const skills = panelSkills(GROUPS, MAP);

    expect(supportPanelFor(MAP['gem:Spark'], skills)).toBeNull();
    expect(
        supportPanelFor(gemReference('Old', { kind: 'support' }), skills),
    ).toBeNull();
    expect(supportPanelFor(MAP['gem:PotentExposure'], null)).toBeNull();
});

test('flags a support its skill takes neither itself nor through a granted skill', function () {
    const groups: GemGroup[] = [
        { id: 'g-1', gems: [slot('FreezingMark'), slot('PotentExposure')] },
        {
            id: 'g-2',
            gems: [
                slot('FreezingMark'),
                slot('ChargedMark'),
                slot('PotentExposure'),
            ],
        },
        { id: 'g-3', gems: [slot('Spark'), slot('ChargedMark'), slot('Old')] },
    ];
    const map: ReferenceMap = {
        ...MAP,
        'gem:Old': gemReference('Old', { kind: 'support' }),
    };

    expect([...ineffectiveSupportKeys(groups, map)]).toEqual([
        'g-1:1',
        'g-3:1',
    ]);
});

const DEX = { str: 0, dex: 5, int: 0 };

const SUPPORT_MAP: ReferenceMap = {
    'gem:Skill': gemReference('Skill', { supportRequirement: null }),
    'gem:Momentum': gemReference('Momentum', {
        kind: 'support',
        supportRequirement: DEX,
    }),
    'gem:Pin': gemReference('Pin', {
        kind: 'support',
        supportRequirement: DEX,
    }),
};

const SUPPORT_GROUPS: GemGroup[] = [
    { id: 'a', gems: [slot('Skill'), slot('Momentum')] },
    { id: 'b', gems: [slot('Skill'), slot('Pin')] },
];

test("a support's brackets count every support socketed in the phase", () => {
    const socketed = socketedSupports(SUPPORT_GROUPS, SUPPORT_MAP);

    expect(
        supportBracketsFor(SUPPORT_MAP['gem:Momentum'], socketed, true),
    ).toEqual({ dex: 10 });
});

test('a support named outside its group counts itself in on top', () => {
    const socketed = socketedSupports(SUPPORT_GROUPS, SUPPORT_MAP);

    expect(
        supportBracketsFor(SUPPORT_MAP['gem:Momentum'], socketed, false),
    ).toEqual({ dex: 15 });
});

test('a support outside a phase has no brackets', () => {
    expect(supportBracketsFor(SUPPORT_MAP['gem:Momentum'], null, false)).toBe(
        null,
    );
});
