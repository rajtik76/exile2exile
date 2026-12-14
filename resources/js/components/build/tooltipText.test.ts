import { expect, test } from 'vitest';
import { rarityFrame, rarityTone, splitNumberedText } from './tooltipText';

test('maps a rarity to its accent and header banner, defaulting to normal/white', function () {
    expect(rarityTone('unique').text).toBe('#ef6916');
    expect(rarityTone('MAGIC').text).toBe('#8888ff');
    expect(rarityTone('anything else').text).toBe('#f7f7f3');

    expect(rarityFrame('magic')).toBe('magic');
    expect(rarityFrame('rare')).toBe('rare');
    expect(rarityFrame('UNIQUE')).toBe('unique');
    expect(rarityFrame('normal')).toBe('white');
});

test('splits a line into text, number and range segments', function () {
    expect(splitNumberedText('Deals (1—20) to 13 Damage, +5% more')).toEqual([
        { kind: 'text', text: 'Deals ' },
        { kind: 'range', low: '1', high: '20' },
        { kind: 'text', text: ' to ' },
        { kind: 'number', text: '13' },
        { kind: 'text', text: ' Damage, ' },
        { kind: 'number', text: '+5' },
        { kind: 'text', text: '% more' },
    ]);
});

test('a line with no numbers stays one text segment', function () {
    expect(splitNumberedText('Cannot be Frozen')).toEqual([
        { kind: 'text', text: 'Cannot be Frozen' },
    ]);
});

test("splits the extractor's hyphen ranges, negative ones included", function () {
    expect(splitNumberedText('Deals (6-131) to (8-196) Cold Damage')).toEqual([
        { kind: 'text', text: 'Deals ' },
        { kind: 'range', low: '6', high: '131' },
        { kind: 'text', text: ' to ' },
        { kind: 'range', low: '8', high: '196' },
        { kind: 'text', text: ' Cold Damage' },
    ]);
    expect(splitNumberedText('(-49--35)% reduced Cost')).toEqual([
        { kind: 'range', low: '-49', high: '-35' },
        { kind: 'text', text: '% reduced Cost' },
    ]);
});
