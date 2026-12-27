// Builds the equipment mod catalogue and the mods of base implicits from GGPK. Source of truth:
// GGPK only, via @poe2-toolkit/mod-extractor (which reads GGG's Mods table and renders
// each roll through GGG's own stat_descriptions.csd).
//
// The build planner lets an author give a planned item real modifiers. Rather than free
// text (which would never match GGG's wording), the author picks a real mod from this
// catalogue - a specific tier of a real affix - and rolls a concrete value in the tier's
// range. Each entry is one Mods.Id (a single tier), carrying its rendered ranged line(s),
// numeric ranges, prefix/suffix generation type, mutual-exclusion families and the
// spawn-weight gate the app joins to a base's tags.

import { stripBbcode } from '@poe2-toolkit/gem-extractor';
import { essenceSources, genesisTreeSources, isDesecrated, liquidEmotionSources } from '@poe2-toolkit/mod-extractor/rolls';

/**
 * The mod domains (`Mod.domainId`, `Mods.Domain`) the planner offers as explicit affixes:
 * 1 (Item) for worn equipment, 2 (Flask) for flasks and charms (they share the flask
 * domain), 11 (Atlas) for jewels (a jewel base's `modDomainId`; on 1.0.0.5 every Atlas
 * affix spawns on jewel tags only). The domain is the FIRST gate the app joins on - a base
 * only takes mods of its own `Item.modDomainId`; the tag gate is applied second (see the
 * app's ModCatalogue). Mods from other domains (Monster, Heist, …) carry a positive default
 * weight and would otherwise leak through the tag gate alone, so the domain filter is not
 * optional.
 */
const AFFIX_DOMAINS = new Set([1, 2, 11]);

/**
 * The `HandWraps*` mod family (elemental "gained as extra" damage, onslaught chance,
 * crit chance, resistances, attributes, life/mana, local defenses, leech, rarity) is
 * GGG's affix pool for Runeforged gloves - confirmed against a real Runeforged Fists
 * of Stone item (PoB headless import, all 9 disputed lines `recognised=true`) and
 * against PoB's own ModItem.lua, which matches this exact family by text. Every tier
 * carries `SpawnWeight_Tags: [0], SpawnWeight_Values: [0]` in the GGPK export - GGG
 * ships the pool with zero natural weight everywhere, the same data PoB itself sees
 * (its `weightVal = {0}`), and PoB never applies the weight gate on import (it parses
 * item text against the full ModItem.lua dictionary regardless of weight). Nothing in
 * the extracted tables (SpawnWeight_Tags/Values, GenerationWeights, EssenceMods,
 * Expedition2*, .it metadata) ties the family to a base by any other route.
 *
 * This is a curated, hand-verified exception to "mod values are GGPK-only": only the
 * pool -> base ASSOCIATION is manual here (GGPK carries none), every roll range and
 * rendered line still comes straight from GGPK. It ships as a mod-extractor `ModSource`
 * (see {@link appModSources}): class `Gloves` AND the `runeforged` tag. The tag alone
 * is not enough: `runeforged` is shared across every equipment class (Runeforged Rusted
 * Cuirass, a body armour, carries it too - see Expedition2VerisiumCrafts, which converts
 * ordinary bases of any class to their Runeforged counterpart via Verisium).
 *
 * Excluded from this pool (each is its own mechanism, not a runeforged-gloves affix):
 * `HandWrapsAbyssMod*` (Abyss jewel socket mods), `HandWrapsDecayInfluence*` (Decay
 * influence), `HandWrapsMarksmanInfluence*` (Marksman ascendancy influence),
 * `HandWrapsUnique*`/other `Unique`-generation entries (unique-item-only or base
 * implicits, never craftable affixes), and `HandWrapsEssence*` (a separate craft-only
 * bucket, an essence's source: `essenceSources`).
 */
