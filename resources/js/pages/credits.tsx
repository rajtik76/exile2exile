import { useAppName } from '@/components/brand';
import { LegalPage, LegalSection } from '@/components/legal-page';

export default function Credits() {
    const appName = useAppName();

    return (
        <LegalPage backdrop title="Credits & Licenses" updated="2026-12-28">
            <LegalSection heading="Thanks">
                <p>
                    {appName} stands on the work of the Path of Exile community.
                    The data, icons, and tools below make it possible - full
                    credit and license details follow.
                </p>
            </LegalSection>

            <LegalSection heading="Source code">
                <p>
                    {appName} is open source under the MIT License. The whole
                    site lives at{' '}
                    <a
                        href="https://github.com/rajtik76/exile2exile"
                        target="_blank"
                        rel="noreferrer"
                        className="link"
                    >
                        github.com/rajtik76/exile2exile
                    </a>
                    . The packages that extract the game data and draw the
                    passive tree, tooltips, equipment and skills windows are
                    mine too, also under the MIT License, at{' '}
                    <a
                        href="https://github.com/rajtik76/poe2-toolkit"
                        target="_blank"
                        rel="noreferrer"
                        className="link"
                    >
                        github.com/rajtik76/poe2-toolkit
                    </a>
                    .
                </p>
            </LegalSection>

            <LegalSection heading="Typefaces and artwork">
                <p>
                    Headings and text are set in Fontin and Fontin SmallCaps by{' '}
                    <a
                        href="https://www.exljbris.com"
                        target="_blank"
                        rel="noreferrer"
                        className="link"
                    >
                        Jos Buivenga (exljbris)
                    </a>
                    , small interface text in Archivo by Omnibus-Type. All fonts
                    are self-hosted.
                </p>
                <p>
                    The painted artwork on this site (the landing scene, the
                    league picture, the tool icons, the candlelit book, the
                    scriptorium, the broken bridge, and the Witch and her
                    ascendancies at the top of a build) was made for {appName}{' '}
                    with AI image tools, then cut and composed for the site. It
                    is not Grinding Gear Games art.
                </p>
            </LegalSection>

            <LegalSection heading="Game content">
                <p>
                    Path of Exile 2, all game data, gem and item icons, class
                    and ascendancy portraits, the passive skill tree and its
                    nodes, and the art of the tooltips, equipment and skills
                    windows are © Grinding Gear Games, also where the landing
                    page and the What's new page show them, in pictures and
                    videos. They are used here for a free, non-commercial
                    community tool, in line with GGG's fan content terms.{' '}
                    {appName} is not affiliated with, endorsed by, or sponsored
                    by Grinding Gear Games.
                </p>
            </LegalSection>

            <LegalSection heading="Data sources">
                <p>
                    Almost everything here comes straight from Grinding Gear
                    Games' own files. The exceptions, unique item mods and
                    market prices, are described below. Gem, base-item, rune,
                    and passive-tree data, the tree's sprite atlases, every gem
                    and item icon, and all skill and rune descriptions are
                    extracted directly from the game's own GGPK content files.
                </p>
                <p>
                    Gem requirement values use Path of Building's{' '}
                    <code>getGemStatRequirement</code> formula - a game-mechanic
                    algorithm - applied to GGG's own level curves.
                </p>
            </LegalSection>

            <LegalSection heading="Unique item mods">
                <p>
                    A unique item's explicit mods aren't in GGG's data files -
                    the game composes them at runtime, not from the .dat tables
                    the rest of the game data here is built from. So unique mod
                    lines are read from{' '}
                    <a
                        href="https://github.com/PathOfBuildingCommunity/PathOfBuilding-PoE2"
                        target="_blank"
                        rel="noreferrer"
                        className="link"
                    >
                        Path of Building
                    </a>
                    's community-maintained data. Two things apply here: the{' '}
                    <code>.lua</code> files themselves are used under the MIT
                    License; the item data they contain - names, base types, mod
                    text - is Grinding Gear Games' own game content, same as
                    everything else on this page, not Path of Building's.
                </p>
                <p>
                    The exceptions are a few jewels that draw from a whole pool
                    of modifiers, such as Megalomaniac, and the modifiers a
                    Martial Artist's gloves turn into: those come from the game
                    files.
                </p>
                <p>
                    Copyright &copy; 2016 David Gowor / Path of Building
                    Community. Licensed under the MIT License; the full licence
                    text is kept alongside the vendored data in{' '}
                    <a
                        href="https://github.com/rajtik76/exile2exile/blob/main/resources/pob-uniques/LICENSE"
                        target="_blank"
                        rel="noreferrer"
                        className="link"
                    >
                        resources/pob-uniques/LICENSE
                    </a>
                    .
                </p>
            </LegalSection>

            <LegalSection heading="Economy prices">
                <p>
                    Live market prices for the loot-filter generator come from{' '}
                    <a
                        href="https://poe2scout.com"
                        target="_blank"
                        rel="noreferrer"
                        className="link"
                    >
                        poe2scout.com
                    </a>
                    . These are player-market values, not game data, so they
                    don't come from GGG's files.
                </p>
            </LegalSection>

            <LegalSection heading="Loot filter">
                <p>
                    The loot filter is built on{' '}
                    <a
                        href="https://github.com/NeverSinkDev/NeverSink-Filter-for-PoE2"
                        target="_blank"
                        rel="noreferrer"
                        className="link"
                    >
                        NeverSink's Indepth Loot Filter for Path of Exile 2
                    </a>
                    , used and redistributed under the MIT License. Its design,
                    colour themes and strictness levels are NeverSink's;{' '}
                    {appName} starts from an unmodified NeverSink filter - so
                    with no changes it behaves exactly like NeverSink's - and
                    then edits only what to highlight, based on live poe2scout
                    prices and your build.
                </p>
                <p>
                    Copyright &copy; 2026 NeverSink. NeverSink's filter is
                    licensed under the MIT License; the full licence text is
                    kept alongside the redistributed files and is available in{' '}
                    <a
                        href="https://github.com/NeverSinkDev/NeverSink-Filter-for-PoE2/blob/main/LICENSE"
                        target="_blank"
                        rel="noreferrer"
                        className="link"
                    >
                        the NeverSink repository
                    </a>
                    .
                </p>
            </LegalSection>
        </LegalPage>
    );
}
