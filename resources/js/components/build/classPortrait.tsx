import { classPortraitUrl, useClassCatalog } from '@/lib/classCatalog';

/**
 * The official class or ascendancy portrait (GGPK centre art, one image each),
 * named by the {@link useClassCatalog class catalog}. Renders nothing for a class
 * the catalog does not list, or while it loads, so callers provide their own
 * fallback (initial, generated art, …). Wrap it for sizing/shaping.
 */
export function ClassPortrait({
    className,
    ascendancy = null,
    size,
}: {
    /** Class name, e.g. BuildSnapshot.className. */
    className: string;
    /** Ascendancy id or GGG internal id. */
    ascendancy?: string | null;
    /** Rendered square edge in px. */
    size: number;
}) {
    const { classes } = useClassCatalog();
    const src = classes
        ? classPortraitUrl(classes, className, ascendancy)
        : null;

    if (!src) {
        return null;
    }

    return (
        <div
            role="img"
            aria-label={ascendancy ? `${className} - ${ascendancy}` : className}
            style={{
                width: size,
                height: size,
                backgroundImage: `url(${src})`,
                backgroundSize: 'cover',
                backgroundRepeat: 'no-repeat',
            }}
        />
    );
}
