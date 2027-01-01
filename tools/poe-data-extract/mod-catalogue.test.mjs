// Unit tests for the mod catalogue's pure transforms: display-scale rolls and the
// desecrated pool and the mod sources on catalogue entries. No CDN or table I/O.

import { describe, expect, it } from 'vitest';

import { appModSources, buildModCatalogue, buildUniqueMods, modSources, toDisplayRolls, withRadiusLines } from './mod-catalogue.mjs';

describe('toDisplayRolls', () => {
    it('takes the range the line shows and keeps the raw value of a roll no line shows', () => {
        expect(toDisplayRolls([
            { stat: 'local_flask_recovers_instantly', min: 1, max: 1, displayMin: null, displayMax: null },
            { stat: 'local_flask_amount_to_recover_+%', min: -50, max: -50, displayMin: 50, displayMax: 50 },
        ])).toEqual([
            { stat: 'local_flask_recovers_instantly', min: 1, max: 1 },
            { stat: 'local_flask_amount_to_recover_+%', min: 50, max: 50 },
        ]);
    });

    it('keeps the raw range of a roll whose line shows only one end', () => {
        expect(toDisplayRolls([
            { stat: 'base_life_leech_permyriad', min: 700, max: 800, displayMin: null, displayMax: 8 },
        ])).toEqual([{ stat: 'base_life_leech_permyriad', min: 700, max: 800 }]);
    });
});

describe('buildModCatalogue', () => {
    const base = {
        name: null,
        group: 'G',
        tier: 1,
        level: 1,
        stats: ['+(1-10) to maximum Life'],
        rolls: [{ stat: 'base_maximum_life', min: 1, max: 10, displayMin: 1, displayMax: 10 }],
        families: [],
        desecrated: false,
    };

    it('keeps the desecrated pool under its own domain', () => {
        const { mods } = buildModCatalogue({
            BoneMod: { ...base, domain: 'Unveiled', domainId: 28, desecrated: true, generationType: 'Suffix', spawnWeights: [{ tag: 'weapon', weight: 1 }, { tag: 'default', weight: 0 }] },
        });

        expect(mods).toHaveLength(1);
        expect(mods[0]).toMatchObject({ id: 'BoneMod', domain: 'Unveiled', domainId: 28, type: 'suffix' });
        expect(mods[0]).not.toHaveProperty('desecrated');
    });

    it('keeps the Bloodforged mods under their own domain', () => {
        const { mods } = buildModCatalogue({
            Blood: { ...base, domain: 'Sentinel', domainId: 30, generationType: 'Suffix', spawnWeights: [{ tag: 'boots', weight: 1 }] },
        });

        expect(mods).toHaveLength(1);
        expect(mods[0]).toMatchObject({ id: 'Blood', domainId: 30, type: 'suffix' });
    });

    it('lists the sources of a mod under it, without its id', () => {
        const data = {
            EssenceOnly: { ...base, domain: 'Item', domainId: 1, generationType: 'Prefix', spawnWeights: [{ tag: 'default', weight: 0 }], essenceItemClasses: ['Crossbow', 'Bow'] },
            Plain: { ...base, domain: 'Item', domainId: 1, generationType: 'Prefix', spawnWeights: [{ tag: 'default', weight: 1 }] },
        };
        const { mods } = buildModCatalogue(data, modSources(data));

        expect(mods.find((mod) => mod.id === 'EssenceOnly').sources).toEqual([{ itemClasses: ['Crossbow', 'Bow'], source: 'essence' }]);
        expect(mods.find((mod) => mod.id === 'Plain')).not.toHaveProperty('sources');
    });

    it('still excludes foreign domains and non-affix generation types', () => {
        const { mods } = buildModCatalogue({
            MonsterMod: { ...base, domain: 'Monster', domainId: 3, generationType: 'Prefix', spawnWeights: [] },
            UniqueMod: { ...base, domain: 'Item', domainId: 1, generationType: 'Unique', spawnWeights: [] },
        });

        expect(mods).toEqual([]);
    });

    it('skips mods the renderer produced no stat line for, and reports them', () => {
        const { mods, skipped } = buildModCatalogue({
            Rendered: { ...base, domain: 'Item', domainId: 1, generationType: 'Prefix', spawnWeights: [{ tag: 'default', weight: 1 }] },
            Unrendered: { ...base, stats: [], domain: 'Item', domainId: 1, generationType: 'Prefix', spawnWeights: [{ tag: 'default', weight: 1 }] },
        });

        expect(mods.map((mod) => mod.id)).toEqual(['Rendered']);
        expect(skipped).toEqual(['Unrendered']);
    });
});

