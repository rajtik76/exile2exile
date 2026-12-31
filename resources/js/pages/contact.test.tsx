import {
    act,
    cleanup,
    fireEvent,
    render,
    screen,
} from '@testing-library/react';
import { afterEach, beforeEach, expect, test, vi } from 'vitest';

type PostOptions = {
    onSuccess: () => void;
    onNetworkError: () => boolean | void;
};

const mocks = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@/routes/contact', () => ({ store: { url: () => '/contact' } }));
vi.mock('@/lib/classCatalog', () => ({
    useClassCatalog: () => ({ classes: null }),
    classPortraitUrl: () => null,
}));
vi.mock('@inertiajs/react', async () => {
    const React = await import('react');

    return {
        Head: () => null,
        useForm: (initial: Record<string, string>) => {
            const [data, setData] = React.useState(initial);

            return {
                data,
                setData: (key: string, value: string) =>
                    setData((previous) => ({ ...previous, [key]: value })),
                reset: () => setData(initial),
                transform: () => undefined,
                post: mocks.post,
                processing: false,
                errors: {},
            };
        },
    };
});

const { default: Contact } = await import('@/pages/contact');

const message = () =>
    screen.getByLabelText('What went wrong?') as HTMLTextAreaElement;

/** Writes a message and sends it; what the server does is up to the test. */
function send(): PostOptions {
    render(<Contact />);
    fireEvent.change(message(), { target: { value: 'A bug.' } });
    fireEvent.click(screen.getByRole('button', { name: 'Send report' }));

    return mocks.post.mock.calls[0][1] as PostOptions;
}

beforeEach(() => mocks.post.mockClear());
afterEach(cleanup);

test('an accepted message is confirmed, and another can be written', () => {
    const options = send();
    act(() => options.onSuccess());

    screen.getByText('Thanks, it is on its way to me.');
    fireEvent.click(screen.getByRole('button', { name: 'Write another one' }));
    expect(message().value).toBe('');
});

test('a message that did not get through stays in the form', () => {
    const options = send();
    act(() => void options.onNetworkError());

    screen.getByRole('alert');
    expect(message().value).toBe('A bug.');
});

test('only a bug report asks where it happened', () => {
    render(<Contact />);
    screen.getByLabelText(/Where did it happen/);

    fireEvent.click(screen.getByRole('button', { name: 'Something else' }));
    expect(screen.queryByLabelText(/Where did it happen/)).toBeNull();
    screen.getByLabelText('Message');
});
