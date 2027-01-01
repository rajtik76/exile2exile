import type { AtlasPoints } from '@poe2-toolkit/tree-core';
import type { RenderResources } from '@poe2-toolkit/tree-react';
import { SpriteIcon } from '@/components/build/tooltip';
import { FOCUS_RING } from '@/components/passive-tree/chrome';
import { atlasSprite } from '@/lib/tree-atlases';
import { cn } from '@/lib/utils';

/** The trees of the Atlas as medallions along the dock, each with its points, the one shown the largest. */
export default function AtlasTreePicker({
    trees,
    current,
    found,
    onPick,
    resources,
}: {
    /** The Atlas' trees with their points, in the game's order. */
    trees: readonly AtlasPoints[];
    /** The id of the tree shown. */
    current: string;
    /** How many nodes of each tree the search finds; a tree without any is left out. */
    found: ReadonlyMap<string, number>;
    onPick: (tree: string) => void;
    resources: RenderResources | null;
}) {
    return (
        <div
            role="radiogroup"
            aria-label="Atlas trees"
            className="flex items-end justify-center px-2"
        >
            {trees.map(({ id, used, max }) => {
                const isPicked = id === current;
                const hits = found.get(id) ?? 0;

                return (
                    <button
                        key={id}
                        type="button"
                        role="radio"
                        aria-checked={isPicked}
                        aria-label={`${id} ${used}/${max}${hits > 0 ? `, ${hits} found` : ''}`}
                        onClick={() => onPick(id)}
                        className={cn(
                            'group pointer-events-auto flex min-w-0 cursor-pointer flex-col items-center gap-(--tree-name-gap) font-display whitespace-nowrap tabular-nums',
                            isPicked
                                ? 'flex-[1.18] text-ember-400 @[36rem]/tree:max-w-[100px] @[60rem]/tree:max-w-[148px] @[70rem]/tree:max-w-[156px]'
                                : 'flex-1 text-[#fbe6cb] hover:text-ember-300 @[36rem]/tree:max-w-[84px] @[60rem]/tree:max-w-[132px] @[70rem]/tree:max-w-[138px]',
                            FOCUS_RING,
                        )}
                    >
                        <span className="grid h-(--tree-big) place-items-center">
                            <Emblem
                                id={id}
                                isPicked={isPicked}
                                hits={hits}
                                resources={resources}
                            />
                        </span>
                        <span
                            className={cn(
                                'h-(--tree-name) text-[14px] leading-(--tree-name) @[36rem]/tree:text-[16px] @[70rem]/tree:text-[17px]',
                                isPicked &&
                                    '@[36rem]/tree:text-[19px] @[70rem]/tree:text-[21px]',
                            )}
                        >
                            <span className="hidden @[60rem]/tree:inline">
                                {id}{' '}
                            </span>
                            <span className={cn(!isPicked && 'text-mist')}>
                                {used}/{max}
                            </span>
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

/** The game's own button of a tree in a ring; the ring alone until the art loads. */
function Emblem({
    id,
    isPicked,
    hits,
    resources,
}: {
    id: string;
    isPicked: boolean;
    hits: number;
    resources: RenderResources | null;
}) {
    const sprite = resources && atlasSprite(resources, `atlasPanel:${id}`);

    return (
        <span aria-hidden className="relative">
            <span
                className={cn(
                    'relative block overflow-hidden rounded-full bg-void transition-[border-color,box-shadow] duration-[120ms]',
                    isPicked
                        ? 'size-(--tree-big) border-[3px] border-ember-400'
                        : 'size-(--tree-small) border-2 border-pewter-300 group-hover:border-ember-400',
                    hits > 0 &&
                        'border-ember-400 shadow-[0_0_0_3px_#ff6a0040,0_0_22px_4px_#ff6a0073]',
                )}
            >
                {sprite && (
                    <SpriteIcon
                        sprite={sprite}
                        // It fills the ring to its outer edge.
                        size={`calc(var(--tree-${isPicked ? 'big' : 'small'}) * 1.02)`}
                        className="absolute top-1/2 left-1/2 max-w-none -translate-1/2"
                    />
                )}
            </span>
            {hits > 0 && (
                <span className="absolute -top-1 -right-1 grid h-[22px] min-w-[22px] place-items-center rounded-full border border-void bg-copper px-1.5 text-[14px] leading-none text-paper @[70rem]/tree:h-[26px] @[70rem]/tree:min-w-[26px] @[70rem]/tree:text-[16px]">
                    {hits}
                </span>
            )}
        </span>
    );
}
