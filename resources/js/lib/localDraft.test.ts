import { describe, expect, test } from 'vitest';
import { draftStanding, sameContent } from '@/lib/localDraft';

describe('draftStanding', () => {
    test('puts back a draft made from the version saved now', () => {
        expect(draftStanding('v1', 'v1', false)).toBe('restore');
    });

    test('asks where another version was saved since', () => {
        expect(draftStanding('v1', 'v2', false)).toBe('ask');
    });

    test('asks for a draft that cannot tell what it was made from', () => {
        expect(draftStanding(undefined, 'v1', false)).toBe('ask');
    });

    test('drops a draft that is the saved copy, however old', () => {
        expect(draftStanding(undefined, 'v2', true)).toBe('drop');
    });

    test('puts back the draft of a build not saved yet', () => {
        expect(draftStanding(null, null, false)).toBe('restore');
        expect(draftStanding(undefined, null, false)).toBe('restore');
    });
});

describe('sameContent', () => {
    test('neither the order of keys nor empty values spelled out count', () => {
        expect(
            sameContent(
                { allocated: [1, 2], jewels: { 5: { name: 'A', mods: [] } } },
                {
                    jewels: { 5: { mods: [], name: 'A', icon: null } },
                    weaponSets: {},
                    variantChoices: [],
                    allocated: [1, 2],
                },
            ),
        ).toBe(true);
    });

    test('everything else does, the place in a list included', () => {
        expect(sameContent({ mods: ['a', 'b'] }, { mods: ['b', 'a'] })).toBe(
            false,
        );
        expect(sameContent({ sockets: [null, 1] }, { sockets: [1] })).toBe(
            false,
        );
        expect(sameContent({ level: 0 }, {})).toBe(false);
        expect(sameContent({ corrupted: false }, {})).toBe(false);
    });
});
