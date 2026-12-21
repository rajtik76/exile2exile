// Unit tests for the mod catalogue's pure transforms: display-scale rolls and the
// craft-only (desecrated/essence) flags on catalogue entries. No CDN or table I/O.

import { describe, expect, it } from 'vitest';

import { buildModCatalogue, buildUniqueMods, toDisplayRolls } from './mod-catalogue.mjs';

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

describe('buildModCatalogue craft-only flags', () => {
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

    it('folds the desecrated pool into Item mods flagged desecrated', () => {
        const { mods } = buildModCatalogue({
            BoneMod: { ...base, domain: 'Unveiled', desecrated: true, generationType: 'Suffix', spawnWeights: [{ tag: 'weapon', weight: 1 }, { tag: 'default', weight: 0 }] },
        });

        expect(mods).toHaveLength(1);
        expect(mods[0]).toMatchObject({ id: 'BoneMod', domain: 'Item', type: 'suffix', desecrated: true, essence: false });
    });

    it('flags essence-only mods (no positive weight) and carries their item classes', () => {
        const { mods } = buildModCatalogue({
            EssenceOnly: { ...base, domain: 'Item', generationType: 'Prefix', spawnWeights: [{ tag: 'default', weight: 0 }], essenceItemClasses: ['Crossbow', 'Bow'] },
        });

        expect(mods[0]).toMatchObject({ essence: true, itemClasses: ['Crossbow', 'Bow'], desecrated: false });
    });

    it('keeps an essence-granted mod natural when it also rolls naturally', () => {
        const { mods } = buildModCatalogue({
            NaturalTier: { ...base, domain: 'Item', generationType: 'Prefix', spawnWeights: [{ tag: 'ring', weight: 500 }, { tag: 'default', weight: 0 }], essenceItemClasses: ['Body Armour'] },
        });

        expect(mods[0]).toMatchObject({ essence: false, itemClasses: [] });
    });

    it('still excludes foreign domains and non-affix generation types', () => {
        const { mods } = buildModCatalogue({
            MonsterMod: { ...base, domain: 'Monster', generationType: 'Prefix', spawnWeights: [] },
            UniqueMod: { ...base, domain: 'Item', generationType: 'Unique', spawnWeights: [] },
        });

        expect(mods).toEqual([]);
    });

    it('injects the runeforged-gloves overlay weight before the native default entry', () => {
        // The app's matchingWeight() (App\Pob\ModCatalogue) takes the FIRST spawnWeight
        // entry whose tag the base carries - GGG's own first-match semantics. Every
        // native HandWraps* mod already starts with an unconditional
        // {tag: "default", weight: 0}; appended after it, the injected runeforged
        // weight would never be reached. Regression for that exact bug.
        const { mods } = buildModCatalogue({
            HandWrapsAddedColdDamage9: {
                ...base,
                domain: 'Item',
                generationType: 'Prefix',
                spawnWeights: [{ tag: 'default', weight: 0 }],
            },
        });

        expect(mods[0].spawnWeights).toEqual([
            { tag: 'runeforged', weight: 1 },
            { tag: 'default', weight: 0 },
        ]);
    });

    it('injects the trade-verified overlay weight and itemClasses for a signal-less mod', () => {
        const { mods } = buildModCatalogue({
            LifeLeechPermyriadLocalEssence1: {
                ...base,
                domain: 'Item',
                generationType: 'Suffix',
                spawnWeights: [{ tag: 'default', weight: 0 }],
            },
        });

        expect(mods[0]).toMatchObject({
            spawnWeights: [
                { tag: 'warstaff', weight: 1 },
                { tag: 'default', weight: 0 },
            ],
            itemClasses: ['Warstaff'],
        });
    });

    it('injects multiple trade-verified overlay tags and itemClasses when a mod is confirmed on more than one class', () => {
        const { mods } = buildModCatalogue({
            GlobalChaosSpellGemsLevel1: {
                ...base,
                domain: 'Item',
                generationType: 'Prefix',
                spawnWeights: [{ tag: 'default', weight: 0 }],
            },
        });

        expect(mods[0]).toMatchObject({
            spawnWeights: [
                { tag: 'wand', weight: 1 },
                { tag: 'staff', weight: 1 },
                { tag: 'default', weight: 0 },
            ],
            itemClasses: ['Wand', 'Staff'],
        });
    });

    it('skips mods the renderer produced no stat line for, and reports them', () => {
        const { mods, skipped } = buildModCatalogue({
            Rendered: { ...base, domain: 'Item', generationType: 'Prefix', spawnWeights: [{ tag: 'default', weight: 1 }] },
            Unrendered: { ...base, stats: [], domain: 'Item', generationType: 'Prefix', spawnWeights: [{ tag: 'default', weight: 1 }] },
        });

        expect(mods.map((mod) => mod.id)).toEqual(['Rendered']);
        expect(skipped).toEqual(['Unrendered']);
    });
});

describe('buildUniqueMods', () => {
    it('keeps the unique and corruption mods of an item domain, and the desecrated ones', () => {
        const mod = (domain, generationType) => ({ domain, generationType, stats: [], rolls: [] });
        const mods = buildUniqueMods({
            UniqueIncreasedMana9: mod('Item', 'Unique'),
            UniqueFlask1: mod('Flask', 'Unique'),
            CorruptionLife1: mod('Item', 'Corrupted'),
            UnveiledLife1: mod('Unveiled', 'Prefix'),
            IncreasedLife1: mod('Item', 'Prefix'),
            MonsterUnique1: mod('Monster', 'Unique'),
        });

        expect(Object.keys(mods)).toEqual(['UniqueIncreasedMana9', 'UniqueFlask1', 'CorruptionLife1', 'UnveiledLife1']);
    });
});
