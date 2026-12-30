import { panelSkills } from '@poe2-toolkit/gem-core';
import type { SkillSlot } from '@poe2-toolkit/gem-core';
import { DEFAULT_TEXTS, SkillPanelView } from '@poe2-toolkit/skillpanel-react';
import type { SkillPanelTarget } from '@poe2-toolkit/skillpanel-react';
import { buildScene } from '@poe2-toolkit/skillpanel-scene';
import type {
    PanelLayout,
    PanelSlot,
    SkillPanelScene,
} from '@poe2-toolkit/skillpanel-scene';
import { TooltipView } from '@poe2-toolkit/tooltip-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import { PartBoundary } from '@/components/ErrorBoundary';
import GemValueFields from '@/components/planner/GemValueFields';
import GemWeaponSets from '@/components/planner/GemWeaponSets';
import ReferencePicker from '@/components/planner/ReferencePicker';
import { useReferences } from '@/components/planner/ReferencesContext';
import { toolkitTooltip } from '@/components/planner/ReferenceTooltip';
import SelectedGem from '@/components/planner/SelectedGem';
import type { GemDestination } from '@/components/planner/SelectedGem';
import { useSocketedSupports } from '@/components/planner/SocketedSupportsContext';
import SupportCounts from '@/components/planner/SupportCounts';
import ToggleAllSkills from '@/components/planner/ToggleAllSkills';
import WeaponSetSwitch from '@/components/planner/WeaponSetSwitch';
import { useCoarsePointer } from '@/hooks/use-coarse-pointer';
import { useWidth } from '@/hooks/use-width';
import { ascendancyGroups, skillOrigins } from '@/lib/ascendancySkills';
import type { Ascendancy } from '@/lib/ascendancySkills';
import { useBrokenReport, withoutBroken } from '@/lib/brokenParts';
import { reportCaught } from '@/lib/errorReport';
import {
    excludedSkillIds,
    gemGroupId,
    withGemRemoved,
    withGemSet,
} from '@/lib/gemGroups';
import { NOTICE_TOAST } from '@/lib/noticeToast';
import { refKey } from '@/lib/planReferences';
import type { PlanReference, ReferenceMap } from '@/lib/planReferences';
import type { SkillLevelBonus } from '@/lib/skillLevels';
import {
    CHARACTER,
    isOverSocketLimit,
    judged,
    MOVE_GRANTED,
    skillSlotData,
    skillSlotMoveProblem,
    skillSlots,
    socketProblem,
    socketedSwapProblem,
    supportMoveProblem,
    withFreeSlot,
    withSkillsSwapped,
    withSocketedSkillSwapped,
    withSupportsSwapped,
} from '@/lib/skillSlots';
import type { SkillSlotData, WorkingValues } from '@/lib/skillSlots';
import {
    tooltipArtUrl,
    useGrantedSkillSockets,
    useKalguuranLimits,
    useSkillPanelLayout,
    useTooltipData,
} from '@/lib/tooltipData';
import { namedWeaponSet, useWeaponSet, weaponSetsOf } from '@/lib/weaponSets';
import type { ShownWeaponSet } from '@/lib/weaponSets';
import type {
    CharacterAttributes,
    GemGroup,
    ItemPlan,
    ItemSlot,
    WeaponSetNumber,
} from '@/types/planner';

/** A gem of the plan: its group, and its place there (0 the skill, then its supports). */
interface GemPlace {
    group: number;
    gem: number;
}

/** The one notice of supports a meta gem had no room for. */
const DROPPED_TOAST = 'gems-dropped';

const NO_SKILLS: readonly string[] = [];
const NO_ITEM_SKILLS: ReadonlySet<string> = new Set();
const NO_SLOTS: Readonly<Record<string, ItemPlan>> = {};
const NO_BONUSES: readonly SkillLevelBonus[] = [];

