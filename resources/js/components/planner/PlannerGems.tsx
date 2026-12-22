import { panelSkills } from '@poe2-toolkit/gem-core';
import { DEFAULT_TEXTS, SkillPanelView } from '@poe2-toolkit/skillpanel-react';
import type { SkillPanelTarget } from '@poe2-toolkit/skillpanel-react';
import { buildScene } from '@poe2-toolkit/skillpanel-scene';
import type {
    PanelSlot,
    SkillPanelScene,
} from '@poe2-toolkit/skillpanel-scene';
import { useMemo, useState } from 'react';
import Button from '@/components/planner/Button';
import ReferencePicker from '@/components/planner/ReferencePicker';
import { useReferences } from '@/components/planner/ReferencesContext';
import { toolkitTooltip } from '@/components/planner/ReferenceTooltip';
import { useSocketedSupports } from '@/components/planner/SocketedSupportsContext';
import { SelectInput } from '@/components/planner/ui/Field';
import { useWidth } from '@/hooks/use-width';
import {
    excludedSkillIds,
    gemGroupId,
    withGemRemoved,
    withGemSet,
} from '@/lib/gemGroups';
import { refKey } from '@/lib/planReferences';
import type { PlanReference } from '@/lib/planReferences';
import {
    CHARACTER,
    skillSlotData,
    skillSlotMoveProblem,
    skillSlots,
    socketProblem,
    supportMoveProblem,
    withFreeSlot,
    withSkillsSwapped,
    withSupportsSwapped,
} from '@/lib/skillSlots';
import {
    tooltipArtUrl,
    useKalguuranLimits,
    useSkillPanelLayout,
    useTooltipData,
} from '@/lib/tooltipData';
import type { GemGroup, ItemSlot } from '@/types/planner';

/** A gem of the plan: its group, and its place there (0 the skill, then its supports). */
interface GemPlace {
    group: number;
    gem: number;
}

/**
 * The gems panel: a phase's gem groups in the game's own skills window
 * (`@poe2-toolkit/skillpanel-react`), a row a group, its supports in their sockets,
 * dragged between them as in the game. A click on an empty socket or slot opens the gem
 * picker; one on a gem picks it for the bar at the foot of the screen, which changes,
 * removes and moves it without a pointer. Only the {type, id} references are stored: no
 * gem level and no character, so the window shows neither a level nor the support gem
 * capacity.
 */
