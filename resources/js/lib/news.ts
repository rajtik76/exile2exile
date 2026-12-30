import { tree } from '@/routes';
import planner from '@/routes/planner';
import bodyRunesIcon from '../../images/news/body-runes-icon.webp';
import bodyRunesNarrow from '../../images/news/body-runes-narrow.mp4';
import bodyRunesNarrowStill from '../../images/news/body-runes-narrow.webp';
import bodyRunes from '../../images/news/body-runes.mp4';
import bodyRunesStill from '../../images/news/body-runes.webp';
import gemLevelsNarrow from '../../images/news/gem-levels-narrow.webp';
import gemLevels from '../../images/news/gem-levels.webp';
import newLookNarrow from '../../images/news/new-look-narrow.webp';
import newLook from '../../images/news/new-look.webp';
import pobExportIcon from '../../images/news/pob-export-icon.webp';
import pobExportNarrow from '../../images/news/pob-export-narrow.webp';
import pobExport from '../../images/news/pob-export.webp';
import pobPhasesIcon from '../../images/news/pob-phases-icon.webp';
import pobPhasesNarrow from '../../images/news/pob-phases-narrow.webp';
import pobPhases from '../../images/news/pob-phases.webp';
import questRewardsIcon from '../../images/news/quest-rewards-icon.webp';
import questRewardsNarrow from '../../images/news/quest-rewards-narrow.mp4';
import questRewardsNarrowStill from '../../images/news/quest-rewards-narrow.webp';
import questRewards from '../../images/news/quest-rewards.mp4';
import questRewardsStill from '../../images/news/quest-rewards.webp';
import treeJewelsIcon from '../../images/news/tree-jewels-icon.webp';
import treeJewelsNarrow from '../../images/news/tree-jewels-narrow.mp4';
import treeJewelsNarrowStill from '../../images/news/tree-jewels-narrow.webp';
import treeJewels from '../../images/news/tree-jewels.mp4';
import treeJewelsStill from '../../images/news/tree-jewels.webp';

/** One crop of a picture, or of a video with the still that stands in for it. */
export interface NewsShot {
    image: string;
    width: number;
    height: number;
    video?: string;
}

export interface NewsEntry {
    /** Its anchor on the page. Browsers remember it for a closed notice, so it never changes. */
    id: string;
    /** The day the feature came out, as YYYY-MM-DD. */
    date: string;
    title: string;
    text: string;
    media: {
        alt: string;
        wide: NewsShot;
        /** Its own crop for phones, where the small text of the wide one is unreadable. */
        narrow: NewsShot;
    };
    /** Where to try it, the main place first. */
    links: { href: string; label: string }[];
    /** What the notice on the landing page says. */
    notice?: { summary: string; icon: string };
}

/**
 * The features worth telling players about, newest first, written by hand. Bug fixes, small
 * changes and game data updates get no entry.
 */