const RUNEFORGED_TAG = 'runeforged';
const RUNEFORGED_HANDWRAPS_EXCLUDE_PREFIX = [
    'HandWrapsAbyssMod',
    'HandWrapsDecayInfluence',
    'HandWrapsMarksmanInfluence',
    'HandWrapsUnique',
];
const RUNEFORGED_HANDWRAPS_EXCLUDE_ID = new Set([
    'HandWrapsAddedLightningDamageWhileUnarmedUniqueGloves_1',
    'HandWrapsBaseUnarmedCriticalStrikeChanceUnique__2',
    'HandWrapsDemigodIncreasedSkillSpeed1',
    'HandWrapsImplicitLocalBaseEvasionAndEnergyShieldPerLevel',
    'HandWrapsImplicitLocalBaseEvasionEnergyShieldAndWardPerLevel',
    'HandWrapsImplicitLocalCopyPlayerLevelValue',
    'HandWrapsThunderfistUnique__1',
    'HandWrapsEssenceGoldDropped1',
    'HandWrapsEssenceLightningRecoupLife1',
    'HandWrapsEssenceLocalRuneAndSoulCoreEffect1',
]);

/**
 * True for a `HandWraps*` mod id that belongs to the curated runeforged-gloves pool
 * (see {@link RUNEFORGED_TAG} above).
 *
 * @param {string} id
 * @returns {boolean}
 */
function isRuneforgedHandWrapsMod(id) {
    if (!id.startsWith('HandWraps')) {
        return false;
    }

    if (RUNEFORGED_HANDWRAPS_EXCLUDE_PREFIX.some((prefix) => id.startsWith(prefix))) {
        return false;
    }

    return !RUNEFORGED_HANDWRAPS_EXCLUDE_ID.has(id);
}

/**
 * The `Alloy*` mod family turned out to need no overlay at all: it is a
 * Verisium-crafted mechanism (its own P0/S0 tier slot, confirmed against real
 * trade listings - `item-mod--crafted` CSS class, a "Verisium"/"of the Stars"
 * affix label with "(Crafted)" - and NOT tied to the Runeforged base mechanism
 * despite the shared currency name), but 48 of its 51 ids are independently
 * referenced by `EssenceMods` and already go on items as an essence's sources
 * (`essenceSources`) - no Alloy-specific code needed. That essence-sourced scoping was spot-checked against 4 mods
 * verified on real trade listings (Wand, Staff, Helmet, and the One Hand Mace/
 * Spear/Talisman subset of the essence-granted Weapons category) and matched
 * exactly, so it is trustworthy for the rest of the family too.
 *
 * `AlloyLocalWardIncreasePercent2` is patched in here: it shares both `ModType`
 * and `Families` with `AlloyLocalWardIncreasePercent1` (an essence-covered id) -
 * a tier-ladder relationship, the same kind every other mod family's tiers
 * already share, not a guess. It takes its sibling's essence item classes.
 */
const ALLOY_TIER_SIBLING_ITEM_CLASSES = {
    AlloyLocalWardIncreasePercent2: 'AlloyLocalWardIncreasePercent1',
};

/**
 * The last two `Alloy*` ids had no essence reference and no tier sibling to
 * inherit from, so they are patched in directly from a real trade listing:
 * `AlloySpiritPresenceAreaOfEffectHybrid1` -> Body Armour ("increased Presence
 * Area of Effect", S0, "of the Stars (>=25, Crafted)"); `AlloyManaNearbyAllyAttackSpeedHybrid1`
 * -> Ring ("increased Attack Speed", S0, "of the Stars (>=45, Crafted)"). The
 * latter needed care: the same rendered stat text ("increased Attack Speed")
 * also belongs to an unrelated Jewel-only crafted mod ("of Alacrity", S1, no
 * "(>=45)" gate) on real listings - confirmed distinct by affix name, not by
 * matching the rendered stat text (which both mods share).
 */
const ALLOY_VERIFIED_ITEM_CLASSES = {
    AlloySpiritPresenceAreaOfEffectHybrid1: ['Body Armour'],
    AlloyManaNearbyAllyAttackSpeedHybrid1: ['Ring'],
};

