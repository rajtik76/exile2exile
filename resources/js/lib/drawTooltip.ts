import { buildTooltip, checkTooltip } from '@poe2-toolkit/tooltip-core';
import type {
    Tooltip,
    TooltipData,
    TooltipInput,
    TooltipProblem,
} from '@poe2-toolkit/tooltip-core';
import { reportCaught } from '@/lib/errorReport';

/** The input with everything wrong or not certain about it shown. */
function withProblemsShown(input: TooltipInput): TooltipInput {
    switch (input.kind) {
        case 'augment':
        case 'keyword':
            return input;
        default:
            return { ...input, showProblems: true };
    }
}

/** Why a tooltip cannot be drawn, as its reader is told. */
function reasonOf({ code, path, id }: TooltipProblem): string {
    const what = id === undefined ? path : `${path}: ${id}`;

    switch (code) {
        case 'unknown-id':
            return `Not in the game data: ${id ?? path}`;
        case 'missing-id':
            return `Without an id: ${path}`;
        case 'missing-data':
            return `The game data lacks ${what}`;
        default:
            return `${code} (${what})`;
    }
}

/** A tooltip that says why the one of `name` cannot be drawn, after the `text` known of it. */
function reasonTooltip(
    name: string,
    text: string | null | undefined,
    problems: readonly TooltipProblem[],
): Tooltip {
    const line = (text: string, colour: string) => [{ text, colour }];

    return {
        frame: null,
        header: null,
        title: line(name, 'offwhite'),
        sections: [
            ...(text
                ? [text.split('\n').map((known) => line(known, 'magic'))]
                : []),
            [
                line('This tooltip cannot be drawn.', 'default'),
                ...problems.map((problem) => line(reasonOf(problem), 'unmet')),
            ],
        ],
        anointment: [],
        align: 'center',
        problems: [...problems],
    };
}

/**
 * A tooltip by the game's ids, as every place of the app draws one: what the data does not
 * know shows as such ("Unknown mod: ..."), a value out of its range with "(!)", and one that
 * cannot be drawn at all says why (tooltip-core's `checkTooltip`).
 */
export function drawTooltip(
    input: TooltipInput,
    data: TooltipData,
    name: string,
    text?: string | null,
): Tooltip {
    const shown = withProblemsShown(input);
    const { canBuild, problems } = checkTooltip(shown, data);

    if (canBuild) {
        return buildTooltip(shown, data);
    }

    reportCaught(
        `tooltip of ${name}`,
        new Error(problems.map(reasonOf).join('; ')),
    );

    return reasonTooltip(name, text, problems);
}
