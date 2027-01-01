import type {
    PassiveTooltipInput,
    TooltipData,
} from '@poe2-toolkit/tooltip-core';
import { TooltipView } from '@poe2-toolkit/tooltip-react';
import type { TooltipPin } from '@poe2-toolkit/tooltip-react';
import type {
    JewelInfo,
    NodeKind,
    NodeOption,
    QuestPassive,
    TreeNode,
} from '@poe2-toolkit/tree-core';
import { iconKeyFor, questRewardIconKeyFor } from '@poe2-toolkit/tree-react';
import type { RenderResources } from '@poe2-toolkit/tree-react';
import { X } from 'lucide-react';
import { lazy, Suspense, useMemo, useRef } from 'react';
import type { CSSProperties, MouseEvent, ReactNode } from 'react';
import { SocketIcon } from '@/components/build/ItemDisplay';
import { ModLines, SpriteIcon } from '@/components/build/tooltip';
import ErrorBoundary from '@/components/ErrorBoundary';
import { useElementSize } from '@/hooks/use-element-size';
import { drawTooltip } from '@/lib/drawTooltip';
import type { ReferenceSprite } from '@/lib/planReferences';
import { tooltipArtUrl } from '@/lib/tooltipData';
import { atlasSprite } from '@/lib/tree-atlases';
import type { TreeJewel } from '@/types/tree';
import { placeTooltip, roomBeside } from './tooltipPlacement';

// The item's data code is large, and a tree page needs it only once a jewel is shown.
const JewelCard = lazy(() => import('./JewelCard'));

export type AttributePick = 'any' | 'str' | 'dex' | 'int';

/** Picker choices; `label` is also the attribute option's name in the tree data. */
export const ATTRIBUTE_PICKS: {
    key: AttributePick;
    label: string;
    short: string;
}[] = [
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
    /** What stands under it in place of the name. */
    caption?: string;
    icon?: ReferenceSprite;
}

