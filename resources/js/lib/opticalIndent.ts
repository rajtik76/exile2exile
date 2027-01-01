/** The room Fontin leaves before a capital, in em; the straight stems of the others have {@link STEM}. */
const ROOM: Readonly<Record<string, number>> = {
    A: 0.005,
    T: 0.01,
    W: 0.015,
    O: 0.049,
    C: 0.052,
    G: 0.052,
    S: 0.055,
    M: 0.097,
};

const STEM = 0.085;

/**
 * The `text-indent` that puts the first letter of a line in Fontin right on its left edge, so
 * that lines of different sizes under each other start at the same place.
 */
export function opticalIndent(text: string): string {
    return `${-(ROOM[text.charAt(0)] ?? STEM)}em`;
}
