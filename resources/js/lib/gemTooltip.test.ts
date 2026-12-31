import { renderHook, waitFor } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { useGemTooltip } from '@/lib/gemTooltip';

const fetchReferences = vi.fn();

vi.mock('@/lib/resolveReferences', () => ({
    fetchReferences: (refs: unknown) => fetchReferences(refs),
}));

vi.mock('@poe2-toolkit/tooltip-core', () => ({
    checkTooltip: () => ({ canBuild: true, problems: [] }),
    buildTooltip: (input: {
        id: string;
        gemData: { gems: Record<string, { name: string }> };
        level?: number;
    }) => ({
        title: [
            {
                text: `${input.gemData.gems[input.id].name} ${input.level ?? 'any'}`,
            },
        ],
    }),
}));

test("a granted skill's gem loads once, then its tooltip shows at the item's level", async () => {
    fetchReferences.mockResolvedValue({
        'gem:SkillGemChaosbolt': {
            type: 'gem',
            id: 'SkillGemChaosbolt',
            name: 'Chaos Bolt',
            gem: { name: 'Chaos Bolt' },
        },
    });

    const data = {} as never;
    const { result } = renderHook(() => useGemTooltip(data));

    expect(result.current({ key: 'SkillGemChaosbolt', level: 12 })).toBeNull();
    expect(result.current({ key: 'SkillGemChaosbolt' })).toBeNull();

    await waitFor(() =>
        expect(
            result.current({ key: 'SkillGemChaosbolt', level: 12 }),
        ).not.toBeNull(),
    );

    expect(fetchReferences).toHaveBeenCalledTimes(1);
    expect(fetchReferences).toHaveBeenCalledWith([
        { type: 'gem', id: 'SkillGemChaosbolt' },
    ]);
    expect(
        result.current({ key: 'SkillGemChaosbolt', level: 12 })?.tooltip.title,
    ).toEqual([{ text: 'Chaos Bolt 12' }]);
});

test('a gem the server does not know shows no popup', async () => {
    fetchReferences.mockReset();
    fetchReferences.mockResolvedValue({});

    const { result } = renderHook(() => useGemTooltip({} as never));

    expect(result.current({ key: 'SkillGemUnknown' })).toBeNull();
    await waitFor(() => expect(fetchReferences).toHaveBeenCalled());
    expect(result.current({ key: 'SkillGemUnknown' })).toBeNull();
});

test('a failed request is asked again on the next hover', async () => {
    fetchReferences.mockReset();
    fetchReferences.mockResolvedValueOnce(null).mockResolvedValueOnce({
        'gem:SkillGemFirebolt': {
            type: 'gem',
            id: 'SkillGemFirebolt',
            name: 'Firebolt',
            gem: { name: 'Firebolt' },
        },
    });

    const { result } = renderHook(() => useGemTooltip({} as never));

    expect(result.current({ key: 'SkillGemFirebolt' })).toBeNull();
    await waitFor(() => expect(fetchReferences).toHaveBeenCalledTimes(1));
    await waitFor(() =>
        expect(result.current({ key: 'SkillGemFirebolt' })).toBeNull(),
    );
    await waitFor(() =>
        expect(result.current({ key: 'SkillGemFirebolt' })).not.toBeNull(),
    );
    expect(fetchReferences).toHaveBeenCalledTimes(2);
});
