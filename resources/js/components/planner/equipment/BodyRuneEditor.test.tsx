import type {
    PaperdollSceneData,
    SceneTattoos,
} from '@poe2-toolkit/paperdoll-scene';
import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import BodyRuneEditor from '@/components/planner/equipment/BodyRuneEditor';
import { ReferencesProvider } from '@/components/planner/ReferencesContext';
import type { RuneRef } from '@/types/planner';

const socket = (itemClass: string) => ({
    itemClass,
    rune: null,
    art: null,
    slots: [],
    problem: null,
    x: 0,
    y: 0,
    width: 62,
    height: 62,
});
const tattoos = {
    panel: { x: 0, y: 0, width: 332, height: 448, image: 'a', image4k: 'b' },
    sockets: [socket('Helmet'), socket('Gloves'), socket('Boots')],
} as unknown as SceneTattoos;
const rune = (id: string): RuneRef => ({ type: 'rune', id });

test('has a row for each socket, and takes a rune out leaving the others in theirs', () => {
    const onChange = vi.fn();

    render(
        <ReferencesProvider map={{}}>
            <BodyRuneEditor
                data={{} as PaperdollSceneData}
                tattoos={tattoos}
                runes={[rune('Iron Rune'), null, rune('Storm Rune')]}
                tooltips={undefined}
                onChange={onChange}
                onClose={() => {}}
            />
        </ReferencesProvider>,
    );

    expect(screen.getAllByRole('button', { name: 'Change' })).toHaveLength(2);
    expect(screen.getAllByRole('button', { name: 'Pick rune' })).toHaveLength(
        1,
    );

    fireEvent.click(
        screen.getByRole('button', { name: 'Remove the rune from Helmet' }),
    );
    expect(onChange).toHaveBeenCalledWith([null, null, rune('Storm Rune')]);
});