/**
 * The gems panel: a phase's gem groups in the game's own skills window
 * (`@poe2-toolkit/skillpanel-react`), a row a group, its supports in their sockets,
 * dragged between them as in the game. A click on an empty socket or slot opens the gem
 * picker; one on a gem picks it for {@link SelectedGem}, which changes, removes and moves
 * it without dragging, on a touch screen with the gem's description. The plan stores each gem's reference and,
 * where the author gave them, its level, quality and corruption. Without the character's
 * attributes, which an import brings, only how many supports there are shows. The phase's character level, where given, only marks what is over its limits.
 */
export default function PlannerGems({
    groups,
    editable,
    onChange,
    ascendancy = null,
    ascendancySkills = NO_SKILLS,
    itemSkills = NO_ITEM_SKILLS,
    slots: equipped = NO_SLOTS,
    weaponSet,
    characterLevel = null,
    attributes,
    levelBonuses = NO_BONUSES,
}: {
    groups: GemGroup[];
    editable: boolean;
    /** The build's ascendancy: the skills it grants show as such. */
    ascendancy?: Ascendancy | null;
    /** The skills its passives give the phase, which cannot be removed. */
    ascendancySkills?: readonly string[];
    /** The skills the phase's equipped items give. */
    itemSkills?: ReadonlySet<string>;
    /** The phase's equipped items, whose names tell what gives a skill. */
    slots?: Readonly<Record<string, ItemPlan>>;
    /** The weapon set shown, the equipment's too. */
    weaponSet?: ShownWeaponSet;
    /** The character's level in the phase, which sets the sockets of those skills. */
    characterLevel?: number | null;
    /** The character's attributes in the phase, which set how many supports it may have. */
    attributes?: CharacterAttributes;
    /** What the phase's items, jewels and passives add to the levels of its skills. */
    levelBonuses?: readonly SkillLevelBonus[];
    onChange?: (groups: GemGroup[]) => void;
}) {
    const ownWeaponSet = useWeaponSet(equipped);
    const shownSet = weaponSet ?? ownWeaponSet;
    const activeSet = shownSet.active;
    const { addReference, map } = useReferences();
    const { data: layout, missed } = useSkillPanelLayout();
    const limits = useKalguuranLimits();
    const grantedSkillSockets = useGrantedSkillSockets();
    // The tooltips' data loads the first time the pointer or the focus reaches the window.
    const [engaged, setEngaged] = useState(false);
    const tooltipData = useTooltipData(engaged);
    const socketed = useSocketedSupports();
    const coarsePointer = useCoarsePointer();
    const [containerRef, containerWidth] = useWidth();
    const [collapsed, setCollapsed] = useState<ReadonlySet<string>>(new Set());
    const [selected, setSelected] = useState<
        (GemPlace & { anchor: HTMLElement }) | null
    >(null);
    const [picker, setPicker] = useState<
        (GemPlace & { anchor: HTMLElement }) | null
    >(null);

    const character = useMemo(
        () => ({
            level: characterLevel,
            ascendancy: ascendancy?.internalId ?? null,
            ascendancySkills,
            itemSkills,
            grantedSkillSockets,
            levelBonuses,
        }),
        [
            characterLevel,
            ascendancy,
            ascendancySkills,
            itemSkills,
            grantedSkillSockets,
            levelBonuses,
        ],
    );
    const fixedGroups = useMemo(
        () => ascendancyGroups(groups, ascendancySkills, map),
        [groups, ascendancySkills, map],
    );
    const origins = useMemo(
        () =>
            skillOrigins(
                groups,
                ascendancy && { name: ascendancy.name, groups: fixedGroups },
                equipped,
                map,
            ),
        [groups, ascendancy, fixedGroups, equipped, map],
    );
    // The window is drawn whole: a gem that breaks it is drawn as one the data does not
    // know, so every other gem keeps its place.
    const {
        drawn: { known, data, slots, scene, skills },
        broken,
    } = useMemo(
        () =>
            withoutBroken(
                [
                    ...new Set(
                        groups.flatMap(({ gems }) => gems.map(({ id }) => id)),
                    ),
                ],
                (leftOut) => {
                    const known = withoutGems(map, leftOut);
                    const data = skillSlotData(
                        groups,
                        known,
                        limits,
                        character,
                    );
                    const slots = skillSlots(groups, data);

                    return {
                        known,
                        data,
                        slots,
                        scene:
                            layout &&
                            panelScene({
                                layout,
                                slots,
                                data,
                                groups,
                                collapsed,
                                editable,
                                characterLevel,
                                attributes,
                                activeSet,
                            }),
                        // What a support's tooltip lists as supportable, a meta gem's
                        // own skills with it.
                        skills: slots.flatMap((slot) =>
                            slot ? panelSkills(data, slot) : [],
                        ),
                    };
                },
            ),
        [
            groups,
            map,
            limits,
            character,
            layout,
            collapsed,
            editable,
            characterLevel,
            attributes,
            activeSet,
        ],
    );

    useBrokenReport('gem', broken);

    // The window's rows have no mark of the app's own: those of skills not used with the
    // set shown get one here, which app.css greys out, and each name what gives the skill,
    // which app.css writes on a line under it.
    useEffect(() => {
        containerRef.current
            ?.querySelectorAll<HTMLElement>('.poe2-skillpanel-row')
            .forEach((row) => {
                const group = groups[Number(row.dataset.row)];
                row.toggleAttribute(
                    'data-other-set',
                    group !== undefined &&
                        !weaponSetsOf(group).includes(activeSet),
                );

                const name = row.querySelector<HTMLElement>(
                    ':scope > .poe2-skillpanel-name',
                );
                const origin = origins.get(Number(row.dataset.row));

                if (name && origin) {
                    name.dataset.origin = `From ${origin}`;
                } else {
                    delete name?.dataset.origin;
                }
            });
    });

    const nameOf = (id: string): string => map[refKey('gem', id)]?.name ?? id;

    // The groups before supports were dropped, and right after: undone only while nothing
    // else has changed since.
    const dropped = useRef<{ before: GemGroup[]; after: GemGroup[] } | null>(
        null,
    );
    const latestChange = useRef(onChange);

    useEffect(() => {
        latestChange.current = onChange;
    });

    useEffect(() => {
        if (dropped.current && dropped.current.after !== groups) {
            dropped.current = null;
            toast.dismiss(DROPPED_TOAST);
        }
    }, [groups]);

    useEffect(() => () => void toast.dismiss(DROPPED_TOAST), []);

    const deselect = useCallback(() => setSelected(null), []);

    /** A skill dragged into a meta gem or out of one; says which supports had no room, and offers them back. */
    function swapSocketed(
        socket: { skill: number; index: number },
        slot: number,
    ): void {
        const next = withSocketedSkillSwapped(groups, data, socket, slot);
        change(next.groups);

        if (next.unsocketed.length === 0) {
            return;
        }

        dropped.current = { before: groups, after: next.groups };
        toast(
            next.unsocketed.length === 1
                ? 'A support was removed'
                : `${next.unsocketed.length} supports were removed`,
            {
                ...NOTICE_TOAST,
                id: DROPPED_TOAST,
                duration: 12000,
                description: `${nameOf(groups[socket.skill].gems[0].id)} did not take ${next.unsocketed.map(nameOf).join(', ')}.`,
                action: {
                    label: 'Undo',
                    onClick: () => {
                        if (dropped.current) {
                            latestChange.current?.(dropped.current.before);
                        }
                    },
                },
            },
        );
    }

    function change(next: GemGroup[]): void {
        setSelected(null);
        onChange?.(next);
    }

    function select(target: SkillPanelTarget, anchor: HTMLElement): void {
        const group = target.row.index;
        const picked =
            target.kind === 'support'
                ? target.socket.support
                : target.row.skill?.gem;
        const gem = target.kind === 'support' ? target.socket.index + 1 : 0;

        if (picked) {
            setSelected({ group, gem, anchor });
        } else {
            setSelected(null);
            // A plan has no gaps between its supports: a new one takes the first free socket.
            setPicker({
                group,
                gem: gem === 0 ? 0 : groups[group].gems.length,
                anchor,
            });
        }
    }

    function setGem({ group, gem }: GemPlace, reference: PlanReference): void {
        const slot: ItemSlot = { type: 'gem', id: reference.id };

        addReference(reference);
        change(
            group < groups.length
                ? withGemSet(groups, group, gem, slot)
                : [...groups, { id: gemGroupId(), gems: [slot] }],
        );
        setPicker(null);
    }

    /** Why a gem the picker found does not go in the socket; null for one that does. */
    function refusal(
        { group, gem }: GemPlace,
        reference: PlanReference,
    ): string | null {
        const withPicked = skillSlotData(
            groups,
            known,
            limits,
            character,
            reference,
        );
        const problem = socketProblem(
            withPicked,
            skillSlots(groups, withPicked),
            { skill: group, index: gem - 1 },
            reference.id,
        );

        return problem && DEFAULT_TEXTS.problems[problem];
    }

    /** What the picker offers: a skill for a slot, a support for a socket, either for a meta gem's. */
    function pickedKind({ group, gem }: GemPlace) {
        if (gem === 0) {
            return 'skill';
        }

        const skill = slots[group]?.gem;

        return skill && data.gems[skill]?.type === 'meta'
            ? undefined
            : 'support';
    }

    function toggle(index: number): void {
        const id = groups[index]?.id;

        if (id === undefined) {
            return;
        }

        const next = new Set(collapsed);

        if (!next.delete(id)) {
            next.add(id);
        }

        setCollapsed(next);
    }

    const allCollapsed = groups.every(({ id }) => collapsed.has(id));

    function toggleAll(): void {
        setCollapsed(new Set(allCollapsed ? [] : groups.map(({ id }) => id)));
    }

    function tooltipOf(gem: ItemSlot | undefined) {
        if (!gem || !tooltipData) {
            return null;
        }

        const build = (values?: WorkingValues) =>
            toolkitTooltip(
                map[refKey('gem', gem.id)],
                tooltipData,
                false,
                skills,
                socketed,
                false,
                values,
            );

        try {
            return build(data.valuesOf(gem));
        } catch (error) {
            reportCaught(`tooltip of the gem ${gem.id}`, error);
        }

        // A level the gem's data does not have: its whole range instead.
        try {
            return build();
        } catch (error) {
            reportCaught(
                `tooltip of the gem ${gem.id} without its level`,
                error,
            );

            return null;
        }
    }

    function details(gem: ItemSlot): React.ReactNode {
        const tooltip = tooltipOf(gem);

        return (
            tooltip &&
            tooltipData && (
                <TooltipView
                    tooltip={tooltip}
                    data={tooltipData}
                    artUrl={tooltipArtUrl}
                    className="game-tooltip"
                />
            )
        );
    }

    const isSheet = editable && coarsePointer;
    const selectedGem = selected
        ? groups[selected.group]?.gems[selected.gem]
        : undefined;

    return (
        <div className="relative flex flex-col items-center gap-3">
            <WeaponSetSwitch weaponSet={shownSet} />
            <div
                ref={containerRef}
                className="relative flex w-full justify-center"
                onPointerEnter={() => setEngaged(true)}
                onFocusCapture={() => setEngaged(true)}
            >
                {scene && containerWidth > 0 ? (
                    <SkillPanelView
                        scene={
                            attributes
                                ? scene
                                : {
                                      ...scene,
                                      capacity: {
                                          ...scene.capacity,
                                          counts: null,
                                      },
                                  }
                        }
                        artUrl={tooltipArtUrl}
                        width={containerWidth}
                        onToggle={toggle}
                        onSelect={editable ? select : undefined}
                        onMoveSupport={
                            editable
                                ? (from, to) =>
                                      change(
                                          withSupportsSwapped(groups, from, to),
                                      )
                                : undefined
                        }
                        supportMoveProblem={(from, to) =>
                            supportMoveProblem(data, slots, from, to)
                        }
                        onMoveSkill={
                            editable
                                ? (from, to) =>
                                      change(
                                          withSkillsSwapped(groups, from, to),
                                      )
                                : undefined
                        }
                        skillMoveProblem={(from, to) =>
                            skillSlotMoveProblem(slots, from, to)
                        }
                        onSwapSocketedSkill={
                            editable ? swapSocketed : undefined
                        }
                        socketedSkillProblem={(socket, slot) =>
                            socketedSwapProblem(data, slots, socket, slot)
                        }
                        highlighted={
                            selected && selectedGem
                                ? {
                                      row: selected.group,
                                      ...(selected.gem > 0 && {
                                          socket: selected.gem - 1,
                                      }),
                                  }
                                : undefined
                        }
                        tooltips={
                            // On a touch screen the sheet of the picked gem has it.
                            tooltipData && !isSheet
                                ? {
                                      data: tooltipData,
                                      artUrl: tooltipArtUrl,
                                      tooltip: (target) =>
                                          tooltipOf(
                                              groups[target.row.index]?.gems[
                                                  target.kind === 'support'
                                                      ? target.socket.index + 1
                                                      : 0
                                              ],
                                          ),
                                      className: 'game-tooltip',
                                  }
                                : undefined
                        }
                    />
                ) : missed ? (
                    <GemNames groups={groups} nameOf={nameOf} />
                ) : (
                    <div
                        aria-busy
                        className="aspect-[970/1266] w-full animate-pulse bg-[var(--pl-panel-2)]"
                    />
                )}
                {layout && scene && containerWidth > 0 && groups.length > 0 && (
                    <ToggleAllSkills
                        layout={layout}
                        scale={containerWidth / scene.width}
                        collapsed={allCollapsed}
                        onToggle={toggleAll}
                    />
                )}
                {scene?.capacity.counts &&
                    !attributes &&
                    containerWidth > 0 && (
                        <SupportCounts
                            lines={scene.capacity.lines}
                            counts={scene.capacity.counts}
                            scale={containerWidth / scene.width}
                        />
                    )}
            </div>

            {broken.size > 0 && (
                <ul className="pl-text-sm w-full text-mist">
                    {[...broken.keys()].map((id) => (
                        <li key={id}>
                            {nameOf(id)} could not be drawn, and the error has
                            been sent to me.
                        </li>
                    ))}
                </ul>
            )}

            {editable && selected && selectedGem && (
                <PartBoundary part="picked gem" resetKey={selected}>
                    <SelectedGem
                        key={`${selected.group}:${selected.gem}`}
                        name={nameOf(selectedGem.id)}
                        kind={
                            map[refKey('gem', selectedGem.id)]?.gem?.kind ===
                            'support'
                                ? 'Support gem'
                                : 'Skill gem'
                        }
                        icon={map[refKey('gem', selectedGem.id)]?.icon}
                        details={isSheet ? details(selectedGem) : undefined}
                        values={
                            <>
                                <GemValueFields
                                    slot={selectedGem}
                                    reference={
                                        map[refKey('gem', selectedGem.id)]
                                    }
                                    // The gem stays picked while its values are typed.
                                    onChange={(slot) =>
                                        onChange?.(
                                            withGemSet(
                                                groups,
                                                selected.group,
                                                selected.gem,
                                                slot,
                                            ),
                                        )
                                    }
                                />
                                {selected.gem === 0 && (
                                    <GemWeaponSets
                                        group={groups[selected.group]}
                                        available={shownSet.sets}
                                        onChange={(group) =>
                                            onChange?.(
                                                groups.map((one, index) =>
                                                    index === selected.group
                                                        ? group
                                                        : one,
                                                ),
                                            )
                                        }
                                    />
                                )}
                            </>
                        }
                        destinations={destinations(selected)}
                        removeLabel={
                            selected.gem === 0 ? 'Remove skill' : 'Remove'
                        }
                        fixedBy={
                            selected.gem === 0 &&
                            fixedGroups.has(selected.group)
                                ? ascendancy?.name
                                : undefined
                        }
                        held={picker !== null}
                        onChange={(anchor) => {
                            // The sheet makes way for the picker, which opens by the gem itself.
                            setPicker({
                                group: selected.group,
                                gem: selected.gem,
                                anchor: isSheet ? selected.anchor : anchor,
                            });

                            if (isSheet) {
                                deselect();
                            }
                        }}
                        onRemove={() =>
                            change(
                                selected.gem === 0
                                    ? groups.filter(
                                          (_, index) =>
                                              index !== selected.group,
                                      )
                                    : withGemRemoved(
                                          groups,
                                          selected.group,
                                          selected.gem,
                                      ),
                            )
                        }
                        onClose={deselect}
                    />
                </PartBoundary>
            )}

            {editable && picker && (
                <PartBoundary part="gem picker" resetKey={picker}>
                    <ReferencePicker
                        lockType="gem"
                        gemKind={pickedKind(picker)}
                        excludeIds={
                            picker.gem === 0
                                ? excludedSkillIds(groups, picker.group)
                                : undefined
                        }
                        refusal={
                            picker.gem === 0
                                ? undefined
                                : (reference) => refusal(picker, reference)
                        }
                        // A meta gem's socket takes skills too: far more to search.
                        minQuery={pickedKind(picker) === undefined ? 2 : 1}
                        anchorEl={picker.anchor}
                        placeholder="Find a gem…"
                        onPick={(reference) => setGem(picker, reference)}
                        onClose={() => setPicker(null)}
                    />
                </PartBoundary>
            )}
        </div>
    );

    /** Every place a drag could take the gem to, the same rules asked. */
    function destinations({ group: from, gem }: GemPlace): GemDestination[] {
        const all = withFreeSlot(slots);
        const slotLabel = (index: number): string => {
            const slot = all[index];

            return slot
                ? `${index + 1}. ${nameOf(slot.gem)} (swap)`
                : `${index + 1}. Empty slot`;
        };

        // The sockets of every skill: all that hold a gem, and the first free one, as the
        // plan closes the gaps.
        const sockets = slots.flatMap((slot, skill) =>
            (slot?.supports ?? []).flatMap((held, index) =>
                held !== null || index === slot!.supports.indexOf(null)
                    ? [
                          {
                              place: { skill, index },
                              isFree: held === null,
                              label: `${skill + 1}. ${nameOf(slot!.gem)}: ${held === null ? 'free socket' : `${nameOf(held)} (swap)`}`,
                          },
                      ]
                    : [],
            ),
        );

        if (gem === 0) {
            return [
                ...all.flatMap((_, index) =>
                    index !== from &&
                    skillSlotMoveProblem(slots, from, index) === null
                        ? {
                              label: slotLabel(index),
                              move: () =>
                                  change(
                                      withSkillsSwapped(groups, from, index),
                                  ),
                          }
                        : [],
                ),
                ...sockets.flatMap(({ place, label }) =>
                    place.skill !== from &&
                    socketedSwapProblem(data, slots, place, from) === null
                        ? { label, move: () => swapSocketed(place, from) }
                        : [],
                ),
            ];
        }

        const source = { skill: from, index: gem - 1 };

        return [
            ...all.flatMap((_, index) =>
                index !== from &&
                socketedSwapProblem(data, slots, source, index) === null
                    ? {
                          label: slotLabel(index),
                          move: () => swapSocketed(source, index),
                      }
                    : [],
            ),
            ...sockets.flatMap(({ place, isFree, label }) =>
                !(
                    place.skill === from &&
                    (isFree || place.index === gem - 1)
                ) && supportMoveProblem(data, slots, source, place) === null
                    ? {
                          label,
                          move: () =>
                              change(
                                  withSupportsSwapped(groups, source, place),
                              ),
                      }
                    : [],
            ),
        ];
    }
}