describe('appModSources', () => {
    const mod = { domain: 'Item', domainId: 1, generationType: 'Prefix', spawnWeights: [{ tag: 'default', weight: 0 }] };

    it('puts a mod of Fists of Stone on them alone, counted as the ordinary one', () => {
        const affix = (generationType, family, more = {}) => ({ ...mod, generationType, families: [family], stats: ['A line'], rolls: [], ...more });
        const data = {
            IncreasedLife1: affix('Prefix', 'Life'),
            HandWrapsIncreasedLife1: affix('Suffix', 'Other', { transformedFrom: 'IncreasedLife1' }),
        };
        const { mods } = buildModCatalogue(data, modSources(data).filter((source) => source.mod in data));

        expect(mods.find(({ id }) => id === 'HandWrapsIncreasedLife1')).toMatchObject({
            type: 'prefix',
            families: ['Life'],
            transformedFrom: 'IncreasedLife1',
            sources: [{ itemClasses: ['Gloves'], bases: ['Metadata/Items/Armours/Gloves/FourGlovesDexIntAscendancy', 'Metadata/Items/Armours/Gloves/FourGlovesDexIntAscendancyVerisium'] }],
        });
    });

    it('puts a mod the genesis tree crafts on the jewellery its weights name', () => {
        const crafted = { ...mod, spawnWeights: [{ tag: 'default', weight: 0 }, { tag: 'belt', weight: 0 }] };

        expect(modSources({ GenesisTreeBeltMinionMeleeSplashCrafted: crafted, GenesisTreeBeltMinionMeleeSplash: crafted }).filter((source) => source.mod.startsWith('GenesisTree'))).toEqual([
            { mod: 'GenesisTreeBeltMinionMeleeSplashCrafted', itemClasses: ['Belt'], source: 'genesis tree' },
        ]);
    });

    it('puts a Liquid Emotion\'s mod on the jewels it names', () => {
        expect(modSources({ CraftedJewelPrefixEffect: { ...mod, liquidEmotionBases: ['Ruby'] } }).filter((source) => source.mod === 'CraftedJewelPrefixEffect')).toEqual([
            { mod: 'CraftedJewelPrefixEffect', itemClasses: ['Jewel'], bases: ['Ruby'], source: 'liquid emotion' },
        ]);
    });

    it('gives a trade-verified mod one source per class it was seen on', () => {
        expect(appModSources({ GlobalChaosSpellGemsLevel1: mod }).filter((source) => source.mod === 'GlobalChaosSpellGemsLevel1')).toEqual([
            { mod: 'GlobalChaosSpellGemsLevel1', itemClasses: ['Wand'], tags: ['wand'], source: 'trade listing' },
            { mod: 'GlobalChaosSpellGemsLevel1', itemClasses: ['Staff'], tags: ['staff'], source: 'trade listing' },
        ]);
    });

    it('gives an Alloy tier its sibling\'s essence classes', () => {
        const sources = appModSources({ AlloyLocalWardIncreasePercent1: { ...mod, essenceItemClasses: ['Gloves', 'Boots'] }, AlloyLocalWardIncreasePercent2: mod });

        expect(sources.find((source) => source.mod === 'AlloyLocalWardIncreasePercent2')).toEqual({
            mod: 'AlloyLocalWardIncreasePercent2',
            itemClasses: ['Gloves', 'Boots'],
            source: 'tier sibling of AlloyLocalWardIncreasePercent1',
        });
    });
});

