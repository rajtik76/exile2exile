import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import { useDeleteBuild } from '@/hooks/use-delete-build';

const form = vi.hoisted(() => ({
    data: { token: 'secret' },
    errors: {},
    processing: false,
    setData: vi.fn(),
    delete: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    useForm: () => form,
    usePage: () => ({ props: {} }),
}));

const umamiTrack = vi.fn();

beforeEach(() => {
    window.umami = { track: umamiTrack };
    vi.stubGlobal(
        'confirm',
        vi.fn(() => true),
    );
});

afterEach(() => {
    delete window.umami;
    vi.unstubAllGlobals();
    vi.resetAllMocks();
});

test.each([
    ['build', 'plan-delete'],
    ['tree', 'tree-delete'],
] as const)('records a deleted %s, without its token', (noun, event) => {
    form.delete.mockImplementation((_url, options) => options.onSuccess());
    const onDeleted = vi.fn();
    const { result } = renderHook(() =>
        useDeleteBuild(noun, '/saved/abc', onDeleted),
    );

    act(() => result.current.submit());

    expect(umamiTrack).toHaveBeenCalledExactlyOnceWith(event, undefined);
    expect(onDeleted).toHaveBeenCalledOnce();
});

test('a refused delete records nothing', () => {
    const { result } = renderHook(() => useDeleteBuild('tree', '/saved/abc'));

    act(() => result.current.submit());

    expect(form.delete).toHaveBeenCalledOnce();
    expect(umamiTrack).not.toHaveBeenCalled();
});
