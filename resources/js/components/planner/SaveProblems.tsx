import { planSaveProblems } from '@/lib/planSaveProblems';
import type { PlanTab } from '@/types/planner';

/** Why the server refused the last save, for the errors no field of the editor shows. */
export default function SaveProblems({
    errors,
    tabs,
}: {
    errors: Record<string, string | undefined>;
    tabs: PlanTab[];
}) {
    const problems = planSaveProblems(errors, tabs);

    if (problems.length === 0) {
        return null;
    }

    return (
        <div role="alert" className="notice notice-bad mb-6 px-4 py-3">
            <p className="text-lg text-[var(--pl-danger-lit)]">
                The build was not saved
            </p>
            <ul className="mt-1 flex flex-col gap-1">
                {problems.map((problem) => (
                    <li key={problem}>{problem}</li>
                ))}
            </ul>
        </div>
    );
}