/**
 * A handful of otherwise-signal-less mods (zero-weight everywhere, no itemClasses,
 * no route through essence/tier-sibling/runeforged) verified individually against
 * real trade listings (pathofexile.com/trade2, Stat Filter search on the exact
 * rendered wording with numeric tokens replaced by `#`). Only the class actually
 * seen on a live listing is recorded - no inference to sibling classes. Each pair is
 * one `ModSource`: the class AND the GGPK tag that class carries (`warstaff`/`belt`/
 * `jewel` - see `resources/poe2/ggpk/items.json` `tags`); the tag only narrows where a
 * class holds bases of several kinds (`str_dex_shield`: the Targe shields alone).
 *
 * Each entry below is `id: [[itemClass, tag], ...]` - a list of class/tag pairs,
 * one per class the trade listing confirmed (usually one), grouped by the trade
 * listing that confirmed it:
 *
 * - "Leeches #% of Physical Damage as Life" (`LifeLeechPermyriadLocalEssence1..7`,
 *   identical wording across all 7 tiers) -> Warstaff (trade UI label "Quarterstaff").
 * - "Leech Life #% faster" (`IncreasedLifeLeechRateEssence1`) -> Belt (not the
 *   `decay` tag a stat-FK co-occurrence guess had suggested - that guess was wrong).
 * - "#% increased Effect of your Mark Skills" (`MarkEffectEssence1`) -> Jewel (not
 *   the `marksman` tag a stat-FK co-occurrence guess had suggested - also wrong).
 * - "#% increased Flask Life/Mana Recovery rate" (`BeltFlaskLifeRecoveryRateEssence1..7`,
 *   `BeltFlaskManaRecoveryRateEssence1..3`) -> Belt. A FIRST verification pass without
 *   the `#` placeholder had mismatched the trade Stat Filter's autocomplete to an
 *   unrelated option and wrongly read this as "Body Armour" - PoE2 trade replaces
 *   numeric tokens with a literal `#` in the filter search text, a plain number never
 *   matches; re-run with `#` confirms the original stat-FK `belt` guess was right.
 * - "Damage Penetrates #% Cold/Fire/Lightning Resistance" (`ColdResistancePenetrationEssence*`,
 *   `ColdResistancePenetrationTwoHandEssence*`, `ColdResistancePenetrationWarbands`,
 *   and the Fire/Lightning equivalents) -> Jewel in all three elements, not the
 *   `gloves` tag a stat-FK co-occurrence guess had suggested.
 * - "# Life/Mana gained when you Block" (`GainLifeOnBlock1..6`, `GainManaOnBlock1..4`)
 *   -> Shield, confirmed on Shield and Buckler (a Shield subtype) listings - matches
 *   the `shield` tag a stat-FK co-occurrence guess had suggested.
 * - "# to Level of all Chaos/Cold/Fire/Lightning/Physical Spell Skills"
 *   (`GlobalChaosSpellGemsLevel1..3`, `GlobalColdSpellGemsLevel1..3`,
 *   `GlobalFireSpellGemsLevel1..3`, `GlobalLightningSpellGemsLevel1..3`,
 *   `GlobalPhysicalSpellGemsLevel1..3`) -> both Wand AND Staff for every element
 *   (each queried separately with the `Item Category` trade filter, not inferred
 *   from one element to the rest) - matches the `wand`/`staff` tags a stat-FK
 *   co-occurrence guess had suggested.
 * - "Hits against you have #% reduced Critical Damage Bonus"
 *   (`HandWrapsMarksmanInfluenceCriticalHitChance1..3`) -> Shield (specifically the
 *   `str_dex_shield`-tagged "Targe" shield bases), confirmed on a live listing -
 *   matches the `str_dex_shield` tag a stat-FK co-occurrence guess had suggested.
 *   Despite the `HandWraps...MarksmanInfluence` id prefix (normally the excluded
 *   Marksman-ascendancy-influence mechanism, see {@link RUNEFORGED_HANDWRAPS_EXCLUDE_PREFIX}),
 *   this family's own donors (`ReducedExtraDamageFromCrits1..5`) are unrelated,
 *   unambiguous, real-weight Shield mods - the shared id prefix is coincidental
 *   naming, not evidence of the Marksman mechanism.
 * - "Leech #% of Physical Attack Damage as Life" (`HandWrapsDecayInfluenceLeechAmount1`)
 *   -> Gloves AND Ring, both confirmed on live listings with an explicit tier-tagged
 *   mod line (not just header stats) - Belt and Boots were checked and ruled out
 *   (0 results), Amulet too. Despite the `HandWraps...DecayInfluence` id prefix
 *   (normally the excluded Decay-influence mechanism, see
 *   {@link RUNEFORGED_HANDWRAPS_EXCLUDE_PREFIX}), same reasoning as the Marksman
 *   case above - the shared prefix is coincidental naming.
 */
