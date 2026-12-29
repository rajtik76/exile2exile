/** The colour an ascendancy's name is set in, by that name; the others keep the ember. */
const TINTS: Readonly<Record<string, string>> = {
    'Blood Mage': '#ec5a4f',
    Infernalist: '#ff8a3c',
    Lich: '#8fa4ff',
    'Abyssal Lich': '#8fd43f',
    Stormweaver: '#a98bff',
    Chronomancer: '#7fa6ff',
    'Disciple of Varashta': '#5fc3bd',
};

export function ascendancyTint(name: string | null): string | undefined {
    return name === null ? undefined : TINTS[name];
}
