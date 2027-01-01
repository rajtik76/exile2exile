export interface GameVersion {
    era: string | null;
    name: string | null;
}

export function gameVersionLabel({ era, name }: GameVersion): string | null {
    if (era === null) {
        return null;
    }

    return name ? `PoE2 ${era} · ${name}` : `PoE2 ${era}`;
}
