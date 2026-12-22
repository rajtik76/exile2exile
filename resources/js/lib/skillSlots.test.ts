import { expect, test } from 'vitest';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import type { GemGroup, ItemSlot } from '@/types/planner';
import {
    skillSlotData,
    skillSlotMoveProblem,
    skillSlots,
    socketProblem,
    supportMoveProblem,
    supportProblems,
    withSkillsSwapped,
    withSupportsSwapped,
} from './skillSlots';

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
        skill('Blasphemy', ['Buff'], { type: 'meta' }),
        skill('Curse', ['Spell']),
        support('Heft', ['Attack']),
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
    expect(skillSlotMoveProblem(slots, 0, 1)).toBe('granted');
    expect(skillSlotMoveProblem(slots, 1, 2)).toBeNull();
    // The free slot at the end.
    expect(skillSlotMoveProblem(slots, 1, 3)).toBeNull();
});

test('names what is wrong with a support, by the skill, the category and the limits of all skills', () => {
    const groups = [
        group('a', 'Slam', 'Echo', 'Tempo', 'TempoTwo', 'Lineage', 'Runic'),
        group('b', 'Nova', 'Echo', 'Lineage', 'RunicTwo'),
    ];

    expect(
        Object.fromEntries(
            supportProblems(groups, MAP, [{ level: 1, count: 1 }]),
        ),
    ).toEqual({
        'a:1': 'unsupported',
        'a:2': 'category',
        'a:3': 'category',
        'a:4': 'lineage',
        'a:5': 'kalguuran',
        'b:2': 'lineage',
        'b:3': 'kalguuran',
    });
    // Before the limits load nothing is over them.
    expect(supportProblems(groups, MAP, null).has('a:5')).toBe(false);
});

test('a skill gem in a meta gem and the supports beside it are not wrong', () => {
    expect(
        supportProblems([group('a', 'Blasphemy', 'Curse', 'Echo')], MAP, null)
            .size,
    ).toBe(0);
    expect(
        supportProblems([group('a', 'Blasphemy', 'Echo')], MAP, null).get(
            'a:1',
        ),
    ).toBe('unsupported');
});

test('a gem the data lacks is not judged', () => {
    expect(
        supportProblems(
            [group('a', 'Slam', 'Gone'), group('b', 'Lost', 'Heft')],
            MAP,
            null,
        ).size,
    ).toBe(0);
});

test('a picked gem is judged before it is in the plan', () => {
    const groups = [group('a', 'Slam', 'Tempo')];
    const data = skillSlotData(groups, MAP, null, MAP['gem:TempoTwo']);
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
