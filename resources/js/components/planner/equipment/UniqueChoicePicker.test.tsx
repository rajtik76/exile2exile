import { render, screen } from '@testing-library/react';
import { expect, test } from 'vitest';
import UniqueChoicePicker from '@/components/planner/equipment/UniqueChoicePicker';

const options = (...names: string[]) =>
    names.map((name) => ({ id: name, label: name }));

const definition = {
    unique: 'Megalomaniac',
    base: 'Diamond',
    explicits: [],
    choices: [
        { id: 'one', label: 'One', options: options('Beef', 'Raw Power') },
        { id: 'two', label: 'Two', options: options('Raw Power', 'Beef') },
    ],
};

const isOffered = (choice: string, option: string): boolean =>
    !Array.from(screen.getByLabelText<HTMLSelectElement>(choice).options).find(
        ({ value }) => value === option,
    )!.disabled;

test('an option of a shared pool is offered once, a choice left open taking its first', () => {
    render(
        <UniqueChoicePicker
            definition={{ ...definition, distinct: true }}
            picks={{}}
            onChange={() => {}}
        />,
    );

    expect(isOffered('One', 'Beef')).toBe(true);
    expect(isOffered('One', 'Raw Power')).toBe(false);
    expect(isOffered('Two', 'Beef')).toBe(false);
});

test('choices of their own pools offer everything', () => {
    render(
        <UniqueChoicePicker
            definition={definition}
            picks={{}}
            onChange={() => {}}
        />,
    );

    expect(isOffered('One', 'Raw Power')).toBe(true);
});