/** The references without the gems of these ids. */
function withoutGems(
    map: ReferenceMap,
    ids: ReadonlySet<string>,
): ReferenceMap {
    return ids.size === 0
        ? map
        : Object.fromEntries(
              Object.entries(map).filter(
                  ([, { type, id }]) => type !== 'gem' || !ids.has(id),
              ),
          );
}

/** The window's scene: the groups as its rows, marked by the rules the plan goes by. */
function panelScene({
    layout,
    slots,
    data,
    groups,
    collapsed,
    editable,
    characterLevel,
    attributes,
    activeSet,
}: {
    layout: PanelLayout;
    slots: readonly SkillSlot[];
    data: SkillSlotData;
    groups: readonly GemGroup[];
    collapsed: ReadonlySet<string>;
    editable: boolean;
    characterLevel: number | null;
    attributes: CharacterAttributes | undefined;
    activeSet: WeaponSetNumber;
}): SkillPanelScene {
    const shown = slots.map((skill, index): PanelSlot => {
        const isCollapsed = collapsed.has(groups[index].id);

        return skill
            ? {
                  skill,
                  collapsed: isCollapsed,
                  weaponSet: namedWeaponSet(groups[index], activeSet),
              }
            : { skill: null, collapsed: isCollapsed };
    });
    const built = buildScene(
        { ...data, layout },
        editable
            ? withFreeSlot(shown).map((slot) => slot ?? { skill: null })
            : shown,
        {
            character: {
                ...CHARACTER,
                level: characterLevel ?? CHARACTER.level,
                ...(attributes && { attributes }),
            },
            ...MOVE_GRANTED,
        },
    );

    return {
        ...built,
        rows: built.rows.map((row) => ({
            ...row,
            // An icon standing in for the skill's item art is on the row already, and
            // too square for its own socket.
            socket: {
                ...row.socket,
                pieces: row.socket.pieces.filter(
                    ({ image }) =>
                        !row.skill || image !== data.gems[row.skill.gem]?.icon,
                ),
            },
            supports: row.supports.map((socket) => ({
                ...socket,
                // A support the data lacks stays marked: it has no art to show.
                problem:
                    socket.support && !data.gems[socket.support]
                        ? socket.problem
                        : (judged(
                              data,
                              [row.skill?.gem, socket.support],
                              socket.problem,
                          ) ??
                          (isOverSocketLimit(data, row.skill?.gem, socket.index)
                              ? 'no-socket'
                              : null)),
            })),
        })),
    };
}

/** The gems by name, for as long as the window cannot be drawn: the live game data may be older than it. */
function GemNames({
    groups,
    nameOf,
}: {
    groups: readonly GemGroup[];
    nameOf: (id: string) => string;
}) {
    return (
        <div className="w-full bg-[var(--pl-panel-2)] p-4">
            <p role="status" className="pl-text-sm mb-3 text-mist">
                The skills window is not available right now. Try again in a few
                minutes.
            </p>
            <ul className="flex flex-col gap-1.5">
                {groups.map(({ id, gems: [skill, ...supports] }) =>
                    skill ? (
                        <li key={id} className="pl-text-sm">
                            <span className="font-semibold text-[var(--pl-text-strong)]">
                                {nameOf(skill.id)}
                            </span>
                            {supports.length > 0 &&
                                `: ${supports.map((gem) => nameOf(gem.id)).join(', ')}`}
                        </li>
                    ) : null,
                )}
            </ul>
        </div>
    );
}
