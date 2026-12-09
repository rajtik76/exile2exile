import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test } from 'vitest';
import ReleaseNews from '@/components/release-news';

test('links every leaf to its section of the official announcement in a new tab', () => {
    render(<ReleaseNews />);

    const links = screen.getAllByRole('link', { name: /read more/ });

    expect(links.map((link) => link.getAttribute('href'))).toEqual([
        'https://pathofexile2.com/fullrelease#campaign',
        'https://pathofexile2.com/fullrelease#classes',
        'https://pathofexile2.com/fullrelease#conquerors',
        'https://pathofexile2.com/fullrelease#other',
    ]);
    links.forEach((link) => expect(link.getAttribute('target')).toBe('_blank'));
});

test('opens the leaf under the pointer or focus and keeps it open', () => {
    const { container } = render(<ReleaseNews />);
    const leaves = container.querySelectorAll('.leaf');
    const openLeaves = () =>
        [...leaves].map((leaf) => leaf.classList.contains('is-open'));

    expect(openLeaves()).toEqual([true, false, false, false]);

    fireEvent.pointerEnter(leaves[2]);
    fireEvent.pointerLeave(leaves[2]);
    expect(openLeaves()).toEqual([false, false, true, false]);

    fireEvent.focus(
        screen.getByRole('link', { name: /Passive Skill Tree Rework/ }),
    );
    expect(openLeaves()).toEqual([false, false, false, true]);
});

test('highlights the marked words of a summary without the markers', () => {
    render(<ReleaseNews />);

    expect(screen.getByText('Acts 5').tagName).toBe('STRONG');
    expect(screen.getByText('raise an army').tagName).toBe('STRONG');
    expect(screen.queryByText(/\*/)).toBeNull();
});

test('moves to the next leaf when the turn timer runs out and wraps around', () => {
    const { container } = render(<ReleaseNews />);
    const openTag = () =>
        container.querySelector('.leaf.is-open .leaf-kicker')?.textContent;
    const runOutTimer = () =>
        fireEvent.animationEnd(container.querySelector('.leaf-timer')!);

    expect(container.querySelectorAll('.leaf-timer')).toHaveLength(1);

    runOutTimer();
    expect(openTag()).toBe('New classes');

    runOutTimer();
    runOutTimer();
    runOutTimer();
    expect(openTag()).toBe('Campaign');
});

test('holds the turn while the pointer or focus is on the leaves', () => {
    const { container } = render(<ReleaseNews />);
    const leaves = container.querySelector('.leaves')!;

    fireEvent.pointerEnter(leaves);
    expect(leaves.classList.contains('is-paused')).toBe(true);
    fireEvent.pointerLeave(leaves);
    expect(leaves.classList.contains('is-paused')).toBe(false);

    const readMore = screen.getAllByRole('link', { name: /read more/ })[0];
    fireEvent.focus(readMore);
    expect(leaves.classList.contains('is-paused')).toBe(true);
    fireEvent.blur(readMore, { relatedTarget: document.body });
    expect(leaves.classList.contains('is-paused')).toBe(false);
});
