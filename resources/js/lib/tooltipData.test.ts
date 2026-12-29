import { act, renderHook } from '@testing-library/react';
import { afterEach, expect, test, vi } from 'vitest';

vi.mock('@/lib/errorReport', () => ({ reportCaught: vi.fn() }));

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
    vi.resetModules();
});

test('a failed tooltip data load is tried again', async () => {
    vi.useFakeTimers();
    const fetchMock = vi
        .fn()
        .mockResolvedValueOnce({ ok: false, status: 503 })
        .mockResolvedValueOnce({
            ok: true,
            json: () => Promise.resolve({ colours: {} }),
        });
    vi.stubGlobal('fetch', fetchMock);

    const { useTooltipData } = await import('./tooltipData');
    const { result } = renderHook(() => useTooltipData());

    await act(async () => {
        await vi.runAllTimersAsync();
    });

    expect(fetchMock).toHaveBeenCalledTimes(2);
    expect(result.current).toEqual({ colours: {} });
});

test('nothing is fetched while it is not enabled', async () => {
    const fetchMock = vi.fn();
    vi.stubGlobal('fetch', fetchMock);

    const { useTooltipData } = await import('./tooltipData');

    renderHook(() => useTooltipData(false));

    expect(fetchMock).not.toHaveBeenCalled();
});
