import { searchNodes, searchQuestRewards } from '@poe2-toolkit/tree-core';
import type { BuildAllocation, TreeData } from '@poe2-toolkit/tree-core';

/** Shortest node-search query that highlights matches (avoids matching everything). */
export const SEARCH_MIN = 2;

/** Tests one node name or stat line against a query. */
export type NodeMatcher = (text: string) => boolean;

/**
 * Punctuation that marks a query as a pattern. A bare `+` and a bare `.` are
 * excluded on purpose: stat lines are full of both ("+5 to Strength", "0.6
 * seconds"), and promoting those to syntax would change what a literal search
 * finds.
 */
const PATTERN_HINT = /[|()[\]\\^$*?]|\{\d+(?:,\d*)?\}|\.\+/;

/**
 * Compiles a query into a text predicate, or null when it is too short to
 * highlight anything. A query holding {@link PATTERN_HINT} punctuation compiles
 * as a case-insensitive regex; everything else, and any pattern the engine
 * rejects, searches as a case-insensitive substring.
 */
export function compileNodeMatcher(search: string): NodeMatcher | null {
    const query = search.trim();

    if (query.length < SEARCH_MIN) {
        return null;
    }

    if (PATTERN_HINT.test(query)) {
        try {
            const pattern = new RegExp(query, 'i');

            return (text) => pattern.test(text);
        } catch {
            // Half-typed or invalid: search it as plain text instead.
        }
    }

    const needle = query.toLowerCase();

    return (text) => text.toLowerCase().includes(needle);
}

/**
 * Skill ids of the nodes and quest rewards whose shown name or stat line matches the query - drawn with a ring.
 * Which nodes can match (only those on screen, by what the build shows them as)
 * is tree-core's {@link searchNodes}; this only compiles the query.
 */
export function searchTreeNodes(
    data: TreeData | null,
    search: string,
    allocation?: BuildAllocation,
): Set<number> {
    const matches = compileNodeMatcher(search);

    return matches && data
        ? new Set([
              ...searchNodes(data, matches, allocation),
              ...searchQuestRewards(data, matches),
          ])
        : new Set();
}
