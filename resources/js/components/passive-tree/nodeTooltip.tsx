import { buildTooltip } from '@poe2-toolkit/tooltip-core';
import type { TooltipData } from '@poe2-toolkit/tooltip-core';
import { TooltipView } from '@poe2-toolkit/tooltip-react';
import type { TooltipPin } from '@poe2-toolkit/tooltip-react';
import type { JewelInfo, NodeKind, TreeNode } from '@poe2-toolkit/tree-core';
import { iconKeyFor } from '@poe2-toolkit/tree-react';
import type { RenderResources } from '@poe2-toolkit/tree-react';
import { X } from 'lucide-react';
import { useLayoutEffect, useMemo, useRef, useState } from 'react';
import type { CSSProperties } from 'react';
import { SocketIcon } from '@/components/build/ItemDisplay';
import { ModLines, SpriteIcon } from '@/components/build/tooltip';
import type { ReferenceSprite } from '@/lib/planReferences';
import { tooltipArtUrl } from '@/lib/tooltipData';
import { atlasSprite } from '@/lib/tree-atlases';
import { placeTooltip } from './tooltipPlacement';

type AttributePick = 'any' | 'str' | 'dex' | 'int';

/** Picker choices; `label` is also the attribute option's name in the tree data. */
const ATTRIBUTE_PICKS: { key: AttributePick; label: string; short: string }[] =
    [
        { key: 'any', label: 'Any', short: 'Any' },
        { key: 'str', label: 'Strength', short: 'Str' },
        { key: 'dex', label: 'Dexterity', short: 'Dex' },
        { key: 'int', label: 'Intelligence', short: 'Int' },
    ];

export type AttributePickIcons = Partial<
    Record<AttributePick, ReferenceSprite>
>;

/** One effect a variant node offers, with its atlas icon when the atlas has loaded. */
export interface VariantPickOption {
    id: number;
    name: string;
    icon?: ReferenceSprite;
}

/** The chooser under an allocated node's tooltip: an attribute or a variant effect. */
export type NodePick =
    | {
          kind: 'attribute';
          value?: Exclude<AttributePick, 'any'>;
          icons?: AttributePickIcons;
          onPick: (attribute: AttributePick) => void;
          onClear: () => void;
      }
    | {
          kind: 'variant';
          options: VariantPickOption[];
          /** The effect the node counts as (its first option until one is picked). */
          value?: number;
          onPick: (effect: number) => void;
          onClear: () => void;
      };

/**
 * The game's own icon for each picker choice, cropped from the loaded tree
 * atlas: the generic node's icon for `any`, each attribute option's for the rest.
 */
export function attributePickIcons(
    node: TreeNode,
    resources: RenderResources | null | undefined,
): AttributePickIcons {
    const icons: AttributePickIcons = {};

    if (!resources) {
        return icons;
    }

    for (const pick of ATTRIBUTE_PICKS) {
        const icon =
            pick.key === 'any'
                ? node.icon
                : node.options?.find((option) => option.name === pick.label)
                      ?.icon;
        const key = icon ? iconKeyFor('attribute', icon) : null;
        const sprite = key ? atlasSprite(resources, key) : null;

        if (sprite) {
            icons[pick.key] = sprite;
        }
    }

    return icons;
}

/**
 * A variant node's effects in game order, each with its own icon cropped from
 * the loaded tree atlas under the node's kind (an ascendancy notable's picks use
 * the ascendancy frame's icon sheet).
 */
export function variantPickOptions(
    node: TreeNode,
    kind: NodeKind,
    resources: RenderResources | null | undefined,
): VariantPickOption[] {
    return (node.options ?? []).map((option) => {
        const key = resources ? iconKeyFor(kind, option.icon) : null;
        const sprite = key && resources ? atlasSprite(resources, key) : null;

        return {
            id: option.id,
            name: option.name,
            ...(sprite ? { icon: sprite } : {}),
        };
    });
}

const RARITY_TEXT: Record<string, string> = {
    NORMAL: '#d6d6d6',
    MAGIC: '#8888ff',
    RARE: '#e8e84a',
    UNIQUE: '#cf7a3a',
};

