import Button from '@/components/planner/Button';
import { MOD_COLOR } from '@/components/planner/equipment/style';

/** A line an item has only as text, which the author can take off but not change. */
export default function TextStatRow({
    text,
    onRemove,
}: {
    text: string;
    onRemove: () => void;
}) {
    return (
        <div className="flex items-start gap-2 rounded-[var(--pl-radius)] border border-[var(--pl-panel-border)] bg-[var(--pl-panel-2)] px-2 py-1.5">
            <p
                className="pl-text-sm min-w-0 flex-1 whitespace-pre-line"
                style={{ color: MOD_COLOR }}
            >
                {text}
            </p>
            <Button
                icon
                variant="danger"
                title="Remove modifier"
                onClick={onRemove}
            >
                ✕
            </Button>
        </div>
    );
}
