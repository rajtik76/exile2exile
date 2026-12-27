import type { ModMarks } from '@poe2-toolkit/item-core';

/** The marks an explicit modifier may have, each with the name and the colour the game gives it. */
export const MOD_MARKS: readonly {
    kind: keyof ModMarks;
    label: string;
    color: string;
}[] = [
    { kind: 'fractured', label: 'Fractured', color: '#a29162' },
    { kind: 'crafted', label: 'Crafted', color: '#b8daf2' },
    { kind: 'desecrated', label: 'Desecrated', color: '#b48fff' },
];

/** The marks set on a modifier, and nothing else of it. */
export function marksOf(mod: ModMarks): ModMarks {
    return Object.fromEntries(
        MOD_MARKS.flatMap(({ kind }) => (mod[kind] ? [[kind, true]] : [])),
    );
}