describe('buildUniqueMods', () => {
    it('keeps the unique and corruption mods of an item domain, and the desecrated ones', () => {
        const mod = (domain, domainId, generationType) => ({ domain, domainId, generationType, stats: [], rolls: [] });
        const mods = buildUniqueMods({
            UniqueIncreasedMana9: mod('Item', 1, 'Unique'),
            UniqueFlask1: mod('Flask', 2, 'Unique'),
            CorruptionLife1: mod('Item', 1, 'Corrupted'),
            UnveiledLife1: mod('Unveiled', 28, 'Prefix'),
            IncreasedLife1: mod('Item', 1, 'Prefix'),
            MonsterUnique1: mod('Monster', 3, 'Unique'),
            // A domain dat-schema leaves unnamed: its name is its number.
            RelicUnique1: mod('8', 8, 'Unique'),
        });

        expect(Object.keys(mods)).toEqual(['UniqueIncreasedMana9', 'UniqueFlask1', 'CorruptionLife1', 'UnveiledLife1']);
    });

    it('keeps the Vaal modifiers of Fists of Stone, typed as affixes', () => {
        const mod = (tagIds) => ({ domain: 'Item', domainId: 1, generationType: 'Suffix', stats: [], rolls: [], tagIds });

        expect(Object.keys(buildUniqueMods({
            HandWrapsUniqueMutatedVaalChillEffect: mod(['mutatedunique_vaal']),
            HandWrapsChillEffect: mod(['cold']),
        }))).toEqual(['HandWrapsUniqueMutatedVaalChillEffect']);
    });
});

describe('withRadiusLines', () => {
    const tooltips = {
        keywords: {},
        strings: {
            ModStatJewelAddToSmall: '[SmallPassive|Small Passive] Skills in Radius also grant {0}',
            ModStatJewelAddToNotable: 'Notable Passive Skills in Radius also grant {0}',
        },
    };
    const mod = (radiusPassives) => ({
        domain: 'Atlas',
        domainId: 11,
        generationType: 'Prefix',
        stats: ['(2-3)% increased Damage'],
        statsMarkup: ['(2-3)% increased [Damage]'],
        rolls: [{ stat: 'damage_+%', min: 2, max: 3 }],
        ...(radiusPassives ? { radiusPassives } : {}),
    });

    it('writes the lines of a radius mod as the item shows them, their markup left to the tooltip', () => {
        const { mods } = buildModCatalogue(withRadiusLines({ Small: mod('small'), Notable: mod('notable'), Own: mod() }, tooltips));
        const byId = Object.fromEntries(mods.map((entry) => [entry.id, entry]));

        expect(byId.Small).toMatchObject({
            stats: ['Small Passive Skills in Radius also grant (2-3)% increased Damage'],
            statsMarkup: ['(2-3)% increased [Damage]'],
            radiusPassives: 'small',
        });
        expect(byId.Notable.stats).toEqual(['Notable Passive Skills in Radius also grant (2-3)% increased Damage']);
        expect(byId.Own.stats).toEqual(['(2-3)% increased Damage']);
        expect(byId.Own).not.toHaveProperty('radiusPassives');
    });

    it('fails on tooltip data without the sentence', () => {
        expect(() => withRadiusLines({ Small: mod('small') }, {})).toThrow('ModStatJewelAddToSmall');
    });
});

describe('raw rolls', () => {
    it('say what tooltip-core and item-core read of a roll beside its range', () => {
        const roll = (extra) => ({ stat: 'a', min: 1, max: 1, displayMin: null, displayMax: null, ...extra });
        const { mods } = buildModCatalogue({
            Hidden: { domainId: 11, generationType: 'Prefix', stats: ['Upgrades Radius to Large'], rolls: [roll({ described: false })] },
        });

        expect(mods[0].rawRolls).toEqual([{ stat: 'a', min: 1, max: 1, described: false }]);
    });

    it('say that a value stands for a name, which nothing multiplies', () => {
        const { mods } = buildModCatalogue({
            Legacy: { domainId: 1, generationType: 'Prefix', stats: ['Legacy of (1-14)'], rolls: [{ stat: 'a', min: 1, max: 14, displayMin: 1, displayMax: 14, named: true }] },
        });

        expect(mods[0].rawRolls).toEqual([{ stat: 'a', min: 1, max: 14, named: true }]);
    });

    it('say which other mods one raises', () => {
        const raises = { tags: ['resistance'], implicits: false, explicits: true };
        const { mods } = buildModCatalogue({
            Raising: { domainId: 1, generationType: 'Prefix', stats: ['a'], rolls: [{ stat: 'a', min: 20, max: 30, displayMin: 20, displayMax: 30, scalable: false, raises }] },
        });

        expect(mods[0].rawRolls).toEqual([{ stat: 'a', min: 20, max: 30, scalable: false, raises }]);
    });
});
