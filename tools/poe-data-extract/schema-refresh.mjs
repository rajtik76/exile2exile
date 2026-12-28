/**
 * Exports the tables, once more with the latest dat-schema where the one kept beside the
 * patch no longer serves: the toolkit then throws an error naming `refreshSchema`. The
 * cache and the raw backup outlive a deploy, so an old schema would fail every later run.
 *
 * @template {{ refreshSchema?: boolean }} Options
 * @template Result
 * @param {(options: Options) => Promise<Result>} exportTables
 * @param {Options} options
 * @returns {Promise<Result>}
 */
export async function withFreshSchema(exportTables, options) {
    try {
        return await exportTables(options);
    } catch (error) {
        if (options.refreshSchema || !error.message.includes('refreshSchema')) {
            throw error;
        }

        console.warn(`${error.message}\nTrying again with the latest schema.`);

        return exportTables({ ...options, refreshSchema: true });
    }
}
