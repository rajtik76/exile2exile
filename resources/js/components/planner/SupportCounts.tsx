import type { SkillPanelScene } from '@poe2-toolkit/skillpanel-scene';

/**
 * How many supports of each attribute the skills have, where the game's window has the
 * support gem capacity: for a character whose attributes, and so its limits, are not known.
 * Nothing without a support.
 */
export default function SupportCounts({
    lines,
    counts,
    scale,
}: {
    lines: SkillPanelScene['capacity']['lines'];
    counts: NonNullable<SkillPanelScene['capacity']['counts']>;
    /** The window's drawn width to its reference one. */
    scale: number;
}) {
    if (!counts.str.used && !counts.dex.used && !counts.int.used) {
        return null;
    }

    const texts = [
        'Support Gems:',
        `Str ${counts.str.used}, Dex ${counts.dex.used}, Int ${counts.int.used}`,
    ];

    return texts.map((text, index) => (
        <div
            key={index}
            className="poe2-skillpanel-capacity pointer-events-none absolute -translate-x-1/2 -translate-y-1/2 whitespace-nowrap text-[#a8916b]"
            style={{
                left: lines[index].x * scale,
                top: lines[index].y * scale,
                fontSize: 26 * scale,
                // The window's own face.
                fontFamily: "'Fontin SmallCaps', 'Fontin', Georgia, serif",
            }}
        >
            {text}
        </div>
    ));
}
