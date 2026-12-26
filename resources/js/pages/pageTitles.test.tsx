import { render } from '@testing-library/react';
import { beforeEach, expect, test, vi } from 'vitest';

const titles: string[] = [];

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => {
        titles.push(title);

        return null;
    },
    Link: () => null,
    usePage: () => ({ props: {} }),
}));
vi.mock('@/components/passive-tree/PassiveTreeView', () => ({
    default: () => null,
}));
vi.mock('@/lib/useTreeData', () => ({
    useTreeData: () => ({ data: null, resources: null, error: null }),
}));

import ArchivedBuild from './archived-build';
import SharedTree from './tree/shared';

beforeEach(() => {
    titles.length = 0;
});

// The server render prints the page's own title, so it has to be the one the server chose.
test('a shared tree is titled by the server', () => {
    const title = 'Blood Mage (Witch) · 12 notables · PoE2 build';

    render(
        <SharedTree
            slug="abc"
            build={{
                className: 'Witch',
                ascendId: 'Witch2',
                allocated: [],
                attributeChoices: {},
                weaponSets: {},
                jewels: {},
                treeVersion: null,
            }}
            meta={{ title, description: '' }}
        />,
    );

    expect(titles.at(-1)).toBe(title);
});

test('a build without the data of its era is titled by the server', () => {
    render(
        <ArchivedBuild
            kind="plan"
            title="Frozen Witch"
            className="Witch"
            gameEra="0.4"
            eraName={null}
            gamePatch="4.4.3.1"
            meta={{ title: 'Frozen Witch (PoE2 0.4)' }}
        />,
    );

    expect(titles.at(-1)).toBe('Frozen Witch (PoE2 0.4)');
});
