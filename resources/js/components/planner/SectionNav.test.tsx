import { act, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import SectionNav from '@/components/planner/SectionNav';
import { Panel } from '@/components/planner/ui/Panel';

const scrollTo = vi.fn();
let isMotionReduced = false;

const button = (name: string) =>
    screen.getByRole<HTMLButtonElement>('button', { name });
const lit = () =>
    screen
        .getAllByRole('button')
        .filter((item) => item.getAttribute('aria-current') === 'true')
        .map((item) => item.getAttribute('aria-label'));
const nextFrame = () => act(() => new Promise(requestAnimationFrame));

beforeEach(() => {
    isMotionReduced = false;
    scrollTo.mockClear();
    vi.stubGlobal('scrollTo', scrollTo);
    vi.stubGlobal('matchMedia', () => ({ matches: isMotionReduced }));
});

afterEach(() => vi.unstubAllGlobals());

test('lists the sections it is given alone, by their names', () => {
    render(<SectionNav sections={['name', 'items', 'gems', 'tree']} />);

    expect(
        screen
            .getAllByRole('button')
            .map((item) => item.getAttribute('aria-label')),
    ).toEqual(['Build', 'Items', 'Skills', 'Passive tree', 'Settings']);
});

test('a jump unfolds the section and lights it until the reader scrolls', async () => {
    render(
        <>
            <Panel section="items" title="Items & Runes" collapsible>
                the doll
            </Panel>
            <SectionNav sections={['name', 'items']} />
        </>,
    );
    fireEvent.click(button('Collapse'));
    expect(screen.queryByText('the doll')).toBeNull();

    fireEvent.click(button('Items'));
    screen.getByText('the doll');
    expect(lit()).toEqual(['Items']);
    await nextFrame();
    expect(scrollTo).toHaveBeenCalledWith(
        expect.objectContaining({ behavior: 'smooth' }),
    );

    fireEvent.click(button('Build'));
    await nextFrame();
    expect(scrollTo).toHaveBeenLastCalledWith({ top: 0, behavior: 'smooth' });
    expect(lit()).toEqual(['Build']);
});

test('goes there at once for a reader who wants less motion', async () => {
    isMotionReduced = true;
    render(<SectionNav sections={['name']} />);

    fireEvent.click(button('Build'));
    await nextFrame();
    expect(scrollTo).toHaveBeenCalledWith({ top: 0, behavior: 'auto' });
});

test('a scroll of another making after the jump is left alone', async () => {
    render(<SectionNav sections={['name', 'items']} />);

    fireEvent.click(button('Build'));
    await nextFrame();
    scrollTo.mockClear();
    fireEvent.scroll(window);
    fireEvent(window, new Event('scrollend'));
    await nextFrame();
    expect(scrollTo).not.toHaveBeenCalled();
});

test('the size of the tooltips is picked in the settings under the sections', () => {
    window.localStorage.clear();
    render(<SectionNav sections={['name']} />);
    expect(screen.queryByRole('radio')).toBeNull();

    fireEvent.click(button('Settings'));
    expect(
        screen.getByRole<HTMLInputElement>('radio', { name: '150%' }).checked,
    ).toBe(true);
    fireEvent.click(screen.getByRole('radio', { name: '125%' }));
    expect(
        screen.getByRole<HTMLInputElement>('radio', { name: '125%' }).checked,
    ).toBe(true);
    expect(
        document.documentElement.style.getPropertyValue('--tooltip-size'),
    ).toBe('1.25');

    fireEvent.keyDown(document, { key: 'Escape' });
    expect(screen.queryByRole('radio')).toBeNull();
});
