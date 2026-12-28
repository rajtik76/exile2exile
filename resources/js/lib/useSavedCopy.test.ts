import { act, renderHook } from '@testing-library/react';
import { beforeAll, beforeEach, expect, test, vi } from 'vitest';
import { useSavedCopy, watchHistory } from '@/lib/useSavedCopy';

interface Reload {
    onCancelToken: (token: { cancel: () => void }) => void;
    onSuccess: () => void;
    onFinish: () => void;
}

const { listeners, reload } = vi.hoisted(() => ({
    listeners: new Map<string, Set<(event: unknown) => void>>(),
    reload: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    router: {
        reload,
        on: (type: string, listener: (event: unknown) => void) => {
            const own = listeners.get(type) ?? new Set();
            listeners.set(type, own.add(listener));

            return () => own.delete(listener);
        },
    },
}));

const fire = (type: string, detail: object = {}) =>
    act(() => listeners.get(type)?.forEach((listener) => listener({ detail })));
const goBack = () => window.dispatchEvent(new PopStateEvent('popstate'));
const request = (): Reload => reload.mock.lastCall![0];

beforeAll(watchHistory);

beforeEach(() => {
    reload.mockReset();
    fire('beforeUpdate');
});

test('an editor opened by a visit has the current copy', () => {
    goBack();
    fire('beforeUpdate');

    expect(renderHook(() => useSavedCopy(true)).result.current).toBe('current');
    expect(reload).not.toHaveBeenCalled();
});

test('an editor brought up by the Back button waits for the saved copy from its first render', () => {
    goBack();
    const seen: string[] = [];
    renderHook(() => seen.push(useSavedCopy(true)));

    expect(seen[0]).toBe('loading');
    expect(reload).toHaveBeenCalledOnce();

    act(() => {
        request().onSuccess();
        request().onFinish();
    });

    expect(seen.at(-1)).toBe('current');
});

test('going back within the open editor does not close it', () => {
    const { result, rerender } = renderHook(() => useSavedCopy(true));

    goBack();
    rerender();

    expect(result.current).toBe('current');
});

test('a document loaded anew from history waits too', () => {
    const { result } = renderHook(() => useSavedCopy(true));

    fire('navigate', { type: 'history' });

    expect(result.current).toBe('loading');
});

test('says so when the saved copy cannot be loaded', () => {
    goBack();
    const { result } = renderHook(() => useSavedCopy(true));

    act(() => request().onFinish());

    expect(result.current).toBe('failed');
});

test('leaving the page cancels the request', () => {
    goBack();
    const { unmount } = renderHook(() => useSavedCopy(true));
    const cancel = vi.fn();

    request().onCancelToken({ cancel });
    unmount();

    expect(cancel).toHaveBeenCalledOnce();
});

test('a new build has no saved copy to wait for', () => {
    goBack();
    const { result } = renderHook(() => useSavedCopy(false));

    fire('navigate', { type: 'history' });

    expect(result.current).toBe('current');
    expect(reload).not.toHaveBeenCalled();
});
