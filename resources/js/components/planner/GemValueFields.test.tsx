import { fireEvent, render, screen } from '@testing-library/react';
import { useState } from 'react';
import { expect, test, vi } from 'vitest';
import GemValueFields from '@/components/planner/GemValueFields';
import type { PlanReference } from '@/lib/planReferences';
import type { ItemSlot } from '@/types/planner';

const reference = (gem: object) =>
    ({ type: 'gem', id: 'Arc', name: 'Arc', gem }) as unknown as PlanReference;
const ARC = reference({
    kind: 'active',
    type: 'active',
    maxLevel: 20,
    maxQuality: 20,
});
const slot: ItemSlot = { type: 'gem', id: 'Arc' };

test('a cleared field takes the value away, a 0 is kept', () => {
    const onChange = vi.fn();
    render(
        <GemValueFields
            slot={{ ...slot, level: 18, quality: 20 }}
            reference={ARC}
            onChange={onChange}
        />,
    );

    fireEvent.change(screen.getByLabelText('Level'), { target: { value: '' } });
    expect(onChange).toHaveBeenLastCalledWith({ ...slot, quality: 20 });

    fireEvent.change(screen.getByLabelText('Quality'), {
        target: { value: '0' },
    });
    expect(onChange).toHaveBeenLastCalledWith({
        ...slot,
        level: 18,
        quality: 0,
    });
});

test('corruption changes the level only of a gem that has one', () => {
    const onChange = vi.fn();
    const { rerender } = render(
        <GemValueFields slot={slot} reference={ARC} onChange={onChange} />,
    );
    const option = () =>
        screen.getByRole<HTMLOptionElement>('option', {
            name: 'Corrupted, +1 level',
        });

    expect(option().disabled).toBe(true);

    rerender(
        <GemValueFields
            slot={{ ...slot, level: 20 }}
            reference={ARC}
            onChange={onChange}
        />,
    );
    expect(option().disabled).toBe(false);

    fireEvent.change(screen.getByLabelText('Corruption'), {
        target: { value: '1' },
    });
    expect(onChange).toHaveBeenLastCalledWith({
        ...slot,
        level: 20,
        corrupted: true,
        levelFromCorruption: 1,
    });
});

test('a level retyped keeps what corruption changes', () => {
    const Editor = () => {
        const [gem, setGem] = useState<ItemSlot>({
            ...slot,
            level: 20,
            corrupted: true,
            levelFromCorruption: -1,
        });

        return (
            <>
                <GemValueFields slot={gem} reference={ARC} onChange={setGem} />
                <output>{JSON.stringify(gem)}</output>
            </>
        );
    };
    render(<Editor />);

    for (const value of ['', '1', '19']) {
        fireEvent.change(screen.getByLabelText('Level'), {
            target: { value },
        });
    }

    expect(JSON.parse(screen.getByRole('status').textContent ?? '')).toEqual({
        ...slot,
        level: 19,
        corrupted: true,
        levelFromCorruption: -1,
    });
});

test('a gem of one level alone can be corrupted, its level not changed', () => {
    render(
        <GemValueFields
            slot={slot}
            reference={reference({
                kind: 'active',
                type: 'active',
                minLevel: 20,
                maxLevel: 20,
                maxQuality: 20,
            })}
            onChange={() => {}}
        />,
    );

    expect(
        screen.getAllByRole('option').map((option) => option.textContent),
    ).toEqual(['Not corrupted', 'Corrupted']);
});

test('a support has no fields', () => {
    const { container } = render(
        <GemValueFields
            slot={slot}
            reference={reference({
                kind: 'support',
                type: 'support',
                maxLevel: 1,
                maxQuality: 0,
            })}
            onChange={() => {}}
        />,
    );

    expect(container.childElementCount).toBe(0);
});
