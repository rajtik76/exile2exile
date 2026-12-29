import { EDITOR_ROW, MOD_COLOR } from '@/components/planner/equipment/style';
import CloseButton from '@/components/planner/ui/CloseButton';

/** A line an item has only as text, which the author can take off but not change. */
export default function TextStatRow({
    text,
    onRemove,
}: {
    text: string;
    onRemove: () => void;
}) {
    return (
        <div className={`flex items-start gap-2 ${EDITOR_ROW}`}>
            <p
                className="mod-line min-w-0 flex-1 whitespace-pre-line"
                style={{ color: MOD_COLOR }}
            >
                {text}
            </p>
            <CloseButton label="Remove modifier" onClick={onRemove} />
        </div>
    );
}
