import type { CSSProperties } from 'react';

type Drop = {
    name: string;
    /** Position in percent of the scene. */
    at: [number, number];
    /** NeverSink's SetFontSize. */
    size: number;
    text: string;
    border: string;
    background?: string;
    beam?: string;
    note?: string;
};

/** Labels in the sizes and colours of NeverSink's default style, as the filter shows them. */
const DROPS: Drop[] = [
    {
        name: 'Divine Orb',
        at: [62, 27],
        size: 45,
        text: '#f00',
        border: '#f00',
        background: '#fff',
        beam: '#ff4b3e',
        note: "worth picking up at today's prices",
    },
    {
        name: 'Gemini Bow (Tier 5)',
        at: [27, 46],
        size: 42,
        text: '#00f0be',
        border: '#00f0be',
        background: '#004b1e',
        beam: '#4f8bff',
        note: 'a base your build uses',
    },
    {
        name: 'Exalted Orb',
        at: [80, 55],
        size: 42,
        text: '#000',
        border: '#000',
        background: '#f58b57',
        beam: '#fff',
    },
    {
        name: 'Uncut Skill Gem',
        at: [54, 68],
        size: 35,
        text: '#14f0f0',
        border: '#14f0f0',
        beam: '#3ee0ee',
    },
    {
        name: 'Orb of Augmentation',
        at: [21, 76],
        size: 38,
        text: '#dcaf84',
        border: '#dcaf84',
    },
    {
        name: 'Scroll of Wisdom',
        at: [82, 78],
        size: 35,
        text: '#aa9e82',
        border: 'transparent',
    },
    {
        name: 'Gold',
        at: [50, 90],
        size: 32,
        text: '#b4b4b4',
        border: '#000',
        background: '#141400',
    },
];

/** Drops lying on the ground, labelled the way a build's loot filter labels them. */
export default function LootDrops() {
    return (
        <div
            className="drops"
            role="img"
            aria-label="Item labels in the game, styled by the loot filter"
        >
            {DROPS.map((drop) => (
                <div
                    key={drop.name}
                    className="drop"
                    data-beam={drop.beam ? '' : undefined}
                    style={
                        {
                            '--x': `${drop.at[0]}%`,
                            '--y': `${drop.at[1]}%`,
                            '--s': drop.size,
                            '--b': drop.beam,
                        } as CSSProperties
                    }
                >
                    <b
                        style={{
                            color: drop.text,
                            borderColor: drop.border,
                            background: drop.background,
                        }}
                    >
                        {drop.name}
                    </b>
                    {drop.note && <span className="note">{drop.note}</span>}
                </div>
            ))}
        </div>
    );
}