/**
 * A passive node's tooltip as tooltip-core builds it and tooltip-react draws it,
 * with the planner's own parts below (a socketed jewel, a picker). Follows the
 * cursor, holds still where `pointer` left it while `pin` holds it (Alt, or its
 * pin), or pins above a node when a picker or a tap anchors it.
 */
export function NodeTooltip({
    node,
    tooltipData,
    pointer,
    stage,
    allocated,
    jewel,
    anchor,
    pick,
    pin,
}: {
    /** The node as the build shows it (tree-core's `shownNode`). */
    node: TreeNode;
    tooltipData: TooltipData;
    pointer: { x: number; y: number };
    stage: HTMLElement | null;
    allocated: boolean;
    jewel?: JewelInfo;
    anchor?: { x: number; y: number };
    pick?: NodePick;
    /** The cursor tooltip's Alt-hold and pin (tooltip-react's `useTooltipPin`). */
    pin?: TooltipPin;
}) {
    const tipRef = useRef<HTMLDivElement>(null);
    const [tip, setTip] = useState({ w: 0, h: 0 });
    const width = stage?.clientWidth ?? 0;
    const height = stage?.clientHeight ?? 0;
    const tooltip = useMemo(
        () => buildTooltip({ kind: 'node', node }, tooltipData),
        [node, tooltipData],
    );

    // Measure the rendered tooltip so its position can be clamped inside the
    // stage - without the real size, an anchored or edge-of-screen tooltip would
    // overflow the viewport (the whole point on a phone).
    useLayoutEffect(() => {
        const element = tipRef.current;

        if (!element) {
            return;
        }

        const next = { w: element.offsetWidth, h: element.offsetHeight };

        // Only commit a real size change - the effect re-runs on every cursor move,
        // and a same-size update would spin an extra render each time.
        setTip((prev) =>
            prev.w === next.w && prev.h === next.h ? prev : next,
        );
    }, [tooltip, anchor, pointer.x, pointer.y, width, height, pick, jewel]);

    const { left, top } = placeTooltip({
        tip,
        stage: { w: width, h: height },
        pointer,
        anchor,
    });

    // Capped to the *stage*, not the viewport - this tooltip is `position:
    // absolute` inside the stage, which on a phone can be narrower than the
    // viewport (page chrome around it), so a `vw`-based max-width doesn't
    // know its real ceiling and can render wider than the stage - and the
    // page - even after clampPos above pins it flush to the left edge.
    // Falls back to a viewport-relative cap for the one frame before the
    // stage is measured (width === 0); invisible either way (see opacity).
    const maxWidth = width > 0 ? Math.min(672, width * 0.92) : undefined;

    // Keyword links need the pointer: a picker's anchored tooltip and a held one
    // take it, the cursor-following one lets it through to the tree.
    const interactive = Boolean(pick) || Boolean(pin?.held);

    // Hidden until measured, so it never flashes at an unclamped position.
    const style: CSSProperties = {
        left,
        top,
        opacity: tip.w ? 1 : 0,
        maxWidth,
    };

    return (
        <div
            ref={tipRef}
            className={`absolute z-20 w-max max-w-[92vw] transition-opacity duration-75 ${interactive ? 'pointer-events-auto' : 'pointer-events-none'}`}
            style={style}
        >
            <TooltipView
                tooltip={tooltip}
                data={tooltipData}
                artUrl={tooltipArtUrl}
                className="node-tooltip"
                pin={pin && { pinned: pin.pinned, onToggle: pin.toggle }}
            >
                {jewel && (
                    <div className="mt-1.5 text-center">
                        {jewel.icon && (
                            <img
                                src={jewel.icon}
                                alt=""
                                className="mx-auto mb-1.5 h-10 w-10 object-contain"
                                onError={(event) => {
                                    event.currentTarget.style.display = 'none';
                                }}
                            />
                        )}
                        <div
                            style={{
                                color: RARITY_TEXT[jewel.rarity] ?? '#d6d6d6',
                            }}
                        >
                            {jewel.name || jewel.baseType}
                        </div>
                        {jewel.name &&
                            jewel.baseType &&
                            jewel.name !== jewel.baseType && (
                                <div className="text-[#9a8b6e]">
                                    {jewel.baseType}
                                </div>
                            )}
                        {jewel.mods.length > 0 && (
                            <div className="mt-1.5">
                                <ModLines lines={jewel.mods} />
                            </div>
                        )}
                    </div>
                )}

                {pick ? (
                    <div className="mt-3 text-center">
                        {pick.kind === 'attribute' ? (
                            <div className="grid grid-cols-4 gap-0.5">
                                {ATTRIBUTE_PICKS.map((option) => (
                                    <ChoiceSocket
                                        key={option.key}
                                        label={option.label}
                                        caption={option.short}
                                        icon={pick.icons?.[option.key]}
                                        active={
                                            (pick.value ?? 'any') === option.key
                                        }
                                        onPick={() => pick.onPick(option.key)}
                                    />
                                ))}
                            </div>
                        ) : (
                            <div className="flex flex-wrap justify-center gap-0.5">
                                {pick.options.map((option) => (
                                    <ChoiceSocket
                                        key={option.id}
                                        label={option.name}
                                        caption={option.name}
                                        icon={option.icon}
                                        active={pick.value === option.id}
                                        onPick={() => pick.onPick(option.id)}
                                    />
                                ))}
                            </div>
                        )}
                        <div
                            aria-hidden
                            className="mt-3 mb-2 h-px rule-pewter"
                        />
                        <button
                            type="button"
                            onClick={pick.onClear}
                            className="mx-auto flex items-center gap-1.5 rounded-[2px] px-2 py-0.5 font-ui text-[13px] font-semibold text-slate transition-colors duration-[120ms] hover:text-blood-lit focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ember-400"
                        >
                            <X aria-hidden className="size-3" strokeWidth={2} />
                            Clear path
                        </button>
                    </div>
                ) : (
                    allocated && (
                        <div className="mt-1.5 text-center font-label text-[15px] tracking-[0.06em] text-verdigris">
                            Allocated
                        </div>
                    )
                )}
            </TooltipView>
        </div>
    );
}

