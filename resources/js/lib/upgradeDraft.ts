import { xsrfToken } from '@/lib/csrf';
import { PLAN_SCHEMA_VERSION } from '@/lib/planner';
import type { PlanContent } from '@/lib/planner';
import { upgrade } from '@/routes/planner/drafts';
import type { PlanData } from '@/types/planner';
import type { TreeJewel } from '@/types/tree';

/** The schema version whose items and jewels go by names in place of the game's ids. */
const NAMED_VERSION = 8;

/** A plan of an older schema version brought to the current one by the server; null where that fails. */
async function upgraded(
    plan: unknown,
    schemaVersion: number,
): Promise<PlanData | null> {
    try {
        const response = await fetch(upgrade.url(), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            credentials: 'same-origin',
            body: JSON.stringify({ plan, schemaVersion }),
        });

        return response.ok
            ? ((await response.json()) as { plan: PlanData }).plan
            : null;
    } catch {
        return null;
    }
}

/** A draft of an older version as the current one; as it is where the server cannot be asked, which upgrades it once it is saved. */
export async function upgradedDraft<T extends PlanContent>(
    draft: T,
    schemaVersion: number,
): Promise<T> {
    const { description, mode, build, tabs, sections } = draft;
    const plan = await upgraded(
        { description, mode, build, tabs, sections },
        schemaVersion,
    );

    return plan
        ? { ...draft, ...plan, schemaVersion: PLAN_SCHEMA_VERSION }
        : draft;
}

/** The jewels asked for once: one on a base the data lacks stays without its id. */
const asked = new WeakSet<TreeJewel>();

/** The jewels of a tree draft from before bases had ids. */
export function namedJewels(
    jewels: Readonly<Record<number, TreeJewel>> | undefined,
): [number, TreeJewel][] {
    return Object.entries(jewels ?? {}).flatMap(
        ([node, jewel]): [number, TreeJewel][] =>
            jewel.base || asked.has(jewel) ? [] : [[Number(node), jewel]],
    );
}

/**
 * Puts the upgraded jewels in place of those asked for. A tree none of them changes stays the
 * same object, and one tree always gives the same result: what is unsaved is told by identity.
 */
export function jewelReplacer(
    named: readonly [number, TreeJewel][],
    upgraded: Readonly<Record<number, TreeJewel>>,
): <T extends { jewels?: Record<number, TreeJewel> }>(
    tree: T | null,
) => T | null {
    const replacements = new Map(
        named.flatMap(([node, old]): [TreeJewel, TreeJewel][] =>
            upgraded[node]?.base ? [[old, upgraded[node]]] : [],
        ),
    );
    const results = new WeakMap<object, unknown>();

    return <T extends { jewels?: Record<number, TreeJewel> }>(
        tree: T | null,
    ): T | null => {
        const jewels = Object.entries(tree?.jewels ?? {});

        if (!tree || !jewels.some(([, jewel]) => replacements.has(jewel))) {
            return tree;
        }

        if (!results.has(tree)) {
            results.set(tree, {
                ...tree,
                jewels: Object.fromEntries(
                    jewels.map(([node, jewel]) => [
                        node,
                        replacements.get(jewel) ?? jewel,
                    ]),
                ),
            });
        }

        return results.get(tree) as T;
    };
}

/** Those jewels by the game's ids; null where the server cannot be asked. */
export async function upgradedJewels(
    named: readonly [number, TreeJewel][],
): Promise<Record<number, TreeJewel> | null> {
    named.forEach(([, jewel]) => asked.add(jewel));

    const plan = await upgraded(
        {
            mode: 'single',
            sections: {
                single: {
                    tree: { allocation: { jewels: Object.fromEntries(named) } },
                },
            },
        },
        NAMED_VERSION,
    );

    const jewels = plan?.sections.single?.tree.allocation?.jewels ?? null;

    // The answer takes the place of those asked for, and is not to be asked for again.
    Object.values(jewels ?? {}).forEach((jewel) => asked.add(jewel));

    return jewels;
}
