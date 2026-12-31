// Unit tests for turning extractor art references into the PNG paths the app reads.
// No CDN or table I/O.

import { describe, expect, it } from 'vitest';

import { pngPath, withPlainDescriptions, withPngArt } from './art-paths.mjs';

describe('pngPath', () => {
    it('maps a DDS path and a sprite name to the PNG the extractor writes', () => {
        expect(pngPath('Art/2DItems/Gems/IceNova.dds')).toBe('Art/2DItems/Gems/IceNova.png');
        expect(pngPath('Art/2DArt/UIImages/InGame/SmartHover/GemHoverTitle'))
            .toBe('Art/2DArt/UIImages/InGame/SmartHover/GemHoverTitle.png');
    });

    it('leaves an already converted path and a missing reference alone', () => {
        expect(pngPath('Art/2DItems/Gems/IceNova.png')).toBe('Art/2DItems/Gems/IceNova.png');
        expect(pngPath(null)).toBeNull();
        expect(pngPath(undefined)).toBeNull();
    });
});

describe('withPngArt', () => {
    it('converts only the listed art fields and keeps everything else', () => {
        const gems = {
            SupportGemArbitersReach: {
                name: "Arbiter's Reach",
                icon: null,
                hoverImage: null,
                itemArt: 'Art/2DItems/Gems/Lineage/ArbitersReach.dds',
                lineage: true,
            },
        };

        expect(withPngArt(gems, ['icon', 'hoverImage', 'itemArt'])).toEqual({
            SupportGemArbitersReach: {
                name: "Arbiter's Reach",
                icon: null,
                hoverImage: null,
                itemArt: 'Art/2DItems/Gems/Lineage/ArbitersReach.png',
                lineage: true,
            },
        });
    });

    it("converts each of a base's rows' art and a unique's art variants too", () => {
        const items = {
            'Shrine Sceptre': {
                icon: 'Art/Sceptre06a.dds',
                baseVariants: [{ id: 'FourSceptre6b', icon: 'Art/Sceptre06b.dds' }],
            },
            'Guiding Palm': { variants: [{ icon: 'Art/GuidingPalmCold.dds' }] },
        };
        const converted = withPngArt(items, ['icon']);

        expect(converted['Shrine Sceptre'].baseVariants).toEqual([
            { id: 'FourSceptre6b', icon: 'Art/Sceptre06b.png' },
        ]);
        expect(converted['Guiding Palm'].variants).toEqual([{ icon: 'Art/GuidingPalmCold.png' }]);
    });

    it("leaves the ids of a base's variants as they are", () => {
        const ids = ['Metadata/Items/Rings/FourRing5a', 'Metadata/Items/Rings/FourRing5b'];

        expect(withPngArt({ [ids[0]]: { icon: null, baseVariants: ids } }, ['icon'])[ids[0]].baseVariants).toEqual(ids);
    });

    it("converts each part of a lineage support's socket art", () => {
        const gems = {
            SupportGemDiallasDesire: { socketArt: { backing: 'Art/UIImages/DiallaBacking', item: 'Art/UIImages/DiallaItem' } },
            SkillGemIceNova: { socketArt: null },
        };

        expect(withPngArt(gems, ['socketArt'])).toEqual({
            SupportGemDiallasDesire: { socketArt: { backing: 'Art/UIImages/DiallaBacking.png', item: 'Art/UIImages/DiallaItem.png' } },
            SkillGemIceNova: { socketArt: null },
        });
    });

    it('does not add a field the entry lacks', () => {
        expect(withPngArt({ Ring: { rarity: 'normal' } }, ['icon'])).toEqual({ Ring: { rarity: 'normal' } });
    });
});

describe('withPlainDescriptions', () => {
    it('strips the bbcode an older extractor left in gem descriptions', () => {
        expect(withPlainDescriptions({
            SkillGemOld: { name: 'Old', description: 'Consumes [Charges|Power Charges] to [Curse] enemies' },
            SkillGemPlain: { name: 'Plain', description: 'Already plain.' },
            SkillGemNone: { name: 'None', description: null },
        })).toEqual({
            SkillGemOld: { name: 'Old', description: 'Consumes Power Charges to Curse enemies' },
            SkillGemPlain: { name: 'Plain', description: 'Already plain.' },
            SkillGemNone: { name: 'None', description: null },
        });
    });
});
