const FILES = import.meta.glob<string>('../../images/class-art/*.webp', {
    eager: true,
    import: 'default',
});

export interface ClassArt {
    /** Beside the build's name, for a tablet and up. */
    wide: string;
    /** In a band of its own above the name, for a phone. */
    narrow: string;
    /** What the letters of its name are filled with. */
    fill: string;
}

/**
 * The site's own art of a class or ascendancy by its display name; null for one that has
 * none yet. A new one needs just its files: `<name>-wide`, `<name>-narrow`, `<name>-fill`.
 */
export function classArt(name: string | null): ClassArt | null {
    if (name === null) {
        return null;
    }

    const slug = name.toLowerCase().replace(/[^a-z0-9]+/g, '-');
    const file = (kind: keyof ClassArt): string | undefined =>
        FILES[`../../images/class-art/${slug}-${kind}.webp`];

    const wide = file('wide');
    const narrow = file('narrow');
    const fill = file('fill');

    return wide && narrow && fill ? { wide, narrow, fill } : null;
}
