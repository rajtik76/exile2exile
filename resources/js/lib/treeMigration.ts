import {
    ascendancyNodeOwner,
    attributeOptions,
    chosenVariantOption,
    migrateVariantChoices,
    pruneAllocation,
} from '@poe2-toolkit/tree-core';
import type {
    AscendancyDef,
    TreeData,
    TreeNode,
} from '@poe2-toolkit/tree-core';
import { resolveClassId } from '@/lib/classCatalog';
import { knownQuestRewards } from '@/lib/questRewards';
import type { TreeSnapshot } from '@/types/tree';

export interface DroppedNode {
    id: number;
    name: string;
}

export interface ChangedNode {
    id: number;
    name: string;
    previousName: string;
    before: string[];
    after: string[];
}

export interface TreeMigrationReport {
    classMissing: boolean;
    ascendancyMissing: boolean;
    unchanged: number;
    changed: ChangedNode[];
    removed: DroppedNode[];
    disconnected: DroppedNode[];
}

export interface TreeMigration {
    build: TreeSnapshot;
    report: TreeMigrationReport;
}

/**
 * Nodes match by GGG skill id, which survives patches. Connectivity ignores weapon
 * sets on purpose: the editor's per-set rule rejects states it creates itself (a
 * forced-basic jewel socket reached only through set nodes).
 *
 * 1.0 folded six multiple-choice nodes into variant nodes, keeping each old
 * choice's skill id as the variant's effect id (Path Seeker's 12795/57253, ...).
 * An allocated old choice that the new tree offers as a variant becomes that
 * node's pick instead of a dropped node. 1.0.0.5.2 turned Path Seeker back into a
 * multiple-choice node, so its stored pick becomes the allocated path node.
 */
export function migrateTree(
    previous: TreeData,
    current: TreeData,
    stored: TreeSnapshot,
): TreeMigration {
    const rewards = knownQuestRewards(current, stored.questRewards ?? []);
    const build = {
        ...migrateVariantChoices(current, stored),
        questRewards: rewards.known,
    };
    const report: TreeMigrationReport = {
        classMissing: false,
        ascendancyMissing: false,
        unchanged: 0,
        changed: [],
        removed: rewards.unknown.map((id) =>
            dropped(
                previous.questRewards?.find(({ skill }) => skill === id),
                id,
            ),
        ),
        disconnected: [],
    };

    const classId = resolveClassId(current, build.className);
    const startNode = current.classes.find(
        (cls) => cls.id === classId,
    )?.startNode;

    if (classId === null || startNode === undefined) {
        report.classMissing = true;
        report.removed.push(
            ...build.allocated.map((id) => dropped(previous.nodes[id], id)),
        );

        return { build: withAllocated(build, [], null), report };
    }

    const ascendancy = findClassAscendancy(current, classId, build.ascendId);
    report.ascendancyMissing = build.ascendId !== null && ascendancy === null;
    const owner =
        ascendancy === null
            ? null
            : ascendancyNodeOwner(current, ascendancy.id);

    const variantOf = variantNodesByEffect(current);
    const variantChoices: Record<number, number> = {
        ...(build.variantChoices ?? {}),
    };
    // Variant node id -> the old choice node it was migrated from, to diff against.
    const pickedFrom = new Map<number, number>();
    const candidates = new Set<number>();

    for (const id of build.allocated) {
        const variant =
            current.nodes[id] === undefined ? variantOf.get(id) : undefined;

        if (variant !== undefined) {
            variantChoices[variant] = id;
            pickedFrom.set(variant, id);
        }

        candidates.add(variant ?? id);
    }

    const present: number[] = [];

    for (const id of candidates) {
        const node = current.nodes[id];

        if (
            node === undefined ||
            (node.ascendancyName !== undefined && node.ascendancyName !== owner)
        ) {
            const old = pickedFrom.get(id) ?? id;
            report.removed.push(dropped(previous.nodes[old] ?? node, old));

            continue;
        }

        present.push(id);
    }

    // What stays connected under PoB's rules, rooted at the class start and at any
    // start a Pathfinder pick opens. Weapon sets play no part: the editor's per-set
    // rule rejects states it creates itself.
    const connected = new Set(
        pruneAllocation(current, startNode, {
            allocated: present,
            weaponSets: {},
            variantChoices,
        }).allocated,
    );

    const kept: number[] = [];

    for (const id of present) {
        const node = shownAs(current.nodes[id], variantChoices);
        const before = previous.nodes[pickedFrom.get(id) ?? id];

        if (!connected.has(id)) {
            report.disconnected.push(dropped(before ?? node, id));

            continue;
        }

        kept.push(id);

        if (before !== undefined && differs(before, node)) {
            report.changed.push({
                id,
                name: node.name,
                previousName: before.name,
                before: before.stats,
                after: node.stats,
            });
        } else {
            report.unchanged++;
        }
    }

    // An attribute option (Traveller's Wisdom) goes with the passive that opened it.
    for (const id of kept) {
        const node = current.nodes[id];
        const pick = variantChoices[id];

        if (
            node.isAttribute &&
            pick !== undefined &&
            !attributeOptions(node, kept).some((option) => option.id === pick)
        ) {
            const option = previous.nodes[id]?.conditionalOptions?.find(
                (each) => each.id === pick,
            );

            delete variantChoices[id];
            report.removed.push(
                dropped(
                    option && { name: `${node.name}: ${option.name}` },
                    pick,
                ),
            );
        }
    }

    return {
        build: withAllocated(
            { ...build, variantChoices },
            kept,
            build.ascendId && ascendancy ? build.ascendId : null,
        ),
        report,
    };
}