const TRADE_VERIFIED_SOURCE = {
    LifeLeechPermyriadLocalEssence1: [['Warstaff', 'warstaff']],
    LifeLeechPermyriadLocalEssence2: [['Warstaff', 'warstaff']],
    LifeLeechPermyriadLocalEssence3: [['Warstaff', 'warstaff']],
    LifeLeechPermyriadLocalEssence4: [['Warstaff', 'warstaff']],
    LifeLeechPermyriadLocalEssence5: [['Warstaff', 'warstaff']],
    LifeLeechPermyriadLocalEssence6: [['Warstaff', 'warstaff']],
    LifeLeechPermyriadLocalEssence7: [['Warstaff', 'warstaff']],
    IncreasedLifeLeechRateEssence1: [['Belt', 'belt']],
    MarkEffectEssence1: [['Jewel', 'jewel']],
    BeltFlaskLifeRecoveryRateEssence1: [['Belt', 'belt']],
    BeltFlaskLifeRecoveryRateEssence2: [['Belt', 'belt']],
    BeltFlaskLifeRecoveryRateEssence3: [['Belt', 'belt']],
    BeltFlaskLifeRecoveryRateEssence4: [['Belt', 'belt']],
    BeltFlaskLifeRecoveryRateEssence5: [['Belt', 'belt']],
    BeltFlaskLifeRecoveryRateEssence6: [['Belt', 'belt']],
    BeltFlaskLifeRecoveryRateEssence7: [['Belt', 'belt']],
    BeltFlaskManaRecoveryRateEssence1: [['Belt', 'belt']],
    BeltFlaskManaRecoveryRateEssence2: [['Belt', 'belt']],
    BeltFlaskManaRecoveryRateEssence3: [['Belt', 'belt']],
    ColdResistancePenetrationEssence1: [['Jewel', 'jewel']],
    ColdResistancePenetrationEssence2: [['Jewel', 'jewel']],
    ColdResistancePenetrationEssence3: [['Jewel', 'jewel']],
    ColdResistancePenetrationEssence4_: [['Jewel', 'jewel']],
    ColdResistancePenetrationEssence5: [['Jewel', 'jewel']],
    ColdResistancePenetrationEssence6_: [['Jewel', 'jewel']],
    ColdResistancePenetrationTwoHandEssence1: [['Jewel', 'jewel']],
    ColdResistancePenetrationTwoHandEssence2: [['Jewel', 'jewel']],
    ColdResistancePenetrationTwoHandEssence3: [['Jewel', 'jewel']],
    ColdResistancePenetrationTwoHandEssence4: [['Jewel', 'jewel']],
    ColdResistancePenetrationTwoHandEssence5: [['Jewel', 'jewel']],
    ColdResistancePenetrationTwoHandEssence6__: [['Jewel', 'jewel']],
    ColdResistancePenetrationWarbands: [['Jewel', 'jewel']],
    FireResistancePenetrationEssence1: [['Jewel', 'jewel']],
    FireResistancePenetrationEssence2: [['Jewel', 'jewel']],
    FireResistancePenetrationEssence3: [['Jewel', 'jewel']],
    FireResistancePenetrationEssence4___: [['Jewel', 'jewel']],
    FireResistancePenetrationEssence5: [['Jewel', 'jewel']],
    FireResistancePenetrationTwoHandEssence1: [['Jewel', 'jewel']],
    FireResistancePenetrationTwoHandEssence2_: [['Jewel', 'jewel']],
    FireResistancePenetrationTwoHandEssence3: [['Jewel', 'jewel']],
    FireResistancePenetrationTwoHandEssence4: [['Jewel', 'jewel']],
    FireResistancePenetrationTwoHandEssence5: [['Jewel', 'jewel']],
    FireResistancePenetrationWarbands: [['Jewel', 'jewel']],
    LightningResistancePenetrationEssence1_: [['Jewel', 'jewel']],
    LightningResistancePenetrationEssence2: [['Jewel', 'jewel']],
    LightningResistancePenetrationEssence3: [['Jewel', 'jewel']],
    LightningResistancePenetrationEssence4: [['Jewel', 'jewel']],
    LightningResistancePenetrationTwoHandEssence1_: [['Jewel', 'jewel']],
    LightningResistancePenetrationTwoHandEssence2: [['Jewel', 'jewel']],
    LightningResistancePenetrationTwoHandEssence3_: [['Jewel', 'jewel']],
    LightningResistancePenetrationTwoHandEssence4: [['Jewel', 'jewel']],
    LightningPenetrationWarbands: [['Jewel', 'jewel']],
    GainLifeOnBlock1: [['Shield', 'shield']],
    GainLifeOnBlock2_: [['Shield', 'shield']],
    GainLifeOnBlock3: [['Shield', 'shield']],
    GainLifeOnBlock4: [['Shield', 'shield']],
    GainLifeOnBlock5: [['Shield', 'shield']],
    GainLifeOnBlock6_: [['Shield', 'shield']],
    GainManaOnBlock1: [['Shield', 'shield']],
    GainManaOnBlock2: [['Shield', 'shield']],
    GainManaOnBlock3: [['Shield', 'shield']],
    GainManaOnBlock4: [['Shield', 'shield']],
    GlobalChaosSpellGemsLevel1: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalChaosSpellGemsLevel2: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalChaosSpellGemsLevel3: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalColdSpellGemsLevel1_: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalColdSpellGemsLevel2: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalColdSpellGemsLevel3: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalFireSpellGemsLevel1_: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalFireSpellGemsLevel2: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalFireSpellGemsLevel3: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalLightningSpellGemsLevel1: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalLightningSpellGemsLevel2: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalLightningSpellGemsLevel3: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalPhysicalSpellGemsLevel1: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalPhysicalSpellGemsLevel2: [['Wand', 'wand'], ['Staff', 'staff']],
    GlobalPhysicalSpellGemsLevel3: [['Wand', 'wand'], ['Staff', 'staff']],
    HandWrapsMarksmanInfluenceCriticalHitChance1: [['Shield', 'str_dex_shield']],
    HandWrapsMarksmanInfluenceCriticalHitChance2: [['Shield', 'str_dex_shield']],
    HandWrapsMarksmanInfluenceCriticalHitChance3: [['Shield', 'str_dex_shield']],
    HandWrapsDecayInfluenceLeechAmount1: [['Gloves', 'gloves'], ['Ring', 'ring']],
};
/**
 * The ways the app knows mods go on items their spawn weights keep them off, as
 * mod-extractor's `ModSource`s (`addableMods`' and item-core's `data.modSources`): the
 * runeforged-gloves pool, the Alloy patches and the trade-verified mods above. The
 * essences', the genesis tree's and the Liquid Emotions' come from the data.
 *
 * @param {Record<string, import('@poe2-toolkit/mod-extractor').Mod>} modData
 * @returns {import('@poe2-toolkit/mod-extractor/rolls').ModSource[]}
 */
