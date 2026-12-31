import type { CSSProperties } from 'react';
import LazyMount from '@/components/LazyMount';
import ground from '../../../images/filter/ground.jpg';

/** A position in percent of the scene. */
type Spot = [x: number, y: number];

type Drop = {
    name: string;
    at: Spot;
    /** Where it lies on a phone; without one it is left out there. */
    phone?: Spot;
    text: string;
    /** The filter's SetFontSize. */
    size?: number;
    border?: string;
    background?: string;
    beam?: string;
    note?: string;
};

const CURRENCY = '#aa9e82';
const NORMAL = '#c8c8c8';
const MAGIC = '#8888ff';
const RARE = '#ffff77';
const GEM = '#1ba29b';

/** The game's own labels: every drop as small as the next, coloured by rarity alone. */
const UNFILTERED: Drop[] = [
    { name: 'Scroll of Wisdom', at: [12, 28], phone: [20, 14], text: CURRENCY },
    { name: 'Iron Greaves', at: [27, 22], phone: [62, 12], text: NORMAL },
    { name: 'Divine Orb', at: [44, 30], phone: [38, 22], text: CURRENCY },
    { name: 'Gold', at: [9, 44], phone: [80, 20], text: NORMAL },
    { name: 'Gemini Bow', at: [24, 40], phone: [22, 30], text: RARE },
    { name: 'Leather Vest', at: [38, 47], phone: [66, 29], text: NORMAL },
    {
        name: 'Orb of Augmentation',
        at: [17, 56],
        phone: [34, 38],
        text: CURRENCY,
    },
    { name: 'Uncut Skill Gem', at: [33, 62], phone: [20, 46], text: GEM },
    { name: 'Gold', at: [21, 71], phone: [76, 37], text: NORMAL },
    { name: 'Shortsword', at: [8, 66], text: MAGIC },
    { name: 'Exalted Orb', at: [29, 81], phone: [16, 54], text: CURRENCY },
    { name: 'Linen Wraps', at: [12, 82], text: NORMAL },
    { name: 'Scroll of Wisdom', at: [22, 91], text: CURRENCY },
    { name: 'Hunting Shoes', at: [52, 14], text: MAGIC },
];

/** Labels in the sizes and colours of NeverSink's default style, as the filter shows them. */
const FILTERED: Drop[] = [
    {
        name: 'Divine Orb',
        at: [84, 24],
        phone: [56, 56],
        size: 45,
        text: '#f00',
        border: '#f00',
        background: '#fff',
        beam: '#ff4b3e',
        note: "worth picking up at today's prices",
    },
    {
        name: 'Gemini Bow (Tier 5)',
        at: [60, 60],
        phone: [40, 74],
        size: 42,
        text: '#00f0be',
        border: '#00f0be',
        background: '#004b1e',
        beam: '#4f8bff',
        note: 'a base your build uses',
    },
    {
        name: 'Exalted Orb',
        at: [89, 55],
        phone: [82, 66],
        size: 42,
        text: '#000',
        border: '#000',
        background: '#f58b57',
        beam: '#fff',
    },
    {
        name: 'Uncut Skill Gem',
        at: [76, 82],
        phone: [70, 88],
        size: 38,
        text: '#14f0f0',
        border: '#14f0f0',
        beam: '#3ee0ee',
    },
];

/** The same ground twice, cut by a diagonal: the game's own labels, and those of a build's filter. */
export default function LootDrops() {
    return (
        <div
            className="drops"
            role="img"
            aria-label="Drops on the ground without a loot filter, and with the filter of a build"
        >
            <LazyMount className="ground" fallback={null}>
                <img src={ground} alt="" />
            </LazyMount>
            <Side
                className="off"
                caption="Without a filter"
                drops={UNFILTERED}
            />
            <Side
                className="on"
                caption="With your build's filter"
                drops={FILTERED}
            />
            <div className="cut" />
        </div>
    );
}

function Side({
    className,
    caption,
    drops,
}: {
    className: string;
    caption: string;
    drops: Drop[];
}) {
    return (
        <div className={`side ${className}`}>
            {drops.map((drop) => (
                <Label key={`${drop.name} ${drop.at}`} drop={drop} />
            ))}
            <span className="caption">{caption}</span>
        </div>
    );
}

function Label({ drop }: { drop: Drop }) {
    const { name, at, phone, text, size = 32, border, background } = drop;

    return (
        <div
            className={phone ? 'drop' : 'drop wide-only'}
            data-beam={drop.beam ? '' : undefined}
            style={
                {
                    '--x': `${at[0]}%`,
                    '--y': `${at[1]}%`,
                    '--phone-x': phone && `${phone[0]}%`,
                    '--phone-y': phone && `${phone[1]}%`,
                    '--s': size,
                    '--b': drop.beam,
                } as CSSProperties
            }
        >
            <b
                style={{
                    color: text,
                    borderColor: border ?? 'transparent',
                    background,
                }}
            >
                {name}
            </b>
            {drop.note && <span className="note">{drop.note}</span>}
        </div>
    );
}
