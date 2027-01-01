import { useTooltipPin } from '@poe2-toolkit/tooltip-react';
import {
    atlasOutcome,
    atlasPoints,
    chooseAtlasOption,
    toggleAtlasNode,
} from '@poe2-toolkit/tree-core';
import type { AtlasAllocation, WorldRect } from '@poe2-toolkit/tree-core';
import { allocationPreview, TreeView } from '@poe2-toolkit/tree-react';
import type { TreeViewControls } from '@poe2-toolkit/tree-react';
import { buildAtlasScene, nodeBounds } from '@poe2-toolkit/tree-scene';
import { useEffect, useMemo, useRef, useState } from 'react';
import { searchTreeNodes } from '@/components/passive-tree/nodeSearch';
import { NodeTooltip } from '@/components/passive-tree/nodeTooltip';
import type { NodePick } from '@/components/passive-tree/nodeTooltip';
import { notifyPointLimit } from '@/components/passive-tree/pointLimitToast';
import { SEARCH_HIGHLIGHT_STYLE } from '@/components/passive-tree/searchHighlight';
import TreeFrame from '@/components/passive-tree/TreeFrame';
import { useCoarsePointer } from '@/hooks/use-coarse-pointer';
import { useFullscreen } from '@/hooks/use-fullscreen';
import { atlasBackgroundUrl, useAtlasTree } from '@/lib/atlas-tree';
import { useTooltipData } from '@/lib/tooltipData';
import AtlasTreePicker from './AtlasTreePicker';

const NOTHING: AtlasAllocation = { allocated: [] };

/** World units around the nodes a search frames. */
const SEARCH_PADDING = 600;

/** The second click of a double click comes sooner than this, and must not undo the first. */
const DOUBLE_CLICK_MS = 320;

interface Spot {
    skill: number;
    screen: { x: number; y: number };
}

/**
 * The passive tree of the Atlas: seven trees of which one shows at a time, over one
 * allocation that lives only as long as the page.
 */