export function appModSources(modData) {
    const sources = [];

    // The pool is found by its ids, so only its affixes: a `HandWraps*` mod of another
    // generation type (an unarmed skill's own) is no affix any item takes.
    for (const [id, mod] of Object.entries(modData)) {
        if (isRuneforgedHandWrapsMod(id) && (mod.generationType === 'Prefix' || mod.generationType === 'Suffix')) {
            sources.push({ mod: id, itemClasses: ['Gloves'], tags: [RUNEFORGED_TAG], source: 'Path of Building (Runeforged gloves)' });
        }
    }

    for (const [id, sibling] of Object.entries(ALLOY_TIER_SIBLING_ITEM_CLASSES)) {
        sources.push({ mod: id, itemClasses: modData[sibling]?.essenceItemClasses ?? [], source: `tier sibling of ${sibling}` });
    }

    for (const [id, itemClasses] of Object.entries(ALLOY_VERIFIED_ITEM_CLASSES)) {
        sources.push({ mod: id, itemClasses, source: 'trade listing' });
    }

    for (const [id, pairs] of Object.entries(TRADE_VERIFIED_SOURCE)) {
        for (const [itemClass, tag] of pairs) {
            sources.push({ mod: id, itemClasses: [itemClass], tags: [tag], source: 'trade listing' });
        }
    }

    return sources;
}

