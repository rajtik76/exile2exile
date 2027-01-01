import type { AtlasPoints } from '@poe2-toolkit/tree-core';
import type { RenderResources } from '@poe2-toolkit/tree-react';
import { useState } from 'react';
import { COLOR } from '@/components/brand';
import { SpriteIcon } from '@/components/build/tooltip';
import { Gauge } from '@/components/passive-tree/treeControls';
import Notch from '@/components/ui/Notch';
import { useDismiss } from '@/hooks/use-dismiss';
import { atlasSprite } from '@/lib/tree-atlases';
import { cn } from '@/lib/utils';

interface PickerProps {
    /** The Atlas' trees with their points, in the game's order. */
    trees: readonly AtlasPoints[];
    /** The id of the tree shown. */
    current: string;
    onPick: (tree: string) => void;
    resources: RenderResources | null;
}

/** The game's own button of a tree; an empty place of its size until the art loads. */
function TreeIcon({
    id,
    resources,
    size,
}: {
    id: string;
    resources: RenderResources | null;
    size: number;
}) {
    const sprite = resources && atlasSprite(resources, `atlasPanel:${id}`);

    return (
        <span
            aria-hidden
            className="block shrink-0"
            style={{ width: size, height: size }}
        >
            {sprite && <SpriteIcon sprite={sprite} size={`${size}px`} />}
        </span>
    );
}

/** The trees of the Atlas side by side, each with its points. */
export function AtlasTreeTabs({
    trees,
    current,
    onPick,
    resources,
}: PickerProps) {
    return (
        <div
            role="radiogroup"
            aria-label="Atlas trees"
            className="flex w-full divide-x divide-pewter-700 @[85rem]:w-auto"
        >
            {trees.map(({ id, used, max }) => (
                <Gauge
                    key={id}
                    label={id}
                    color={id === current ? COLOR.ember400 : COLOR.pewter300}
                    used={used}
                    limit={max}
                    icon={<TreeIcon id={id} resources={resources} size={36} />}
                    isPicked={id === current}
                    onPick={() => onPick(id)}
                />
            ))}
        </div>
    );
}

/** The same choice on a phone: the masthead's notch over a list, as the character tree's class. */
export function AtlasTreeNotch({
    trees,
    current,
    onPick,
    resources,
}: PickerProps) {
    const [isOpen, setIsOpen] = useState(false);
    const rootRef = useDismiss<HTMLDivElement>(isOpen, () => setIsOpen(false));

    return (
        <div className="sm:hidden">
            {isOpen && (
                <div
                    aria-hidden
                    className="absolute inset-0 z-[40] bg-void/60"
                />
            )}
            <div
                ref={rootRef}
                className="absolute -top-0.5 left-1/2 z-[41] flex w-full -translate-x-1/2 flex-col items-center"
            >
                <Notch
                    name={current}
                    label={`Atlas tree: ${current}`}
                    isOpen={isOpen}
                    onToggle={() => setIsOpen((open) => !open)}
                />
                {isOpen && (
                    <div className="sheet absolute top-[31px] max-h-[calc(100dvh-var(--masthead-h)-31px)] w-full scroll-quiet overflow-y-auto px-4 pt-[18px] pb-5 font-display">
                        <div className="mb-2 flex items-center gap-4">
                            <h2 className="text-[22px] leading-tight text-[#fbe6cb]">
                                Atlas tree
                            </h2>
                            <span className="font-label text-[15px] text-ember-400">
                                beta
                            </span>
                            <span
                                aria-hidden
                                className="h-px flex-1 bg-linear-to-r from-pewter-500 to-transparent"
                            />
                        </div>
                        <ul>
                            {trees.map(({ id, used, max }) => (
                                <li
                                    key={id}
                                    className="border-b border-pewter-900"
                                >
                                    <button
                                        type="button"
                                        aria-current={
                                            id === current || undefined
                                        }
                                        onClick={() => {
                                            onPick(id);
                                            setIsOpen(false);
                                        }}
                                        className={cn(
                                            'flex w-full cursor-pointer items-center gap-3.5 py-[7px] pr-2.5 text-left text-[20px] outline-none',
                                            id === current
                                                ? 'bg-linear-to-r from-transparent via-[#33200f]/70 to-[#4a2c12]/80 text-ember-400'
                                                : 'text-[#fbe6cb] hover:text-ember-300 focus-visible:text-ember-300',
                                        )}
                                    >
                                        <TreeIcon
                                            id={id}
                                            resources={resources}
                                            size={42}
                                        />
                                        <span className="flex-1">{id}</span>
                                        <span
                                            className={cn(
                                                'tabular-nums',
                                                id !== current && 'text-mist',
                                            )}
                                        >
                                            {used}/{max}
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </div>
        </div>
    );
}
