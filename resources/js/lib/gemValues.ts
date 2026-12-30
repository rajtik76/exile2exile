import { gemLimits } from '@poe2-toolkit/gem-core';
import type { GemLimits, LimitedGem } from '@poe2-toolkit/gem-core';
import type { PlanReference } from '@/lib/planReferences';
import type { ItemSlot } from '@/types/planner';

/** What an author may say of a planned gem, each part only where given. */
export type GemValues = Omit<
    ItemSlot,
    'type' | 'id' | 'minion' | 'parts' | 'calcsParts'
>;

/** The gem's values as gem-core and tooltip-core take them, without those not given. */
export function gemValues({
    level,
    quality,
    corrupted,
    levelFromCorruption,
}: ItemSlot): GemValues {
    return {
        ...(level !== undefined && { level }),
        ...(quality !== undefined && { quality }),
        ...(corrupted && { corrupted }),
        ...(corrupted && levelFromCorruption && { levelFromCorruption }),
    };
}

/** How far the gem goes, by gem-core; null where its data does not say (an older era's). */
export function limitsOf(
    reference: PlanReference | undefined,
    corrupted = false,
): GemLimits | null {
    const gem: Partial<LimitedGem> | null | undefined = reference?.gem;

    return gem?.type !== undefined &&
        gem.maxLevel !== undefined &&
        gem.maxQuality !== undefined
        ? gemLimits(gem as LimitedGem, corrupted)
        : null;
}

/** The gem with these values in place of its own, held to what it can have. */
export function withGemValues(
    { type, id, minion, parts, calcsParts }: ItemSlot,
    { level, quality, corrupted, levelFromCorruption = 0 }: GemValues,
    reference: PlanReference | undefined,
): ItemSlot {
    const limits = limitsOf(reference, corrupted);
    const own =
        level === undefined || level < 1
            ? undefined
            : Math.min(
                  Math.max(level, reference?.gem?.minLevel ?? 1),
                  limits?.level ?? level,
              );
    const isChanged =
        own !== undefined &&
        own + levelFromCorruption >= 1 &&
        Math.abs(levelFromCorruption) <=
            (limits?.levelFromCorruption ?? Infinity);

    return {
        type,
        id,
        ...gemValues({
            type,
            id,
            level: own,
            quality:
                quality === undefined
                    ? undefined
                    : Math.min(quality, limits?.quality ?? quality),
            corrupted,
            levelFromCorruption: isChanged ? levelFromCorruption : undefined,
        }),
        ...(minion && { minion }),
        ...(parts && { parts }),
        ...(calcsParts && { calcsParts }),
    };
}
