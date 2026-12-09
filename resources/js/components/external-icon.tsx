/** The "opens in a new tab" arrow out of a box, drawn in the current text colour. */
export default function ExternalIcon() {
    return (
        <svg
            aria-hidden
            focusable="false"
            viewBox="0 0 16 16"
            className="ext-icon"
            fill="none"
            stroke="currentColor"
            strokeWidth="1.6"
        >
            <path d="M6 3H3v10h10v-3M9 2h5v5M14 2 7 9" />
        </svg>
    );
}
