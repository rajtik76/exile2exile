/** Unfolds the rest of a list or a text in its place, and folds it again. */
export default function MoreButton({
    isOpen,
    onToggle,
    children,
}: {
    isOpen: boolean;
    onToggle: () => void;
    children: React.ReactNode;
}) {
    return (
        <button
            type="button"
            aria-expanded={isOpen}
            onClick={onToggle}
            className="mt-3 block cursor-pointer font-display text-[16px] text-ember-400 transition-colors duration-[120ms] outline-none hover:text-ember-300 focus-visible:text-ember-300"
        >
            {children}
        </button>
    );
}
