import { render, screen } from '@testing-library/react';
import { renderToString } from 'react-dom/server';
import { expect, test } from 'vitest';
import { useAbsoluteUrl } from '@/hooks/use-absolute-url';

function Link() {
    return <span>{useAbsoluteUrl('/build-planner/abc')}</span>;
}

test('the server renders the path, as the first client render must too', () => {
    expect(renderToString(<Link />)).toContain('>/build-planner/abc<');
});

test('the browser shows the absolute URL once hydrated', () => {
    render(<Link />);

    expect(
        screen.getByText(`${window.location.origin}/build-planner/abc`),
    ).toBeTruthy();
});
