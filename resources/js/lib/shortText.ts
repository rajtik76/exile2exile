import { tokenRegex } from '@/lib/planReferences';

/** The first line of a note without its markup, to tell what is in it; empty for none. */
export function firstLine(text: string): string {
    const line = text
        .trim()
        .split('\n')[0]
        .replace(tokenRegex(), (_, __, id, label) => String(label || id));

    return line.replace(/^[\s#>*+-]+/, '').replace(/[*_`]/g, '');
}
