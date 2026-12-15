import { expect, test } from 'vitest';
import { augmentSlots } from './augmentSlots';

const DESERT_RUNE = {
    'Martial Weapon': [],
    'Wand or Staff': ['Wand', 'Staff'],
    Armour: [],
};

const DESERT_RUNE_IDS = {
    'Martial Weapon': 'Martial Weapon',
    'Wand or Staff': 'Wand or Staff',
    Armour: 'Armour',
};

test('a martial weapon takes the Martial Weapon line, a wand the Wand or Staff one', () => {
    expect(augmentSlots('Two Hand Mace', DESERT_RUNE, DESERT_RUNE_IDS)).toEqual(
        ['Martial Weapon'],
    );
    expect(augmentSlots('Wand', DESERT_RUNE, DESERT_RUNE_IDS)).toEqual([
        'Wand or Staff',
    ]);
});

test('shields and foci take the Armour line, as Path of Building counts them', () => {
    expect(augmentSlots('TowerShield', DESERT_RUNE, DESERT_RUNE_IDS)).toEqual([
        'Armour',
    ]);
    expect(augmentSlots('Focus', DESERT_RUNE, DESERT_RUNE_IDS)).toEqual([
        'Armour',
    ]);
});

test('a slot the data names classes for matches by them, All Equipment by every gear class', () => {
    const slotClasses = {
        'All Equipment': [],
        Helmets: ['Helmet'],
        Boots: ['Boots'],
    };
    const slotIds = {
        'All Equipment': 'All',
        Helmets: 'Helmet',
        Boots: 'Boots',
    };

    expect(augmentSlots('Boots', slotClasses, slotIds)).toEqual([
        'All Equipment',
        'Boots',
    ]);
    expect(augmentSlots('Sceptre', slotClasses, slotIds)).toEqual([
        'All Equipment',
    ]);
});

test('the combined weapon slots take martial weapons on top of their listed caster classes', () => {
    const slotClasses = {
        Weapon: ['Wand', 'Staff', 'Sceptre'],
        'Martial Weapon, Wand or Staff': ['Wand', 'Staff'],
    };
    const slotIds = {
        Weapon: 'Martial Or Caster Weapon',
        'Martial Weapon, Wand or Staff': 'Martial Weapon Wand or Staff',
    };

    expect(augmentSlots('Spear', slotClasses, slotIds)).toEqual([
        'Weapon',
        'Martial Weapon, Wand or Staff',
    ]);
    expect(augmentSlots('Sceptre', slotClasses, slotIds)).toEqual(['Weapon']);
});