export default function PlannerGems({
    groups,
    editable,
    onChange,
}: {
    groups: GemGroup[];
    editable: boolean;
    onChange?: (groups: GemGroup[]) => void;
}) {
    const { addReference, map } = useReferences();
    const { data: layout, failed } = useSkillPanelLayout();
    const limits = useKalguuranLimits();
    // The tooltips' data loads the first time the pointer or the focus reaches the window.
    const [engaged, setEngaged] = useState(false);
    const tooltipData = useTooltipData(engaged);
    const socketed = useSocketedSupports();
    const [containerRef, containerWidth] = useWidth();
    const [collapsed, setCollapsed] = useState<ReadonlySet<string>>(new Set());
    const [selected, setSelected] = useState<GemPlace | null>(null);
    const [picker, setPicker] = useState<
        (GemPlace & { anchor: HTMLElement }) | null
    >(null);

    const data = useMemo(
        () => skillSlotData(groups, map, limits),
        [groups, map, limits],
    );
    const slots = useMemo(() => skillSlots(groups, data), [groups, data]);

    const scene = useMemo((): SkillPanelScene | null => {
        if (!layout) {
            return null;
        }

        const shown = slots.map((skill, index): PanelSlot => {
            const isCollapsed = collapsed.has(groups[index].id);

            return skill
                ? { skill, collapsed: isCollapsed }
                : { skill: null, collapsed: isCollapsed };
        });
        const built = buildScene(
            { ...data, layout },
            editable
                ? withFreeSlot(shown).map((slot) => slot ?? { skill: null })
                : shown,
            { character: CHARACTER },
        );

        // The plan has no attributes to count the capacity from.
        return { ...built, capacity: { ...built.capacity, counts: null } };
    }, [layout, slots, collapsed, groups, data, editable]);

    // What a support's tooltip lists as supportable, a meta gem's own skills with it.
    const skills = useMemo(
        () => slots.flatMap((slot) => (slot ? panelSkills(data, slot) : [])),
        [slots, data],
    );

    const nameOf = (id: string): string => map[refKey('gem', id)]?.name ?? id;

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
            setSelected({ group, gem });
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
        const withPicked = skillSlotData(groups, map, limits, reference);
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

    function tooltip(target: SkillPanelTarget) {
        const key =
            target.kind === 'support'
                ? target.socket.support
                : target.row.skill?.gem;

        if (!key || !tooltipData) {
            return null;
        }

        try {
            return toolkitTooltip(
                map[refKey('gem', key)],
                tooltipData,
                false,
                skills,
                socketed,
            );
        } catch (error) {
            console.error(error);

            return null;
        }
    }

    const selectedGem = selected
        ? groups[selected.group]?.gems[selected.gem]
        : undefined;

    return (
        <div className="relative flex flex-col items-center gap-3">
            <div
                ref={containerRef}
                className="flex w-full justify-center"
                onPointerEnter={() => setEngaged(true)}
                onFocusCapture={() => setEngaged(true)}
            >
                {scene && containerWidth > 0 ? (
                    <SkillPanelView
                        scene={scene}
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
                            tooltipData
                                ? {
                                      data: tooltipData,
                                      artUrl: tooltipArtUrl,
                                      tooltip,
                                      className: 'game-tooltip',
                                  }
                                : undefined
                        }
                    />
                ) : failed ? (
                    <p
                        role="alert"
                        className="pl-text-sm w-full bg-[var(--pl-panel-2)] px-6 py-10 text-center text-mist"
                    >
                        The skills window could not load. Reload the page to try
                        again.
                    </p>
                ) : (
                    <div
                        aria-busy
                        className="aspect-[970/1266] w-full animate-pulse bg-[var(--pl-panel-2)]"
                    />
                )}
            </div>

            {editable && selected && selectedGem && (
                <div
                    role="group"
                    aria-label={`Selected gem: ${nameOf(selectedGem.id)}`}
                    className="sticky bottom-2 z-10 flex w-full flex-wrap items-center gap-2 border border-[var(--pl-panel-border)] bg-[var(--pl-panel-2)] p-2"
                >
                    <span className="pl-text-sm min-w-0 flex-1 basis-full truncate font-semibold text-[var(--pl-text-strong)] sm:basis-0">
                        {nameOf(selectedGem.id)}
                    </span>
                    <SelectInput
                        aria-label="Move to"
                        className="w-auto max-w-56"
                        value=""
                        onChange={(event) => {
                            const [group, gem] = event.target.value
                                .split(':')
                                .map(Number);

                            change(
                                selected.gem === 0
                                    ? withSkillsSwapped(
                                          groups,
                                          selected.group,
                                          group,
                                      )
                                    : withSupportsSwapped(
                                          groups,
                                          {
                                              skill: selected.group,
                                              index: selected.gem - 1,
                                          },
                                          { skill: group, index: gem - 1 },
                                      ),
                            );
                        }}
                    >
                        <option value="" disabled>
                            Move to…
                        </option>
                        {destinations(selected).map(({ place, label }) => (
                            <option
                                key={`${place.group}:${place.gem}`}
                                value={`${place.group}:${place.gem}`}
                            >
                                {label}
                            </option>
                        ))}
                    </SelectInput>
                    <Button
                        onClick={(event) =>
                            setPicker({
                                ...selected,
                                anchor: event.currentTarget,
                            })
                        }
                    >
                        Change
                    </Button>
                    <Button
                        variant="danger"
                        onClick={() =>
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
                    >
                        {selected.gem === 0 ? 'Remove skill' : 'Remove'}
                    </Button>
                </div>
            )}

            {editable && picker && (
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
                    anchorEl={picker.anchor}
                    placeholder="Find a gem…"
                    onPick={(reference) => setGem(picker, reference)}
                    onClose={() => setPicker(null)}
                />
            )}
        </div>
    );

    /** Every place a drag could take the gem to, the same rules asked. */
    function destinations(
        from: GemPlace,
    ): { place: GemPlace; label: string }[] {
        if (from.gem === 0) {
            return withFreeSlot(slots).flatMap((slot, group) =>
                group !== from.group &&
                skillSlotMoveProblem(slots, from.group, group) === null
                    ? [
                          {
                              place: { group, gem: 0 },
                              label: slot
                                  ? `${group + 1}. ${nameOf(slot.gem)} (swap)`
                                  : `${group + 1}. Empty slot`,
                          },
                      ]
                    : [],
            );
        }

        const source = { skill: from.group, index: from.gem - 1 };

        return slots.flatMap((slot, skill) => {
            // One free socket is enough: the plan closes the gaps.
            const free = slot?.supports.indexOf(null) ?? -1;

            return (slot?.supports ?? []).flatMap((support, index) =>
                (support !== null ||
                    (index === free && skill !== from.group)) &&
                !(skill === from.group && index === source.index) &&
                supportMoveProblem(data, slots, source, { skill, index }) ===
                    null
                    ? [
                          {
                              place: { group: skill, gem: index + 1 },
                              label: `${nameOf(slot!.gem)}: ${support === null ? 'free socket' : `${nameOf(support)} (swap)`}`,
                          },
                      ]
                    : [],
            );
        });
    }
}