/**
 * One picker choice drawn as a game socket holding the choice's icon (an
 * attribute or a variant effect). The chosen one gets an ember ring and diamond
 * marks; the rest stay dimmed until hovered.
 */
function ChoiceSocket({
    label,
    caption,
    icon,
    active,
    onPick,
}: {
    label: string;
    caption: string;
    icon?: ReferenceSprite;
    active: boolean;
    onPick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onPick}
            aria-label={label}
            aria-pressed={active}
            title={label}
            className="group flex w-[92px] flex-col items-center gap-1.5 rounded-[2px] px-1 py-0.5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ember-400"
        >
            <span
                className={`relative block size-[50px] rounded-full transition-shadow duration-[120ms] ${
                    active
                        ? 'shadow-[0_0_0_2px_var(--color-ember-500),0_0_14px_2px_rgba(255,106,0,0.45)]'
                        : 'group-hover:shadow-[0_0_0_1px_var(--color-pewter-300)]'
                }`}
            >
                {/* A 46px socket leaves a thin gap inside the 50px ring. The art
                    is lit from the top-right, so its rim reads high and right of
                    its centre; the nudge down-left is tuned by eye against the
                    ember ring. */}
                <span className="absolute top-[2.75px] left-[0.75px] size-[46px]">
                    <SocketIcon />
                </span>
                {icon && (
                    <span className="absolute inset-0 grid place-items-center">
                        <SpriteIcon
                            sprite={icon}
                            size="34px"
                            className={`rounded-full transition-[opacity,filter] duration-[120ms] ${
                                active
                                    ? 'drop-shadow-[0_0_4px_rgba(255,186,134,0.5)]'
                                    : 'opacity-55 saturate-[0.6] group-hover:opacity-90 group-hover:saturate-100'
                            }`}
                        />
                    </span>
                )}
            </span>
            <span
                aria-hidden
                className={`flex items-center gap-1.5 text-center font-label text-[15px] leading-tight tracking-[0.04em] transition-colors duration-[120ms] ${
                    active
                        ? 'text-ember-300'
                        : 'text-mist group-hover:text-paper'
                }`}
            >
                {active && <Diamond />}
                {caption}
                {active && <Diamond />}
            </span>
        </button>
    );
}

function Diamond() {
    return <span className="size-[5px] rotate-45 bg-ember-500" />;
}
