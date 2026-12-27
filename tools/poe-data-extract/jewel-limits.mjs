/**
 * How many of a unique jewel count in one passive tree, by the name the game shows
 * (`UniqueJewelLimits`). The Historic jewels are not in the table: they share one limit,
 * which is a text of the game alone.
 *
 * @param {ReadonlyArray<{JewelName: number, Limit: number}>} limits
 * @param {ReadonlyArray<{Text2: string}>} words
 * @returns {Record<string, number>}
 */
export function uniqueJewelLimits(limits, words) {
    return Object.fromEntries(
        limits.map(({ JewelName, Limit }) => {
            const name = words[JewelName]?.Text2;

            if (!name) {
                throw new Error(`UniqueJewelLimits names no word: ${JewelName}`);
            }

            return [name, Limit];
        }),
    );
}
