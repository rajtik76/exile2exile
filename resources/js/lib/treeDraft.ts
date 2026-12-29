import type { TreeData } from '@poe2-toolkit/tree-core';
import { readStored, removeStored, writeStored } from '@/lib/browserStorage';
import { isNumberArray, isRecord } from '@/lib/guards';
import { isBasedOn } from '@/lib/localDraft';
import type { PlannedTree } from '@/types/tree';

/**
 * The /tree planner's build in progress, autosaved to localStorage so a refresh
 * never loses the clicked paths. Only the Clear button and a class switch reset it.
 */
export interface TreeDraft {
    /** The game era the draft was written on; a draft from another era is dropped. */
    gameEra: string | null;
    classId: number | null;
    ascendancy: string | null;
    /** An imported build keeps its class and ascendancy locked. */
    imported: boolean;
    allocation: PlannedTree | null;
    /** The saved version the changes started from, null on a new tree; absent in older drafts. */
    basedOn?: string | null;
}

/** Per saved tree in its editor, one shared key for a new one (no slug yet). */
export function treeDraftKeyFor(slug: string | null): string {
    return `tree-draft:${slug ?? 'new'}`;
}

function isTreeDraft(value: unknown): value is TreeDraft {
    return (
        isRecord(value) &&
        (value.gameEra === null || typeof value.gameEra === 'string') &&
        (value.classId === null || typeof value.classId === 'number') &&
        (value.ascendancy === null || typeof value.ascendancy === 'string') &&
        typeof value.imported === 'boolean' &&
        isBasedOn(value.basedOn) &&
        (value.allocation === null ||
            (isRecord(value.allocation) &&
                isNumberArray(value.allocation.allocated) &&
                (value.allocation.questRewards === undefined ||
                    isNumberArray(value.allocation.questRewards))))
    );
}

/**
 * Read a draft back, or null when there is none, it lost its shape, it was written
 * on another game era, or its class is not in the loaded tree.
 */
export function loadTreeDraft(
    key: string,
    gameEra: string | null,
    data: TreeData,
): TreeDraft | null {
    const draft = readStored(key);

    if (!isTreeDraft(draft) || draft.gameEra !== gameEra) {
        return null;
    }

    const knownClass =
        draft.classId === null ||
        data.classes.some((cls) => cls.id === draft.classId);

    return knownClass ? draft : null;
}

export function saveTreeDraft(key: string, draft: TreeDraft): void {
    writeStored(key, draft);
}

export function clearTreeDraft(key: string): void {
    removeStored(key);
}
