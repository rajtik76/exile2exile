import { render, within } from '@testing-library/react';
import { expect, test } from 'vitest';
import { BulletList, GemTooltipBody, ModLines, TooltipCard } from './tooltip';
import type { TooltipRarityFrame } from './tooltipText';

/**
 * Regression coverage for a bug where a passive tree node's tooltip (frame
 * `normal`) rendered its stat/flavour text in FontinSmallCaps - a real distinct
 * font file, not a CSS text-transform, so lowercase prose in it reads as
 * shouting. `notable`/`keystone` already got the regular face for their body;
 * `normal` needed the same treatment (its title keeps the small `normal` face
 * either way - only the body text was wrong).
 */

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

test('a normal-frame (passive tree node) tooltip renders its body in the regular face, not small caps', () => {
    const body = renderCard('normal');

    expect(body.style.fontFamily).toContain('Fontin');
    expect(body.style.fontFamily).not.toContain('SmallCaps');
});

test('notable and keystone frames keep the regular body face', () => {
    expect(renderCard('notable').style.fontFamily).not.toContain('SmallCaps');
    expect(renderCard('keystone').style.fontFamily).not.toContain('SmallCaps');
});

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

test('a gem stat spanning two lines breaks where the game breaks it', () => {
    const { container } = render(
        <GemTooltipBody
            tags={[]}
            description={null}
            requires={null}
            scaling={{
                name: 'Blade Vortex',
                qualityStats: [],
                levels: [
                    {
                        level: 1,
                        cost: null,
                        castTime: null,
                        cooldown: null,
                        reservation: null,
                        spellCritChance: null,
                        attackCritChance: null,
                        stats: [
                            {
                                text: "30% more attack speed while Dual Wielding\nOther modifiers to Attack speed also affect this Skill's cost",
                                min: 30,
                                max: 30,
                            },
                        ],
                    },
                ],
            }}
        />,
    );

    const line = within(container).getByText(/Dual Wielding/, {
        normalizer: (text) => text,
    });

    expect(line.className).toContain('whitespace-pre-line');
    expect(line.textContent).toContain('Dual Wielding\nOther modifiers');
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
