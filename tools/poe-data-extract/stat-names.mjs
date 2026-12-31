// The names the game's stat descriptions look up by a stat's value ("Legacy of {0}" of
// Mageblood, whose roll 1 is Amethyst): poe2-toolkit knows the lookups but leaves the
// number in the line. Everything the app does about them is here and in the
// `stat_names.json` build-data writes; it goes once the toolkit names them itself.

const LINE = /^(.*?)\s*"(.*)"\s*(.*)$/s;

const plain = (text) => text.replace(/\[(?:[^\]|]*\|)?([^\]]*)\]/g, '$1');

/** A gem named after the minion picked for it ("Companion: {0}") without the place of that. */
const gemName = (name) => name.replace(/:? ?\{0\}/, '').trim();

/**
 * What each lookup calls its values, by the name the descriptions call it by.
 *
 * @param {(name: string) => Record<string, any>[]} table  a table's rows
 * @returns {Record<string, Map<number, string>>}  the names with their keyword markup
 */
export function nameLookups(table) {
    const gems = table('SkillGems');
    const bases = table('BaseItemTypes');
    const stats = table('Stats');
    const affinities = table('Affinities');

    const lookups = {
        mages_legacy_index: new Map(table('UniqueMagesLegacy').map((row, index) => [index + 1, row.DisplayText])),
        passive_keystone_index: new Map(table('PassiveKeystoneList').map((row, index) => [index + 1, row.DisplayText])),
        specific_skill: new Map(
            table('SkillGemsForUniqueStat').flatMap(({ Index, SkillGems: [gem] }) =>
                gem === undefined ? [] : [[Index, gemName(bases[gems[gem].BaseItemType].Name)]],
            ),
        ),
    };

    // A tier's stat (..._lesser_affinity_selection) says which lookup its names are.
    for (const { Stat, AffinityTier } of table('AffinityStats')) {
        const tier = stats[Stat].Id.match(/_([a-z]+)_affinity_selection$/)[1];

        lookups[`${tier}_affinity`] = new Map(
            affinities.filter((row) => row.AffinityTier === AffinityTier).map((row) => [row.Key, row.Id]),
        );
    }

    return lookups;
}

/**
 * The descriptions with a line for each value a lookup names, as the game writes such a
 * stat itself where it has few values ("Only affects Passives in Small Ring"), and the
 * names by the stat whose values they are.
 *
 * @template {{ blocks: { stats: string[], lines: string[] }[] }} D
 * @param {D[]} descriptions
 * @param {Record<string, Map<number, string>>} lookups
 * @returns {{ descriptions: D[], names: Record<string, Record<number, string>> }}
 */
export function withStatNames(descriptions, lookups) {
    const names = {};

    const named = (block) => {
        const lines = block.lines.flatMap((line) => {
            const [, conditions, text, handlers] = line.match(LINE) ?? [];
            const [handler, lookup, argument] =
                [...(handlers ?? '').matchAll(/([a-z]\w*) (\d+)/g)].find(([, name]) => Object.hasOwn(lookups, name)) ?? [];

            if (handler === undefined) {
                return [line];
            }

            const place = Number(argument) - 1;
            const rest = handlers.replace(handler, '').trim();

            names[block.stats[place]] = Object.fromEntries([...lookups[lookup]].map(([value, name]) => [value, plain(name)]));

            return [...lookups[lookup]].map(([value, name]) => {
                const condition = conditions.split(' ').with(place, value).join(' ');

                return `${condition} "${text.replace(`{${place}}`, name)}"${rest === '' ? '' : ` ${rest}`}`;
            });
        });

        return { ...block, lines };
    };

    return {
        descriptions: descriptions.map((file) => ({ ...file, blocks: file.blocks.map(named) })),
        names,
    };
}
