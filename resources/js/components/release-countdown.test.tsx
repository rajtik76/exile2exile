import { act, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';
import ReleaseCountdown, {
    ANNOUNCED_AT,
    LAUNCH_AT,
    journeyProgress,
    launchMoment,
    launchPhase,
    splitRemaining,
} from '@/components/release-countdown';

beforeEach(() => {
    vi.useFakeTimers();
});

afterEach(() => {
    vi.useRealTimers();
});

test('splits remaining time into days, hours, minutes and seconds', () => {
    const milliseconds = ((3 * 24 + 4) * 60 * 60 + 5 * 60 + 6) * 1000 + 999;

    expect(splitRemaining(milliseconds)).toEqual({
        days: 3,
        hours: 4,
        minutes: 5,
        seconds: 6,
    });
    expect(splitRemaining(-5000)).toEqual({
        days: 0,
        hours: 0,
        minutes: 0,
        seconds: 0,
    });
});

test('clamps journey progress between announcement and launch', () => {
    expect(journeyProgress(ANNOUNCED_AT - 1)).toBe(0);
    expect(journeyProgress((ANNOUNCED_AT + LAUNCH_AT) / 2)).toBe(0.5);
    expect(journeyProgress(LAUNCH_AT + 1)).toBe(1);
});

test('ticks down every second until launch', () => {
    vi.setSystemTime(LAUNCH_AT - (2 * 60 * 60 + 61) * 1000);
    render(<ReleaseCountdown />);

    expect(screen.getByRole('timer').getAttribute('aria-label')).toBe(
        '0 days, 2 hours, 1 minutes until launch',
    );

    for (let tick = 0; tick < 2; tick++) {
        act(() => {
            vi.advanceTimersByTime(1000);
        });
    }

    expect(screen.getByRole('timer').getAttribute('aria-label')).toBe(
        '0 days, 2 hours, 0 minutes until launch',
    );
});

test('switches to the launched state once the countdown ends', () => {
    vi.setSystemTime(LAUNCH_AT - 1000);
    render(<ReleaseCountdown />);

    act(() => {
        vi.advanceTimersByTime(1000);
    });

    expect(screen.queryByRole('timer')).toBeNull();
    screen.getByText('Out now');
    screen.getByRole('heading', { name: 'Path of Exile 2 1.0 is out' });
    expect(
        screen.getByRole('link', { name: /Play free/ }).getAttribute('href'),
    ).toBe('https://pathofexile2.com');
});

test('narrows the final call-out from days to hours to minutes', () => {
    const hour = 60 * 60 * 1000;

    expect(launchPhase(24 * hour)).toBe('days');
    expect(launchPhase(24 * hour - 1)).toBe('hours');
    expect(launchPhase(hour)).toBe('hours');
    expect(launchPhase(hour - 1)).toBe('minutes');
});

test('calls out the final stretch while counting down', () => {
    vi.setSystemTime(LAUNCH_AT - 3 * 60 * 60 * 1000);
    render(<ReleaseCountdown />);

    screen.getByText('Final hours');
});

test('reads the launch date and hour in the given time zone', () => {
    expect(launchMoment('America/New_York', true)).toEqual({
        weekday: 'Friday',
        month: 'December',
        day: 11,
        year: 2026,
        time: '2:00 PM EST',
    });
    expect(launchMoment('Asia/Tokyo', false)).toMatchObject({
        weekday: 'Saturday',
        day: 12,
        time: '04:00 GMT+9',
    });
});
