/** A toggle for a flag the game writes on an item or a modifier, in the colour the tooltip has it. */
export default function FlagToggle({
    label,
    color,
    active,
    size = 'base',
    disabled = false,
    title,
    onToggle,
}: {
    label: string;
    color: string;
    active: boolean;
    size?: 'base' | 'small';
    disabled?: boolean;
    title?: string;
    onToggle: (active: boolean) => void;
}) {
    return (
        <button
            type="button"
            disabled={disabled}
            title={title}
            onClick={() => onToggle(!active)}
            aria-pressed={active}
            className={`font-display transition hover:brightness-125 disabled:cursor-not-allowed disabled:opacity-50 ${size === 'small' ? 'pl-text-xs px-1' : 'px-4 text-[18px] leading-tight'}`}
            style={
                active
                    ? {
                          color,
                          boxShadow: `inset 0 -2px 0 ${color}`,
                      }
                    : {
                          color: 'var(--pl-muted)',
                      }
            }
        >
            {label}
        </button>
    );
}