/**
 * Every source of the mods the catalogue carries: the data's (the essences', the genesis tree's, the Liquid Emotions') and the app's.
 *
 * @param {Record<string, import('@poe2-toolkit/mod-extractor').Mod>} modData
 * @returns {import('@poe2-toolkit/mod-extractor/rolls').ModSource[]}
 */
export function modSources(modData) {
    return [...essenceSources(modData), ...genesisTreeSources(modData), ...liquidEmotionSources(modData), ...appModSources(modData)];
}

/**
 * A mod's rolls on the scale its line shows them (mod-extractor's `displayMin`/`displayMax`:
 * leech 700 -> 7, "reduced" -10 -> 10), which is the scale the app reads ranges and rolled
 * values in. A roll no line shows a number for (a hidden stat, "Instant Recovery") keeps its
 * raw value: the app self-fills such fixed rolls, so they stay in the list. So does a roll
 * whose line shows only one end, as mixing the two scales would give a range like 700-8.
 *
 * @param {Array<import('@poe2-toolkit/mod-extractor').ModRoll>} rolls
 * @returns {Array<{stat: string, min: number, max: number}>}
 */
export function toDisplayRolls(rolls) {
    return rolls.map(({ stat, min, max, displayMin, displayMax }) =>
        displayMin != null && displayMax != null
            ? { stat, min: displayMin, max: displayMax }
            : { stat, min, max },
    );
}

/**
 * A mod's rolls on the raw stat scale, with what else tooltip-core and item-core read of one: `scalable` where it is false
 * (a value no quality raises), `described` where it is false (a stat with no line), `passive` where the value is a
 * passive's skill id.
 */
function rawRollsOf(mod) {
    return (mod.rolls ?? []).map(({ stat, min, max, scalable, described, passive }) => ({
        stat,
        min,
        max,
        ...(scalable === false ? { scalable } : {}),
        ...(described === false ? { described } : {}),
        ...(passive === true ? { passive } : {}),
    }));
}

/** The game's sentences (`ClientStrings`) for a mod that gives its stats to the passives in a jewel's radius. */
const RADIUS_SENTENCES = { small: 'ModStatJewelAddToSmall', notable: 'ModStatJewelAddToNotable' };

/**
 * The mod data with the lines of a radius mod (`radiusPassives`) as the item shows them, "Small Passive Skills in Radius
 * also grant ...": what the editor shows and an imported line is matched by. `statsMarkup` stays the stat's own line, as
 * tooltip-core, which reads it first, writes the sentence itself.
 *
 * @param {Record<string, import('@poe2-toolkit/mod-extractor').Mod>} modData
 * @param {Readonly<Record<string, string>>} strings tooltip-extractor's `strings`
 * @returns {Record<string, import('@poe2-toolkit/mod-extractor').Mod>}
 */
export function withRadiusLines(modData, strings) {
    return Object.fromEntries(
        Object.entries(modData).map(([id, mod]) => {
            if (!mod.radiusPassives) {
                return [id, mod];
            }

            const sentence = strings[RADIUS_SENTENCES[mod.radiusPassives]];

            if (!sentence) {
                throw new Error(`no sentence for a mod of the ${mod.radiusPassives} passives in a radius`);
            }

            return [id, { ...mod, stats: mod.stats.map((line) => stripBbcode(sentence).replace('{0}', () => line)) }];
        }),
    );
}

