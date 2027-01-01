import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { withFreshSchema } from './schema-refresh.mjs';

beforeEach(() => {
    vi.spyOn(console, 'warn').mockImplementation(() => undefined);
});

afterEach(() => {
    vi.restoreAllMocks();
});

it('decodes again with the latest schema where the one of the toolkit does not fit the patch', async () => {
    const exported = vi.fn(({ refreshSchema }) =>
        refreshSchema ? Promise.resolve('decoded') : Promise.reject(new Error('table "Mods": decode with refreshSchema (--refresh-schema) to use the latest')),
    );

    await expect(withFreshSchema(exported, { patch: '1.0.1.2.2' })).resolves.toBe('decoded');
    expect(exported.mock.calls).toEqual([[{ patch: '1.0.1.2.2' }], [{ patch: '1.0.1.2.2', refreshSchema: true }]]);
});

it('tries only once where a new schema would not help', async () => {
    const offline = vi.fn().mockRejectedValue(new Error('HTTP 503'));
    await expect(withFreshSchema(offline, { refreshSchema: false })).rejects.toThrow('HTTP 503');
    expect(offline).toHaveBeenCalledTimes(1);

    const refused = vi.fn().mockRejectedValue(new Error('export again with refreshSchema'));
    await expect(withFreshSchema(refused, { refreshSchema: true })).rejects.toThrow('refreshSchema');
    expect(refused).toHaveBeenCalledTimes(1);
});