export default function AtlasTreeView() {
    const { data, resources, error } = useAtlasTree();
    const tooltipData = useTooltipData();
    const isTouch = useCoarsePointer();
    const [allocation, setAllocation] = useState(NOTHING);
    const [pickedTree, setPickedTree] = useState<string | null>(null);
    const [search, setSearch] = useState('');
    const [focus, setFocus] = useState<WorldRect | null>(null);
    const [fullscreen, setFullscreen] = useFullscreen();
    const [searchOpen, setSearchOpen] = useState(false);
    const [stage, setStage] = useState<HTMLDivElement | null>(null);
    const [pointer, setPointer] = useState({ x: 0, y: 0 });
    const [hovered, setHovered] = useState<number | null>(null);
    // The node whose tooltip stays open: one tapped, or one with options to pick from.
    const [opened, setOpened] = useState<Spot | null>(null);
    const [held, setHeld] = useState<{
        skill: number;
        pointer: { x: number; y: number };
    } | null>(null);
    const controls = useRef<TreeViewControls>(null);
    const lastClick = useRef<{ skill: number; time: number } | null>(null);
    const nodePressed = useRef(false);
    const pin = useTooltipPin();

    if (pin.held && held === null && hovered !== null && !isTouch) {
        setHeld({ skill: hovered, pointer });
    } else if (!pin.held && held !== null) {
        setHeld(null);
    }

    const trees = useMemo(
        () => (data ? atlasPoints(data, allocation) : []),
        [data, allocation],
    );
    const tree = pickedTree ?? trees[0]?.id ?? null;
    const scene = useMemo(
        () =>
            data && tree !== null
                ? buildAtlasScene(data, tree, { allocation })
                : null,
        [data, tree, allocation],
    );
    const allMatches = useMemo(
        () => searchTreeNodes(data, search, allocation),
        [data, search, allocation],
    );
    const matches = useMemo(
        () =>
            new Set(
                [...allMatches].filter(
                    (skill) => data?.nodes[skill]?.atlasTree === tree,
                ),
            ),
        [allMatches, data, tree],
    );
    const found = useMemo(() => {
        const counts = new Map<string, number>();

        for (const skill of allMatches) {
            const id = data?.nodes[skill]?.atlasTree;

            if (id) {
                counts.set(id, (counts.get(id) ?? 0) + 1);
            }
        }

        return counts;
    }, [allMatches, data]);
    // A tap on a node not taken yet shows the path to it; one just taken is not shown as going away.
    const previewed = !isTouch
        ? hovered
        : opened && !allocation.allocated.includes(opened.skill)
          ? opened.skill
          : null;
    const preview = useMemo(
        () =>
            data && scene && previewed !== null
                ? allocationPreview(
                      scene,
                      atlasOutcome(data, allocation, previewed),
                  )
                : null,
        [data, scene, allocation, previewed],
    );

    useEffect(() => {
        const onKey = (event: KeyboardEvent) => {
            if (
                event.key !== 'Escape' ||
                event.defaultPrevented ||
                pin.pinned
            ) {
                return;
            }

            if (opened) {
                setOpened(null);
            } else {
                setFullscreen(false);
            }
        };
        window.addEventListener('keydown', onKey);

        return () => window.removeEventListener('keydown', onKey);
    }, [opened, setFullscreen, pin.pinned]);

    const isAllocated = (skill: number) => allocation.allocated.includes(skill);
    const hasOptions = (skill: number) =>
        Boolean(data?.nodes[skill]?.isMultipleChoiceVariant);

    /** Takes or gives back a node; false where its tree has not the points for the path to it. */
    const toggle = (skill: number): boolean => {
        if (!data) {
            return false;
        }

        const next = toggleAtlasNode(data, allocation, skill);
        const overspent = atlasPoints(data, next).find(
            ({ used, max }, index) => used > max && used > trees[index].used,
        );

        if (overspent) {
            notifyPointLimit(`${overspent.id} tree point`, overspent.max);

            return false;
        }

        setAllocation(next);

        return true;
    };

    const showTree = (id: string) => {
        setPickedTree(id);
        setFocus(null);
        setHovered(null);
        setOpened(null);
    };

    /** Frames what the search found, on the next tree that has any when this one has none. */
    const showMatches = () => {
        const first = data?.nodes[[...allMatches][0]]?.atlasTree;
        const shown = matches.size > 0 ? tree : first;

        if (!data || !shown) {
            return;
        }

        if (shown !== tree) {
            showTree(shown);
        }

        setFocus(
            nodeBounds(
                buildAtlasScene(data, shown, { allocation }),
                [...allMatches].filter(
                    (skill) => data.nodes[skill]?.atlasTree === shown,
                ),
                { padding: SEARCH_PADDING },
            ),
        );
    };

    const hasPoints = trees.some(({ id, used }) => id === tree && used > 0);
    const clearTree = () =>
        setAllocation({
            ...allocation,
            allocated: allocation.allocated.filter(
                (skill) => data?.nodes[skill]?.atlasTree !== tree,
            ),
        });

    /** A first tap only shows what a node is; the tooltip's button, or a second tap, takes it. */
    const clickNode = (skill: number, screen: Spot['screen']) => {
        nodePressed.current = true;

        if (isTouch && opened?.skill !== skill) {
            setOpened({ skill, screen });

            return;
        }

        const last = lastClick.current;
        const now = Date.now();
        lastClick.current = { skill, time: now };

        if (last?.skill === skill && now - last.time < DOUBLE_CLICK_MS) {
            return;
        }

        if (!hasOptions(skill)) {
            toggle(skill);
            setOpened(null);

            return;
        }

        if (isAllocated(skill) || toggle(skill)) {
            setOpened({ skill, screen });
        }
    };

    const pickOf = (skill: number): NodePick | undefined => {
        const options = data?.nodes[skill]?.options;

        if (!data || !options || !hasOptions(skill) || !isAllocated(skill)) {
            return undefined;
        }

        return {
            kind: 'listed',
            onPick: (index) => {
                const option = options[index];

                if (option) {
                    setAllocation(
                        chooseAtlasOption(data, allocation, skill, option.id),
                    );
                }
            },
            onClear: () => {
                toggle(skill);
                setOpened(null);
            },
        };
    };

    const inputOf = (skill: number) => ({
        kind: 'node' as const,
        id: skill,
        tree: data!,
        allocation,
    });
    const openedPick = opened ? pickOf(opened.skill) : undefined;
    const cursorSkill = held?.skill ?? hovered;
    const current = tree ?? 'Atlas';

    return (
        <div className="relative h-full">
            <TreeFrame
                dock={{
                    kind: 'trees',
                    content: (
                        <AtlasTreePicker
                            trees={trees}
                            current={current}
                            found={found}
                            onPick={showTree}
                            resources={resources}
                        />
                    ),
                }}
                title={{
                    name: current,
                    note: (
                        <span className="text-ember-400">
                            Beta: your points are not saved
                        </span>
                    ),
                }}
                fullscreen={fullscreen}
                onFullscreen={setFullscreen}
                controls={controls}
                searchOpen={searchOpen}
                onSearchOpen={setSearchOpen}
                search={{
                    value: search,
                    onValue: setSearch,
                    onSubmit: showMatches,
                    matchCount: allMatches.size,
                }}
                clear={
                    hasPoints
                        ? { label: 'Clear this tree', onClear: clearTree }
                        : undefined
                }
                stage={{
                    ref: setStage,
                    onPointerMove: (event) => {
                        const rect =
                            event.currentTarget.getBoundingClientRect();
                        setPointer({
                            x: event.clientX - rect.left,
                            y: event.clientY - rect.top,
                        });
                    },
                    onPointerUp: () => {
                        if (isTouch && !nodePressed.current) {
                            setOpened(null);
                        }

                        nodePressed.current = false;
                    },
                }}
            >
                {scene && tree !== null ? (
                    <TreeView
                        scene={scene}
                        resources={resources ?? undefined}
                        atlasBackground={atlasBackgroundUrl(tree)}
                        atlasFont="'Fontin SmallCaps', serif"
                        style={{
                            background: `url("${atlasBackgroundUrl('tile')}")`,
                        }}
                        onNodeHover={isTouch ? undefined : setHovered}
                        onNodeClick={clickNode}
                        onInteractStart={() => {
                            setSearchOpen(false);

                            if (!isTouch) {
                                setOpened(null);
                            }
                        }}
                        preview={preview}
                        controls={controls}
                        wheelZoom={fullscreen}
                        focus={focus}
                        highlight={matches}
                        highlightStyle={SEARCH_HIGHLIGHT_STYLE}
                    />
                ) : (
                    <div className="grid h-full place-items-center">
                        <p className="font-ui text-sm text-mist">
                            {error
                                ? `Failed to load the Atlas tree: ${error}`
                                : 'Loading the Atlas tree…'}
                        </p>
                    </div>
                )}

                {data &&
                    tooltipData &&
                    cursorSkill !== null &&
                    !isTouch &&
                    cursorSkill !== opened?.skill && (
                        <NodeTooltip
                            passive={inputOf(cursorSkill)}
                            tooltipData={tooltipData}
                            pointer={held?.pointer ?? pointer}
                            stage={stage}
                            allocated={isAllocated(cursorSkill)}
                            pin={pin}
                        />
                    )}
                {data && opened && (
                    <NodeTooltip
                        passive={inputOf(opened.skill)}
                        tooltipData={tooltipData}
                        pointer={pointer}
                        stage={stage}
                        allocated={isAllocated(opened.skill)}
                        anchor={opened.screen}
                        tapped
                        pick={openedPick}
                        action={
                            openedPick
                                ? undefined
                                : {
                                      label: isAllocated(opened.skill)
                                          ? 'Remove'
                                          : 'Allocate',
                                      onAction: () => {
                                          toggle(opened.skill);

                                          if (!hasOptions(opened.skill)) {
                                              setOpened(null);
                                          }
                                      },
                                  }
                        }
                    />
                )}
            </TreeFrame>
        </div>
    );
}
