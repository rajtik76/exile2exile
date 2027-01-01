/**
 * Exports the tables, once more with the latest dat-schema where the one the toolkit ships
 * does not fit the patch, which changed a table since: it then throws an error naming
 * `refreshSchema`.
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
