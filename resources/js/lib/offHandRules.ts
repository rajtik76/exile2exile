import type { OffHandRule } from '@poe2-toolkit/paperdoll-core';
import { effectiveStatLines } from '@poe2-toolkit/tree-core';
import type { TreeData, VariantChoices } from '@poe2-toolkit/tree-core';

/** Each passive's line that lets an off hand beside a two-handed weapon, as Path of Building's ModParser reads it. */
const RULE_LINES: readonly [OffHandRule, RegExp][] = [
    [
        'giantsBlood',
        /^You can wield Two-Handed Axes, Maces and Swords in one hand$/i,
    ],
    [
        'lordOfTheWilds',
        /^You can equip a non-Unique Sceptre while wielding a Talisman$/i,
    ],
    ['instrumentsOfPower', /^You can equip a Focus while wielding a Staff$/i],
    ['arcaneArchery', /^You can equip a Wand while wielding a Bow$/i],
];

/**
 * The paper doll's off hand rules `allocated` gives: the passives that let an off hand
 * beside a two-handed weapon (Giant's Blood, Lord of the Wilds, Instruments of Power,
 * Arcane Archery), read off the nodes' stat lines. A variant node speaks through its
 * pick, so pass the build's `variantChoices`.
 */
export function offHandRules(
    data: TreeData,
    allocated: Iterable<number>,
    variantChoices?: VariantChoices,
): OffHandRule[] {
    const lines = effectiveStatLines(data, allocated, variantChoices).flatMap(
        (line) => line.split('\n'),
    );

    return RULE_LINES.filter(([, pattern]) =>
        lines.some((line) => pattern.test(line)),
    ).map(([rule]) => rule);
}
