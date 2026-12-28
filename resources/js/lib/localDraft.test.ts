import { describe, expect, test } from 'vitest';
import { draftStanding } from '@/lib/localDraft';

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
