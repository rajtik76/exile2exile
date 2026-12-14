import { render, within } from '@testing-library/react';
import { expect, test } from 'vitest';
import { BulletList, ModLines, TooltipCard } from './tooltip';
import type { TooltipRarityFrame } from './tooltipText';

const ACCENT = { text: '#fff', edge: '#fff', glow: 'rgba(0,0,0,0)' };

// Each call renders into its own container and is queried via `within` that
// container, so back-to-back calls in one test (no `render` in between) don't
// collide over multiple "Body text" matches across the whole document - render's
// own bound queries default to `document.body`, not the call's own container.
function renderCard(frame: TooltipRarityFrame) {
    const { container } = render(
        <TooltipCard accent={ACCENT} title="Title" frame={frame}>
            Body text
        </TooltipCard>,
    );

    return within(container).getByText('Body text');
}

test('an item rarity frame still renders its body in the small-caps face', () => {
    const body = renderCard('rare');

    expect(body.style.fontFamily).toContain('SmallCaps');
});

test('hanging signs move a leading +/- into the gutter and keep the line text', () => {
    const { container } = render(
        <ModLines
            lines={['15% increased Armour', '+15% of Armour', 'Adds +5 Life']}
            hangSigns
        />,
    );
    const rows = [...container.querySelectorAll('.whitespace-pre-line')];

    expect(rows.map((row) => row.textContent)).toEqual([
        '15% increased Armour',
        '+15% of Armour',
        'Adds +5 Life',
    ]);
    // Only a sign that opens the line hangs, and only in a hanging list.
    expect(rows[1].firstElementChild?.textContent).toBe('+');
    expect((rows[1].firstElementChild as HTMLElement).style.marginLeft).toBe(
        '-0.6em',
    );
    expect(rows[2].querySelector('[style*="margin-left"]')).toBeNull();
});

test('without hanging signs a leading + stays inline', () => {
    const { container } = render(<ModLines lines={['+15% of Armour']} />);

    expect(container.querySelector('[style*="margin-left"]')).toBeNull();
});

test("an item's multi-line implicit breaks where the game breaks it", () => {
    const { container } = render(
        <BulletList
            lines={[
                'Ambushing Hits with this Weapon inflict Corrupted Blood on\nHit equal to (21-37)% of Damage dealt',
            ]}
            color="#fff"
        />,
    );

    const line = within(container).getByRole('listitem');

    expect(line.className).toContain('whitespace-pre-line');
    expect(line.textContent).toContain('Corrupted Blood on\nHit');
});
