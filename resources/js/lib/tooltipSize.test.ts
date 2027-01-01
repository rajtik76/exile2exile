import { act, renderHook } from '@testing-library/react';
import { beforeEach, expect, test } from 'vitest';
import {
    initializeTooltipSize,
    setTooltipSize,
    useTooltipSize,
} from '@/lib/tooltipSize';

const drawn = () =>
    document.documentElement.style.getPropertyValue('--tooltip-size');

beforeEach(() => window.localStorage.clear());

test('a picked size is drawn at once and after a reload', () => {
    const { result } = renderHook(() => useTooltipSize());
    expect(result.current).toBe(1.5);

    act(() => setTooltipSize(1.25));
    expect(result.current).toBe(1.25);
    expect(drawn()).toBe('1.25');

    document.documentElement.removeAttribute('style');
    initializeTooltipSize();
    expect(drawn()).toBe('1.25');
});

test('a stored value that is no size falls back to the default', () => {
    window.localStorage.setItem('tooltip-size', '40');
    initializeTooltipSize();

    expect(drawn()).toBe('1.5');
});

test('a size picked in another tab is taken over', () => {
    initializeTooltipSize();
    const { result } = renderHook(() => useTooltipSize());

    window.localStorage.setItem('tooltip-size', '1');
    act(() => {
        window.dispatchEvent(
            new StorageEvent('storage', { key: 'tooltip-size' }),
        );
    });

    expect(result.current).toBe(1);
    expect(drawn()).toBe('1');
});
