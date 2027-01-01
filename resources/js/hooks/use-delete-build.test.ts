import { act, renderHook } from '@testing-library/react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import { useDeleteBuild } from '@/hooks/use-delete-build';

const form = vi.hoisted(() => ({
    errors: {},
    processing: false,
    delete: vi.fn(),
}));

vi.mock('@inertiajs/react', () => ({
    useForm: () => form,
    usePage: () => ({ props: {} }),
}));

const umamiTrack = vi.fn();

beforeEach(() => {
    window.umami = { track: umamiTrack };
});

afterEach(() => {
    delete window.umami;
    vi.resetAllMocks();
});

test.each([
    ['build', 'plan-delete'],
    ['tree', 'tree-delete'],
] as const)('records a deleted %s, without its token', (noun, event) => {
    form.delete.mockImplementation((_url, options) => options.onSuccess());
    const onDeleted = vi.fn();
    const { result } = renderHook(() =>
        useDeleteBuild(noun, '/saved/abc', 'secret', onDeleted),
    );

    act(() => result.current.submit());

    expect(umamiTrack).toHaveBeenCalledExactlyOnceWith(event, undefined);
    expect(onDeleted).toHaveBeenCalledOnce();
});

test('a refused delete records nothing', () => {
    const { result } = renderHook(() =>
        useDeleteBuild('tree', '/saved/abc', 'secret'),
    );

    act(() => result.current.submit());

    expect(form.delete).toHaveBeenCalledOnce();
    expect(umamiTrack).not.toHaveBeenCalled();
});