/** Whether a raw roll says no more than its range. */
const isPlainRoll = (roll) => Object.keys(roll).length === 3;

/** Whether two roll lists hold the same ranges. */
function sameRolls(a, b) {
    return a.length === b.length && a.every((roll, index) => roll.min === b[index].min && roll.max === b[index].max);
}

/**
 * Build the explicit-affix catalogue: every equipment/flask-domain prefix/suffix mod,
 * flattened from the extractor's ModData. Each entry carries its `domain` so the app can
 * join domain-first (a base only takes mods of its own `modDomain`), then group by
 * (group, type) into a tier ladder and filter by a base's tags via {@link Mod.spawnWeights}.
 *
 * Beyond naturally rolling affixes the catalogue carries the desecrated pool (domain
 * `Unveiled`, mod-extractor's `isDesecrated`) and the mods `sources` put on items
 * their spawn weights keep them off: an essence's (`essenceSources`) and the app's own
 * ({@link appModSources}), each mod's under it.
 *
 * @param {Record<string, import('@poe2-toolkit/mod-extractor').Mod>} modData
 * @param {import('@poe2-toolkit/mod-extractor/rolls').ModSource[]} sources
 * @returns {{mods: Array<{id: string, name: string, domain: string, domainId: number|null, group: string|null, type: 'prefix'|'suffix', tier: number|null, level: number, spawnLevel: number, stats: string[], statsMarkup: string[], rolls: Array<{stat: string, min: number, max: number}>, rawRolls?: Array<{stat: string, min: number, max: number}>, families: string[], spawnWeights: Array<{tag: string, weight: number}>, sources?: Array<{itemClasses: string[], tags?: string[], source: string}>}>, skipped: string[]}}
 */
export function buildModCatalogue(modData, sources = []) {
    const mods = [];
    const skipped = [];
    const sourcesByMod = new Map();

    for (const { mod, ...source } of sources) {
        sourcesByMod.set(mod, [...(sourcesByMod.get(mod) ?? []), source]);
    }

    for (const [id, mod] of Object.entries(modData)) {
        if (!AFFIX_DOMAINS.has(mod.domainId) && !isDesecrated(mod)) {
            continue;
        }

        if (mod.generationType !== 'Prefix' && mod.generationType !== 'Suffix') {
            continue;
        }

        const rawRolls = rawRollsOf(mod);
        const stats = mod.stats ?? [];

        // A mod the stat-description renderer produced no line for is unusable: the
        // picker would show an empty row and the import could never match its text.
        // Skip it loudly rather than ship a valueless entry (the Contract suite
        // asserts every shipped mod carries a rendered line).
        if (stats.length === 0) {
            skipped.push(id);

            continue;
        }

        const displayRolls = toDisplayRolls(mod.rolls ?? []);

        mods.push({
            id,
            name: mod.name ?? '',
            domain: mod.domain,
            domainId: mod.domainId ?? null,
            group: mod.group ?? null,
            type: mod.generationType === 'Prefix' ? 'prefix' : 'suffix',
            tier: mod.tier ?? null,
            level: mod.level ?? 0,
            // The lowest item level it goes on at, which its level need not be (an abyss mod's is 1).
            spawnLevel: mod.spawnLevel ?? mod.level ?? 0,
            // The rendered ranged line(s), e.g. "(170-179)% increased Physical Damage".
            stats,
            // The numeric ranges behind each `(min-max)` token, in text order, so the
            // app can offer one bounded input per range and validate the author's roll.
            // Each roll keeps its `stat` id - the key the app groups on to sum same-stat
            // rolls across an item's mods into one displayed line, exactly as the game does.
            // On the line's own scale (see toDisplayRolls): the raw ranges are the
            // undivided stat values, which the app never rescales.
            rolls: displayRolls,
            // The extractor's own rolls where the display scale differs from them: the
            // item tooltip (tooltip-core) reads values on the raw scale.
            ...(sameRolls(displayRolls, rawRolls) && rawRolls.every(isPlainRoll) ? {} : { rawRolls }),
            // Its tags by id: what a Catalyst's quality raises it by.
            tagIds: mod.tagIds ?? [],
            // The same lines with the game's keyword links, for the item tooltip.
            statsMarkup: mod.statsMarkup ?? stats,
            // The passives in a jewel's radius it gives its stats to; the tooltip writes their sentence.
            ...(mod.radiusPassives ? { radiusPassives: mod.radiusPassives } : {}),
            families: mod.families ?? [],
            spawnWeights: mod.spawnWeights ?? [],
            // The ways it goes on items its spawn weights keep it off (mod-extractor's
            // `ModSource`s without the id they are listed under): an essence's, the app's.
            ...(sourcesByMod.has(id) ? { sources: sourcesByMod.get(id) } : {}),
        });
    }

    // Group then ascending tier: the app reads them as tier ladders.
    mods.sort((a, b) => {
        const group = (a.group ?? '').localeCompare(b.group ?? '');

        if (group !== 0) {
            return group;
        }

        if (a.type !== b.type) {
            return a.type.localeCompare(b.type);
        }

        return (a.tier ?? 0) - (b.tier ?? 0);
    });

    return { mods, skipped };
}

