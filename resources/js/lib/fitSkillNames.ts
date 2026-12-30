/** Free space kept between a skill's name and its level, in pixels of the screen. */
const GAP = 8;

/**
 * Narrows the names in the skills window that would run into the level beside them
 * ("Whispers of the Damned"): the window draws a name at its full length.
 */
export function fitSkillNames(container: HTMLElement): void {
    container
        .querySelectorAll<HTMLElement>('.poe2-skillpanel-row')
        .forEach((row) => {
            const name = row.querySelector<HTMLElement>(
                ':scope > .poe2-skillpanel-name',
            );
            const level = row.querySelector<HTMLElement>(
                ':scope > .poe2-skillpanel-level',
            );

            if (!name) {
                return;
            }

            name.style.scale = '';

            // The lines themselves: the box is as wide as if the second were in the type of
            // the first.
            const text = document.createRange();
            text.selectNodeContents(name);
            const width = Math.max(
                0,
                ...[...text.getClientRects()].map((line) => line.width),
            );
            const room = level
                ? level.getBoundingClientRect().left -
                  name.getBoundingClientRect().left -
                  GAP
                : Infinity;

            if (room > 0 && width > room) {
                name.style.scale = String(room / width);
            }
        });
}
