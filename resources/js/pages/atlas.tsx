import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import AtlasTreeView from '@/components/atlas-tree/AtlasTreeView';
import { PartBoundary } from '@/components/ErrorBoundary';
import LazyMount from '@/components/LazyMount';
import { tree } from '@/routes';
import planner from '@/routes/planner';

/** What each tree of the Atlas is about, in the game's order. */
const TREES: { name: string; text: string }[] = [
    {
        name: 'Atlas',
        text: 'The general tree: map bosses, Rogue Exiles, Strongboxes and Essences, and masteries that give a bonus in Grass, Water, Forest and other areas.',
    },
    {
        name: 'Breach',
        text: 'Breaches and Hives, Wombgifts, the skills of Ailith and extra passive points for the Genesis Tree.',
    },
    {
        name: 'Expedition',
        text: 'Explosives, Verisium Remnants, Runic Monsters, Logbooks and Grand Expeditions.',
    },
    {
        name: 'Delirium',
        text: 'Delirium Fog and how it spreads, Grand Mirrors, Simulacrums and Liquid Emotions.',
    },
    {
        name: 'Ritual',
        text: 'Ritual Altars, Tribute, deferred Favours and the way to an Audience With The King.',
    },
    {
        name: 'Abyss',
        text: 'Abysses and their Pits, Abyssal Depths and the faction you meet there.',
    },
    {
        name: 'Incursion',
        text: "Vaal Beacons, the rooms of the Temple and Atziri's Vault.",
    },
];

/** The planner of the Atlas' passive tree, over a text on what it is and does. */
export default function Atlas() {
    return (
        <>
            <Head title="PoE2 Atlas Tree Planner" />

            <div className="relative h-[calc(100dvh-var(--masthead-h))] w-full">
                <LazyMount
                    className="h-full"
                    fallback={
                        <div className="h-full w-full animate-pulse bg-stone-900" />
                    }
                >
                    <PartBoundary part="Atlas tree" className="m-4">
                        <AtlasTreeView />
                    </PartBoundary>
                </LazyMount>
            </div>

            <article className="page-width py-14 font-body text-[17px] leading-[1.6] text-bone sm:py-20">
                <h1 className="font-display text-[32px] leading-[1.1] text-[#fbe6cb] sm:text-[42px]">
                    Path of Exile 2 Atlas tree planner
                </h1>
                <p className="mt-4 max-w-[46em]">
                    Plan your Atlas passive tree before you spend a point in the
                    game. Click a node to take it with the whole path to it, and
                    click it again to give it back. Every node shows the
                    game&apos;s own tooltip. Where a node lets you choose, pick
                    the option right in it.
                </p>

                <Heading>The seven Atlas trees</Heading>
                <p className="max-w-[46em]">
                    The Atlas in Path of Exile 2 has a general tree and six
                    smaller ones, each for one kind of content in your maps.
                    Each has points of its own, so what you spend in one takes
                    nothing from the others.
                </p>
                <dl className="mt-6 grid gap-x-12 gap-y-5 sm:grid-cols-2 xl:grid-cols-3">
                    {TREES.map(({ name, text }) => (
                        <div
                            key={name}
                            className="border-t border-pewter-900 pt-3"
                        >
                            <dt className="font-display text-[21px] leading-tight text-paper">
                                {name}
                            </dt>
                            <dd className="mt-1">{text}</dd>
                        </div>
                    ))}
                </dl>

                <Heading>Find a node</Heading>
                <p className="max-w-[46em]">
                    Search by a name or by what a node does, for example
                    &ldquo;Waystones&rdquo; or &ldquo;Rogue Exiles&rdquo;. It
                    looks through all seven trees and through every option of a
                    node. Press Enter to go to what it found.
                </p>

                <Heading>It is a beta</Heading>
                <p className="max-w-[46em]">
                    Your points are not saved yet: they are gone once you leave
                    the page. To plan a character, use the{' '}
                    <Link href={tree.url()} className="link">
                        passive skill tree
                    </Link>{' '}
                    or the{' '}
                    <Link href={planner.create.url()} className="link">
                        build planner
                    </Link>
                    , which both save and give you a link to share.
                </p>
            </article>
        </>
    );
}

function Heading({ children }: { children: ReactNode }) {
    return (
        <h2 className="mt-11 mb-3 flex items-center gap-4 font-display text-[26px] leading-tight text-[#fbe6cb]">
            {children}
            <span
                aria-hidden
                className="h-px flex-1 bg-linear-to-r from-pewter-500 to-transparent"
            />
        </h2>
    );
}