/** Effect id -> the variant node offering it, for every variant node of the tree. */
function variantNodesByEffect(data: TreeData): Map<number, number> {
    const byEffect = new Map<number, number>();

    for (const node of Object.values(data.nodes)) {
        if (node.isMultipleChoiceVariant) {
            for (const option of node.options ?? []) {
                byEffect.set(option.id, node.skill);
            }
        }
    }

    return byEffect;
}

/** An allocated node as the build shows it: a variant node as its pick (else its first option). */
function shownAs(
    node: TreeNode,
    variantChoices: Record<number, number>,
): Pick<TreeNode, 'name' | 'stats'> {
    return chosenVariantOption(node, variantChoices, true) ?? node;
}

function findClassAscendancy(
    data: TreeData,
    classId: number,
    ascendId: string | null,
): AscendancyDef | null {
    if (ascendId === null) {
        return null;
    }

    return (
        data.classes
            .find((cls) => cls.id === classId)
            ?.ascendancies.find(
                (asc) => asc.id === ascendId || asc.internalId === ascendId,
            ) ?? null
    );
}

function differs(
    before: TreeNode,
    after: Pick<TreeNode, 'name' | 'stats'>,
): boolean {
    return (
        before.name !== after.name ||
        before.stats.length !== after.stats.length ||
        before.stats.some((line, index) => line !== after.stats[index])
    );
}

function dropped(
    node: Pick<TreeNode, 'name'> | undefined,
    id: number,
): DroppedNode {
    return { id, name: node?.name ?? `Passive #${id}` };
}

function withAllocated(
    build: TreeSnapshot,
    allocated: number[],
    ascendId: string | null,
): TreeSnapshot {
    const keep = new Set(allocated);
    const only = <T>(record: Record<number, T>): Record<number, T> =>
        Object.fromEntries(
            Object.entries(record).filter(([id]) => keep.has(Number(id))),
        ) as Record<number, T>;

    return {
        className: build.className,
        ascendId,
        allocated,
        attributeChoices: only(build.attributeChoices),
        weaponSets: only(build.weaponSets),
        variantChoices: only(build.variantChoices ?? {}),
        jewels: only(build.jewels),
        treeVersion: null,
        questRewards: build.questRewards,
    };
}
