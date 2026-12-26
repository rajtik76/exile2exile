import { fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import QuestRewards from '@/components/planner/QuestRewards';

vi.mock('@/lib/tooltipData', () => ({
    useQuestRewards: () => [
        { skill: 1, name: 'Venom Draught of Stone', stats: ['25% increased'] },
        { skill: 2, name: 'Gembloom Skull', stats: ['+30 to Spirit'] },
    ],
}));

test('shows what quests granted, one the data lacks left out', () => {
    render(<QuestRewards ids={[2, 99]} />);

    screen.getByText('+30 to Spirit');
    expect(screen.getAllByRole('listitem')).toHaveLength(1);
    expect(screen.queryByRole('button')).toBeNull();
});

test('the author takes one off', () => {
    const onChange = vi.fn();
    render(<QuestRewards ids={[1, 2]} onChange={onChange} />);
    fireEvent.click(screen.getByTitle('Remove Gembloom Skull'));

    expect(onChange).toHaveBeenCalledWith([1]);
});
