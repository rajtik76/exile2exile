import { tattooProblem } from '@poe2-toolkit/paperdoll-core';
import { TattooPanel } from '@poe2-toolkit/paperdoll-react';
import type { TattooPanelProps } from '@poe2-toolkit/paperdoll-react';
import type {
    PaperdollSceneData,
    SceneTattoos,
} from '@poe2-toolkit/paperdoll-scene';
import { useState } from 'react';
import Socket from '@/components/planner/equipment/Socket';
import { EDITOR_LABEL } from '@/components/planner/equipment/style';
import CloseButton from '@/components/planner/ui/CloseButton';
import { Modal } from '@/components/planner/ui/Overlay';
import { dollAugments } from '@/lib/paperdoll';
import { refKey } from '@/lib/planReferences';
import type { PlanReference } from '@/lib/planReferences';
import { tooltipArtUrl } from '@/lib/tooltipData';
import type { RuneRef } from '@/types/planner';

const PANEL_WIDTH = 270;

/**
 * The runes tattooed on the body, edited as an item's are: the game's panel of them, and a
 * row for each socket. A socket takes the runes the game lets go there.
 */
export default function BodyRuneEditor({
    data,
    tattoos,
    runes,
    tooltips,
    onChange,
    onClose,
}: {
    data: PaperdollSceneData;
    tattoos: SceneTattoos;
    runes: readonly (RuneRef | null)[];
    tooltips: TattooPanelProps['tooltips'];
    onChange: (runes: (RuneRef | null)[]) => void;
    onClose: () => void;
}) {
    const [picking, setPicking] = useState<number | null>(null);
    const { sockets } = tattoos;

    function set(socket: number, rune: RuneRef | null): void {
        onChange(
            sockets.map((_, index) =>
                index === socket ? rune : (runes[index] ?? null),
            ),
        );
        setPicking(null);
    }

    function refusal(socket: number, reference: PlanReference): string | null {
        const augments = dollAugments(
            {},
            [{ type: 'rune', id: reference.id }],
            { [refKey('rune', reference.id)]: reference },
        );

        return tattooProblem({ ...data, augments }, socket, reference.name)
            ? 'It does not go in this socket'
            : null;
    }

    return (
        <Modal onClose={onClose} fullScreenMobile className="sm:max-w-[760px]">
            <div className="flex flex-col gap-5 p-4 sm:p-6">
                <div className="flex items-center gap-3">
                    <h3 className={`flex-1 ${EDITOR_LABEL}`}>
                        Runes on the body
                    </h3>
                    <CloseButton label="Close editor" onClick={onClose} />
                </div>
                <div className="flex flex-col items-center gap-6 sm:flex-row sm:items-start">
                    <TattooPanel
                        tattoos={tattoos}
                        artUrl={tooltipArtUrl}
                        width={PANEL_WIDTH}
                        hiRes
                        onSelect={setPicking}
                        tooltips={tooltips}
                    />
                    {/* Escape in a picker closes it alone, not the editor too. */}
                    <div
                        className="flex w-full min-w-0 flex-1 flex-col"
                        onKeyDown={(event) =>
                            event.key === 'Escape' &&
                            picking !== null &&
                            event.stopPropagation()
                        }
                    >
                        {sockets.map(({ itemClass }, index) => (
                            <Socket
                                key={index}
                                label={itemClass}
                                rune={runes[index] ?? null}
                                pickerOpen={picking === index}
                                refusal={(reference) =>
                                    refusal(index, reference)
                                }
                                onOpen={() =>
                                    setPicking((open) =>
                                        open === index ? null : index,
                                    )
                                }
                                onPick={(rune) => set(index, rune)}
                                onClosePicker={() => setPicking(null)}
                                onRemove={
                                    runes[index]
                                        ? () => set(index, null)
                                        : undefined
                                }
                                removeLabel={`Remove the rune from ${itemClass}`}
                            />
                        ))}
                    </div>
                </div>
            </div>
        </Modal>
    );
}
