import { afterEach, expect, test, vi } from 'vitest';
import { fitSkillNames } from './fitSkillNames';

afterEach(() => vi.restoreAllMocks());

function scaleOf(lines: number[], level: number | null): string {
    const container = document.createElement('div');
    container.innerHTML = `<div class="poe2-skillpanel-row"><span class="poe2-skillpanel-name"></span>${level === null ? '' : '<span class="poe2-skillpanel-level"></span>'}</div>`;
    const name = container.querySelector<HTMLElement>('.poe2-skillpanel-name')!;
    const at = (left: number) => ({ left }) as DOMRect;

    name.getBoundingClientRect = () => at(100);
    container.querySelectorAll('.poe2-skillpanel-level').forEach((element) => {
        element.getBoundingClientRect = () => at(level ?? 0);
    });
    vi.spyOn(document, 'createRange').mockReturnValue({
        selectNodeContents: () => {},
        getClientRects: () => lines.map((width) => ({ width })),
    } as unknown as Range);
    fitSkillNames(container);

    return name.style.scale;
}

test('a name is narrowed only where a line of it would run into the level', () => {
    expect(scaleOf([200], 208)).toBe('0.5');
    expect(scaleOf([50, 100], 208)).toBe('');
    expect(scaleOf([900], null)).toBe('');
});
