/**
 * The game's portrait of the build's ascendancy, else its class, across the top of a build,
 * starting just under the top nav. Beside the texts on a desktop, above them on anything
 * narrower ({@link PlanHeader} leaves the room).
 */
export default function PortraitBackdrop({
    portrait,
}: {
    portrait: string | null;
}) {
    return (
        portrait && (
            <div aria-hidden className="class-art">
                <img alt="" src={portrait} />
            </div>
        )
    );
}