/**
 * The mods of the bases' implicits (item-extractor's `Item.implicits` and each of its
 * `baseVariants`' rows', `Mods.Id`s), as
 * tooltip-core reads a mod: its raw rolls, its rendered range lines with their keyword
 * links. The app shows a base's implicit lines from `stats` and the item tooltip rolls
 * them through tooltip-core.
 *
 * @param {Record<string, {implicits?: string[]}>} items  item-extractor data
 * @param {Record<string, import('@poe2-toolkit/mod-extractor').Mod>} modData
 * @returns {{mods: Record<string, {name: string|null, generationType: string, level: number, stats: string[], statsMarkup: string[], rolls: Array<{stat: string, min: number, max: number}>}>, unresolved: string[]}}
 */
export function buildImplicitMods(items, modData) {
    const mods = {};
    const unresolved = new Set();

    for (const item of Object.values(items)) {
        // A base's rows of one name (baseVariants) each have implicits of their own.
        const implicits = [...(item.implicits ?? []), ...(item.baseVariants ?? []).flatMap((row) => row.implicits ?? [])];

        for (const id of implicits) {
            const mod = modData[id];

            if (mod === undefined) {
                unresolved.add(id);

                continue;
            }

            mods[id] ??= {
                name: mod.name ?? null,
                generationType: mod.generationType,
                level: mod.level ?? 0,
                stats: mod.stats ?? [],
                statsMarkup: mod.statsMarkup ?? mod.stats ?? [],
                rolls: rawRollsOf(mod),
                tagIds: mod.tagIds ?? [],
            };
        }
    }

    return { mods, unresolved: [...unresolved].sort() };
}

/** The generation types a unique's own mods are of: its fixed mods, and those corruption gives. */
const UNIQUE_GENERATION_TYPES = new Set(['Unique', 'Corrupted']);

/**
 * The mod domains (`Mod.domainId`) an item's mods are of, a unique's included: Item 1,
 * Flask 2, Base Jewel 10, Atlas 11, Abyss Jewel 13, Unveiled 28.
 */
const ITEM_DOMAINS = new Set([1, 2, 10, 11, 13, 28]);

/**
 * The mods a unique can carry, whole, as mod-extractor writes them: the game's data does not
 * say which unique has which, so a unique's definition (Path of Building's mod ids) picks
 * among them, and poe2-toolkit reads them as `data.mods` (rolls, families, levels) and the
 * tooltip draws their lines. Every unique or corruption mod of an item domain, and every
 * desecrated (unveiled) mod.
 *
 * @param {Record<string, import('@poe2-toolkit/mod-extractor').Mod>} modData
 * @returns {Record<string, import('@poe2-toolkit/mod-extractor').Mod>}
 */
export function buildUniqueMods(modData) {
    return Object.fromEntries(
        Object.entries(modData).filter(([, mod]) => ITEM_DOMAINS.has(mod.domainId) && (UNIQUE_GENERATION_TYPES.has(mod.generationType) || isDesecrated(mod))),
    );
}