/** What an allocated node's tooltip offers: an attribute, a variant effect, a quest reward's option, a socket's jewel, or one of the options the tooltip lists itself. */
export type NodePick =
    | {
          kind: 'attribute';
          value?: Exclude<AttributePick, 'any'>;
          icons?: AttributePickIcons;
          /** The options an allocated passive opens beside the attributes (Traveller's Wisdom). */
          opened?: VariantPickOption[];
          /** The one of them picked; it wins over `value`. */
          openedValue?: number;
          onPick: (attribute: AttributePick) => void;
          onPickOpened?: (option: number) => void;
          onClear: () => void;
      }
    | {
          kind: 'variant';
          options: VariantPickOption[];
          /** The effect the node counts as (its first option until one is picked). */
          value?: number;
          onPick: (effect: number) => void;
          onClear: () => void;
      }
    | {
          kind: 'questReward';
          options: VariantPickOption[];
          value?: number;
          onPick: (option: number) => void;
          /** Gives the reward back; absent on one not taken. */
          onClear?: () => void;
      }
    | {
          kind: 'listed';
          /** Takes the option's place in the list. */
          onPick: (index: number) => void;
          onClear: () => void;
      }
    | {
          kind: 'jewel';
          /** Whether the socket holds a jewel. */
          filled: boolean;
          onEdit: () => void;
          onRemove: () => void;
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
 * A node's options in game order, each with its own icon cropped from
 * the loaded tree atlas under the node's kind (an ascendancy notable's picks use
 * the ascendancy frame's icon sheet).
 */
export function variantPickOptions(
    options: readonly NodeOption[],
    kind: NodeKind,
    resources: RenderResources | null | undefined,
): VariantPickOption[] {
    return options.map((option) => {
        const key = resources ? iconKeyFor(kind, option.icon) : null;
        const sprite = key && resources ? atlasSprite(resources, key) : null;

        return {
            id: option.id,
            name: option.name,
            ...(sprite ? { icon: sprite } : {}),
        };
    });
}

/**
 * The options of a quest reward by the numbers its tooltip lists them under: some share
 * an icon or even a name.
 */
export function questRewardPickOptions(
    { choices }: QuestPassive,
    resources: RenderResources | null | undefined,
): VariantPickOption[] {
    return choices.map(({ skill, name, icon }, index) => {
        const sprite =
            resources && icon
                ? atlasSprite(resources, questRewardIconKeyFor(icon, true))
                : null;

        return {
            id: skill,
            name: `${index + 1}. ${name}`,
            caption: String(index + 1),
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

/** The colour of a jewel's name, by its rarity. */
export function jewelColor(jewel: JewelInfo): string {
    return RARITY_TEXT[jewel.rarity] ?? '#d6d6d6';
}

/** What the tap tooltip's button does to its node: allocate the path, remove it, change a pick. */
export interface NodeTooltipAction {
    label: string;
    onAction: () => void;
}

/** A passive or a quest reward as tooltip-core draws one. */
export type PassiveInput = {
    kind: 'node' | 'questReward';
} & PassiveTooltipInput;

/** How wide the game lets a passive's tooltip get: 45 times its text, which is 16px at scale 1. */
const GAME_WIDTH = 'calc(720px * var(--poe2-tooltip-scale, 1))';

/**
 * A passive node's tooltip as tooltip-core builds it and tooltip-react draws it,
 * with the planner's own parts below (a socketed jewel, a picker, the tap
 * tooltip's button). Follows the cursor, holds still where `pointer` left it while
 * `pin` holds it (Alt, or its pin), or pins above a node when a picker or a tap
 * anchors it. Without tooltip data only the planner's parts show, so a picker
 * still works when `tooltips.json` is missing.
 */
export function NodeTooltip({
    passive,
    tooltipData,
    pointer,
    stage,
    allocated,
    jewel,
    anchor,
    pick,
    pin,
    tapped = false,
    action,
}: {
    /** The passive by its skill id, or a quest reward, with its tree and the build that shows it. */
    passive: PassiveInput;
    tooltipData: TooltipData | null;
    pointer: { x: number; y: number };
    stage: HTMLElement | null;
    allocated: boolean;
    jewel?: TreeJewel;
    anchor?: { x: number; y: number };
    pick?: NodePick;
    /** The cursor tooltip's Alt-hold and pin (tooltip-react's `useTooltipPin`). */
    pin?: TooltipPin;
    /** A touch tooltip opened by a tap: its links take taps, which stay inside it. */
    tapped?: boolean;
    /** The tap tooltip's button; a tap anywhere else on it never edits the build. */
    action?: NodeTooltipAction;
}) {
    const tipRef = useRef<HTMLDivElement>(null);
    // Its position is clamped inside the stage by its real size, or an anchored or
    // edge-of-screen tooltip would overflow the viewport (the whole point on a phone).
    const tip = useElementSize(tipRef);
    const width = stage?.clientWidth ?? 0;
    const height = stage?.clientHeight ?? 0;
    const { kind, id, tree, allocation } = passive;
    // By its parts: the caller makes the input anew with every move of the pointer.
    const tooltip = useMemo(
        () =>
            tooltipData
                ? drawTooltip(
                      { kind, id, tree, allocation },
                      tooltipData,
                      `passive ${id}`,
                  )
                : null,
        [kind, id, tree, allocation, tooltipData],
    );

    const { left, top } = placeTooltip({
        tip,
        stage: { w: width, h: height },
        pointer,
        anchor,
        isBeside: pick?.kind === 'listed',
    });

    // Capped to the *stage*, not the viewport - this tooltip is `position:
    // absolute` inside the stage, which on a phone can be narrower than the
    // viewport (page chrome around it), so a `vw`-based max-width doesn't
    // know its real ceiling and can render wider than the stage - and the
    // page - even after clampPos above pins it flush to the left edge.
    // Falls back to a viewport-relative cap for the one frame before the
    // stage is measured (width === 0); invisible either way (see opacity).
    const maxWidth =
        width > 0
            ? `min(${GAME_WIDTH}, ${width * 0.92}px${
                  // Beside its node as far as that leaves it room to be read.
                  pick?.kind === 'listed' && anchor
                      ? `, max(calc(400px * var(--poe2-tooltip-scale, 1)), ${roomBeside(anchor.x, width)}px)`
                      : ''
              })`
            : undefined;

    // Keyword links need the pointer: a picker's anchored tooltip, a held one and
    // a tapped one take it, the cursor-following one lets it through to the tree.
    const interactive = Boolean(pick) || Boolean(pin?.held) || tapped;

    // Hidden until measured, so it never flashes at an unclamped position.
    const style: CSSProperties = {
        left,
        top,
        opacity: tip.w ? 1 : 0,
        maxWidth,
    };

    const plannerParts = (
        <>
            {jewel && <JewelDetails jewel={jewel} advanced={pin?.frozen} />}

            {pick ? (
                <div className="mt-3 text-center">
                    {pick.kind === 'attribute' ? (
                        <>
                            <div className="grid grid-cols-4 gap-0.5">
                                {ATTRIBUTE_PICKS.map((option) => (
                                    <ChoiceSocket
                                        key={option.key}
                                        label={option.label}
                                        caption={option.short}
                                        icon={pick.icons?.[option.key]}
                                        active={
                                            pick.openedValue === undefined &&
                                            (pick.value ?? 'any') === option.key
                                        }
                                        onPick={() => pick.onPick(option.key)}
                                    />
                                ))}
                            </div>
                            {pick.opened && pick.opened.length > 0 && (
                                <div className="mt-1 flex flex-wrap justify-center gap-0.5">
                                    {pick.opened.map((option) => (
                                        <ChoiceSocket
                                            key={option.id}
                                            label={option.name}
                                            caption={option.name}
                                            icon={option.icon}
                                            active={
                                                pick.openedValue === option.id
                                            }
                                            onPick={() =>
                                                pick.onPickOpened?.(option.id)
                                            }
                                        />
                                    ))}
                                </div>
                            )}
                        </>
                    ) : pick.kind === 'jewel' ? (
                        <div className="flex flex-wrap justify-center gap-x-4 gap-y-1">
                            <JewelButton onClick={pick.onEdit}>
                                {pick.filled ? 'Change jewel' : 'Add a jewel'}
                            </JewelButton>
                            {pick.filled && (
                                <JewelButton onClick={pick.onRemove}>
                                    Remove jewel
                                </JewelButton>
                            )}
                        </div>
                    ) : pick.kind === 'listed' ? null : (
                        <div className="flex flex-wrap justify-center gap-0.5">
                            {pick.options.map((option) => (
                                <ChoiceSocket
                                    key={option.id}
                                    label={option.name}
                                    caption={option.caption ?? option.name}
                                    icon={option.icon}
                                    active={pick.value === option.id}
                                    onPick={() => pick.onPick(option.id)}
                                />
                            ))}
                        </div>
                    )}
                    {pick.onClear && (
                        <TooltipButton onClick={pick.onClear}>
                            <X aria-hidden className="size-3" strokeWidth={2} />
                            {pick.kind === 'questReward'
                                ? 'Remove'
                                : 'Clear path'}
                        </TooltipButton>
                    )}
                </div>
            ) : (
                allocated && (
                    <div className="mt-1.5 text-center font-label text-[15px] tracking-[0.06em] text-verdigris">
                        Allocated
                    </div>
                )
            )}

            {action && (
                <TooltipButton onClick={action.onAction}>
                    {action.label}
                </TooltipButton>
            )}
        </>
    );

    return (
        <div
            ref={tipRef}
            className={`tooltip-popup absolute z-20 w-max max-w-[92vw] transition-opacity duration-75 ${interactive ? 'pointer-events-auto' : 'pointer-events-none'}`}
            style={style}
            data-picking={pick?.kind === 'listed' || undefined}
            // In the capture phase: tooltip-react keeps the clicks inside it to itself.
            onClickCapture={
                pick?.kind === 'listed'
                    ? (event) => pickListed(event, pick.onPick)
                    : undefined
            }
            // The stage's own pointer-up reads a press that missed every node as
            // a tap into empty space and drops the tooltip; a tap on it is not one.
            onPointerUp={
                tapped ? (event) => event.stopPropagation() : undefined
            }
        >
            {tooltip && tooltipData ? (
                <TooltipView
                    tooltip={tooltip}
                    data={tooltipData}
                    artUrl={tooltipArtUrl}
                    className="game-tooltip"
                    pin={pin && { pinned: pin.pinned, onToggle: pin.toggle }}
                >
                    {plannerParts}
                </TooltipView>
            ) : (
                <div className="game-tooltip bg-black/85 px-4 pb-3">
                    {plannerParts}
                </div>
            )}
        </div>
    );
}

/** Picks the option of the tooltip's own list that was clicked; its rows take no handler of their own. */
function pickListed(
    event: MouseEvent<HTMLElement>,
    onPick: (index: number) => void,
): void {
    const row = (event.target as Element).closest('.poe2-tooltip__option');

    if (row?.parentElement) {
        onPick([...row.parentElement.children].indexOf(row));
    }
}

/**
 * The jewel a socket holds, under the socket's own lines: the tooltip of its item, or its
 * text alone where the item is not known or its tooltip cannot be loaded or drawn.
 */
export function JewelDetails({
    jewel,
    advanced = false,
}: {
    jewel: TreeJewel;
    /** The game's advanced view (Alt held). */
    advanced?: boolean;
}) {
    const text = <JewelText jewel={jewel} />;

    return jewel.item ? (
        <div className="mt-1.5">
            <ErrorBoundary
                part="tooltip of a jewel in the tree"
                resetKey={jewel.item}
                fallback={() => text}
            >
                <Suspense fallback={text}>
                    <JewelCard
                        item={jewel.item}
                        advanced={advanced}
                        fallback={text}
                    />
                </Suspense>
            </ErrorBoundary>
        </div>
    ) : (
        text
    );
}

/** A jewel known by its text: its art, name, base and modifiers. */
function JewelText({ jewel }: { jewel: TreeJewel }) {
    return (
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
            <div style={{ color: jewelColor(jewel) }}>
                {jewel.name || jewel.baseType}
            </div>
            {jewel.name && jewel.baseType && jewel.name !== jewel.baseType && (
                <div className="text-[#9a8b6e]">{jewel.baseType}</div>
            )}
            {jewel.mods.length > 0 && (
                <div className="mt-1.5">
                    <ModLines lines={jewel.mods} />
                </div>
            )}
        </div>
    );
}

const TOOLTIP_BUTTON =
    'flex items-center gap-1.5 rounded-[2px] px-2 py-0.5 font-ui text-[13px] font-semibold text-slate transition-colors duration-[120ms] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ember-400';

/** What a socket's tooltip offers to do with its jewel. */
export function JewelButton({
    onClick,
    children,
}: {
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={`hover:text-ember-300 ${TOOLTIP_BUTTON}`}
        >
            {children}
        </button>
    );
}

/**
 * A planner action inside a node tooltip, under a hairline rule: the picker's
 * "Clear path", the tap tooltip's allocate / remove / change.
 */
function TooltipButton({
    onClick,
    children,
}: {
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <div className="text-center">
            <div aria-hidden className="mt-3 mb-2 h-px rule-pewter" />
            <button
                type="button"
                onClick={onClick}
                className={`mx-auto hover:text-blood-lit ${TOOLTIP_BUTTON}`}
            >
                {children}
            </button>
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