export const NEWS: NewsEntry[] = [
    {
        id: 'body-runes',
        date: '2026-12-30',
        title: 'Tattooed Runes and Transcendent limbs',
        text: 'You can now plan what goes on the body itself. With Runic Meridians on the tree of a Martial Artist, open Tattooed Runes in the equipment and pick a rune for each socket. Any class can put Transcendent arms and legs into their slots and set their values. Both come along when you import a build from Path of Building or export one to it.',
        media: {
            alt: 'The panel of Tattooed Runes on the body of a Martial Artist, with a rune in each of its five sockets',
            wide: {
                image: bodyRunesStill,
                video: bodyRunes,
                width: 1728,
                height: 1080,
            },
            narrow: {
                image: bodyRunesNarrowStill,
                video: bodyRunesNarrow,
                width: 780,
                height: 1040,
            },
        },
        links: [
            { href: planner.create.url(), label: 'Open the build planner' },
        ],
        notice: {
            summary:
                'Pick the runes and the Transcendent limbs on the body of your character.',
            icon: bodyRunesIcon,
        },
    },
    {
        id: 'quest-rewards',
        date: '2026-12-29',
        title: 'Quest rewards on the passive tree',
        text: 'The lasting bonuses you get from quests are now on the ring around your class. Click one to take it or give it back. Where a quest lets you choose, pick the option you want. They cost no passive points, and they come along when you import a build from Path of Building or export one to it.',
        media: {
            alt: 'The ring of the passive tree with two quest rewards taken, and the two options of the Clan Relics',
            wide: {
                image: questRewardsStill,
                video: questRewards,
                width: 1728,
                height: 1080,
            },
            narrow: {
                image: questRewardsNarrowStill,
                video: questRewardsNarrow,
                width: 780,
                height: 1040,
            },
        },
        links: [
            { href: tree.url(), label: 'Try it in the tree' },
            { href: planner.create.url(), label: 'Open the build planner' },
        ],
        notice: {
            summary:
                'Take the bonuses from quests on the ring around your class.',
            icon: questRewardsIcon,
        },
    },
    {
        id: 'pob-export',
        date: '2026-12-29',
        title: 'Export to Path of Building',
        text: 'You can now take a build or a passive tree to Path of Building 2. Copy the code and import it there: each phase becomes a loadout with its own tree, items and skills, and your texts go to the notes. It works for your own builds and for those others share. Builds and trees from before 1.0 cannot be exported.',
        media: {
            alt: 'The export window over a Deadeye build, with the code for Path of Building ready to copy',
            wide: { image: pobExport, width: 1751, height: 1095 },
            narrow: { image: pobExportNarrow, width: 780, height: 1040 },
        },
        links: [
            { href: planner.create.url(), label: 'Open the build planner' },
            { href: tree.url(), label: 'Open the tree planner' },
        ],
        notice: {
            summary:
                'Copy a build or a passive tree as a code for Path of Building 2.',
            icon: pobExportIcon,
        },
    },
    {
        id: 'pob-phases',
        date: '2026-12-29',
        title: 'Every phase from Path of Building',
        text: 'A Path of Building export with several loadouts now comes in whole. Each loadout becomes a phase of your build with its own tree, items and skills, paired the way Path of Building pairs them. Switch between the phases right under the menu, wherever you are on the page.',
        media: {
            alt: 'An imported build with its phases, Act 1 to Act 3, in the switcher under the menu',
            wide: { image: pobPhases, width: 1751, height: 1095 },
            narrow: { image: pobPhasesNarrow, width: 780, height: 1040 },
        },
        links: [{ href: planner.create.url(), label: 'Import a build' }],
        notice: {
            summary:
                'Import a build with all its loadouts, each as a phase of its own.',
            icon: pobPhasesIcon,
        },
    },
    {
        id: 'new-look',
        date: '2026-12-29',
        title: 'A new look for both planners',
        text: 'The build planner opens with the portrait of your class, keeps your notes beside each section and has new windows for items and gems. The tree page has one bar of tools and a new way to pick your class and ascendancy. You can look through the classes there without losing your tree: it changes only when you pick an ascendancy, or none.',
        media: {
            alt: 'The new panel of the tree page, with the classes on one side and the ascendancies of the Sorceress on the other',
            wide: { image: newLook, width: 1751, height: 1095 },
            narrow: { image: newLookNarrow, width: 780, height: 1040 },
        },
        links: [
            { href: tree.url(), label: 'Open the tree planner' },
            { href: planner.create.url(), label: 'Open the build planner' },
        ],
    },
    {
        id: 'tree-jewels',
        date: '2026-12-27',
        title: 'Jewels in the passive tree',
        text: 'You can now put a jewel into any jewel socket you have allocated, change it or take it out. Pick a base or a unique, choose its modifiers and their rolls, and the tree shows the jewel with its radius. It works in the tree planner and in the tree of every phase of a build.',
        media: {
            alt: 'A jewel in a socket of the passive tree, with its modifiers and the circle it affects',
            wide: {
                image: treeJewelsStill,
                video: treeJewels,
                width: 1728,
                height: 1080,
            },
            narrow: {
                image: treeJewelsNarrowStill,
                video: treeJewelsNarrow,
                width: 780,
                height: 1040,
            },
        },
        links: [
            { href: tree.url(), label: 'Try it in the tree' },
            { href: planner.create.url(), label: 'Open the build planner' },
        ],
        notice: {
            summary:
                'Add a jewel to a socket of your tree, change it or remove it.',
            icon: treeJewelsIcon,
        },
    },
    {
        id: 'gem-levels',
        date: '2026-12-27',
        title: 'Gem level and quality',
        text: 'Every gem in a build now has its level and quality, and can be corrupted. A Path of Building import fills them in, and you can change them in the skills window.',
        media: {
            alt: 'A gem selected in the skills window, with its level and quality under it',
            wide: { image: gemLevels, width: 1664, height: 1040 },
            narrow: { image: gemLevelsNarrow, width: 716, height: 1000 },
        },
        links: [
            {
                href: planner.create.url(),
                label: 'Try it in the build planner',
            },
        ],
    },
];
