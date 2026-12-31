// Unit tests for the names of a stat's values. No CDN or table I/O.

import { describe, expect, it } from 'vitest';

import { nameLookups, withStatNames } from './stat-names.mjs';

const TABLES = {
    BaseItemTypes: [{ Name: 'Fireball' }, { Name: 'Companion: {0}' }],
    SkillGems: [{ BaseItemType: 1 }, { BaseItemType: 0 }],
    SkillGemsForUniqueStat: [{ Index: 1, SkillGems: [1] }, { Index: 2, SkillGems: [0] }, { Index: 3, SkillGems: [] }],
    UniqueMagesLegacy: [{ DisplayText: '[LegacyOfAmethyst|Amethyst]' }, { DisplayText: '[LegacyOfBasalt|Basalt]' }],
    PassiveKeystoneList: [{ DisplayText: '[BloodMagic|Blood Magic]' }],
    Stats: [{ Id: 'jewel_lesser_affinity_selection' }, { Id: 'jewel_greater_affinity_selection' }],
    AffinityStats: [{ Stat: 0, AffinityTier: 0 }, { Stat: 1, AffinityTier: 2 }],
    Affinities: [
        { AffinityTier: 0, Key: 1, Id: 'Lesser Molten Affinity' },
        { AffinityTier: 2, Key: 1, Id: 'Greater Molten Affinity' },
    ],
};

const lookups = nameLookups((name) => TABLES[name]);

const described = (stats, lines) => withStatNames([{ blocks: [{ stats, lines, order: 1 }], stats: {} }], lookups);

describe('withStatNames', () => {
    it('writes a line for each value, the name in place of the number', () => {
        const { descriptions, names } = described(['legacy'], ['# "Legacy of {0}" mages_legacy_index 1']);

        expect(descriptions[0].blocks[0]).toEqual({
            stats: ['legacy'],
            lines: ['1 "Legacy of [LegacyOfAmethyst|Amethyst]"', '2 "Legacy of [LegacyOfBasalt|Basalt]"'],
            order: 1,
        });
        expect(names).toEqual({ legacy: { 1: 'Amethyst', 2: 'Basalt' } });
    });

    it('names the stat the lookup is of and leaves the other its number and its condition', () => {
        const { descriptions, names } = described(
            ['level', 'skill'],
            ['1|# # "+{0} to Level of all {1} Skills" specific_skill 2'],
        );

        expect(descriptions[0].blocks[0].lines).toEqual([
            '1|# 1 "+{0} to Level of all Fireball Skills"',
            '1|# 2 "+{0} to Level of all Companion Skills"',
        ]);
        expect(names).toEqual({ skill: { 1: 'Fireball', 2: 'Companion' } });
    });

    it('keeps each affinity to its tier', () => {
        expect(described(['a'], ['# "Grants {0}" greater_affinity 1']).names).toEqual({ a: { 1: 'Greater Molten Affinity' } });
    });

    it('leaves a line without a lookup as it is', () => {
        const lines = ['1|# "{0} Life per second" per_minute_to_per_second 1', '# "Virtuous"'];

        expect(described(['life'], lines)).toMatchObject({ descriptions: [{ blocks: [{ lines }] }], names: {} });
    });
});
