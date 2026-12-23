import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import { useRequestOnce } from '@/hooks/use-request-once';

beforeEach(() => vi.useFakeTimers());
afterEach(() => vi.useRealTimers());

const settle = (ms = 0) => act(() => vi.advanceTimersByTimeAsync(ms));

test('asks for a key once, until told to forget', async () => {
    const load = vi.fn(() => Promise.resolve());
    const { result } = renderHook(() => useRequestOnce());

    result.current.request(['a', 'a', 'b'], load);
    result.current.request(['b', 'c'], load);
    await settle();
    result.current.request(['a', 'b', 'c'], load);
    expect(load.mock.calls).toEqual([[['a', 'b']], [['c']]]);

    result.current.forget();
    result.current.request(['a'], load);
    expect(load).toHaveBeenLastCalledWith(['a']);
});

test('after a failure asks again once the wait is over, for every key that failed', async () => {
    const load = vi.fn(() => Promise.reject(new Error('HTTP 503')));
    const { result } = renderHook(() => useRequestOnce());
    const before = result.current.request;

    before(['a'], load);
    before(['b'], load);
    await settle();
    // Not at once: an edit meanwhile does not ask.
    before(['a', 'b'], load);
    expect(load).toHaveBeenCalledTimes(2);

    await settle(4000);
    expect(result.current.request).not.toBe(before);
    result.current.request(['a', 'b'], load);
    expect(load).toHaveBeenLastCalledWith(['a', 'b']);
});

test('gives up after a few failures in a row', async () => {
    const load = vi.fn(() => Promise.reject(new Error('HTTP 503')));
    const { result } = renderHook(() => useRequestOnce());

    for (let round = 0; round < 10; round++) {
        result.current.request(['a'], load);
        await settle(120_000);
    }

    expect(load).toHaveBeenCalledTimes(6);
});
